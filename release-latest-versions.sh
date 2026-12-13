#!/bin/bash
#
# Manually download FacetWP release and generate stubs for each one
#
# ./release-latest-versions.sh

rm -f -r source/facetwp
unzip -qq source/facetwp.zip -d source
test -d "source/facetwp"

VERSION=$(php -f get_version.php);

echo "Releasing ${VERSION} version ..."

if git rev-parse "refs/tags/v${VERSION}" >/dev/null 2>&1; then
    echo "Tag exists!"
    exit 0
fi

# Generate stubs
echo "Generating stubs ..."
if ! ./generate.sh; then
    echo "Generating stubs failed: not committing or tagging ${VERSION}." >&2
    exit 1
fi

# Don't commit stubs that PHP can't parse
echo "Checking PHP syntax ..."
if ! php -l facetwp-stubs.php; then
    echo "facetwp-stubs.php has a PHP syntax error: not committing or tagging ${VERSION}." >&2
    exit 1
fi

# Don't commit stubs that fatal when loaded with WordPress stubs
echo "Loading stubs ..."
if ! php -r 'require "vendor/php-stubs/wordpress-stubs/wordpress-stubs.php"; require "facetwp-stubs.php";'; then
    echo "facetwp-stubs.php failed to load: not committing or tagging ${VERSION}." >&2
    exit 1
fi

# Tag version
git commit facetwp-stubs.php -m "Generate stubs for FacetWP ${VERSION}"
git tag "v${VERSION}"
