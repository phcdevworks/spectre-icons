<?php
/**
 * The icon catalog: the single source of truth for finding, searching, and
 * drawing icons.
 *
 * Every integration (block editor, shortcode, and any later builder) asks this
 * class for icons instead of reading manifests or repeating these rules.
 * Builder-agnostic: no page-builder dependencies.
 *
 * @package SpectreIcons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Spectre_Icons_Catalog' ) ) :

	/**
	 * Finds, searches, and draws icons across all registered libraries.
	 */
	final class Spectre_Icons_Catalog {

		const DEFAULT_SIZE = 24;
		const MAX_SIZE     = 1024;

		/**
		 * Libraries searched when no library is named, in order.
		 *
		 * FIXED — adding a library here could change which icon a saved
		 * shortcode shows. Any other library must be named explicitly.
		 */
		const UNNAMED_LOOKUP = array( 'spectre-lucide', 'spectre-fontawesome', 'spectre-user' );

		/**
		 * Draw an icon as a standalone inline SVG.
		 *
		 * @param string     $name    Icon slug, e.g. "github".
		 * @param string     $library Library slug, or empty for the unnamed lookup.
		 * @param int|string $size    Width and height in pixels.
		 * @param string     $label   Accessible name, or empty for a decorative icon.
		 * @return string Inline SVG, or empty string when the icon is unknown.
		 */
		public static function render( $name, $library = '', $size = self::DEFAULT_SIZE, $label = '' ) {
			$svg = self::find_svg( $name, $library );

			return '' === $svg ? '' : self::prepare_svg( $svg, self::parse_size( $size ), trim( (string) $label ) );
		}

		/**
		 * Find an icon by name.
		 *
		 * Without a library, only UNNAMED_LOOKUP is searched, in that order.
		 * Later libraries are only loaded when needed.
		 *
		 * @param string $name    Icon slug.
		 * @param string $library Library slug, with or without "spectre-", or empty.
		 * @return string Sanitized SVG markup, or empty string.
		 */
		public static function find_svg( $name, $library ) {
			$name    = sanitize_key( $name );
			$library = sanitize_key( $library );
			if ( '' === $name ) {
				return '';
			}

			spectre_icons_ensure_manifests_registered();

			$slugs = '' === $library ? self::UNNAMED_LOOKUP : array( $library, 'spectre-' . $library );

			foreach ( $slugs as $slug ) {
				if ( ! Spectre_Icons_Manifest_Registry::has_library( $slug ) ) {
					continue;
				}

				$candidates = array( $name );
				foreach ( self::style_prefixes( $slug ) as $prefix ) {
					$candidates[] = $prefix . $name;
				}

				foreach ( $candidates as $candidate ) {
					$svg = Spectre_Icons_Icon_Renderer::get_svg( $slug, $candidate );
					if ( '' !== $svg ) {
						return $svg;
					}
				}
			}

			return '';
		}

		/**
		 * Search icon names in the libraries enabled in settings.
		 *
		 * Every word must appear in the name. Exact matches come first, then
		 * names starting with the search, then the rest.
		 *
		 * @param string $search   Search text; empty lists everything.
		 * @param string $library  Library slug, or empty for all.
		 * @param int    $page     Page number, from 1.
		 * @param int    $per_page Icons per page.
		 * @return array{icons: array, total: int, libraries: array}
		 */
		public static function search( $search, $library = '', $page = 1, $per_page = 60 ) {
			spectre_icons_ensure_manifests_registered();

			$words     = preg_split( '/[^a-z0-9]+/', strtolower( (string) $search ), -1, PREG_SPLIT_NO_EMPTY );
			$phrase    = implode( '-', $words );
			$libraries = array();
			$ranked    = array_fill( 0, 6, array() );

			foreach ( spectre_icons_get_library_definitions() as $slug => $definition ) {
				if ( ! Spectre_Icons_Manifest_Registry::has_library( $slug ) || ! spectre_icons_is_library_enabled( $slug ) ) {
					continue;
				}

				$libraries[] = array(
					'slug'  => $slug,
					'label' => isset( $definition['label'] ) ? (string) $definition['label'] : $slug,
				);

				if ( '' !== $library && $library !== $slug ) {
					continue;
				}

				foreach ( Spectre_Icons_Manifest_Registry::get_icon_slugs( $slug ) as $icon ) {
					$icon = (string) $icon;
					foreach ( $words as $word ) {
						if ( false === strpos( $icon, $word ) ) {
							continue 2;
						}
					}

					$name = self::base_name( $icon, $slug );
					$rank = 4;
					if ( $name === $phrase ) {
						$rank = 0;
					} elseif ( '' !== $phrase && 0 === strpos( $name, $phrase ) ) {
						$rank = 2;
					}
					// As in find_svg(), Font Awesome's regular style comes last.
					$rank             += ( $name !== $icon && 0 === strpos( $icon, 'regular-' ) ) ? 1 : 0;
					$ranked[ $rank ][] = array( $slug, $icon );
				}
			}

			$matches = array_merge( ...$ranked );
			$icons   = array();

			foreach ( array_slice( $matches, ( max( 1, $page ) - 1 ) * $per_page, $per_page ) as $match ) {
				list( $slug, $icon ) = $match;

				$svg = Spectre_Icons_Icon_Renderer::get_svg( $slug, $icon );
				if ( '' !== $svg ) {
					$icons[] = array(
						'library' => $slug,
						'icon'    => $icon,
						'label'   => self::label( $icon, $slug ),
						'svg'     => $svg,
					);
				}
			}

			return array(
				'icons'     => $icons,
				'total'     => count( $matches ),
				'libraries' => $libraries,
			);
		}

		/**
		 * Readable name for an icon slug, e.g. "arrow-right" to "Arrow right".
		 *
		 * @param string $icon    Icon slug.
		 * @param string $library Library slug.
		 * @return string
		 */
		public static function label( $icon, $library ) {
			return ucfirst( trim( str_replace( array( '-', '_' ), ' ', self::base_name( $icon, $library ) ) ) );
		}

		/**
		 * An icon's name without its library's style prefix.
		 *
		 * @param string $icon    Icon slug.
		 * @param string $library Library slug.
		 * @return string
		 */
		private static function base_name( $icon, $library ) {
			foreach ( self::style_prefixes( $library ) as $prefix ) {
				if ( 0 === strpos( $icon, $prefix ) ) {
					return substr( $icon, strlen( $prefix ) );
				}
			}

			return $icon;
		}

		/**
		 * Style prefixes a library puts before its icon names, in order of
		 * preference. Font Awesome slugs look like "brands-whatsapp".
		 *
		 * @param string $library Library slug.
		 * @return string[]
		 */
		private static function style_prefixes( $library ) {
			return 'spectre-fontawesome' === $library ? array( 'brands-', 'solid-', 'regular-' ) : array();
		}

		/**
		 * Parse a pixel size. Anything that is not a whole number of pixels
		 * falls back to the default.
		 *
		 * @param mixed $size Raw size, e.g. "20" or "20px".
		 * @return int
		 */
		private static function parse_size( $size ) {
			if ( ! preg_match( '/^\s*(\d+)(?:px)?\s*$/i', (string) $size, $match ) || (int) $match[1] < 1 ) {
				return self::DEFAULT_SIZE;
			}

			return min( (int) $match[1], self::MAX_SIZE );
		}

		/**
		 * Set size and accessibility attributes on the root SVG element.
		 *
		 * @param string $svg   Sanitized SVG markup.
		 * @param int    $size  Size in pixels.
		 * @param string $label Accessible name, or empty for a decorative icon.
		 * @return string
		 */
		private static function prepare_svg( $svg, $size, $label ) {
			$dom      = new DOMDocument();
			$previous = libxml_use_internal_errors( true );
			$loaded   = $dom->loadXML( $svg, LIBXML_NONET );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );

			$root = $loaded ? $dom->getElementsByTagName( 'svg' )->item( 0 ) : null;
			if ( ! $root instanceof DOMElement ) {
				return '';
			}

			// An upload may have only width and height. Keep its coordinate
			// system, or changing the size would crop the drawing.
			if ( ! $root->hasAttribute( 'viewBox' ) ) {
				$width  = (float) $root->getAttribute( 'width' );
				$height = (float) $root->getAttribute( 'height' );
				if ( $width > 0 && $height > 0 ) {
					// PHP 7.4 prints floats with the locale's decimal separator.
					$root->setAttribute( 'viewBox', str_replace( ',', '.', sprintf( '0 0 %s %s', $width, $height ) ) );
				}
			}

			foreach ( array( 'role', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden' ) as $attribute ) {
				$root->removeAttribute( $attribute );
			}

			$root->setAttribute( 'class', trim( 'spectre-icon ' . $root->getAttribute( 'class' ) ) );
			$root->setAttribute( 'width', (string) $size );
			$root->setAttribute( 'height', (string) $size );
			$root->setAttribute( 'focusable', 'false' );

			if ( '' === $label ) {
				$root->setAttribute( 'aria-hidden', 'true' );
			} else {
				$root->setAttribute( 'role', 'img' );
				$root->setAttribute( 'aria-label', $label );
			}

			return (string) $dom->saveXML( $root );
		}
	}

endif;
