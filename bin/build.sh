#!/usr/bin/env bash
# Builds chatnorris-bookings.zip without the files listed in .distignore.
set -euo pipefail
cd "$(dirname "$0")/.."
out="$PWD/chatnorris-bookings.zip"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/chatnorris-bookings"
git ls-files | grep -vxFf .distignore | grep -vE '^(\.github|bin|tests)/' | tar -cf - -T - | tar -xf - -C "$tmp/chatnorris-bookings"
rm -f "$out"
(cd "$tmp" && zip -rqX "$out" chatnorris-bookings)
unzip -l "$out"
