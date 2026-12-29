<?php

declare(strict_types=1);

/**
 * The single-icon lookup must return exactly what a full decode returns.
 */
final class SingleIconLookupTest extends Spectre_Icons_PHPUnit_Test_Case {

	/**
	 * @return array<string, array{string}>
	 */
	public static function libraries(): array {
		return array(
			'lucide'       => array( 'spectre-lucide' ),
			'font awesome' => array( 'spectre-fontawesome' ),
			'phosphor'     => array( 'spectre-phosphor' ),
		);
	}

	/**
	 * @dataProvider libraries
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'libraries' )]
	public function test_matches_full_decode_for_every_bundled_icon( string $library ): void {
		$file     = SPECTRE_ICONS_PATH . 'assets/manifests/' . $library . '.json';
		$expected = json_decode( file_get_contents( $file ), true )['icons'];

		spectre_icons_ensure_manifests_registered();

		$mismatched = array();
		foreach ( $expected as $slug => $svg ) {
			if ( array( 'svg' => trim( $svg ) ) !== Spectre_Icons_Manifest_Registry::get_icon( $library, (string) $slug ) ) {
				$mismatched[] = $slug;
			}
		}

		$this->assertSame( array(), $mismatched );
		$this->assertNull( Spectre_Icons_Manifest_Registry::get_icon( $library, 'no-such-icon' ) );
	}
}
