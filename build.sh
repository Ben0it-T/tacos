#!/bin/bash
#
# Build the production version of Tacos in build/ (emptied first).
#
# - Copies the last commit, without the files marked export-ignore in .gitattributes
# - Enables the redirect to HTTPS in public/.htaccess
# - Installs the dependencies, without the dev ones
#
# Requires: php in the PATH, composer.phar, no uncommitted changes.
# Stops if composer audit or PHPStan reports a problem.
#
# Usage: bash build.sh, then upload the content of build/.
#

set -euo pipefail
cd "$(dirname "$0")"

BUILD_DIR="build"

if ! command -v php > /dev/null; then
    echo "php not found: check the PATH." >&2
    exit 1
fi

#
# Checks: committed code, no known vulnerability, PHPStan
#

echo "Check the working tree..."
if [ -n "$(git status --porcelain)" ]; then
    echo "Uncommitted changes: commit or stash them before building." >&2
    git status --short >&2
    exit 1
fi

echo "Check the dependencies (composer audit)..."
php composer.phar audit --locked --no-dev --no-interaction

echo "Check the code (PHPStan)..."
php vendor/bin/phpstan analyse --no-progress

#
# Copy project files
#

echo "Clean build directory..."
rm -rf "$BUILD_DIR"
mkdir "$BUILD_DIR"

echo "Copy project files..."
git archive HEAD | tar -x -C "$BUILD_DIR"

#
# Production .htaccess: uncomment the redirect to HTTPS
#

echo "Use the production .htaccess..."
HTACCESS="$BUILD_DIR/public/.htaccess"
sed -i '' -E \
    -e 's/^( *)# *(RewriteCond %\{HTTPS\} off)$/\1\2/' \
    -e 's/^( *)# *(RewriteRule \^\(\.\*\)\$ https:\/\/%\{HTTP_HOST\}%\{REQUEST_URI\} \[L,R=301\])$/\1\2/' \
    "$HTACCESS"
if [ "$(grep -c '^ *RewriteCond %{HTTPS} off$' "$HTACCESS")" -ne 1 ] \
    || [ "$(grep -c '^ *RewriteRule ^(.\*)\$ https://%{HTTP_HOST}%{REQUEST_URI} \[L,R=301\]$' "$HTACCESS")" -ne 1 ]; then
    echo "$HTACCESS: the redirect to HTTPS is not active." >&2
    exit 1
fi

#
# Front-end libraries: every public/js/vendor/ file used by the templates is copied
#

echo "Check the front-end libraries..."
missing=0
for file in $(grep -rhoE "js/vendor/[^\"' ]+\.(js|css)" templates | sort -u); do
    if [ ! -f "$BUILD_DIR/public/$file" ]; then
        echo "public/$file: missing from the build (not committed?)." >&2
        missing=1
    fi
done
if [ "$missing" -ne 0 ]; then
    exit 1
fi

#
# Install dependencies
#

echo "Install dependencies..."
(cd "$BUILD_DIR" && php ../composer.phar install --no-dev --optimize-autoloader --no-interaction --no-progress)

echo "Build done: commit $(git rev-parse --short HEAD), in $BUILD_DIR/"
echo "If a template changed, empty var/cache/ on the server after the upload."
