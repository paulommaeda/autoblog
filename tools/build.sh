#!/usr/bin/env bash
# Builds dist/autoblog.zip with an "autoblog/" folder, ready to upload in
# Plugins → Add New → Upload, and used as the GitHub release asset.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/dist"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

mkdir -p "$OUT" "$STAGE/autoblog"
cd "$ROOT"

# Everything except development files.
tar --exclude-vcs \
	--exclude='./.github' --exclude='./tools' --exclude='./dist' \
	--exclude='./.gitignore' --exclude='./.gitattributes' --exclude='./.distignore' \
	--exclude='./node_modules' --exclude='./CLAUDE.md' \
	-cf - . | tar -xf - -C "$STAGE/autoblog"

rm -f "$OUT/autoblog.zip"
(cd "$STAGE" && zip -qr "$OUT/autoblog.zip" autoblog)
echo "Built $OUT/autoblog.zip"
