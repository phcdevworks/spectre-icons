<?php
/**
 * The [spectre-icon] shortcode.
 *
 * Renders one icon from any registered library as inline SVG.
 * Builder-agnostic: works with no page builder installed.
 *
 * @package SpectreIcons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Spectre_Icons_Shortcode' ) ) :

	/**
	 * Registers and renders [spectre-icon name="…" size="…"].
	 */
	final class Spectre_Icons_Shortcode {

		const TAG = 'spectre-icon';

		/**
		 * Hook shortcode registration.
		 *
		 * @return void
		 */
		public static function init() {
			add_action( 'init', array( __CLASS__, 'register' ) );
		}

		/**
		 * Register the shortcode.
		 *
		 * @return void
		 */
		public static function register() {
			add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
		}

		/**
		 * Render the shortcode.
		 *
		 * Supported attributes:
		 * - name    (required) Icon slug, e.g. "github".
		 * - size    Width and height in pixels. Default 24.
		 * - library Limit the lookup to one library, e.g. "lucide".
		 * - label   Accessible name. Without one the icon is decorative and
		 *           hidden from assistive technology.
		 *
		 * Libraries disabled in settings still render, matching how icons
		 * already placed through a page builder behave.
		 *
		 * @param array|string $atts Shortcode attributes ('' when none are given).
		 * @return string Inline SVG, or empty string when the icon is unknown.
		 */
		public static function render( $atts ) {
			$atts = shortcode_atts(
				array(
					'name'    => '',
					'size'    => (string) Spectre_Icons_Catalog::DEFAULT_SIZE,
					'library' => '',
					'label'   => '',
				),
				$atts,
				self::TAG
			);

			return Spectre_Icons_Catalog::render( $atts['name'], $atts['library'], $atts['size'], $atts['label'] );
		}
	}

endif;
