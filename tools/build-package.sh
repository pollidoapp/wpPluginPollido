#!/usr/bin/env bash
#
# Builds the installable Pollido WordPress plugin archive.
#
# Usage:
#   tools/build-package.sh [output.zip]
#
# The archive defaults to build/pollido.zip and contains a single top-level
# "pollido/" directory so that WordPress extracts the plugin with the correct
# folder name.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUTPUT="${1:-${ROOT}/build/pollido.zip}"

case "${OUTPUT}" in
	/*) ;;
	*) OUTPUT="$(pwd)/${OUTPUT}" ;;
esac

mkdir -p "$(dirname "${OUTPUT}")"
STAGE="$(mktemp -d)"
TARGET="${STAGE}/pollido"

cleanup() {
	rm -rf "${STAGE}"
}

trap cleanup EXIT

mkdir -p "${TARGET}"

# Ship only the runtime files. Development tooling (tools/), dependencies
# (vendor/, node_modules/) and tests stay in the repository.
cp -R \
	"${ROOT}/pollido.php" \
	"${ROOT}/index.php" \
	"${ROOT}/uninstall.php" \
	"${ROOT}/readme.txt" \
	"${ROOT}/README.md" \
	"${ROOT}/LICENSE" \
	"${ROOT}/assets" \
	"${ROOT}/includes" \
	"${ROOT}/languages" \
	"${TARGET}/"

# Screenshots are WordPress.org repository assets, not runtime files.
rm -rf "${TARGET}/assets/screenshots"

find "${TARGET}" -name '.DS_Store' -delete
find "${TARGET}" -name '__pycache__' -type d -exec rm -rf {} + 2>/dev/null || true

rm -f "${OUTPUT}"
( cd "${STAGE}" && zip -r -q "${OUTPUT}" pollido )

echo "Package created: ${OUTPUT}"
unzip -l "${OUTPUT}" | tail -n 3
