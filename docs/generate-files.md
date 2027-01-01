# Generate files

`vendor/bin/plugin-kit sync` writes the files that can't include the kit's config, and keeps the plugin's versions and name the same everywhere, from the kit's templates and the plugin's `plugin-kit.json`. Run it from the plugin's folder after changing `plugin-kit.json` or updating the kit, and commit the result.

| File | Uses from `plugin-kit.json` |
|---|---|
| `.editorconfig` | Nothing |
| `.gitattributes` | Nothing. It keeps development files, including `src/`, out of the release zip |
| `.gitignore` | Nothing |
| `.nvmrc` | Nothing. It holds the Node version the kit supports |
| `.php-version` | `requires_php` |
| `.wp-env.json` | `requires_wp` as `core`, `requires_php` as `phpVersion` |
| `composer.json` | `requires_php` as `require.php` and `config.platform.php`. Run `composer update` after it changes |
| `uninstall.php` | `prefix`, `namespace`. Its local section starts with an example that deletes one option on every site; replace it with the plugin's own cleanup. WordPress runs this file instead of a `register_uninstall_hook()` callback, so move that cleanup here too |
| `phpunit.xml.dist` | Nothing. It runs the `*Test.php` files anywhere in `tests/` |

**In files the plugin writes itself, `sync` sets only these values.** It keeps the line's spacing and everything else. It finds plugin headers as WordPress does, and sets every `<config>` line with the name, since PHPCS uses the last one. When a line is missing, `sync` stops and prints the line to add.

| File | Lines |
|---|---|
| `<slug>.php` | `Plugin Name`, `Requires at least`, `Requires PHP`, `Text Domain` |
| `readme.txt` | The `=== Name ===` title, `Requires at least`, `Tested up to`, `Requires PHP` |
| `phpcs.xml` | `minimum_wp_version`, `testVersion` |

**A plugin's own lines go in a local section**, which `sync` never changes. `.nvmrc` and `.php-version` hold one value, so they have none and `sync` always sets them:

```ini
# plugin-kit:local rules
[*.txt]
indent_size = 8
# plugin-kit:end rules
```

- A change outside the section is overwritten by the next `sync`.
- `sync` writes nothing at all when it finds a file it didn't generate where a local section belongs, or a local section the template no longer has. It names the file and says what to do.
- `plugin-kit sync --check` writes nothing and exits 1 with one line per problem. The static workflow runs it.

**JSON files have no comments, so they have no local section.** `sync` sets only the keys in the table above and leaves every other key to the plugin, in a file the plugin wrote itself too. For settings on one computer, such as another WordPress version, use `.wp-env.override.json`.

## Validate plugin-kit.json

`vendor/bin/plugin-kit validate [path]` checks a plugin's `plugin-kit.json` (default `./plugin-kit.json`) against the schema and exits 1 with one line per problem.

Add `"$schema": "./vendor/plinthstack/plugin-kit/schema/plugin-kit.schema.json"` to the file for editor hints.
