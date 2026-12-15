#!/bin/bash
# Install Ubuntu 22.04 readers locally without changing system packages.
set -euo pipefail
cd "$(dirname "$0")/../backend"
root="$PWD/vendor/readers"
mkdir -p "$root"
work=$(mktemp -d)
cd "$work"
for package in antiword libnspr4 libnss3 libopenjp2-7 libpoppler118 poppler-utils; do
    metadata=$(apt-cache show --no-all-versions "$package")
    file=$(awk '/^Filename:/ {print $2; exit}' <<< "$metadata")
    hash=$(awk '/^SHA256:/ {print $2; exit}' <<< "$metadata")
    curl -fsSL --retry 2 "https://archive.ubuntu.com/ubuntu/$file" -o "$package.deb"
    echo "$hash  $package.deb" | sha256sum -c -
    dpkg-deb -x "$package.deb" "$root"
done
LD_LIBRARY_PATH="$root/usr/lib/x86_64-linux-gnu" "$root/usr/bin/pdftoppm" -v
