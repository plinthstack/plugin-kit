# Run browser tests

The npm package brings Playwright, WordPress's e2e test utils and a config. A plugin's `playwright.config.js` adds its test folder:

```js
module.exports = {
	...require( '@plinthstack/plugin-kit/playwright' ),
	testDir: './tests/e2e',
};
```

Its `package.json` sets `"test:e2e": "playwright test"` under `scripts`. Traces and screenshots of failed tests go in `artifacts/`, which the generated `.gitignore` lists. Before the first run on a computer, install the browser with `npx playwright install chromium`.

- Tests run as the admin on `http://localhost:8888`, wp-env's default, or on `WP_ENV_PORT`'s port. Set `WP_BASE_URL` for any other address. For an HTTPS site with a self-signed certificate, also set `NODE_EXTRA_CA_CERTS` to the certificate's file, or the login fails.
- If nothing runs there, the setup runs `npm run wp-env start` and waits for it to finish.
- PHPUnit in wp-env wipes the site it runs on: content, theme and active plugins. Run `npx wp-env reset development` before browser tests on that site.
- Tests change that site's content. To keep them off the development site, set `WP_BASE_URL=http://localhost:8889`, the separate test site wp-env still starts unless `testsEnvironment` is `false`.
- A plugin that lists its own `@playwright/test` or `@wordpress/e2e-test-utils-playwright` removes them. Two copies of Playwright stop every test with `Requiring @playwright/test second time`.
- ESLint accepts imports of both packages in an `e2e` folder.
