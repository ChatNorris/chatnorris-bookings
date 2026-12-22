<?php
class TranslationsTest extends WP_UnitTestCase {

	/** @dataProvider locales */
	public function test_bundled_translations( $locale, $expected ) {
		$filter = static function () use ( $locale ) {
			return $locale;
		};
		unload_textdomain( 'chatnorris-bookings' );
		add_filter( 'pre_determine_locale', $filter );
		chatnorris_bookings_load_translations();
		$text = __( 'This time is no longer available.', 'chatnorris-bookings' );
		remove_filter( 'pre_determine_locale', $filter );
		unload_textdomain( 'chatnorris-bookings' );
		$this->assertSame( $expected, $text );
	}

	public function locales() {
		return array(
			array( 'en_US', 'This time is no longer available.' ),
			array( 'es_ES', 'El horario ya no está disponible.' ),
			array( 'es_CL', 'El horario ya no está disponible.' ),
			array( 'pt_BR', 'O horário não está mais disponível.' ),
		);
	}

	public function test_versions_match() {
		$root = dirname( __DIR__ );
		$data = get_file_data( $root . '/chatnorris-bookings.php', array( 'version' => 'Version' ) );
		$this->assertSame( CHATNORRIS_BOOKINGS_VERSION, $data['version'] );
		$this->assertStringContainsString( 'Stable tag: ' . CHATNORRIS_BOOKINGS_VERSION . "\n", file_get_contents( $root . '/readme.txt' ) );
		$this->assertStringContainsString( '## ' . CHATNORRIS_BOOKINGS_VERSION . "\n", file_get_contents( $root . '/CHANGELOG.md' ) );
	}
}
