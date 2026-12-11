#!/usr/bin/env bash
# Install the actionlint version CI uses into ~/.local/bin, checked against its release checksum.
# The pre-commit hook and CI's gate job need it.
#   bash bin/install-actionlint.sh
set -euo pipefail

VERSION=1.7.12
SHA256=8aca8db96f1b94770f1b0d72b6dddcb1ebb8123cb3712530b08cc387b349a3d8 # linux_amd64
BIN="$HOME/.local/bin"

if command -v actionlint >/dev/null && [ "$(actionlint -version | head -n1)" = "$VERSION" ]; then
	echo "actionlint $VERSION is already installed."
	exit 0
fi

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tarball="actionlint_${VERSION}_linux_amd64.tar.gz"
curl -fsSL -o "$tmp/$tarball" "https://github.com/rhysd/actionlint/releases/download/v${VERSION}/${tarball}"
echo "$SHA256  $tmp/$tarball" | sha256sum -c --quiet -
tar -xzf "$tmp/$tarball" -C "$tmp" actionlint
mkdir -p "$BIN"
install -m 755 "$tmp/actionlint" "$BIN/actionlint"
echo "Installed actionlint $VERSION in $BIN."
case ":$PATH:" in *":$BIN:"*) ;; *) echo "Add $BIN to your PATH." ;; esac
