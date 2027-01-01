# Check staged files before a commit

The npm package brings lint-staged, husky and a lint-staged config. **It checks staged files and never rewrites them:**

| Staged files | Check |
|---|---|
| `*.php` | `vendor/bin/phpcs`, with the plugin's `phpcs.xml` |
| `*.js`, `*.jsx`, `*.mjs`, `*.cjs`, `*.ts`, `*.tsx` | ESLint, with no warnings allowed |
| `*.css`, `*.scss` | Stylelint, then `prettier --check` on files outside `build/` and `vendor/` |

A plugin's `.lintstagedrc.cjs` re-exports the config; the `.cjs` name loads whether or not its `package.json` sets `"type": "module"`:

```js
module.exports = require( '@plinthstack/plugin-kit/lint-staged' );
```

Its `package.json` sets `"prepare": "husky || true"` under `scripts`, and its `.husky/pre-commit` holds one line, `lint-staged`.

- The hook starts working after the next plain `npm install`, which runs `prepare`.
- `|| true` keeps an install without dev dependencies, such as `npm ci --omit=dev`, from failing on the missing `husky`.
- Husky installs the hook only when the plugin folder is the git repository's root; inside a larger repo it installs nothing.
