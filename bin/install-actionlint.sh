#!/usr/bin/env bash
# Install the actionlint version CI uses into ~/.local/bin, checked against its release checksum.
# The pre-commit hook needs it.
#   bash bin/install-actionlint.sh
set -euo pipefail

# The pins live in CI's install step (the template's fixed part), so CI and this script cannot differ.
pin() { sed -n "s/^ *ACTIONLINT_$1: //p" "$(dirname "$0")/../.github/workflows/ci.yml" | head -n1; }
VERSION=$(pin VERSION)
SHA256=$(pin SHA256)
[[ $VERSION =~ ^[0-9][0-9.]*$ && $SHA256 =~ ^[0-9a-f]{64}$ ]] || { echo "install-actionlint: no clean pin found in .github/workflows/ci.yml" >&2; exit 1; }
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
