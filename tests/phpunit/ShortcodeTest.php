<?php

declare(strict_types=1);

final class ShortcodeTest extends Spectre_Icons_PHPUnit_Test_Case {

	private function add_user_library( array $icons ): void {
		$manifest_path = $this->create_temp_manifest( array( 'icons' => $icons ) );

		add_filter(
			'spectre_icons_library_definitions',
			static function ( $defs ) use ( $manifest_path ) {
				$defs['spectre-user'] = array(
					'manifest_path' => $manifest_path,
					'class_prefix'  => 'spectre-user-',
				);
				return $defs;
			}
		);
	}

	public function test_shortcode_registers_without_elementor(): void {
		$GLOBALS['spectre_wp_shortcodes'] = array();

		Spectre_Icons_Shortcode::init();
		do_action( 'init' );

		$this->assertSame( 0, did_action( 'elementor/loaded' ) );
		$this->assertArrayHasKey( 'spectre-icon', $GLOBALS['spectre_wp_shortcodes'] );
	}

	public function test_renders_decorative_svg_at_requested_size(): void {
		$html = Spectre_Icons_Shortcode::render(
			array(
				'name' => 'github',
				'size' => '20',
			)
		);

		$this->assertStringStartsWith( '<svg', $html );
		$this->assertStringContainsString( 'width="20"', $html );
		$this->assertStringContainsString( 'height="20"', $html );
		$this->assertStringContainsString( 'aria-hidden="true"', $html );
		$this->assertStringContainsString( 'stroke="currentColor"', $html );
		$this->assertStringNotContainsString( 'role=', $html );
	}

	public function test_unknown_or_missing_name_renders_nothing(): void {
		$this->assertSame( '', Spectre_Icons_Shortcode::render( array( 'name' => 'no-such-icon-here' ) ) );
		$this->assertSame( '', Spectre_Icons_Shortcode::render( array( 'size' => '20' ) ) );
		$this->assertSame( '', Spectre_Icons_Shortcode::render( '' ) );
	}

	public function test_label_makes_icon_accessible_and_is_escaped(): void {
		$html = Spectre_Icons_Shortcode::render(
			array(
				'name'  => 'phone',
				'label' => 'Call "us" <now>',
			)
		);

		$this->assertStringContainsString( 'role="img"', $html );
		$this->assertStringContainsString( 'aria-label="Call &quot;us&quot; &lt;now', $html );
		$this->assertStringNotContainsString( 'aria-hidden', $html );
	}

	public function test_falls_back_to_font_awesome_styles(): void {
		$brand = Spectre_Icons_Shortcode::render( array( 'name' => 'whatsapp' ) );

		$this->assertStringContainsString( 'Font Awesome', $brand );
		$this->assertSame( $brand, Spectre_Icons_Shortcode::render( array( 'name' => 'brands-whatsapp' ) ) );
	}

	public function test_library_attribute_limits_the_lookup(): void {
		$lucide = Spectre_Icons_Shortcode::render( array( 'name' => 'github' ) );
		$fa     = Spectre_Icons_Shortcode::render(
			array(
				'name'    => 'github',
				'library' => 'fontawesome',
			)
		);

		$this->assertStringNotContainsString( 'Font Awesome', $lucide );
		$this->assertStringContainsString( 'Font Awesome', $fa );
		$this->assertSame(
			'',
			Spectre_Icons_Shortcode::render(
				array(
					'name'    => 'whatsapp',
					'library' => 'spectre-lucide',
				)
			)
		);
	}

	public function test_invalid_sizes_use_the_default(): void {
		foreach ( array( '', '0', '1em', '-5', '"><script>' ) as $size ) {
			$html = Spectre_Icons_Shortcode::render(
				array(
					'name' => 'phone',
					'size' => $size,
				)
			);
			$this->assertStringContainsString( 'width="24"', $html, "size: $size" );
		}

		$this->assertStringContainsString(
			'width="1024"',
			Spectre_Icons_Shortcode::render(
				array(
					'name' => 'phone',
					'size' => '99999',
				)
			)
		);
	}

	public function test_uploaded_icon_renders_and_keeps_its_coordinate_system(): void {
		$this->add_user_library(
			array( 'my-logo' => '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="50" role="img" aria-label="Old" onload="bad()"><path d="M0 0h100v50z"/></svg>' )
		);

		$html = Spectre_Icons_Shortcode::render( array( 'name' => 'my-logo' ) );

		$this->assertStringContainsString( 'viewBox="0 0 100 50"', $html );
		$this->assertStringContainsString( 'width="24"', $html );
		$this->assertStringNotContainsString( 'onload', $html );
		$this->assertStringNotContainsString( 'aria-label', $html );
	}

	public function test_uploaded_icon_does_not_replace_a_bundled_icon(): void {
		$bundled = Spectre_Icons_Shortcode::render( array( 'name' => 'github' ) );

		spectre_icons_reset_library_definitions_cache();
		$this->add_user_library( array( 'github' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><path d="M9 9"/></svg>' ) );

		$this->assertSame( $bundled, Spectre_Icons_Shortcode::render( array( 'name' => 'github' ) ) );
		$this->assertStringContainsString(
			'M9 9',
			Spectre_Icons_Shortcode::render(
				array(
					'name'    => 'github',
					'library' => 'user',
				)
			)
		);
	}
}
