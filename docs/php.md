# Check PHP

## PHPCS

A plugin's `phpcs.xml` includes the shared ruleset, then adds its own values:

```xml
<file>.</file>
<arg name="basepath" value="."/>
<rule ref="vendor/plinthstack/plugin-kit/phpcs/ruleset.xml"/>
<config name="minimum_wp_version" value="6.7"/>
<config name="text_domain" value="plinthstack-demo"/>
<config name="testVersion" value="8.1-"/>
```

- `plugin-kit sync` sets `minimum_wp_version` and `testVersion`. Without `testVersion`, PHPCompatibility stops with an internal error.
- Rules added after the include override the kit's.
- The kit sets no `<config>` values, since PHPCS would let them override the plugin's.
- For PHPCompatibility 10's PHP 8 checks, also require `"phpcompatibility/php-compatibility": "^10.0@alpha"`.

### Complexity limits

The ruleset limits each function's cyclomatic complexity and nesting:

| Sniff | Warning above | Warning property | Error above | Error property |
|---|---|---|---|---|
| `Generic.Metrics.CyclomaticComplexity` | 10 | `complexity` | 20 | `absoluteComplexity` |
| `Generic.Metrics.NestingLevel` | 5 | `nestingLevel` | 10 | `absoluteNestingLevel` |

`phpcs` exits non-zero on warnings and errors alike, so both fail a plugin's `phpcs` run. A plugin changes a limit with a `<property>` on the sniff, after the include.

## PHPStan

A plugin's `phpstan.neon.dist` includes the base config (`level: max` and the WordPress test-suite stubs), then lists its own `paths`:

```neon
includes:
	- vendor/plinthstack/plugin-kit/phpstan/base.neon

parameters:
	paths:
		- plinthstack-demo.php
		- inc
```

- `phpstan/extension-installer` loads the WordPress and PHPUnit extensions.
- A plugin's own `scanFiles` add to the kit's.
- Run it with `vendor/bin/phpstan analyse --memory-limit=1G`; the WordPress stubs need more than PHP's default 128M.
