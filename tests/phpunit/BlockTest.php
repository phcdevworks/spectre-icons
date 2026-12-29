<?php

declare(strict_types=1);

final class BlockTest extends Spectre_Icons_PHPUnit_Test_Case {

	private const STAR = array(
		'library' => 'spectre-lucide',
		'icon'    => 'star',
	);

	/**
	 * The block name and attribute names are stored in post content. A failure
	 * here means saved pages would break.
	 */
	public function test_serialized_block_contract_is_unchanged(): void {
		$block = json_decode( file_get_contents( SPECTRE_ICONS_PATH . 'includes/blocks/icon/block.json' ), true );

		$this->assertSame( 'spectre-icons/icon', $block['name'] );
		$this->assertSame(
			array( 'library', 'icon', 'size', 'label', 'url', 'opensInNewTab', 'textAlign' ),
			array_keys( $block['attributes'] )
		);
		$this->assertSame( 48, $block['attributes']['size']['default'] );
	}

	public function test_renders_decorative_icon(): void {
		$html = Spectre_Icons_Block::render( self::STAR + array( 'textAlign' => 'center' ) );

		$this->assertStringStartsWith( '<div class="wp-block-spectre-icons-icon has-text-align-center"><svg', $html );
		$this->assertStringContainsString( 'width="48"', $html );
		$this->assertStringContainsString( 'aria-hidden="true"', $html );
	}

	public function test_unknown_or_unset_icon_renders_nothing(): void {
		$this->assertSame( '', Spectre_Icons_Block::render( array() ) );
		$this->assertSame(
			'',
			Spectre_Icons_Block::render(
				array(
					'library' => 'spectre-lucide',
					'icon'    => 'no-such-icon',
				)
			)
		);
	}

	public function test_link_always_has_an_accessible_name(): void {
		$html = Spectre_Icons_Block::render(
			self::STAR + array(
				'url'           => 'https://example.org/?a=1&b=2',
				'opensInNewTab' => true,
			)
		);

		$this->assertStringContainsString( '<a href="https://example.org/?a=1&amp;b=2" target="_blank" rel="noopener"><svg', $html );
		$this->assertStringContainsString( 'aria-label="Star"', $html );

		$labelled = Spectre_Icons_Block::render(
			self::STAR + array(
				'url'   => '/favourites',
				'label' => 'Favourites',
			)
		);
		$this->assertStringContainsString( 'aria-label="Favourites"', $labelled );
	}

	public function test_unsafe_url_and_alignment_are_dropped(): void {
		$html = Spectre_Icons_Block::render(
			self::STAR + array(
				'url'       => 'javascript:alert(1)',
				'textAlign' => '" onclick="bad()',
			)
		);

		$this->assertStringNotContainsString( '<a', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
	}

	public function test_search_ranks_exact_names_first_across_libraries(): void {
		$result = Spectre_Icons_Catalog::search( 'House' );
		$names  = array_column( $result['icons'], 'icon' );

		$this->assertSame( 'house', $names[0] );
		$this->assertSame( 'solid-house', $names[1] );
		$this->assertStringStartsWith( '<svg', $result['icons'][0]['svg'] );
		$this->assertSame( array( 'spectre-lucide', 'spectre-fontawesome' ), array_column( $result['libraries'], 'slug' ) );
	}

	public function test_search_requires_every_word_and_filters_by_library(): void {
		$result = Spectre_Icons_Catalog::search( 'right arrow', 'spectre-lucide', 1, 100 );

		$this->assertNotEmpty( $result['icons'] );
		foreach ( $result['icons'] as $icon ) {
			$this->assertSame( 'spectre-lucide', $icon['library'] );
			$this->assertStringContainsString( 'arrow', $icon['icon'] );
			$this->assertStringContainsString( 'right', $icon['icon'] );
		}

		$this->assertSame( 0, Spectre_Icons_Catalog::search( 'zzzzzz' )['total'] );
	}

	public function test_search_pages_do_not_overlap(): void {
		$first  = Spectre_Icons_Catalog::search( '', 'spectre-lucide', 1, 20 );
		$second = Spectre_Icons_Catalog::search( '', 'spectre-lucide', 2, 20 );

		$this->assertCount( 20, $first['icons'] );
		$this->assertCount( 20, $second['icons'] );
		$this->assertSame( array(), array_intersect( array_column( $first['icons'], 'icon' ), array_column( $second['icons'], 'icon' ) ) );
	}

	public function test_search_skips_libraries_disabled_in_settings(): void {
		update_option( 'spectre_icons_elementor_tabs', array( 'spectre-lucide' => false ) );

		$result = Spectre_Icons_Catalog::search( 'star' );

		$this->assertSame( array( 'spectre-fontawesome' ), array_column( $result['libraries'], 'slug' ) );
		$this->assertNotContains( 'spectre-lucide', array_column( $result['icons'], 'library' ) );
		$this->assertNotSame( '', Spectre_Icons_Block::render( self::STAR ), 'Saved icons keep rendering.' );
	}
}
