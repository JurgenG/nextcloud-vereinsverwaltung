#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Signs the archive of a published GitHub release and registers it in the Nextcloud App Store.
# Used by the release workflow; works by hand as well, for example when the store was down.
#
#   APPSTORE_KEY="$(cat verein.key)" APPSTORE_TOKEN="$(cat token)" scripts/appstore-upload.sh v1.29.1
#
# APPSTORE_KEY is the private key of the app certificate (PEM), APPSTORE_TOKEN the API token of the store account.
# The store downloads the archive from GitHub itself, so exactly that file is signed, not a local build.
# Uploading a version again is harmless: the store updates the existing entry.
#
# Needs curl, jq and openssl.

set -euo pipefail

tag="${1:?usage: appstore-upload.sh v<version>}"
: "${APPSTORE_KEY:?is not set}" "${APPSTORE_TOKEN:?is not set}"
url="https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/releases/download/${tag}/verein-${tag}.tar.gz"

umask 077
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# key and token only go through files: arguments show up in the process list
printf '%s\n' "$APPSTORE_KEY" > "$tmp/key.pem"
printf 'Authorization: Token %s\n' "$APPSTORE_TOKEN" > "$tmp/auth"
unset APPSTORE_KEY APPSTORE_TOKEN

curl --fail --silent --show-error --location --retry 5 --retry-all-errors --max-time 120 --output "$tmp/app.tar.gz" "$url"
openssl dgst -sha512 -sign "$tmp/key.pem" -out "$tmp/signature" "$tmp/app.tar.gz"
jq -n --arg download "$url" --arg signature "$(openssl base64 -A -in "$tmp/signature")" \
    '{download: $download, signature: $signature, nightly: false}' > "$tmp/body.json"

status="$(curl --silent --show-error --max-time 300 --output "$tmp/answer" --write-out '%{http_code}' \
    --header "@$tmp/auth" --header 'Content-Type: application/json' --data "@$tmp/body.json" \
    https://apps.nextcloud.com/api/v1/apps/releases)"
case "$status" in
    200) echo "${tag} was already in the App Store and has been updated" ;;
    201) echo "${tag} is now in the App Store" ;;
    *)
        echo "error: the App Store answered with HTTP ${status}:" >&2
        head -c 2000 "$tmp/answer" >&2
        echo >&2
        exit 1
        ;;
esac
