#!/bin/sh
# Build dastyar.zip, leaving out everything listed in .distignore.
set -eu
cd "$(dirname "$0")/.."
rm -rf build dastyar.zip
mkdir -p build/dastyar
tar --exclude=./build --exclude=./node_modules --exclude=./.git -cf - . | tar -xf - -C build/dastyar
while IFS= read -r pattern || [ -n "$pattern" ]; do
	case "$pattern" in ''|\#*) continue ;; esac
	pattern=${pattern#/}
	# shellcheck disable=SC2086 # globs in .distignore are intended
	( cd build/dastyar && rm -rf $pattern )
done < .distignore
( cd build && zip -qr ../dastyar.zip dastyar )
rm -rf build
echo "dastyar.zip ready"
