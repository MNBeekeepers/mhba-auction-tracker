#!/usr/bin/env bash
# Install the gitleaks version CI uses into ~/.local/bin, checked against its release checksum.
# The pre-commit hook needs it.
#   bash bin/install-gitleaks.sh
set -euo pipefail

# The pins live in CI's install step (the template's fixed part), so CI and this script cannot differ.
pin() { sed -n "s/^ *GITLEAKS_$1: //p" "$(dirname "$0")/../.github/workflows/ci.yml" | head -n1; }
VERSION=$(pin VERSION)
SHA256=$(pin SHA256)
[[ $VERSION =~ ^[0-9][0-9.]*$ && $SHA256 =~ ^[0-9a-f]{64}$ ]] || { echo "install-gitleaks: no clean pin found in .github/workflows/ci.yml" >&2; exit 1; }
BIN="$HOME/.local/bin"

if command -v gitleaks >/dev/null && [ "$(gitleaks version)" = "$VERSION" ]; then
	echo "gitleaks $VERSION is already installed."
	exit 0
fi

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tarball="gitleaks_${VERSION}_linux_x64.tar.gz"
curl -fsSL -o "$tmp/$tarball" "https://github.com/gitleaks/gitleaks/releases/download/v${VERSION}/${tarball}"
echo "$SHA256  $tmp/$tarball" | sha256sum -c --quiet -
tar -xzf "$tmp/$tarball" -C "$tmp" gitleaks
mkdir -p "$BIN"
install -m 755 "$tmp/gitleaks" "$BIN/gitleaks"
echo "Installed gitleaks $VERSION in $BIN."
case ":$PATH:" in *":$BIN:"*) ;; *) echo "Add $BIN to your PATH." ;; esac
