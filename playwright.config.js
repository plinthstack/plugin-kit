/**
 * Shared Playwright config. It follows `@wordpress/scripts`' config, which would add about 1,200 packages.
 */
const path = require( 'path' );
const { devices } = require( '@playwright/test' );

// The WordPress test utils read both variables.
process.env.WP_ARTIFACTS_PATH ??= path.join( process.cwd(), 'artifacts' );
process.env.STORAGE_STATE_PATH ??= path.join(
	process.env.WP_ARTIFACTS_PATH,
	'storage-states/admin.json'
);
process.env.WP_BASE_URL ??= `http://localhost:${
	process.env.WP_ENV_PORT || 8888
}`;

module.exports = {
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : [ [ 'list' ] ],
	forbidOnly: !! process.env.CI,
	// Every test shares one WordPress site.
	workers: 1,
	retries: process.env.CI ? 2 : 0,
	timeout: 100_000,
	reportSlowTests: null,
	outputDir: path.join( process.env.WP_ARTIFACTS_PATH, 'test-results' ),
	snapshotPathTemplate:
		'{testDir}/{testFileDir}/__snapshots__/{arg}-{projectName}{ext}',
	globalSetup: require.resolve( './playwright.global-setup.js' ),
	use: {
		baseURL: new URL( process.env.WP_BASE_URL ).href,
		viewport: { width: 960, height: 700 },
		ignoreHTTPSErrors: true,
		locale: 'en-US',
		contextOptions: { reducedMotion: 'reduce', strictSelectors: true },
		storageState: process.env.STORAGE_STATE_PATH,
		actionTimeout: 10_000,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: 'on-first-retry',
	},
	projects: [
		{ name: 'chromium', use: { ...devices[ 'Desktop Chrome' ] } },
	],
};
