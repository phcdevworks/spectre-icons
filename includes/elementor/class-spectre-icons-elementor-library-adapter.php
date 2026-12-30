<?php
/**
 * Elementor library adapter for Spectre Icons.
 *
 * Validates and registers manifest-backed icon libraries with Elementor's
 * icons manager. Consumes the builder-agnostic core layer.
 *
 * @package SpectreIcons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Spectre_Icons_Elementor_Library_Adapter' ) ) :

	/**
	 * Validates and exposes manifest-backed icon libraries to Elementor.
	 */
	final class Spectre_Icons_Elementor_Library_Adapter {

		/**
		 * Singleton instance.
		 *
		 * @var self|null
		 */
		private static $instance = null;

		/**
		 * Settings manager used for enable/disable state.
		 *
		 * @var Spectre_Icons_Elementor_Settings
		 */
		private $settings;

		/**
		 * Validated library definitions keyed by slug.
		 *
		 * @var array<string,array>
		 */
		private $libraries = array();

		/**
		 * Request state the libraries were built for, or '' when not reusable.
		 *
		 * @var string
		 */
		private $loaded_for = '';

		/**
		 * Constructor.
		 *
		 * @param Spectre_Icons_Elementor_Settings $settings Settings manager instance.
		 */
		private function __construct( Spectre_Icons_Elementor_Settings $settings ) {
			$this->settings = $settings;
		}

		/**
		 * Return the shared adapter instance.
		 *
		 * @param Spectre_Icons_Elementor_Settings $settings Settings manager instance.
		 * @return self
		 */
		public static function instance( Spectre_Icons_Elementor_Settings $settings ) {
			if ( null === self::$instance ) {
				self::$instance = new self( $settings );
			}
			return self::$instance;
		}

		/**
		 * Load the libraries once per request.
		 *
		 * Elementor asks for its icon tabs every time it renders an icon, and
		 * building them reads megabytes of JSON. Nothing is reused before
		 * wp_loaded, while other plugins can still add libraries, or once the
		 * request turns out to need the picker's icon lists.
		 *
		 * @return void
		 */
		private function maybe_load_libraries() {
			$state = spectre_icons_elementor_needs_icon_lists() ? 'with-lists' : 'without-lists';

			if ( $state === $this->loaded_for ) {
				return;
			}

			$this->load_libraries();
			$this->loaded_for = did_action( 'wp_loaded' ) ? $state : '';
		}

		/**
		 * Load and validate library definitions from the registry filter.
		 *
		 * @return void
		 */
		private function load_libraries() {
			$raw = apply_filters( 'spectre_icons_elementor_icon_libraries', array() );

			if ( ! is_array( $raw ) ) {
				$this->libraries = array();
				return;
			}

			$validated = array();

			foreach ( $raw as $slug => $library ) {
				$slug = sanitize_key( $slug );
				if ( '' === $slug || ! is_array( $library ) ) {
					continue;
				}

				$library = wp_parse_args(
					$library,
					array(
						'label'  => '',
						'config' => array(),
					)
				);

				$validated_library = $this->validate_library_definition( $slug, $library );
				if ( null !== $validated_library ) {
					$validated[ $slug ] = $validated_library;
				}
			}

			$this->libraries = $validated;
		}

		/**
		 * Validate a single library definition against Elementor's tab contract.
		 *
		 * @param string $slug    Sanitized library slug.
		 * @param array  $library Raw library definition.
		 * @return array|null
		 */
		private function validate_library_definition( $slug, array $library ) {
			$label = isset( $library['label'] ) ? (string) $library['label'] : '';

			if ( '' === $label || ! is_array( $library['config'] ) ) {
				return null;
			}

			$config = wp_parse_args(
				$library['config'],
				array(
					'name'            => $slug,
					'label'           => $label,
					'labelIcon'       => '',
					'manifest'        => '',
					'prefix'          => '',
					'icons'           => array(),
					'render_callback' => null,
					'native'          => false,
					'ver'             => '0.1.0',
				)
			);

			// Enforce: render_callback must be callable.
			if ( empty( $config['render_callback'] ) || ! is_callable( $config['render_callback'] ) ) {
				return null;
			}

			// Normalize/sanitize name.
			$name = sanitize_key( (string) $config['name'] );
			if ( '' === $name ) {
				$name = $slug;
			}
			$config['name'] = $name;

			// Sanitize label.
			$config['label'] = wp_strip_all_tags( (string) $config['label'] );
			if ( '' === $config['label'] ) {
				$config['label'] = wp_strip_all_tags( $label );
			}
			if ( '' === $config['label'] ) {
				$config['label'] = $slug;
			}

			// Allow only Elementor's eicon-* tokens for the tab icon.
			$icon = (string) $config['labelIcon'];
			if ( strlen( $icon ) > 32 || ! preg_match( '/^eicon-[a-z0-9\-]+$/', $icon ) ) {
				$icon = '';
			}
			$config['labelIcon'] = $icon;

			// Prefix used for classnames (preserve hyphens/trailing hyphen).
			$config['prefix'] = is_string( $config['prefix'] )
				? preg_replace( '/[^a-z0-9\-_]/i', '', (string) $config['prefix'] )
				: '';

			// Icons list must be an array of sanitized slugs.
			$config['icons'] = is_array( $config['icons'] ) ? array_map( 'sanitize_key', $config['icons'] ) : array();

			$library['config'] = $config;
			$library['label']  = $config['label'];

			return $library;
		}

		/**
		 * Register validated additional icon tabs with Elementor.
		 *
		 * @param array $tabs Existing Elementor tabs.
		 * @return array
		 */
		public function register_additional_tabs( $tabs ) {
			$this->maybe_load_libraries();

			if ( ! is_array( $tabs ) ) {
				$tabs = array();
			}

			if ( empty( $this->libraries ) ) {
				return $tabs;
			}

			$prefs = $this->settings->get_tabs();
			$prefs = is_array( $prefs ) ? $prefs : array();

			foreach ( $this->libraries as $slug => $library ) {
				if ( empty( $library['config'] ) || ! is_array( $library['config'] ) ) {
					continue;
				}
				if ( isset( $tabs[ $slug ] ) ) {
					continue;
				}

				$enabled    = isset( $prefs[ $slug ] ) ? (bool) $prefs[ $slug ] : spectre_icons_is_library_enabled( $slug );
				$tab_config = $library['config'];

				// Keep render_callback available for existing content, but block
				// new selections by emptying the picker list when disabled.
				if ( ! $enabled ) {
					$tab_config['icons'] = array();
				}

				$tabs[ $slug ] = $tab_config;
			}

			return $tabs;
		}
	}

endif;
