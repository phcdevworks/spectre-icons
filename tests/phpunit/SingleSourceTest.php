<?php

declare(strict_types=1);

/**
 * includes/core/ is the single source of truth for icons. Integrations must
 * draw the same icon and must not read manifests or settings themselves.
 */
final class SingleSourceTest extends Spectre_Icons_PHPUnit_Test_Case {

	private function shapes( string $html ): array {
		preg_match_all( '/<(?:path|circle|rect|line|polyline|polygon|ellipse)\b[^>]*>/', $html, $matches );
		return $matches[0];
	}

	public function test_elementor_block_and_shortcode_draw_the_same_icon(): void {
		spectre_icons_ensure_manifests_registered();

		foreach ( array(
			array( 'spectre-lucide', 'house' ),
			array( 'spectre-fontawesome', 'brands-whatsapp' ),
			array( 'spectre-phosphor', 'acorn' ),
		) as list( $library, $icon ) ) {
			$elementor = $this->shapes(
				Spectre_Icons_Icon_Renderer::render_icon(
					array(
						'library' => $library,
						'value'   => $icon,
					)
				)
			);

			$this->assertNotEmpty( $elementor );
			$this->assertSame(
				$elementor,
				$this->shapes(
					Spectre_Icons_Block::render(
						array(
							'library' => $library,
							'icon'    => $icon,
						)
					)
				)
			);
			$this->assertSame(
				$elementor,
				$this->shapes(
					Spectre_Icons_Shortcode::render(
						array(
							'library' => $library,
							'name'    => $icon,
						)
					)
				)
			);
		}
	}

	public function test_integrations_do_not_bypass_core(): void {
		$files = array_merge(
			glob( SPECTRE_ICONS_PATH . 'includes/blocks/*.php' ),
			glob( SPECTRE_ICONS_PATH . 'includes/elementor/*.php' )
		);
		$this->assertNotEmpty( $files );

		foreach ( $files as $file ) {
			$source = file_get_contents( $file );
			foreach ( array( 'register_manifest(', 'json_decode(', 'file_get_contents(', 'Spectre_Icons_SVG_Sanitizer' ) as $forbidden ) {
				$this->assertStringNotContainsString( $forbidden, $source, basename( $file ) . ' must use includes/core/ instead.' );
			}
		}
	}
}
