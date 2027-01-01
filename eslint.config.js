module.exports = [
	...require( '@wordpress/eslint-plugin' ).configs.recommended,
	{
		// The kit brings these two, so a plugin's e2e tests import them without listing them.
		files: [ '**/e2e/**' ],
		settings: {
			'import/core-modules': [
				'@playwright/test',
				'@wordpress/e2e-test-utils-playwright',
			],
		},
	},
	{ ignores: [ '**/build/', '**/vendor/' ] },
];
