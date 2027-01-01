# Extend the kit from another package

A Composer package adds its own templates and `plugin-kit.json` keys through its `composer.json`. They work in every plugin that installs the package:

```json
"extra": {
	"plugin-kit": {
		"schema": "schema.json",
		"templates": {
			"docs/links.md": "templates/links.md"
		}
	}
}
```

| Key | Holds |
|---|---|
| `templates` | Each file to write, relative to the plugin, and its template, relative to the package |
| `lines` | Each file the plugin writes itself, and a template of the lines to keep current in it. A file's path can use a placeholder, as in `{{ slug }}.php` |
| `schema` | A JSON Schema file. Only its `properties` and `required` are read, and a property can use the kit's `#/definitions/version` |

- `{{ docs_url }}` in a template becomes the value of `docs_url`, which must be one line of text. A placeholder without a value stops `sync`. GitHub's `${{ … }}` stays as it is.
- A local section is a `plugin-kit:local <name>` line and a `plugin-kit:end <name>` line, each in a comment of the file's format. Names use letters, digits, `_` and `-`. Lines between them in the template are only the first content.
- In a `.json` file, `sync` sets each key whose name or value in the template has a placeholder, at any depth. The other keys are only the first content.
- Each line in a `lines` template has one placeholder. In an XML file it sets an attribute, such as `value="{{ requires_wp }}"`. Several packages can set lines in one file.
- Two packages that write the same file, set the same line or declare the same key stop every command with an error naming both.

`tests/sync/extension/` is a working example.
