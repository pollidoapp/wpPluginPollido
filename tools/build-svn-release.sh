#!/usr/bin/env bash
#
# Builds the WordPress.org repository layout for the Pollido plugin.
#
# Usage:
#   tools/build-svn-release.sh [output-dir] [version]
#
# The version defaults to the Version header of pollido.php.
#
# The repository readme.txt is the English WordPress.org readme. Another
# readme can be selected with the POLLIDO_README environment variable if
# needed.
#
# The generated tree mirrors the plugin repository conventions:
#
#   <output-dir>/svn/pollido/
#     assets/            <- repository assets (icon + screenshots)
#       icon-128x128.png
#       icon-256x256.png
#       icon.svg
#       screenshot-1.png
#       ...
#     trunk/             <- current development version
#     tags/<version>/    <- released version
#
# The repository assets folder is a sibling of "trunk", not a child of it.
# After uploading, the MIME types have to be declared once:
#
#   svn propset svn:mime-type image/png assets/*.png
#   svn propset svn:mime-type image/svg+xml assets/*.svg

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# Default output stays inside the repository's gitignored build/ directory,
# matching the paths documented in README.md (build/svn/pollido/).
OUTPUT="${1:-${ROOT}/build}"
TARGET="${OUTPUT}/svn/pollido"
README_FILE="${POLLIDO_README:-readme.txt}"

# Default version: the plugin header's Version field, so the tag always matches
# pollido.php without having to be bumped here by hand.
HEADER_VERSION="$(sed -n 's/^[[:space:]]*\* Version:[[:space:]]*\([0-9][0-9.]*\)[[:space:]]*$/\1/p' "${ROOT}/pollido.php" | head -n1)"
VERSION="${2:-${HEADER_VERSION}}"

if [ -z "${VERSION}" ]; then
	echo "Could not determine the version: check the Version field in the pollido.php header or pass the version as the second argument." >&2
	exit 1
fi

if [ ! -f "${ROOT}/${README_FILE}" ]; then
	echo "Readme file not found: ${ROOT}/${README_FILE}" >&2
	exit 1
fi

if [ ! -d "${ROOT}/assets/screenshots" ]; then
	echo "Screenshots not found: ${ROOT}/assets/screenshots" >&2
	exit 1
fi

rm -rf "${TARGET}"
mkdir -p "${TARGET}/assets" "${TARGET}/trunk" "${TARGET}/tags/${VERSION}"

# Repository level assets: plugin icon and screenshots.
cp "${ROOT}/assets/images/icon-128x128.png" "${TARGET}/assets/"
cp "${ROOT}/assets/images/icon-256x256.png" "${TARGET}/assets/"
cp "${ROOT}/assets/images/icon.svg" "${TARGET}/assets/"

index=1
for screenshot in "${ROOT}"/assets/screenshots/screenshot-*.png; do
	cp "${screenshot}" "${TARGET}/assets/screenshot-${index}.png"
	index=$(( index + 1 ))
done

# Plugin files.
copy_plugin() {
	local destination="$1"

	cp -R \
		"${ROOT}/pollido.php" \
		"${ROOT}/index.php" \
		"${ROOT}/uninstall.php" \
		"${ROOT}/README.md" \
		"${ROOT}/LICENSE" \
		"${ROOT}/assets" \
		"${ROOT}/includes" \
		"${ROOT}/languages" \
		"${destination}/"

	cp "${ROOT}/${README_FILE}" "${destination}/readme.txt"

	# Screenshots live in the repository-level assets folder, not in trunk.
	rm -rf "${destination}/assets/screenshots"

	find "${destination}" -name '.DS_Store' -delete
}

copy_plugin "${TARGET}/trunk"
copy_plugin "${TARGET}/tags/${VERSION}"

echo "SVN distribution tree created: ${TARGET}"
echo "Readme used: ${README_FILE}"
echo
echo "Upload commands:"
echo "  svn import ${TARGET}/trunk https://plugins.svn.wordpress.org/pollido/trunk/ -m 'Pollido ${VERSION}'"
echo "  svn import ${TARGET}/assets https://plugins.svn.wordpress.org/pollido/assets/ -m 'Pollido ${VERSION} assets'"
echo "  svn cp https://plugins.svn.wordpress.org/pollido/trunk \\"
echo "      https://plugins.svn.wordpress.org/pollido/tags/${VERSION} -m 'Tag ${VERSION}'"
