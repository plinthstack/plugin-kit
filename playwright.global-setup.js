/**
 * Starts wp-env when nothing answers at the base URL, then logs in as the admin and saves the session every test starts with.
 */
const { execSync } = require( 'child_process' );
const path = require( 'path' );
const { request } = require( '@playwright/test' );
const { RequestUtils } = require( '@wordpress/e2e-test-utils-playwright' );

module.exports = async ( config ) => {
	const { storageState, baseURL } = config.projects[ 0 ].use;

	try {
		await fetch( baseURL, { redirect: 'manual' } );
	} catch ( error ) {
		if ( error.cause?.code !== 'ECONNREFUSED' ) {
			throw error;
		}
		// Playwright's webServer option would start the tests before wp-env activates the plugin.
		execSync( 'npm run wp-env start', {
			cwd: path.dirname( config.configFile ),
			stdio: 'inherit',
		} );
	}

	const context = await request.newContext( { baseURL } );
	await new RequestUtils( context, {
		storageStatePath: storageState,
	} ).setupRest();
	await context.dispose();
};
