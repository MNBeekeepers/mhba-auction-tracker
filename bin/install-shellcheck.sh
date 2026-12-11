#!/usr/bin/env bash
# Install the shellcheck version CI uses into ~/.local/bin, checked against its release checksum.
#   bash bin/install-shellcheck.sh
set -euo pipefail

VERSION=0.12.0
SHA256=11b3672390576d2dc9d7172d52d51a90f917100b07e0f840a1a96bcc6bc9294e # linux.x86_64
BIN="$HOME/.local/bin"

if command -v shellcheck >/dev/null && [ "$(shellcheck --version | awk '/^version:/ { print $2 }')" = "$VERSION" ]; then
	echo "shellcheck $VERSION is already installed."
	exit 0
fi

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tarball="shellcheck-v${VERSION}.linux.x86_64.tar.gz"
curl -fsSL -o "$tmp/$tarball" "https://github.com/koalaman/shellcheck/releases/download/v${VERSION}/${tarball}"
echo "$SHA256  $tmp/$tarball" | sha256sum -c --quiet -
tar -xzf "$tmp/$tarball" -C "$tmp" "shellcheck-v${VERSION}/shellcheck"
mkdir -p "$BIN"
install -m 755 "$tmp/shellcheck-v${VERSION}/shellcheck" "$BIN/shellcheck"
echo "Installed shellcheck $VERSION in $BIN."
case ":$PATH:" in *":$BIN:"*) ;; *) echo "Add $BIN to your PATH." ;; esac
