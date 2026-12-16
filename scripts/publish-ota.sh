#!/usr/bin/env bash
# Package Hamro Crusher and publish the zip plus manifest.json
# to the Rocky Linux OTA directory.
#
# From the project root:
#   OTA_HOST=root@163.47.151.136 ./scripts/publish-ota.sh
#
# Optional:
#   OTA_DIR=/var/www/ota/hamro-crusher
#   OTA_BASE_URL=http://163.47.151.136/ota/hamro-crusher
#   OTA_CHANGELOG="What changed"
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="${HAMRO_CRUSHER_VERSION:-1.0.0}"
OTA_HOST="${OTA_HOST:-root@163.47.151.136}"
OTA_DIR="${OTA_DIR:-/var/www/ota/hamro-crusher}"
OTA_BASE_URL="${OTA_BASE_URL:-http://163.47.151.136/ota/hamro-crusher}"
CHANGELOG="${OTA_CHANGELOG:-Hamro Crusher ${VERSION}: dual calendar, whole-rupee books, materials, backups, and a clean fresh install.}"
STAMP="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
WORKDIR="$(mktemp -d)"
ZIP_NAME="hamro-crusher-v${VERSION}.zip"
trap 'rm -rf "$WORKDIR"' EXIT

cd "$ROOT"
zip -qr "$WORKDIR/$ZIP_NAME" \
  web/modules/custom \
  web/themes/custom \
  composer.json \
  composer.lock

if command -v shasum >/dev/null 2>&1; then
  SHA="$(shasum -a 256 "$WORKDIR/$ZIP_NAME" | awk '{print $1}')"
else
  SHA="$(sha256sum "$WORKDIR/$ZIP_NAME" | awk '{print $1}')"
fi

export HC_VERSION="$VERSION" HC_STAMP="$STAMP" HC_SHA="$SHA" HC_CHANGELOG="$CHANGELOG" HC_URL="${OTA_BASE_URL}/${ZIP_NAME}"
python3 - <<'PY' > "$WORKDIR/manifest.json"
import json, os
print(json.dumps({
    "version": os.environ["HC_VERSION"],
    "released_at": os.environ["HC_STAMP"],
    "sha256": os.environ["HC_SHA"],
    "changelog": os.environ["HC_CHANGELOG"],
    "download_url": os.environ["HC_URL"],
}, indent=2))
PY

echo "Package: $WORKDIR/$ZIP_NAME"
echo "sha256:  $SHA"
echo "Uploading to ${OTA_HOST}:${OTA_DIR}"
ssh "$OTA_HOST" "mkdir -p '$OTA_DIR'"
rsync -av "$WORKDIR/$ZIP_NAME" "$WORKDIR/manifest.json" "${OTA_HOST}:${OTA_DIR}/"
ssh "$OTA_HOST" "chmod 644 '$OTA_DIR/$ZIP_NAME' '$OTA_DIR/manifest.json'"
echo "Published ${OTA_BASE_URL}/manifest.json"
