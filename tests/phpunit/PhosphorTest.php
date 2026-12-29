<?php

declare(strict_types=1);

final class PhosphorTest extends Spectre_Icons_PHPUnit_Test_Case {

	public function test_identity_saved_in_site_content_is_locked(): void {
		$this->assertSame(
			array( 'spectre-phosphor.json', 'spectre-phosphor-' ),
			spectre_icons_get_anchored_libraries()['spectre-phosphor']
		);
	}

	public function test_starts_off_even_on_sites_with_saved_settings(): void {
		$this->assertFalse( spectre_icons_is_library_enabled( 'spectre-phosphor' ) );
		$this->assertTrue( spectre_icons_is_library_enabled( 'spectre-lucide' ) );

		update_option(
			'spectre_icons_elementor_tabs',
			array(
				'spectre-lucide'      => true,
				'spectre-fontawesome' => true,
			)
		);
		$this->assertFalse( spectre_icons_is_library_enabled( 'spectre-phosphor' ) );
		$this->assertNotContains( 'spectre-phosphor', array_column( Spectre_Icons_Catalog::search( 'acorn' )['icons'], 'library' ) );
	}

	public function test_elementor_offers_icons_only_when_enabled(): void {
		$adapter = Spectre_Icons_Elementor_Library_Adapter::instance( new Spectre_Icons_Elementor_Settings() );
		$this->assertSame( array(), $adapter->register_additional_tabs( array() )['spectre-phosphor']['icons'] );

		update_option( 'spectre_icons_elementor_tabs', array( 'spectre-phosphor' => true ) );
		$this->reset_adapter();
		$adapter = Spectre_Icons_Elementor_Library_Adapter::instance( new Spectre_Icons_Elementor_Settings() );
		$this->assertContains( 'acorn', $adapter->register_additional_tabs( array() )['spectre-phosphor']['icons'] );
	}

	public function test_disabled_library_is_not_decoded_for_elementor(): void {
		spectre_icons_elementor_register_manifest_libraries( array() );

		$cache = new ReflectionProperty( 'Spectre_Icons_Manifest_Registry', 'icons_cache' );
		$cache->setAccessible( true );
		$this->assertArrayNotHasKey( 'spectre-phosphor', $cache->getValue() );
	}

	public function test_shortcode_must_name_the_library(): void {
		$this->assertSame( '', Spectre_Icons_Shortcode::render( array( 'name' => 'acorn' ) ) );
		$this->assertStringContainsString(
			'viewBox="0 0 256 256"',
			Spectre_Icons_Shortcode::render(
				array(
					'name'    => 'acorn',
					'library' => 'phosphor',
				)
			)
		);
	}

	private function reset_adapter(): void {
		$instance = new ReflectionProperty( 'Spectre_Icons_Elementor_Library_Adapter', 'instance' );
		$instance->setAccessible( true );
		$instance->setValue( null, null );
	}
}
