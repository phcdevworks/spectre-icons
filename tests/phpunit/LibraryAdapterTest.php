<?php

declare(strict_types=1);

/**
 * Elementor asks for the icon tabs on every icon render, so a request must
 * build them once. Rebuilding them took seconds on pages with many icons.
 */
final class LibraryAdapterTest extends Spectre_Icons_PHPUnit_Test_Case {

	/**
	 * How often the libraries were built.
	 *
	 * @var int
	 */
	private $builds = 0;

	private function adapter(): Spectre_Icons_Elementor_Library_Adapter {
		$instance = new ReflectionProperty( Spectre_Icons_Elementor_Library_Adapter::class, 'instance' );
		if ( PHP_VERSION_ID < 80100 ) {
			$instance->setAccessible( true );
		}
		$instance->setValue( null, null );

		add_filter(
			'spectre_icons_elementor_icon_libraries',
			function ( $libraries ) {
				++$this->builds;
				return spectre_icons_elementor_register_manifest_libraries( $libraries );
			}
		);

		return Spectre_Icons_Elementor_Library_Adapter::instance( new Spectre_Icons_Elementor_Settings() );
	}

	public function test_many_icon_renders_build_the_libraries_once(): void {
		$GLOBALS['spectre_wp_is_admin'] = false;
		do_action( 'wp_loaded' );
		$adapter = $this->adapter();

		for ( $i = 0; $i < 217; $i++ ) {
			$tabs = $adapter->register_additional_tabs( array() );
		}

		$this->assertSame( 1, $this->builds );
		$this->assertTrue( is_callable( $tabs['spectre-lucide']['render_callback'] ) );
	}

	public function test_visitor_pages_skip_the_picker_lists_but_still_render(): void {
		$GLOBALS['spectre_wp_is_admin'] = false;
		$tabs                           = $this->adapter()->register_additional_tabs( array() );

		$this->assertSame( array(), $tabs['spectre-lucide']['icons'] );
		$this->assertSame( array(), $tabs['spectre-fontawesome']['icons'] );
		$this->assertStringContainsString(
			'<svg',
			call_user_func(
				$tabs['spectre-lucide']['render_callback'],
				array(
					'library' => 'spectre-lucide',
					'value'   => 'spectre-lucide-house',
				)
			)
		);
	}

	public function test_the_picker_gets_full_lists_even_after_a_visitor_style_build(): void {
		do_action( 'wp_loaded' );
		$GLOBALS['spectre_wp_is_admin'] = false;
		$adapter                        = $this->adapter();
		$adapter->register_additional_tabs( array() );

		$GLOBALS['spectre_wp_is_admin'] = true;
		$tabs                           = $adapter->register_additional_tabs( array() );

		$this->assertContains( 'house', $tabs['spectre-lucide']['icons'] );
		$this->assertNotEmpty( $tabs['spectre-fontawesome']['icons'] );
	}

	public function test_libraries_added_before_wp_loaded_are_not_missed(): void {
		$adapter = $this->adapter();
		$adapter->register_additional_tabs( array() );
		$adapter->register_additional_tabs( array() );

		$this->assertSame( 2, $this->builds );
	}
}
