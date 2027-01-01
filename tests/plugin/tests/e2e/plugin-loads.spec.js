const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test( 'the plugin is active and the editor opens without errors', async ( {
	admin,
	page,
	requestUtils,
} ) => {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	await requestUtils.activatePlugin( 'plinthstack-demo' );
	await admin.visitAdminPage( 'plugins.php' );
	await expect(
		page.locator( 'tr[data-slug="plinthstack-demo"]' )
	).toHaveClass( /\bactive\b/ );

	await admin.createNewPost();
	expect( errors ).toEqual( [] );
} );
