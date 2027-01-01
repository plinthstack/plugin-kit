#!/usr/bin/env bash
# Loads the kit's Playwright config with different environments and checks the values a plugin relies on.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"

# Prints the base URL and the retries the config gives with the variables passed as arguments.
config() {
	env -u CI -u WP_BASE_URL -u WP_ENV_PORT "$@" node -p '
		const c = require( "./playwright.config.js" );
		[ c.use.baseURL, c.retries ].join( " " );
	'
}

[ "$(config)" = 'http://localhost:8888/ 0' ]
report "playwright uses wp-env's default port" $?
[ "$(config WP_ENV_PORT=8890)" = 'http://localhost:8890/ 0' ]
report "playwright follows WP_ENV_PORT" $?
[ "$(config WP_ENV_PORT=8890 WP_BASE_URL=http://example.test CI=true)" = 'http://example.test/ 2' ]
report "playwright prefers WP_BASE_URL, and retries in CI" $?

list=$(node_modules/.bin/playwright test --config tests/playwright/playwright.config.js --list 2>&1)
grep -q 'sample.spec.js.*runs from the plugin' <<<"$list"
report "playwright finds tests in the plugin's testDir" $?

# Runs the global setup with a fake npm that records its arguments and fails, and prints what it recorded.
# With "up", a server answers at the base URL; with "down", nothing does.
setup() {
	local dir
	dir=$(temp_dir) || return 1
	printf '#!/bin/sh\necho "$PWD: npm $*" >>"%s/calls"\nexit 1\n' "$dir" >"$dir/npm"
	chmod +x "$dir/npm"
	PATH=$dir:$PATH node -e '
		const server = require( "http" ).createServer( ( req, res ) => res.end() );
		server.listen( 0, "127.0.0.1", async () => {
			const baseURL = `http://127.0.0.1:${ server.address().port }`;
			if ( process.argv[ 1 ] === "down" ) {
				await new Promise( ( done ) => server.close( done ) );
			}
			setTimeout( () => process.exit(), 2000 );
			require( "./playwright.global-setup.js" )( {
				configFile: process.argv[ 2 ] + "/playwright.config.js",
				projects: [ { use: { baseURL } } ],
			} ).catch( () => process.exit() );
		} );
	' "$1" "$dir" >/dev/null 2>&1
	[ ! -e "$dir/calls" ] || sed "s#.*/$(basename "$dir"): #plugin: #" "$dir/calls"
	rm -rf "$dir"
}

[ "$(setup down)" = 'plugin: npm run wp-env start' ]
report "playwright starts wp-env from the plugin's folder when the site is down" $?
[ -z "$(setup up)" ]
report "playwright leaves a running site alone" $?

finish
