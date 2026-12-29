<?php
/**
 * The Spectre Icon block for the WordPress block editor.
 *
 * Saved pages store only the block's attributes; PHP draws the icon on every
 * request, so markup can improve without invalidating saved content.
 *
 * SERIALIZATION-ANCHORED: the block name "spectre-icons/icon" and its
 * attribute names are stored in post content and must never change.
 *
 * @package SpectreIcons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Spectre_Icons_Block' ) ) :

	/**
	 * Registers and renders the Spectre Icon block. Icon lookup, search, and drawing
	 * all come from Spectre_Icons_Catalog.
	 */
	final class Spectre_Icons_Block {

		const HANDLE         = 'spectre-icons-block';
		const EDITOR_HANDLE  = 'spectre-icons-block-editor';
		const REST_NAMESPACE = 'spectre-icons/v1';

		/**
		 * Hook block and REST registration.
		 *
		 * @return void
		 */
		public static function init() {
			add_action( 'init', array( __CLASS__, 'register' ) );
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		}

		/**
		 * Register the block and its assets.
		 *
		 * @return void
		 */
		public static function register() {
			wp_register_script(
				self::EDITOR_HANDLE,
				SPECTRE_ICONS_URL . 'assets/js/blocks/spectre-icon-block.js',
				array( 'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-i18n', 'wp-url' ),
				SPECTRE_ICONS_VERSION,
				true
			);
			wp_set_script_translations( self::EDITOR_HANDLE, 'spectre-icons' );

			wp_register_style(
				self::EDITOR_HANDLE,
				SPECTRE_ICONS_URL . 'assets/css/blocks/spectre-icon-block-editor.css',
				array(),
				SPECTRE_ICONS_VERSION
			);

			// Inline-only: too small to be worth a request on visitors' pages.
			wp_register_style( self::HANDLE, false, array(), SPECTRE_ICONS_VERSION );
			wp_add_inline_style(
				self::HANDLE,
				'.wp-block-spectre-icons-icon{line-height:0}.wp-block-spectre-icons-icon a{color:inherit;display:inline-block}.wp-block-spectre-icons-icon svg{display:inline-block;max-width:100%}'
			);

			register_block_type(
				SPECTRE_ICONS_PATH . 'includes/blocks/icon',
				array( 'render_callback' => array( __CLASS__, 'render' ) )
			);
		}

		/**
		 * Render the block.
		 *
		 * @param array $attributes Block attributes.
		 * @return string Block markup, or empty string when the icon is unknown.
		 */
		public static function render( $attributes ) {
			$attributes = wp_parse_args(
				$attributes,
				array(
					'library'       => '',
					'icon'          => '',
					'size'          => 48,
					'label'         => '',
					'url'           => '',
					'opensInNewTab' => false,
					'textAlign'     => '',
				)
			);

			$url   = esc_url( (string) $attributes['url'] );
			$label = trim( (string) $attributes['label'] );

			// A link whose only content is a hidden icon would have no
			// accessible name, so fall back to the icon's own name.
			if ( '' !== $url && '' === $label ) {
				$label = Spectre_Icons_Catalog::label( (string) $attributes['icon'], (string) $attributes['library'] );
			}

			$html = Spectre_Icons_Catalog::render( $attributes['icon'], $attributes['library'], (int) $attributes['size'], $label );

			if ( '' === $html ) {
				return '';
			}

			if ( '' !== $url ) {
				$html = sprintf(
					'<a href="%1$s"%2$s>%3$s</a>',
					$url,
					$attributes['opensInNewTab'] ? ' target="_blank" rel="noopener"' : '',
					$html
				);
			}

			$extra = array();
			if ( in_array( $attributes['textAlign'], array( 'left', 'center', 'right' ), true ) ) {
				$extra['class'] = 'has-text-align-' . $attributes['textAlign'];
			}

			return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes( $extra ), $html );
		}

		/**
		 * Register the REST routes used by the editor.
		 *
		 * @return void
		 */
		public static function register_routes() {
			register_rest_route(
				self::REST_NAMESPACE,
				'/icons',
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_search' ),
					'permission_callback' => array( __CLASS__, 'can_read_icons' ),
					'args'                => array(
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'library'  => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_key',
						),
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 60,
							'minimum' => 1,
							'maximum' => 100,
						),
					),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/icons/(?P<library>[a-z0-9_-]+)/(?P<icon>[a-z0-9_-]+)',
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_get_icon' ),
					'permission_callback' => array( __CLASS__, 'can_read_icons' ),
				)
			);
		}

		/**
		 * Whether the current user may use the icon picker.
		 *
		 * @return bool
		 */
		public static function can_read_icons() {
			return current_user_can( 'edit_posts' );
		}

		/**
		 * REST callback: search icons.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response
		 */
		public static function rest_search( $request ) {
			return rest_ensure_response(
				Spectre_Icons_Catalog::search( $request['search'], $request['library'], (int) $request['page'], (int) $request['per_page'] )
			);
		}

		/**
		 * REST callback: one icon, for previewing a saved block.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function rest_get_icon( $request ) {
			$svg = Spectre_Icons_Catalog::find_svg( $request['icon'], $request['library'] );
			if ( '' === $svg ) {
				return new WP_Error( 'spectre_icons_not_found', __( 'Icon not found.', 'spectre-icons' ), array( 'status' => 404 ) );
			}

			return rest_ensure_response( array( 'svg' => $svg ) );
		}
	}

endif;
