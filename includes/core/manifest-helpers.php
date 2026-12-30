<?php
/**
 * Core manifest helper functions for Spectre Icons.
 *
 * Library discovery, definition registry, and path resolution.
 * Builder-agnostic — no Elementor or page-builder dependencies.
 *
 * @package SpectreIcons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reset the library definitions cache.
 *
 * Call this when filters on spectre_icons_library_definitions are added or
 * removed after the first call to spectre_icons_get_library_definitions().
 * Primarily for test isolation — production code rarely needs this.
 *
 * @return void
 */
function spectre_icons_reset_library_definitions_cache() {
	global $spectre_icons_library_definitions_cache;
	$spectre_icons_library_definitions_cache = null;
}

/**
 * Bundled libraries whose identity is stored in site content.
 *
 * LOCKED — change only when migrating all serialized icon data in the database.
 *
 * @return array<string,array{string,string}> Slug => [ manifest_filename, class_prefix ].
 */
function spectre_icons_get_anchored_libraries() {
	return array(
		'spectre-lucide'      => array( 'spectre-lucide.json', 'spectre-lucide-' ),
		'spectre-fontawesome' => array( 'spectre-fontawesome.json', 'spectre-fa-' ),
		'spectre-phosphor'    => array( 'spectre-phosphor.json', 'spectre-phosphor-' ),
	);
}

/**
 * Return all known icon library definitions.
 *
 * Scans assets/manifests/ for *.json files and builds library definitions
 * from metadata embedded in each manifest header.  Only files that contain
 * an "icons" key are registered.
 *
 * These slugs are SERIALIZATION-ANCHORED in PHP:
 *   spectre-lucide      → spectre-lucide.json   (prefix: spectre-lucide-)
 *   spectre-fontawesome → spectre-fontawesome.json (prefix: spectre-fa-)
 *   spectre-phosphor    → spectre-phosphor.json (prefix: spectre-phosphor-)
 *
 * Their manifest_file and class_prefix are locked here because every Elementor
 * icon saved to the database encodes the prefix in its class value
 * (e.g. "spectre-lucide-arrow-right").  Changing either field would break
 * every icon already placed on the site.  All other display metadata
 * (label, style, label_icon) is read from the JSON header, so the manifests
 * are self-describing and new libraries require no PHP changes.
 *
 * @return array<string,array>
 */
function spectre_icons_get_library_definitions() {
	global $spectre_icons_library_definitions_cache;

	if ( null !== $spectre_icons_library_definitions_cache ) {
		return $spectre_icons_library_definitions_cache;
	}

	$anchored = spectre_icons_get_anchored_libraries();

	$manifest_dir = trailingslashit( SPECTRE_ICONS_PATH . 'assets/manifests/' );

	if ( ! is_dir( $manifest_dir ) ) {
		$definitions = array();
		return $definitions;
	}

	$files = glob( $manifest_dir . '*.json' );

	if ( ! is_array( $files ) || empty( $files ) ) {
		$definitions = array();
		return $definitions;
	}

	$found = array();

	foreach ( $files as $file ) {
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			continue;
		}

		$filename = basename( $file );
		$slug     = sanitize_key( substr( $filename, 0, -5 ) ); // Strip the .json extension.

		if ( '' === $slug ) {
			continue;
		}

		// Read only the bytes before the "icons" key — fast for multi-MB manifests.
		$parsed = spectre_icons_read_manifest_header( $file );

		if ( empty( $parsed['has_icons'] ) ) {
			continue; // Not a valid icon manifest.
		}

		$meta = $parsed['meta'];

		// Anchored: use locked filename + prefix; display fields come from the JSON.
		if ( isset( $anchored[ $slug ] ) ) {
			list( $manifest_file, $class_prefix ) = $anchored[ $slug ];
		} else {
			$manifest_file    = $filename;
			$class_prefix_raw = ( ! empty( $meta['class_prefix'] ) && is_string( $meta['class_prefix'] ) )
				? $meta['class_prefix']
				: $slug . '-';
			$class_prefix     = preg_replace( '/[^a-z0-9\-_]/i', '', $class_prefix_raw );
		}

		// Label: manifest field → name field → slug.
		if ( ! empty( $meta['label'] ) && is_string( $meta['label'] ) ) {
			$label = $meta['label'];
		} elseif ( ! empty( $meta['name'] ) && is_string( $meta['name'] ) ) {
			$label = ucwords( str_replace( array( '-', '_' ), ' ', $meta['name'] ) );
		} else {
			$label = ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
		}

		// Style: manifest field → slug heuristic fallback.
		if ( ! empty( $meta['style'] ) && in_array( $meta['style'], array( 'outline', 'filled' ), true ) ) {
			$style = $meta['style'];
		} elseif ( false !== strpos( $slug, 'lucide' ) ) {
			$style = 'outline';
		} elseif ( false !== strpos( $slug, 'fontawesome' ) || false !== strpos( $slug, '-fa' ) ) {
			$style = 'filled';
		} else {
			$style = '';
		}

		// Label icon: eicon-* tokens only.
		$label_icon = '';
		if ( ! empty( $meta['label_icon'] ) && is_string( $meta['label_icon'] )
			&& preg_match( '/^eicon-[a-z0-9\-]+$/', $meta['label_icon'] ) ) {
			$label_icon = $meta['label_icon'];
		}

		$found[ $slug ] = array(
			'label'         => $label,
			'label_icon'    => $label_icon,
			'manifest_file' => $manifest_file,
			'class_prefix'  => $class_prefix,
			'style'         => $style,
			'default_on'    => ! isset( $meta['enabled_by_default'] ) || false !== $meta['enabled_by_default'],
		);
	}

	// Anchored libraries first (in declaration order), then any non-anchored ones.
	$ordered = array();
	foreach ( array_keys( $anchored ) as $slug ) {
		if ( isset( $found[ $slug ] ) ) {
			$ordered[ $slug ] = $found[ $slug ];
		}
	}
	foreach ( $found as $slug => $def ) {
		if ( ! isset( $ordered[ $slug ] ) ) {
			$ordered[ $slug ] = $def;
		}
	}

	/**
	 * Allow additional library definitions to be injected (e.g. user-uploaded icons).
	 * Applied before caching so the full result is consistent within a request.
	 */
	$ordered = apply_filters( 'spectre_icons_library_definitions', $ordered );

	// Labels cannot be translated before init, so do not keep early results.
	if ( did_action( 'init' ) ) {
		$spectre_icons_library_definitions_cache = $ordered;
	}

	return $ordered;
}

/**
 * Read the JSON header of a manifest file without decoding the full icon set.
 *
 * Reads the file in 512-byte chunks until the "icons" key is found (or 8 KB
 * is consumed), then parses just the header bytes as JSON.  This avoids
 * loading several MB of SVG data when only manifest metadata is needed.
 *
 * @param string $path Absolute path to a manifest JSON file.
 * @return array{has_icons: bool, meta: array}
 *   'has_icons' — true when the file contains an "icons" key.
 *   'meta'      — decoded top-level fields from the header (sans icons).
 */
function spectre_icons_read_manifest_header( $path ) {
	if ( ! is_string( $path ) || ! is_readable( $path ) ) {
		return array(
			'has_icons' => false,
			'meta'      => array(),
		);
	}

	$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( false === $handle ) {
		return array(
			'has_icons' => false,
			'meta'      => array(),
		);
	}

	$buffer = fread( $handle, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	if ( false === $buffer || '' === $buffer ) {
		return array(
			'has_icons' => false,
			'meta'      => array(),
		);
	}

	// Inspect only the first 8 KB — avoids processing multi-MB icon payloads.
	$has_icons = false !== strpos( $buffer, '"icons"' );

	if ( ! $has_icons ) {
		return array(
			'has_icons' => false,
			'meta'      => array(),
		);
	}

	// Truncate at the "icons" key so the remainder forms valid JSON.
	$truncated = preg_replace( '/,?\s*"icons"\s*:[\s\S]*$/u', "\n}", $buffer );

	if ( null === $truncated || '' === trim( $truncated ) ) {
		return array(
			'has_icons' => true,
			'meta'      => array(),
		);
	}

	$meta = json_decode( $truncated, true );

	return array(
		'has_icons' => true,
		'meta'      => is_array( $meta ) ? $meta : array(),
	);
}

/**
 * Resolve and harden a manifest filename to an absolute filesystem path.
 *
 * Ensures the resolved path stays within the plugin's manifests directory.
 *
 * @param string $manifest_file Filename (e.g. 'spectre-lucide.json').
 * @return string|null Absolute path or null on failure.
 */
function spectre_icons_resolve_manifest_path( $manifest_file ) {
	$manifest_file = sanitize_file_name( (string) $manifest_file );
	if ( '' === $manifest_file ) {
		return null;
	}

	$base_dir  = trailingslashit( SPECTRE_ICONS_PATH . 'assets/manifests/' );
	$base_real = realpath( $base_dir );

	// Normalize to a directory prefix to make strpos checks safer.
	$base_real = $base_real ? trailingslashit( wp_normalize_path( $base_real ) ) : '';

	$manifest_path = $base_dir . $manifest_file;

	// Path hardening: ensure resolved path stays within manifests directory.
	$real = realpath( $manifest_path );
	$real = $real ? wp_normalize_path( $real ) : '';

	if ( '' === $base_real || '' === $real || 0 !== strpos( $real, $base_real ) ) {
		return null;
	}

	if ( ! file_exists( $real ) ) {
		return null;
	}

	return $real;
}

/**
 * Write a debug message to the error log when WP_DEBUG is enabled.
 *
 * Centralised so both Manifest_Registry and Icon_Renderer use the same
 * format without duplicating the WP_DEBUG guard or scalar check.
 *
 * @param string $message Message to log.
 * @param string $context Short label identifying the caller, e.g. 'Manifest Registry'.
 * @return void
 */
function spectre_icons_log_debug( $message, $context ) {
	if ( ! is_scalar( $message ) ) {
		$message = sprintf( 'Non-scalar message type: %s', gettype( $message ) );
	}

	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( '[Spectre Icons][%s] %s', (string) $context, (string) $message ) );
	}
}

/**
 * Resolve a library definition to its real manifest path.
 *
 * Supports both external manifest_path entries (absolute path supplied
 * directly) and bundled manifest_file entries (filename resolved under the
 * plugin's manifests directory).
 *
 * @param array $def Library definition from spectre_icons_get_library_definitions().
 * @return string Absolute manifest path, or empty string when unresolvable.
 */
function spectre_icons_get_def_real_path( array $def ) {
	if ( ! empty( $def['manifest_path'] ) ) {
		$real = wp_normalize_path( (string) $def['manifest_path'] );
		return is_file( $real ) ? $real : '';
	}

	$manifest_file = isset( $def['manifest_file'] ) ? (string) $def['manifest_file'] : '';
	$real          = spectre_icons_resolve_manifest_path( $manifest_file );
	return $real ? $real : '';
}

/**
 * Extract and sanitize the CSS class prefix from a library definition.
 *
 * @param array $def Library definition.
 * @return string Sanitized class prefix.
 */
function spectre_icons_get_def_class_prefix( array $def ) {
	$raw = isset( $def['class_prefix'] ) ? (string) $def['class_prefix'] : '';
	return preg_replace( '/[^a-z0-9\-_]/i', '', $raw );
}

/**
 * Register one library definition with the core registry.
 *
 * @param string $slug Library slug.
 * @param array  $def  Library definition.
 * @return string Absolute manifest path, or empty string when unresolvable.
 */
function spectre_icons_register_library( $slug, array $def ) {
	$real = spectre_icons_get_def_real_path( $def );

	if ( '' !== $real ) {
		Spectre_Icons_Manifest_Registry::register_manifest(
			$slug,
			$real,
			array(
				'prefix'  => spectre_icons_get_def_class_prefix( $def ),
				'options' => array(
					'style' => isset( $def['style'] ) ? (string) $def['style'] : '',
				),
			)
		);
	}

	return $real;
}

/**
 * Register all known manifests with the core registry (idempotent).
 *
 * Populates the registry before any render call without going through a
 * page builder's own icon-registration filters. Used by builder adapters and
 * by the [spectre-icon] shortcode.
 *
 * Safe to call multiple times — already-registered libraries are skipped.
 *
 * @return void
 */
function spectre_icons_ensure_manifests_registered() {
	$defs = spectre_icons_get_library_definitions();

	foreach ( $defs as $slug => $def ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			continue;
		}

		if ( Spectre_Icons_Manifest_Registry::has_library( $slug ) ) {
			continue;
		}

		spectre_icons_register_library( $slug, $def );
	}
}

/**
 * Return stored enabled/disabled states for known icon libraries.
 *
 * The option name predates the other integrations. It holds every site's saved
 * choices, so it must not be renamed.
 *
 * @return array<string,bool>
 */
function spectre_icons_get_library_preferences() {
	$definitions = spectre_icons_get_library_definitions();
	$stored      = get_option( 'spectre_icons_elementor_tabs', array() );
	$stored      = is_array( $stored ) ? $stored : array();
	$prefs       = array();

	foreach ( $definitions as $slug => $def ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug ) {
			continue;
		}

		// Libraries added after launch start off, so an update never adds an
		// unexpected tab to a site's icon picker.
		$default        = ! isset( $def['default_on'] ) || (bool) $def['default_on'];
		$prefs[ $slug ] = isset( $stored[ $slug ] ) ? (bool) $stored[ $slug ] : $default;
	}

	return $prefs;
}

/**
 * Whether a given icon library is enabled in settings.
 *
 * @param string                  $slug  Library slug.
 * @param array<string,bool>|null $prefs Optional preloaded preferences.
 * @return bool
 */
function spectre_icons_is_library_enabled( $slug, $prefs = null ) {
	$slug = sanitize_key( $slug );
	if ( '' === $slug ) {
		return false;
	}

	if ( ! is_array( $prefs ) ) {
		$prefs = spectre_icons_get_library_preferences();
	}

	return isset( $prefs[ $slug ] ) ? (bool) $prefs[ $slug ] : true;
}
