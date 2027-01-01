#!/usr/bin/env bash
# Runs every CI check except Plugin Check and the WordPress and database test matrices. The commands come from the workflow files, so they match CI.
set -u
# shellcheck source=tests/lib.sh
. "$(dirname "$0")/lib.sh"

# Exits 1 on an unsupported Node version, and 2 when npm's semver cannot be loaded.
supported() {
	node -e '
		let semver;
		try {
			semver = require( "module" ).createRequire( require( "fs" ).realpathSync( process.argv[ 1 ] ) )( "semver" );
		} catch {
			process.exit( 2 );
		}
		process.exit( semver.satisfies( process.version, require( "./package.json" ).engines.node ) ? 0 : 1 );
	' "$(command -v npm)"
}
supported
status=$?
if [ "$status" -eq 1 ] && [ -s "${NVM_DIR:-$HOME/.nvm}/nvm.sh" ]; then
	# shellcheck source=/dev/null
	. "${NVM_DIR:-$HOME/.nvm}/nvm.sh" --no-use
	nvm use "$(cat tests/plugin/.nvmrc)" >/dev/null
	supported
	status=$?
fi
case $status in
	0) ;;
	1) echo "FAIL Node $(node -v) does not match package.json engines; install Node $(cat tests/plugin/.nvmrc)"; exit 1 ;;
	*) echo "FAIL could not read npm's semver to check the Node version"; exit 1 ;;
esac
for tool in composer docker gh yq; do
	command -v "$tool" >/dev/null || { echo "FAIL $tool is not installed"; exit 1; }
done
log=$(mktemp) && copy=$(temp_dir) || exit 1
trap 'rm -rf "$log" "$copy"' EXIT

# Passes when both arguments are the same.
same() {
	[ "$1" = "$2" ]
}

# A new or renamed job must be added below, or the gate would skip it.
same "$(yq '.jobs | keys | join(" ")' .github/workflows/ci.yml)" 'php npm static tests database plugin-check actionlint zizmor'
report "gate knows every job in ci.yml" $?

# Runs a command quietly, and prints its output only when it fails.
check() {
	local name=$1 status
	shift
	"$@" >"$log" 2>&1
	status=$?
	[ "$status" -eq 0 ] || cat "$log"
	report "$name" "$status"
}

# Runs each run step of a workflow job in the given folder, as GitHub does.
job() {
	local file=$1 job=$2 dir=$3 ran=0 count i name script
	count=$(yq ".jobs.$job.steps | length" "$file")
	for ((i = 0; i < count; i++)); do
		script=$(yq ".jobs.$job.steps[$i].run // \"\"" "$file")
		[ -n "$script" ] || continue
		name=$(yq ".jobs.$job.steps[$i] | .name // .run" "$file")
		check "$job: $name" env -C "$dir" bash -eo pipefail -c "$script"
		ran=1
	done
	[ "$ran" -eq 1 ] || report "$job has run steps" 1
}

# Runs a job's docker:// step on the repo, with the GitHub token only when the step uses it and there is one.
image() {
	local step=".jobs.$1.steps[] | select(.uses | test(\"^docker://\"))" args token=()
	[ -n "$GH_TOKEN" ] && [ "$(yq "$step | .env | has(\"GH_TOKEN\")" .github/workflows/ci.yml)" = true ] && token=(-e GH_TOKEN)
	read -ra args <<<"$(yq "$step | .with.args" .github/workflows/ci.yml)"
	check "$1" docker run --rm -v "$PWD":/repo -w /repo ${token[@]+"${token[@]}"} "$(yq "$step | .uses | sub(\"^docker://\", \"\")" .github/workflows/ci.yml)" "${args[@]}"
}

job .github/workflows/ci.yml php .
job .github/workflows/ci.yml npm .

# The sample plugin runs in a copy without the kit's node_modules or an old composer.lock, as in CI,
# and resolves its packages for the PHP version CI uses.
git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' file; do
	[ -e "$file" ] && printf '%s\0' "$file"
done | tar --null -cf - -T - | tar -xf - -C "$copy"
plugin=$copy/tests/plugin
SLUG=$(jq -r .slug "$plugin/plugin-kit.json")
PREFIX=$(jq -r .prefix "$plugin/plugin-kit.json")
php=$(jq -r .requires_php "$plugin/plugin-kit.json")
export SLUG PREFIX GITHUB_OUTPUT=/dev/null
check "static: resolve packages for PHP $php" composer config --working-dir="$plugin" platform.php "$php"
check "static: composer install" composer install --no-interaction --no-progress --working-dir="$plugin"
job .github/workflows/static.yml static "$plugin"

GH_TOKEN=$(gh auth token 2>/dev/null) || echo "note: no GitHub login, so zizmor skips its online audits"
export GH_TOKEN
image actionlint
image zizmor

local_php=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')
[ "$local_php" = "$php" ] || echo "note: PHP checks ran on PHP $local_php; CI runs them on $php"
finish
