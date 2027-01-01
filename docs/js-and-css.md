# Check JavaScript and CSS

## Prettier

The npm package brings Prettier (the `wp-prettier` fork, as `@wordpress/scripts` uses) and the WordPress config. A plugin's `.prettierrc.js` re-exports it:

```js
module.exports = require( '@plinthstack/plugin-kit/prettier' );
```

In a plugin whose `package.json` sets `"type": "module"`, name the file `.prettierrc.cjs`, or Prettier and ESLint stop with `module is not defined in ES module scope`.

If the plugin lists its own `prettier`, alias it to `wp-prettier` with the same range as the kit's `prettier` dependency. Otherwise npm dedupes the kit's fork onto upstream Prettier, which warns `Ignored unknown option { parenSpacing: … }` and formats without paren spacing.

To change an option, spread the kit's config first. A plugin that sets its own `overrides` spreads the kit's `overrides` into it too, or stylesheets lose their settings:

```js
module.exports = {
	...require( '@plinthstack/plugin-kit/prettier' ),
	printWidth: 100,
};
```

## ESLint

The npm package brings ESLint 9 and WordPress's recommended flat config. A plugin's `eslint.config.mjs` spreads it, then adds its own rules:

```js
import kit from '@plinthstack/plugin-kit/eslint';

export default [ ...kit, { rules: { 'no-console': 'off' } } ];
```

- It runs Prettier as the `prettier/prettier` rule and turns off the style rules Prettier owns.
- That rule reads the Prettier config once, from the folder ESLint runs in, so Prettier `overrides` for JS files do not reach it. Run ESLint from the plugin root.
- It skips `build/` and `vendor/` folders at any depth.
- ESLint stays on 9 until the plugins inside `@wordpress/eslint-plugin` accept 10; with 10, npm installs a second ESLint and plugins still run 9.

## Stylelint

The npm package brings stylelint 18 and WordPress's stylelint config, with its SCSS rules for `.scss` files. A plugin's `.stylelintrc.json` extends it, then adds its own rules:

```json
{
	"extends": "@plinthstack/plugin-kit/stylelint",
	"rules": { "color-named": null }
}
```

- `stylelint --fix` output passes the kit's Prettier check, so the two never undo each other.
- It skips `build/` and `vendor/` folders at any depth, so a plugin inside a folder named `build` or `vendor` is skipped entirely.
- A plugin that sets its own `ignoreFiles` replaces the kit's, so it lists `/**/build/**` and `/**/vendor/**` again, with the leading slash.
- Stylelint stays on 18, the version `@wordpress/stylelint-config` requires.
