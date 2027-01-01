#!/usr/bin/env bash
# Runs plugin-kit in a throwaway plugin that installs the kit and a sample extension through Composer.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"
root=$PWD
plugin=$(temp_dir) && extension=$(temp_dir) || exit 1
trap 'rm -rf "$plugin" "$extension"' EXIT
cp tests/sync/extension/* "$extension"
cp tests/fixtures/valid.json "$plugin/plugin-kit.json"
cp tests/plugin/{plinthstack-demo.php,readme.txt,phpcs.xml} "$plugin"
cd "$plugin" || exit 1

jq -n --arg kit "$root" --arg extension "$extension" '{
	repositories: [ { type: "path", url: $kit }, { type: "path", url: $extension } ],
	require: { php: ">=8.1", "plinthstack/plugin-kit": "@dev", "plinthstack/demo-extension": "@dev" },
	"minimum-stability": "alpha", "prefer-stable": true, config: { platform: { php: "8.1" } }
}' >composer.json
if ! log=$(composer install --no-interaction --no-progress --no-plugins 2>&1); then
	echo "$log"
	report "sync installs the kit and the extension" 1
	finish
fi

# Runs plugin-kit with the arguments after the first two, and compares its exit code and whole output.
expect() {
	local status=$1 expected=$2 out got
	shift 2
	out=$(vendor/bin/plugin-kit "$@" 2>&1)
	got=$?
	[ "$got" -eq "$status" ] && [ "$out" = "$expected" ] || { echo "exit $got: $out"; return 1; }
}

# Applies a jq filter to a file in place.
edit() {
	jq "$2" "$1" >edited && cat edited >"$1" && rm edited
}

expect 1 'docs_url: The property docs_url is required' validate
report "sync: an extension's required key is required" $?
expect 1 'docs_url: The property docs_url is required' sync
report "sync: nothing is written from an invalid plugin-kit.json" $?
edit plugin-kit.json '.docs_url = "https://example.test/docs"'
expect 0 'plugin-kit.json is valid' validate
report "sync: an extension's key is valid" $?
edit plugin-kit.json '.colour = "blue"'
expect 1 '(root): The property colour is not defined and the definition does not allow additional properties' validate
report "sync: a key no package declares is invalid" $?
edit plugin-kit.json 'del(.colour)'

files=(.editorconfig .gitattributes .gitignore .nvmrc .php-version .wp-env.json docs/links.md phpunit.xml.dist uninstall.php)
expect 1 "$(printf '%s: missing; run plugin-kit sync\n' "${files[@]}")" sync --check
report "sync --check reports missing files" $?
expect 0 "$(printf 'Wrote %s\n' "${files[@]}")" sync
report "sync writes the kit's and the extension's files" $?
diff "$root/templates/editorconfig" .editorconfig && diff - docs/links.md <<'LINKS'
# PlinthStack Demo

Docs: https://example.test/docs
Left alone: ${{ name }} ${{ format('{{a}} {{b}} {0}', name) }}

<!-- plugin-kit:local More_links2 -->
- Add more links here.
<!-- plugin-kit:end More_links2 -->
LINKS
report "sync fills keys and leaves GitHub expressions alone" $?
expect 0 'Generated files are current' sync && expect 0 'Generated files are current' sync --check
report "sync changes nothing the second time" $?

[ "$(cat .php-version)" = 8.1 ] && edit plugin-kit.json '.requires_php = "8.3"' &&
	cp composer.json before.json && expect 1 "$(cat <<'PROBLEMS'
.php-version: requires_php in plugin-kit.json gives "8.3", which is not in the file; run plugin-kit sync
.wp-env.json: requires_php in plugin-kit.json gives "phpVersion": "8.3", which is not in the file; run plugin-kit sync
composer.json: requires_php in plugin-kit.json gives "require.php": ">=8.3", which is not in the file; run plugin-kit sync
composer.json: requires_php in plugin-kit.json gives "config.platform.php": "8.3", which is not in the file; run plugin-kit sync
phpcs.xml:11: requires_php in plugin-kit.json gives "8.3-", but the line has "8.1-"; run plugin-kit sync
plinthstack-demo.php:7: requires_php in plugin-kit.json gives "8.3", but the line has "8.1"; run plugin-kit sync
readme.txt:4: requires_php in plugin-kit.json gives "8.3", but the line has "8.1"; run plugin-kit sync
PROBLEMS
)" sync --check &&
	expect 0 $'Wrote .php-version\nWrote .wp-env.json\nWrote composer.json\nWrote phpcs.xml\nWrote plinthstack-demo.php\nWrote readme.txt' sync && [ "$(cat .php-version)" = 8.3 ]
report "sync: every file that carries requires_php follows it" $?
[ "$(diff before.json composer.json | grep -c '^[<>]')" -eq 4 ] && rm before.json
report "sync sets nested JSON keys and keeps the file's indentation" $?
[ "$(diff "$root/tests/plugin/plinthstack-demo.php" plinthstack-demo.php; diff "$root/tests/plugin/readme.txt" readme.txt; diff "$root/tests/plugin/phpcs.xml" phpcs.xml)" = "$(cat <<'CHANGES'
7c7
<  * Requires PHP: 8.1
---
>  * Requires PHP: 8.3
4c4
< Requires PHP: 8.1
---
> Requires PHP: 8.3
11c11
< 	<config name="testVersion" value="8.1-"/>
---
> 	<config name="testVersion" value="8.3-"/>
CHANGES
)" ]
report "sync changes only the value in a line" $?
edit plugin-kit.json '.requires_wp = "6.8" | .tested_up_to = "7.2" | .name = "Demo $1 Plus"'
vendor/bin/plugin-kit sync >/dev/null && grep -qx ' \* Requires at least: 6.8' plinthstack-demo.php && grep -qx ' \* Plugin Name: Demo $1 Plus' plinthstack-demo.php &&
	grep -qx 'Requires at least: 6.8' readme.txt && grep -qx 'Tested up to: 7.2' readme.txt && grep -qx '=== Demo $1 Plus ===' readme.txt && grep -q 'minimum_wp_version" value="6.8"' phpcs.xml && grep -q '#6.8' .wp-env.json
report "sync: requires_wp, tested_up_to and name reach every file that carries them" $?
edit plugin-kit.json '.requires_wp = "6.7" | .tested_up_to = "7.1" | .name = "PlinthStack Demo"' && vendor/bin/plugin-kit sync >/dev/null

printf ' * Plugin Name:       Old\r\n * Requires at least: 6.0\r\n * Requires PHP:\r\n * Text Domain:       plinthstack-demo\r\n * Requires PHP: 5.6 in prose\r\n' >plinthstack-demo.php
expect 0 'Wrote plinthstack-demo.php' sync && [ "$(cat plinthstack-demo.php)" = $' * Plugin Name:       PlinthStack Demo\r\n * Requires at least: 6.7\r\n * Requires PHP:8.3\r\n * Text Domain:       plinthstack-demo\r\n * Requires PHP: 5.6 in prose\r' ]
report "sync keeps alignment and line endings, and sets only the first match" $?
printf '/*\nplugin name: Old\n Requires At Least: 6.0\n@Requires PHP: 7.4 */\n# text domain: old */ function keep() {}\n' >plinthstack-demo.php
expect 0 'Wrote plinthstack-demo.php' sync && [ "$(cat plinthstack-demo.php)" = $'/*\nplugin name: PlinthStack Demo\n Requires At Least: 6.7\n@Requires PHP: 8.3 */\n# text domain: plinthstack-demo */ function keep() {}' ]
report "sync finds headers as WordPress does, in any case and comment style" $?
cp "$root/tests/plugin/plinthstack-demo.php" . && cp phpcs.xml phpcs.bak
cat >phpcs.xml <<'XML'
<ruleset>
	<!--
	<config name="testVersion" value="7.0-"/>
	-->
	<config name="testVersion" value="7.4-8.0" /> <!-- old -->
	<config  name="minimum_wp_version"
		value="6.0"></config>
	<config name="testVersion" value="7.4-"/>
</ruleset>
XML
vendor/bin/plugin-kit sync >/dev/null && diff - phpcs.xml <<'XML'
<ruleset>
	<!--
	<config name="testVersion" value="7.0-"/>
	-->
	<config name="testVersion" value="8.3-" /> <!-- old -->
	<config  name="minimum_wp_version"
		value="6.7"></config>
	<config name="testVersion" value="8.3-"/>
</ruleset>
XML
report "sync sets every active phpcs.xml line in any spacing, and none in a comment" $?
mv phpcs.bak phpcs.xml
edit plugin-kit.json '.name = " PlinthStack Demo "' && expect 0 'Generated files are current' sync --check
report "sync ignores spaces around a value" $?
edit plugin-kit.json '.name = "PlinthStack Demo"'
cp readme.txt readme.bak && sed -i.bak2 '/^Tested up to/d; /^Requires PHP/d' readme.txt && cp readme.txt short
expect 1 'readme.txt: add "Tested up to: 7.1" and "Requires PHP: 8.3", which sync then keeps current' sync && cmp readme.txt short
report "sync names each missing line and writes nothing" $?
rm readme.txt short readme.txt.bak2
expect 1 "readme.txt: missing; sync keeps lines in it current but doesn't create it" sync --check
report "sync --check reports a missing file it only sets lines in" $?
mv readme.bak readme.txt

diff - .wp-env.json <<'JSON'
{
	"core": "WordPress/WordPress#6.7",
	"phpVersion": "8.3",
	"plugins": [
		"."
	]
}
JSON
report "sync: a new JSON file holds the whole template" $?
echo '{ "config": {}, "port": 8890, "core": null, "plugins": [ ".", "https://example.test/a.zip" ] }' >.wp-env.json
expect 0 'Wrote .wp-env.json' sync && diff - .wp-env.json <<'JSON'
{
	"config": {},
	"port": 8890,
	"core": "WordPress/WordPress#6.7",
	"plugins": [
		".",
		"https://example.test/a.zip"
	],
	"phpVersion": "8.3"
}
JSON
report "sync sets its own keys in a plugin's JSON file and keeps the others" $?
echo '{ "phpVersion": "8.3", "core": "WordPress/WordPress#6.7" }' >.wp-env.json && cp .wp-env.json kept
expect 0 'Generated files are current' sync && expect 0 'Generated files are current' sync --check && cmp .wp-env.json kept && rm kept
report "sync keeps the formatting of a current JSON file" $?
echo '{ broken' >.wp-env.json
expect 1 '.wp-env.json: not a JSON object, so sync leaves it alone. Fix it or delete it' sync && [ "$(cat .wp-env.json)" = '{ broken' ]
report "sync leaves a broken JSON file alone" $?
rm .wp-env.json && expect 0 'Wrote .wp-env.json' sync
php -r '$xml = new DOMDocument(); exit( $xml->load( "phpunit.xml.dist" ) && $xml->schemaValidate( "vendor/phpunit/phpunit/phpunit.xsd" ) ? 0 : 1 );'
report "sync: phpunit.xml.dist matches PHPUnit's schema" $?

# Packs a plugin-shaped repository with the generated .gitattributes, and lists the files in the archive.
packed() {
	git archive "$(git write-tree)" | tar -tf - | grep -v '/$' | LC_ALL=C sort | tr '\n' ' '
}
mkdir -p inc src tests .github .wordpress-org build
touch inc/a.php src/index.js tests/ATest.php .github/ci.yml .wordpress-org/icon.svg build/index.js .wp-env.json .wp-env.test.json eslint.config.js package.json .phpunit.result.cache debug.log .wp-env.test.override.json
git init -q . && git add .
[ -z "$(git ls-files vendor build debug.log .phpunit.result.cache .wp-env.test.override.json)" ]
report "sync: .gitignore leaves out builds, caches, logs and overrides" $?
[ "$(packed)" = 'composer.json docs/links.md inc/a.php plinthstack-demo.php readme.txt uninstall.php ' ]
report "sync: .gitignore and .gitattributes leave only the plugin's files in an archive" $?
sed -i.bak 's#^\# plugin-kit:local rules$#&\
/src/ -export-ignore#' .gitattributes && rm .gitattributes.bak && git add .gitattributes
packed | grep -q 'src/index.js' && expect 0 'Generated files are current' sync --check
report "sync: a local rule puts a path back in the archive" $?

sed -i.bak 's/^- Add more links here\.$/- Mine/; /^# plugin-kit:local rules$/a\
[*.txt]\
indent_size = 8
' docs/links.md .editorconfig && rm docs/links.md.bak .editorconfig.bak
cp .editorconfig mine
expect 0 'Generated files are current' sync --check && expect 0 'Generated files are current' sync && cmp .editorconfig mine && grep -q '^- Mine$' docs/links.md
report "sync keeps local sections" $?
edit plugin-kit.json '.docs_url = "https://example.test/new"'
expect 1 'docs/links.md: docs_url in plugin-kit.json gives "Docs: https://example.test/new", which is not in the file; run plugin-kit sync' sync --check
report "sync --check names the key a file is behind on" $?
expect 0 'Wrote docs/links.md' sync && grep -q '^- Mine$' docs/links.md && grep -q 'test/new$' docs/links.md
report "sync updates a changed key and keeps the local section" $?

sed -i.bak 's/^charset = utf-8$/charset = latin1/' .editorconfig && rm .editorconfig.bak
expect 1 '.editorconfig:5: edited by hand; keep a change in the local section "rules", then run plugin-kit sync' sync --check
report "sync --check reports a hand edit outside a local section" $?
expect 0 'Wrote .editorconfig' sync && cmp .editorconfig mine
report "sync undoes a hand edit and keeps the local section" $?
sed -i.bak '/^trim_trailing_whitespace = false$/d' .editorconfig && rm .editorconfig.bak
! vendor/bin/plugin-kit sync --check >/dev/null 2>&1
report "sync --check reports a deleted line" $?
cp mine .editorconfig

printf 'root = true\n' >.editorconfig
edit plugin-kit.json '.docs_url = "https://example.test/third"'
expect 1 '.editorconfig: not written by plugin-kit, so sync leaves it alone. Delete it, run sync, then add this plugin'\''s own lines to the local section "rules"' sync && [ "$(cat .editorconfig)" = 'root = true' ] && grep -q 'test/new$' docs/links.md
report "sync writes nothing when it would overwrite a plugin's own file" $?
sed '/plugin-kit:end rules/d' mine >.editorconfig
expect 1 '.editorconfig: the local section "rules" has no end marker' sync
report "sync stops on a section without an end" $?
{ cat mine; printf '# plugin-kit:local old\nkept = true\n# plugin-kit:end old\n'; } >.editorconfig
expect 1 '.editorconfig: the template has no local section "old"; move its lines or delete them' sync
report "sync stops rather than drop a section the template no longer has" $?
cp mine .editorconfig

sed 's/plugin-kit:local rules/plugin-kit:local/' mine >.editorconfig
expect 1 '.editorconfig:23: a local section marker needs a name' sync
report "sync stops on a marker without a name" $?
cp mine .editorconfig

echo '{ "namespace": "{{namespace}}", "docs": "{{ docs_url }}" }' >"$extension/meta.json"
edit "$extension/composer.json" '.extra["plugin-kit"].templates["meta.json"] = "meta.json"'
vendor/bin/plugin-kit sync >/dev/null && [ "$(jq -r '.namespace + " " + .docs' meta.json)" = 'PlinthStack\Demo https://example.test/third' ]
report "sync fills a JSON file with a value that needs escaping" $?
echo '{ "mappings": { "plugins/{{ slug }}": "." }, "{{ prefix }}_debug": null, "mine": 1 }' >"$extension/meta.json"
echo '{ "mine": 2, "mappings": [] }' >meta.json
expect 0 'Wrote meta.json' sync && [ "$(jq -c . meta.json)" = '{"mine":2,"mappings":{"plugins/plinthstack-demo":"."},"plinthstack_demo_debug":null}' ] &&
	expect 0 'Generated files are current' sync --check
report "sync fills key names in a JSON file, and sets those keys" $?
echo '{ "typo": { "{{ Docs-url2 }}": 1 } }' >"$extension/meta.json"
expect 1 'meta.json: needs "Docs-url2" in plugin-kit.json, as one line of text' sync
report "sync stops on a placeholder plugin-kit.json has no value for" $?
edit "$extension/composer.json" 'del(.extra["plugin-kit"].templates["meta.json"])'

edit "$extension/composer.json" '.extra["plugin-kit"].templates[".EditorConfig"] = "links.md"'
expect 1 '.editorconfig: written by both plinthstack/demo-extension and plinthstack/plugin-kit' sync
report "sync stops when two packages write the same file, and names both" $?
edit "$extension/composer.json" 'del(.extra["plugin-kit"].templates[".EditorConfig"]) | .extra["plugin-kit"].templates["../outside"] = "links.md"'
expect 1 'plinthstack/demo-extension: template target "../outside" must be a path inside the plugin' sync
report "sync refuses to write outside the plugin" $?
edit "$extension/composer.json" 'del(.extra["plugin-kit"].templates["../outside"])'

echo '# requires  PHP:{{ requires_wp }}' >"$extension/header"
edit "$extension/composer.json" '.extra["plugin-kit"].lines["{{ slug }}.php"] = "header"'
expect 1 'plinthstack-demo.php: "* Requires PHP: {{ requires_php }}" is set by both plinthstack/demo-extension and plinthstack/plugin-kit' sync
report "sync stops when two packages set the same line, and names both" $?
echo ' * Docs: {{ docs_url }}' >"$extension/header"
echo ' * Docs: old' >>plinthstack-demo.php
expect 0 'Wrote plinthstack-demo.php' sync && grep -qx ' \* Docs: https://example.test/third' plinthstack-demo.php
report "sync sets lines from two packages in one file" $?
echo 'Docs: {{ docs_url }}' >"$extension/second" && echo 'Docs page: {{ docs_url }}' >"$extension/header"
echo ' * Docs page: old' >>plinthstack-demo.php && sed -i.bak 's#^ \* Docs: .*# * Docs: old#' plinthstack-demo.php && rm plinthstack-demo.php.bak
edit "$extension/composer.json" '.extra["plugin-kit"].lines["{{ text_domain }}.php"] = "second"'
expect 0 'Wrote plinthstack-demo.php' sync && [ "$(grep -c 'https://example.test/third' plinthstack-demo.php)" -eq 2 ]
report "sync sets lines from two templates of one package in one file" $?
echo 'php: {{ requires_php }}' >"$extension/header" && printf '# php: 7.4\njobs:\n  php: 8.1\n' >ci.yml
edit "$extension/composer.json" '.extra["plugin-kit"].lines = { "ci.yml": "header" }'
expect 0 'Wrote ci.yml' sync && [ "$(cat ci.yml)" = $'# php: 7.4\njobs:\n  php: 8.3' ]
report "sync skips a commented line outside PHP files" $?
echo '<file>{{ slug }}.php</file>' >"$extension/header"
edit "$extension/composer.json" '.extra["plugin-kit"].lines = { "phpcs.xml": "header" }'
expect 1 'phpcs.xml: "<file>{{ slug }}.php</file>" from plinthstack/demo-extension must set an attribute' sync
report "sync stops on an XML line that sets no attribute" $?
edit "$extension/composer.json" '.extra["plugin-kit"].lines = { "README.txt": "header" }'
expect 1 "readme.txt: plinthstack/plugin-kit spells it differently from another package's README.txt" sync
report "sync stops when two packages spell one file differently" $?
edit "$extension/composer.json" '.extra["plugin-kit"].lines = { ".EditorConfig": "header" }'
expect 1 '.EditorConfig: has both a template and lines from plinthstack/demo-extension' sync
report "sync stops when a file has both a template and lines" $?
edit "$extension/composer.json" 'del(.extra["plugin-kit"].lines)'
edit "$extension/schema.json" '.properties.slug = {}'
expect 1 'slug: declared by both plinthstack/plugin-kit and plinthstack/demo-extension' validate
report "validate stops when two packages declare the same key, and names both" $?

finish
