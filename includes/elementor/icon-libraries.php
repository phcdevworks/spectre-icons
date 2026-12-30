<?php
/**
 * Elementor-specific icon library functions for Spectre Icons.
 *
 * Handles Elementor preferences, enabled/disabled state, Elementor-format
 * preview config, and wiring manifests into the Elementor filter pipeline.
 *
 * Builder-agnostic discovery and path resolution live in:
 * includes/core/manifest-helpers.php
 *
 * @package SpectreIcons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extract and validate the Elementor label icon token from a library definition.
 *
 * Only eicon-* tokens are allowed; anything else returns an empty string.
 *
 * @param array $def Library definition.
 * @return string Validated label icon or empty string.
 */
function spectre_icons_get_def_label_icon( array $def ) {
	if ( isset( $def['label_icon'] ) && is_string( $def['label_icon'] )
		&& preg_match( '/^eicon-[a-z0-9\-]+$/', $def['label_icon'] ) ) {
		return $def['label_icon'];
	}
	return '';
}

/**
 * Return stored enabled/disabled states for known icon libraries.
 *
 * @return array<string,bool>
 */
function spectre_icons_elementor_get_icon_library_preferences() {
	return spectre_icons_get_library_preferences();
}

/**
 * Whether a given icon library is enabled in settings.
 *
 * @param string                  $slug  Library slug.
 * @param array<string,bool>|null $prefs Optional preloaded preferences.
 * @return bool
 */
function spectre_icons_elementor_is_library_enabled( $slug, $prefs = null ) {
	return spectre_icons_is_library_enabled( $slug, $prefs );
}

/**
 * Build preview config for Elementor.
 *
 * NOTE: Informational only. Does NOT register manifests or query icon slugs.
 * The filter below is authoritative and is what Elementor actually uses.
 *
 * @return array<string,array>
 */
function spectre_icons_elementor_get_icon_preview_config() {
	$definitions = spectre_icons_get_library_definitions();
	$config      = array();

	foreach ( $definitions as $slug => $def ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			continue;
		}

		$real = spectre_icons_get_def_real_path( $def );
		if ( '' === $real ) {
			continue;
		}

		$config[ $slug ] = array(
			'name'            => $slug,
			'label'           => isset( $def['label'] ) ? (string) $def['label'] : $slug,
			'labelIcon'       => spectre_icons_get_def_label_icon( $def ),
			'manifest'        => $real,
			'prefix'          => spectre_icons_get_def_class_prefix( $def ),
			'render_callback' => array( 'Spectre_Icons_Icon_Renderer', 'render_icon' ),
			'native'          => false,
			'ver'             => (string) filemtime( $real ),
		);
	}

	return $config;
}

/**
 * Whether this request can show Elementor's icon picker.
 *
 * Only the picker needs the full list of icon names. Building it decodes every
 * enabled manifest, so visitor pages skip it. Rendering does not use the list.
 *
 * @return bool
 */
function spectre_icons_elementor_needs_icon_lists() {
	return is_admin()
		|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		|| ( defined( 'WP_CLI' ) && WP_CLI )
		|| isset( $_GET['elementor-preview'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Register manifest libraries with the core renderer + return Elementor-ready config.
 *
 * @param array $libraries Existing icon libraries.
 * @return array Modified libraries array.
 */
function spectre_icons_elementor_register_manifest_libraries( $libraries ) {
	if ( ! is_array( $libraries ) ) {
		$libraries = array();
	}

	$defs        = spectre_icons_get_library_definitions();
	$needs_lists = spectre_icons_elementor_needs_icon_lists();

	foreach ( $defs as $slug => $def ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			continue;
		}
		$real = spectre_icons_register_library( $slug, $def );
		if ( '' === $real ) {
			continue;
		}

		$label        = isset( $def['label'] ) ? (string) $def['label'] : $slug;
		$class_prefix = spectre_icons_get_def_class_prefix( $def );

		$libraries[ $slug ] = array(
			'label'  => $label,
			'config' => array(
				'name'            => $slug,
				'label'           => $label,
				'labelIcon'       => spectre_icons_get_def_label_icon( $def ),
				'manifest'        => $real,
				'prefix'          => $class_prefix,
				// A disabled library offers nothing to pick, so skip decoding it.
				'icons'           => $needs_lists && spectre_icons_is_library_enabled( $slug ) ? Spectre_Icons_Manifest_Registry::get_icon_slugs( $slug ) : array(),
				'render_callback' => array( 'Spectre_Icons_Icon_Renderer', 'render_icon' ),
				'native'          => false,
				'ver'             => (string) filemtime( $real ),
			),
		);
	}

	return $libraries;
}

add_filter( 'spectre_icons_elementor_icon_libraries', 'spectre_icons_elementor_register_manifest_libraries' );
