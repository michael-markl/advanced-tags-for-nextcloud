#!/bin/bash
# SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Downloads the Tagscloud release that the tagscloud-desktop submodule points at, starts a
# Nextcloud server with both server apps in a container, and runs test_desktop_client.py against
# its command-line client, tagscloudcmd. Needs Docker (or Podman with CONTAINER=podman), curl and
# python3 on a Linux host.
#
# The submodule has to point at a commit with a release tag; the release's AppImage is checked
# against its SHA256SUMS.txt, extracted into e2e/.tagscloud/ and started as "AppRun cmd".
set -euo pipefail

ROOT=$(cd "$(dirname "$0")/.." && pwd)
CLIENT="$ROOT/tagscloud-desktop"
TAGSCLOUD_REPO=${TAGSCLOUD_REPO:-https://github.com/michael-markl/tagscloud-desktop}
CONTAINER=${CONTAINER:-docker}
SERVER_IMAGE=${SERVER_IMAGE:-nextcloud:33-apache}
SERVER_NAME=${SERVER_NAME:-personal-tags-e2e}
PORT=${PORT:-8080}
WORKDIR=${E2E_WORKDIR:-$(mktemp -d)}
RELEASE_DIR="$ROOT/e2e/.tagscloud"
NC_USER=alice
NC_PASSWORD=e2e-Secret-Passw0rd
NC_ADMIN_USER=bob
NC_ADMIN_PASSWORD=e2e-Admin-Secret-Passw0rd

# The submodule's commit: the checked-out one, else the one the superproject records.
if [ -e "$CLIENT/.git" ]; then
    COMMIT=$(git -C "$CLIENT" rev-parse HEAD)
else
    COMMIT=$(git -C "$ROOT" rev-parse HEAD:tagscloud-desktop)
fi

echo "::group::Get tagscloudcmd"
# A peeled annotated tag (^{}) or a lightweight tag that points at the commit.
TAG=$(git ls-remote --tags "$TAGSCLOUD_REPO" \
    | awk -v commit="$COMMIT" '$1 == commit { sub("refs/tags/", "", $2); sub("\\^\\{\\}$", "", $2); print $2; exit }')
if [ -z "$TAG" ]; then
    echo "::error::No Tagscloud release is tagged at tagscloud-desktop's commit $COMMIT. Point the submodule at a release tag." >&2
    exit 1
fi
APPIMAGE="Tagscloud-${TAG#v}-x86_64.AppImage"
APPDIR="$RELEASE_DIR/$TAG/squashfs-root"
if [ ! -x "$APPDIR/usr/bin/tagscloudcmd" ]; then
    echo "Downloading $APPIMAGE of Tagscloud $TAG"
    rm -rf "$RELEASE_DIR/$TAG"
    mkdir -p "$RELEASE_DIR/$TAG"
    curl -fsSL -o "$RELEASE_DIR/$TAG/SHA256SUMS.txt" "$TAGSCLOUD_REPO/releases/download/$TAG/SHA256SUMS.txt"
    curl -fsSL -o "$RELEASE_DIR/$TAG/$APPIMAGE" "$TAGSCLOUD_REPO/releases/download/$TAG/$APPIMAGE"
    (cd "$RELEASE_DIR/$TAG" && grep -F "  $APPIMAGE" SHA256SUMS.txt | sha256sum -c --quiet -)
    chmod +x "$RELEASE_DIR/$TAG/$APPIMAGE"
    (cd "$RELEASE_DIR/$TAG" && "./$APPIMAGE" --appimage-extract > /dev/null)
    rm "$RELEASE_DIR/$TAG/$APPIMAGE"
fi
if [ ! -x "$APPDIR/usr/bin/tagscloudcmd" ]; then
    echo "::error::The AppImage of Tagscloud $TAG has no tagscloudcmd; it needs a release from 35.0.6-tagscloud.1 on." >&2
    exit 1
fi
echo "::endgroup::"

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo "::group::Server log"
        "$CONTAINER" exec "$SERVER_NAME" sh -c 'cat /var/www/html/data/nextcloud.log 2>/dev/null | tail -n 200' || true
        echo "::endgroup::"
    fi
    "$CONTAINER" rm -f "$SERVER_NAME" >/dev/null 2>&1 || true
    exit "$status"
}
trap cleanup EXIT

echo "::group::Start Nextcloud"
"$CONTAINER" rm -f "$SERVER_NAME" >/dev/null 2>&1 || true
"$CONTAINER" run -d --name "$SERVER_NAME" -p "$PORT:80" \
    -e SQLITE_DATABASE=nextcloud \
    -e NEXTCLOUD_ADMIN_USER=admin \
    -e NEXTCLOUD_ADMIN_PASSWORD=e2e-Admin-Passw0rd \
    -e NEXTCLOUD_TRUSTED_DOMAINS=localhost \
    -v "$ROOT/server_apps/personal_tags:/var/www/html/custom_apps/personal_tags:ro" \
    -v "$ROOT/server_apps/systemtags_sync:/var/www/html/custom_apps/systemtags_sync:ro" \
    "$SERVER_IMAGE" >/dev/null
for _ in $(seq 1 120); do
    if curl -fsS "http://localhost:$PORT/status.php" 2>/dev/null | grep -q '"installed":true'; then
        break
    fi
    sleep 5
done
occ() { "$CONTAINER" exec -u www-data "$SERVER_NAME" php occ "$@"; }
occ status
occ app:enable personal_tags
occ app:enable systemtags_sync
occ config:system:set skeletondirectory --value=''
"$CONTAINER" exec -u www-data -e OC_PASS="$NC_PASSWORD" "$SERVER_NAME" php occ user:add --password-from-env "$NC_USER"
"$CONTAINER" exec -u www-data -e OC_PASS="$NC_ADMIN_PASSWORD" "$SERVER_NAME" php occ user:add --password-from-env --group admin "$NC_ADMIN_USER"
# Records the existing system tag assignments, after which clients may rely on the app.
occ systemtags_sync:repair
# Web workers cache the enabled apps in APCu, so they may not know about the app yet.
"$CONTAINER" restart "$SERVER_NAME" >/dev/null
capabilities_ready=false
for _ in $(seq 1 60); do
    if curl -fsS -u "$NC_USER:$NC_PASSWORD" -H "OCS-APIRequest: true" \
        "http://localhost:$PORT/ocs/v1.php/cloud/capabilities?format=json" 2>/dev/null \
        | grep '"personal_tags"' | grep -q '"systemtags_sync":{"api-version":1,"ready":true'; then
        capabilities_ready=true
        break
    fi
    sleep 2
done
if [ "$capabilities_ready" != true ]; then
    echo "The server does not announce the personal tags app and a ready system tags sync app" >&2
    exit 1
fi
echo "::endgroup::"

mkdir -p "$WORKDIR"
export NC_URL="http://localhost:$PORT" NC_USER NC_PASSWORD NC_ADMIN_USER NC_ADMIN_PASSWORD E2E_WORKDIR="$WORKDIR"
mkdir -p "$WORKDIR/home"
export TAGSCLOUDCMD="env HOME=$WORKDIR/home $APPDIR/AppRun cmd"
echo "tagscloudcmd: $($TAGSCLOUDCMD --version | head -n 1)"
python3 "$ROOT/e2e/test_desktop_client.py"
