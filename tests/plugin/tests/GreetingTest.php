<?php
/**
 * Tests the sample plugin inside WordPress.
 *
 * @package PlinthStack\Demo
 */

/**
 * Greeting and environment tests.
 */
class GreetingTest extends WP_UnitTestCase {

	/**
	 * The plugin's function runs through WordPress's translation API.
	 */
	public function test_greeting() {
		$this->assertSame( 'Hello', plinthstack_demo_greeting() );
	}

	/**
	 * The multisite row really runs on a network.
	 */
	public function test_multisite_matches_the_row() {
		$this->assertSame( '1' === getenv( 'WP_MULTISITE' ), is_multisite() );
	}

	/**
	 * The plugin runs from WordPress's plugins folder.
	 */
	public function test_plugin_is_in_the_plugins_folder() {
		$main = dirname( __DIR__ ) . '/plinthstack-demo.php';

		$this->assertSame( basename( dirname( __DIR__ ) ) . '/plinthstack-demo.php', plugin_basename( $main ) );
	}

	/**
	 * The database row really runs on its image, such as mysql:5.5.
	 */
	public function test_database_matches_the_row() {
		global $wpdb;

		$image = getenv( 'TEST_DATABASE' );
		if ( ! is_string( $image ) ) {
			$this->markTestSkipped( 'Set only by the database workflow.' );
		}

		list( $type, $version ) = explode( ':', $image );
		$server                 = $wpdb->db_server_info();

		$this->assertSame( 'mariadb' === $type, str_contains( strtolower( $server ), 'mariadb' ), $server );
		if ( is_numeric( $version ) ) {
			$this->assertStringContainsString( $version . '.', $server );
		}
	}
}
