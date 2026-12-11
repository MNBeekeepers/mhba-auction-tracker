#!/usr/bin/env bash
# Install the gitleaks version CI uses into ~/.local/bin, checked against its release checksum.
# The pre-commit hook and CI's gate job need it.
#   bash bin/install-gitleaks.sh
set -euo pipefail

VERSION=8.30.1
SHA256=551f6fc83ea457d62a0d98237cbad105af8d557003051f41f3e7ca7b3f2470eb # linux_x64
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
