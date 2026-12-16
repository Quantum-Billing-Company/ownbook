#!/usr/bin/env bash
#
# Build the Ownbook release zip that owners upload to shared hosting.
#
#   scripts/build-release.sh            # version from the VERSION file
#   OWNBOOK_VERSION=0.2.0 scripts/build-release.sh
#
# Output in dist/:
#   ownbook-<version>.zip            the site, ready to unzip and install, or to
#                                    give to Dashboard > Updates
#   ownbook-<version>.zip.sha256     the zip's SHA-256
#   ownbook-extension-<version>.zip  the Chrome extension
#
# Layout inside the zip (see app/Support/ReleaseLayout.php):
#   ownbook/.htaccess                 sends every request into public/
#   ownbook/public/                   the web files, the installer, uploads/
#   ownbook/public/.ownbook-release.php   points at the release below
#   ownbook/releases/<version>/       code + vendor, with SHA256SUMS and PUBLIC_MANIFEST
#   ownbook/shared/                   settings and data; empty until the installer runs
#
# Composer runs here, not on the host: production packages only, an
# authoritative class map, and no tests, docs or CI files inside vendor/.
# Needs: git, php 8.5+, composer, zip, sha256sum.

set -euo pipefail
export LC_ALL=C

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
version="${OWNBOOK_VERSION:-$(tr -d '[:space:]' < "$repo/VERSION")}"
dist="$repo/dist"
work="$dist/work"

fail() { echo "build-release: $*" >&2; exit 1; }

[[ "$version" =~ ^[0-9A-Za-z][0-9A-Za-z.+_-]{0,63}$ ]] || fail "version '$version' has characters that are not allowed"
command -v composer >/dev/null || fail 'composer is not installed'
command -v zip >/dev/null || fail 'zip is not installed'

rm -rf "$work" "$dist/ownbook-$version.zip" "$dist/ownbook-$version.zip.sha256" "$dist/ownbook-extension-$version.zip"
site="$work/ownbook"
release="$site/releases/$version"
mkdir -p "$release"

# 1. Runtime files only: everything git tracks, minus what the server never runs.
exclude='^(docs|scripts|browser-extension|tests|\.github)/'
exclude+='|^(README\.md|LICENSE|\.gitignore|\.gitattributes|\.editorconfig|\.env\.example|\.htaccess)$'
exclude+='|(^|/)\.env($|\.)'
exclude+='|^storage/'
exclude+='|^public/uploads/(?!\.htaccess$)'
(cd "$repo" && git ls-files -z) | grep -zvP "$exclude" > "$work/files" || true
[ -s "$work/files" ] || fail 'no files selected (is this a git checkout?)'
tar -C "$repo" --null -T "$work/files" -cf - | tar -C "$release" -xf -
printf '%s\n' "$version" > "$release/VERSION"
mkdir -p "$release/bootstrap/cache"

# 2. Production dependencies, built here once.
export COMPOSER_ALLOW_SUPERUSER=1
composer install --working-dir="$release" --no-dev --prefer-dist --no-interaction --no-progress \
    --no-scripts --optimize-autoloader --classmap-authoritative
find "$release/vendor" -mindepth 3 -maxdepth 3 -type d \
    \( -name tests -o -name Tests -o -name docs -o -name examples -o -name .github -o -name .git \) -prune -exec rm -rf {} +
rm -rf "$release/vendor/bin" "$release/vendor/laravel/framework/bin/splitsh-lite" "$release/vendor/nunomaduro/termwind/art"
composer dump-autoload --working-dir="$release" --no-dev --no-interaction --no-scripts --optimize --classmap-authoritative
(cd "$release" && php artisan package:discover --ansi)
rm -f "$release"/bootstrap/cache/{config,routes-v7,events}.php

# 3. Checks: no links, no secrets, the files a release needs.
link="$(find "$release" -type l -print -quit)"
[ -z "$link" ] || fail "symbolic links are not allowed: ${link#"$release"/}"
leaked="$(find "$release" -name '.env*' -print -quit)"
[ -z "$leaked" ] || fail "environment file found: ${leaked#"$release"/}"
for f in artisan bootstrap/app.php public/index.php public/.htaccess public/install/index.php \
    vendor/autoload.php deploy/activate.php composer.lock VERSION; do
    [ -f "$release/$f" ] || fail "release is missing $f"
done
for f in storage tests vendor/phpunit vendor/laravel/pint; do
    [ ! -e "$release/$f" ] || fail "release must not contain $f"
done

# 4. Manifests: the web files to publish, then every file's SHA-256.
(
    cd "$release"
    find public -type f -printf '%P\n' | sort > PUBLIC_MANIFEST
    tmp="$(mktemp)"
    find . -type f ! -path ./SHA256SUMS -print0 | sort -z | xargs -0 sha256sum \
        | sed -E 's/^([0-9a-f]{64}) [ *]/\1  /' > "$tmp"
    mv "$tmp" SHA256SUMS
    chmod 644 SHA256SUMS
    sha256sum --check --quiet --strict SHA256SUMS
)

# 5. The site around the release: published web files, pointer, empty shared/.
cp "$repo/.htaccess" "$site/.htaccess"
cp -R "$release/public" "$site/public"
cat > "$site/public/.ownbook-release.php" <<PHP
<?php

// The active Ownbook release. Written by the updater.
return __DIR__.'/../releases/$version';
PHP
for d in storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs database updates update; do
    mkdir -p "$site/shared/$d"
done
deny='Require all denied'
printf '%s\n' "$deny" > "$site/shared/.htaccess"
printf '%s\n' "$deny" > "$site/releases/.htaccess"

# 6. Zips.
(cd "$work" && zip -qr -X -6 "$dist/ownbook-$version.zip" ownbook)
(cd "$dist" && sha256sum "ownbook-$version.zip" > "ownbook-$version.zip.sha256")
(cd "$repo" && zip -qr -X -6 "$dist/ownbook-extension-$version.zip" browser-extension)

files="$(wc -l < "$release/SHA256SUMS" | tr -d ' ')"
size="$(du -m "$dist/ownbook-$version.zip" | cut -f1)"
echo "Ownbook $version: $files files, ${size} MB"
echo "  $(cat "$dist/ownbook-$version.zip.sha256")"
rm -rf "$work"
