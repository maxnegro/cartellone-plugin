#!/bin/sh
set -eu

root=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
output="$root/cartellone-plugin.zip"
workdir=$(mktemp -d "$root/.cartellone-build.XXXXXXXX")
trap 'rm -rf -- "$workdir"' EXIT
trap 'exit 1' HUP INT TERM

if [ -L "$output" ] || { [ -e "$output" ] && [ ! -f "$output" ]; }; then
	printf 'Archive destination must be a regular file or absent: %s\n' "$output" >&2
	exit 1
fi

paths="
admin
includes
languages
public
templates
cartellone.php
uninstall.php
index.php
LICENSE
README.md
README.txt
CHANGELOG.md
"

for path in $paths; do
	if [ ! -e "$root/$path" ]; then
		printf 'Required package path does not exist: %s\n' "$path" >&2
		exit 1
	fi

	if [ -L "$root/$path" ] || find "$root/$path" -type l -print -quit | grep -q .; then
		printf 'Cannot package symbolic links in: %s\n' "$path" >&2
		exit 1
	fi
done

package="$workdir/cartellone-plugin"
mkdir -p "$package"

cp -R \
	"$root/admin" \
	"$root/includes" \
	"$root/languages" \
	"$root/public" \
	"$root/templates" \
	"$package/"

cp \
	"$root/cartellone.php" \
	"$root/uninstall.php" \
	"$root/index.php" \
	"$root/LICENSE" \
	"$root/README.md" \
	"$root/README.txt" \
	"$root/CHANGELOG.md" \
	"$package/"

(
	cd "$workdir"
	zip -q -r "$workdir/plugin.zip" cartellone-plugin
)

mv -f "$workdir/plugin.zip" "$output"
printf 'Created %s\n' "$output"
