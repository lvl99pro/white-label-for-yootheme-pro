#!/usr/bin/env bash
# Builds the installable WordPress package into dist/: whitelabel-wordpress-<version>.zip.
# (Joomla follows in M1.)
#
# Usage: bin/build.sh [version]   (default: 0.0.0-dev)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
version="${1:-0.0.0-dev}"
dist="$root/dist"

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

dir="$dist/wordpress/white-label"
rm -rf "$dir"
mkdir -p "$dir/modules"
cp -R "$root/modules/whitelabel" "$root/modules/whitelabel-wordpress" "$dir/modules/"
cp "$root/composer.json" "$root/composer.lock" "$root/LICENSE" "$root/NOTICE" "$dir/"
cp -R "$root/build/wordpress/." "$dir/"
while IFS= read -r -d '' file; do
    sed -i -e "s/{{VERSION}}/$version/g" "$file"
done < <(grep -rlZ '{{VERSION}}' "$dir" --include='*.php' || true)

# No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
(cd "$dir" && taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
    --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
rm "$dir/composer.json" "$dir/composer.lock"

(cd "$dist/wordpress" && rm -f "$dist/whitelabel-wordpress-$version.zip" && zip -qr "$dist/whitelabel-wordpress-$version.zip" white-label)
echo "build: $dist/whitelabel-wordpress-$version.zip"
