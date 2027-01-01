#!/usr/bin/env bash
# Runs release.yml's publishing step against a local Subversion repository laid out like wordpress.org's.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"
if ! publish=$(yq -e '.jobs.wordpress-org.steps[] | select(.name == "Publish to wordpress.org") | .run' .github/workflows/release.yml); then
	echo 'FAIL release.yml publishing step not found'
	exit 1
fi
root=$PWD
work=$(temp_dir) || exit 1
trap 'rm -rf "$work"' EXIT
url=file://$work/repo
svnadmin create "$work/repo" && svn mkdir -q -m Setup "$url/trunk" "$url/tags" "$url/assets" || exit 1
mkdir -p "$work/plugin/.wordpress-org" && cp tests/plugin/plugin-kit.json "$work/plugin"

# Writes the plugin's readme with a stable tag and a text, and packs a zip of the files named after them.
pack() {
	local slug=plinthstack-demo file
	printf '=== PlinthStack Demo ===\nStable tag: %s\n\n%s\n' "$1" "$2" >"$work/plugin/readme.txt"
	shift 2
	rm -rf "$work/runner" "$work/zip" && mkdir -p "$work/runner/release" "$work/zip/$slug/inc"
	cp "$work/plugin/readme.txt" "$work/zip/$slug"
	for file; do echo "$file" >"$work/zip/$slug/$file"; done
	(cd "$work/zip" && zip -qr "$work/runner/release/$slug.zip" "$slug")
}

# Runs the step in the plugin's folder with the variables passed as arguments; prints its output.
run() {
	rm -rf "$work/runner/svn" "$work/runner/plugin"
	(cd "$work/plugin" && env SVN_URL="$url" RUNNER_TEMP="$work/runner" README_ONLY=false DRY_RUN=false VERSION=1.0.0 SVN_USERNAME=demo SVN_PASSWORD=secret "$@" bash -eo pipefail -c "$publish" 2>&1)
}

# Passes when the repository's files are the arguments.
holds() {
	diff <(printf '%s\n' "$@" | LC_ALL=C sort) <(svn ls -R "$url" | grep -v '/$' | LC_ALL=C sort)
}
revision() {
	svn info --show-item revision "$url"
}

pack 1.0.0 First demo.php inc/lib.so 'inc/a b@2x.js'
echo png >"$work/plugin/.wordpress-org/icon.png"
out=$(run DRY_RUN=true SVN_USERNAME= SVN_PASSWORD=) && grep -q 'Dry run' <<<"$out" && grep -q 'tags/1.0.0' <<<"$out" && [ "$(revision)" -eq 1 ]
report "release dry run lists the changes, needs no password and publishes nothing" $?
out=$(run SVN_PASSWORD=)
[ $? -eq 1 ] && grep -q 'needs the SVN_USERNAME and SVN_PASSWORD secrets' <<<"$out" && [ "$(revision)" -eq 1 ]
report "release stops without a password" $?
out=$(run) && ! grep -q secret <<<"$out" && [ "$(revision)" -eq 2 ] &&
	holds assets/icon.png {trunk,tags/1.0.0}/{demo.php,readme.txt,inc/lib.so,'inc/a b@2x.js'}
report "release publishes trunk, the tag and the assets in one commit" $?
[ "$(svn propget svn:mime-type "$url/assets/icon.png")" = image/png ] && [ "$(svn log -r 2 "$url" | sed -n 4p)" = 'Release 1.0.0' ]
report "release sets image types and names the version" $?
out=$(run) && grep -q 'already on wordpress.org' <<<"$out" && [ "$(revision)" -eq 2 ]
report "release leaves a published version alone" $?

pack 1.1.0 Second demo.php inc/new.php
rm "$work/plugin/.wordpress-org/icon.png" && echo svg >"$work/plugin/.wordpress-org/icon.svg"
run VERSION=1.1.0 >/dev/null && holds assets/icon.svg trunk/{demo.php,readme.txt,inc/new.php} tags/1.1.0/{demo.php,readme.txt,inc/new.php} tags/1.0.0/{demo.php,readme.txt,inc/lib.so,'inc/a b@2x.js'}
report "release removes files the new version doesn't have, and keeps old tags" $?

pack 1.1.0 'Tested with a newer WordPress' demo.php inc/unreleased.php
out=$(run README_ONLY=true VERSION= DRY_RUN=true) && grep -q 'tags/1.1.0/readme.txt' <<<"$out" && [ "$(revision)" -eq 3 ]
report "readme dry run publishes nothing" $?
run README_ONLY=true VERSION= >/dev/null && [ "$(revision)" -eq 4 ] && svn cat "$url/trunk/readme.txt" | grep -q newer && svn cat "$url/tags/1.1.0/readme.txt" | grep -q newer && ! svn ls -R "$url" | grep -q unreleased && svn cat "$url/tags/1.0.0/readme.txt" | grep -q First
report "readme update changes trunk and the live tag only, and ships no code" $?
out=$(run README_ONLY=true VERSION=) && grep -q 'already up to date' <<<"$out" && [ "$(revision)" -eq 4 ]
report "readme update stops when nothing changed" $?
pack 1.2.0 Unreleased demo.php
out=$(run README_ONLY=true VERSION=)
[ $? -eq 1 ] && grep -q "Stable tag '1.2.0', but wordpress.org has '1.1.0'" <<<"$out" && [ "$(revision)" -eq 4 ]
report "readme update stops on a version that isn't live" $?
pack 1.0.0 'An old branch' demo.php
out=$(run README_ONLY=true VERSION=)
[ $? -eq 1 ] && grep -q "Stable tag '1.0.0', but wordpress.org has '1.1.0'" <<<"$out" && [ "$(revision)" -eq 4 ]
report "readme update stops on an older version" $?

pack 1.0.5 'A fix for an old branch' demo.php
out=$(run VERSION=1.0.5)
[ $? -eq 1 ] && grep -q 'Version 1.0.5 is older than 1.1.0' <<<"$out" && [ "$(revision)" -eq 4 ]
report "release stops on a version older than the live one" $?
# Publishes each version in turn, and passes when none is refused.
publishes() {
	local version
	for version; do
		pack "$version" "$version" thing demo.php
		run VERSION="$version" >/dev/null && svn ls "$url/tags/$version" >/dev/null 2>&1 || { echo "refused $version"; return 1; }
	done
}
publishes 1.9.0 1.10.0-beta.1 1.10.0
report "release orders versions as WordPress does, betas before the final one" $?
pack trunk 'No version' demo.php && svn checkout -q "$url/trunk" "$work/old" && cp "$work/plugin/readme.txt" "$work/old" && svn commit -q -m Old "$work/old"
publishes 1.10.1
report "release replaces a readme whose stable tag is trunk" $?
svn rm -q -m 'Lose the tag' "$url/tags/1.10.1" && publishes 1.10.1
report "release adds the tag of a live version that has none" $?
pack 1.11.0 'A folder' demo.php && rm -rf "$work/zip/plinthstack-demo/inc" && mkdir "$work/zip/plinthstack-demo/thing" && echo a >"$work/zip/plinthstack-demo/thing/a.php" && echo inc >"$work/zip/plinthstack-demo/inc"
rm "$work/runner/release/plinthstack-demo.zip" && (cd "$work/zip" && zip -qr "$work/runner/release/plinthstack-demo.zip" plinthstack-demo)
run VERSION=1.11.0 >/dev/null && svn cat "$url/tags/1.11.0/thing/a.php" | grep -qx a && svn cat "$url/trunk/thing/a.php" | grep -qx a
report "release turns a file into a folder" $?
pack 1.12.0 'A file again' thing demo.php
run VERSION=1.12.0 >/dev/null && svn cat "$url/tags/1.12.0/thing" | grep -qx thing && ! svn ls "$url/trunk/thing/a.php" >/dev/null 2>&1
report "release turns a folder into a file" $?

# Runs the GitHub release step with a fake gh that records its arguments; "view" exits with the status given.
github() {
	rm -rf "$work/gh" && mkdir -p "$work/gh/release" && touch "$work/gh/release/demo.zip"
	printf '#!/bin/sh\n[ "$2" != view ] || exit %s\necho "$*" >>"%s/calls"\n' "$1" "$work/gh" >"$work/gh/gh" && chmod +x "$work/gh/gh"
	(cd "$work/gh" && PATH=$work/gh:$PATH GITHUB_REF_NAME=v1.0.0 VERSION=1.0.0 bash -eo pipefail -c "$(yq '.jobs.github.steps[] | select(.name == "Create the release") | .run' "$root/.github/workflows/release.yml")") && cat "$work/gh/calls"
}
[ "$(github 1)" = 'release create v1.0.0 release/demo.zip --verify-tag --title 1.0.0 --generate-notes' ]
report "release creates the GitHub release" $?
[ "$(github 0)" = $'release upload v1.0.0 release/demo.zip --clobber\nrelease edit v1.0.0 --draft=false' ]
report "release finishes one a stopped run left as a draft" $?

finish
