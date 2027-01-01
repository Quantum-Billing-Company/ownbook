#!/usr/bin/env bash
#
# Send a release zip to an Ownbook site on cPanel shared hosting and switch the
# site to it, the same way Dashboard > Updates does, but without a browser.
#
#   scripts/deploy-cpanel.sh dist/ownbook-0.1.0-12.zip 0.1.0-12
#
# Needs these environment variables:
#   CPANEL_HOST    the cPanel host name, e.g. example.com (port 2083 is used)
#   CPANEL_USER    the cPanel user name
#   CPANEL_TOKEN   a cPanel API token (cPanel > Security > Manage API Tokens)
#   SITE_DIR       the site folder on the server, e.g. /home/user/public_html
#   SITE_URL       the site address, e.g. https://example.com
#
# Steps:
#   1. reads public/.ownbook-release.php to find the running version; stops if
#      the site is not installed (run the web installer first) or the version
#      is already running;
#   2. uploads the zip to shared/updates/ and unpacks its releases/<version>
#      folder into releases/ (through the cPanel file manager API);
#   3. writes shared/update/ticket.json with a one-time token, as the
#      dashboard does, and posts the token to /ownbook-update. The new
#      release's deploy/activate.php then checks every file against SHA256SUMS,
#      runs the migrations, switches the site and goes back to the previous
#      version by itself if the site does not answer.
#
# Needs: curl, jq, unzip, sha256sum, openssl.

set -euo pipefail

zip="${1:?usage: deploy-cpanel.sh <zip> <version>}"
version="${2:?usage: deploy-cpanel.sh <zip> <version>}"
for v in CPANEL_HOST CPANEL_USER CPANEL_TOKEN SITE_DIR SITE_URL; do
    [ -n "${!v:-}" ] || { echo "deploy: $v is not set" >&2; exit 1; }
done
[[ "$version" =~ ^[0-9A-Za-z][0-9A-Za-z.+_-]{0,63}$ ]] || { echo "deploy: bad version '$version'" >&2; exit 1; }
[ -f "$zip" ] || { echo "deploy: $zip not found" >&2; exit 1; }

site="${SITE_DIR%/}"
url="${SITE_URL%/}"
api="https://$CPANEL_HOST:2083"
auth="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"

fail() { echo "deploy: $*" >&2; exit 1; }

# cPanel answers JSON. A web page means something in front of it replied (a sign-in page
# for a wrong user or token, or the host's firewall), so say what the page is.
need_json() { # need_json <what was called> <answer>
    jq -e . >/dev/null 2>&1 <<<"$2" && return 0
    local text
    text="$(tr '\n' ' ' <<<"$2" | sed -E 's~<(script|style)[^>]*>[^<]*</(script|style)>~ ~g; s/<[^>]*>/ /g' | tr -s '[:space:]' ' ')"
    fail "$1: $CPANEL_HOST answered with a web page, not JSON: ${text:0:300}"
}

# UAPI call; prints the JSON. Fails on HTTP errors and on status 0.
uapi() {
    local mod="$1" fn="$2" out
    shift 2
    out="$(curl -sS --fail-with-body --retry 2 -H "$auth" "$api/execute/$mod/$fn" "$@")" || fail "cPanel $mod::$fn: $out"
    need_json "cPanel $mod::$fn" "$out"
    jq -e '.status == 1' >/dev/null <<<"$out" || fail "cPanel $mod::$fn: $(jq -c '.errors' <<<"$out")"
    printf '%s' "$out"
}

# cPanel API 2 Fileman::fileop (extract, move, unlink); fails unless every item succeeded.
fileop() {
    local op="$1" src="$2" dest="${3:-}" out
    out="$(curl -sS --fail-with-body --retry 2 -H "$auth" -G "$api/json-api/cpanel" \
        --data-urlencode cpanel_jsonapi_user="$CPANEL_USER" \
        --data-urlencode cpanel_jsonapi_apiversion=2 \
        --data-urlencode cpanel_jsonapi_module=Fileman \
        --data-urlencode cpanel_jsonapi_func=fileop \
        --data-urlencode op="$op" \
        --data-urlencode sourcefiles="$src" \
        --data-urlencode destfiles="$dest" \
        --data-urlencode doubledecode=0)" || fail "cPanel fileop $op: $out"
    need_json "cPanel fileop $op" "$out"
    jq -e '(.cpanelresult.data // []) | length > 0 and all(.result == 1)' >/dev/null <<<"$out" \
        || fail "cPanel fileop $op $src: $(jq -c '.cpanelresult.error // .cpanelresult.data' <<<"$out")"
}

exists() { # exists <dir> <name>
    uapi Fileman list_files -G --data-urlencode dir="$1" --data-urlencode show_hidden=1 \
        | jq -e --arg n "$2" '.data | any(.file == $n)' >/dev/null
}

# 1. The running version.
exists "$site/shared/storage" installed && exists "$site/public" .ownbook-release.php \
    || fail "Ownbook is not installed in $site. Install it once from the release zip and the web installer, then deploy again."
pointer="$(uapi Fileman get_file_content -G --data-urlencode dir="$site/public" --data-urlencode file=.ownbook-release.php | jq -r '.data.content')"
active="$(grep -oP "/releases/\K[0-9A-Za-z][0-9A-Za-z.+_-]{0,63}(?=')" <<<"$pointer" || true)"
echo "Running version: ${active:-unknown}. Deploying: $version"
if [ "$active" = "$version" ]; then
    echo "Version $version is already running. Nothing to do."
    exit 0
fi
# Never go back to an older build of the same version: CI runs can finish out of order
# (a slow run that started earlier must not replace a newer one that is already live).
# FORCE_DEPLOY=1 allows it on purpose, for a rollback.
if [ "${FORCE_DEPLOY:-}" != 1 ] && [ "${active%-*}" = "${version%-*}" ] \
    && [[ "${active##*-}" =~ ^[0-9]+$ ]] && [[ "${version##*-}" =~ ^[0-9]+$ ]] \
    && [ "${active##*-}" -gt "${version##*-}" ]; then
    echo "::notice::The site already runs the newer build $active, so $version was not deployed."
    exit 0
fi

unzip -l "$zip" "ownbook/releases/$version/VERSION" >/dev/null 2>&1 || fail "$zip does not hold releases/$version"
manifest="$(unzip -p "$zip" "ownbook/releases/$version/SHA256SUMS" | sha256sum | cut -d' ' -f1)"

# 2. Upload and unpack the release next to the running one.
name="$(basename "$zip")"
echo "Uploading $name ($(du -h "$zip" | cut -f1))"
uapi Fileman upload_files -F "dir=$site/shared/updates" -F overwrite=1 -F "file-1=@$zip" \
    | jq -e '.data.succeeded == 1' >/dev/null || fail 'upload failed'

stage="$site/releases/.staging-$(openssl rand -hex 6)"
echo "Unpacking into releases/$version"
fileop extract "$site/shared/updates/$name" "$stage"
exists "$stage/ownbook/releases" "$version" || fail 'the unpacked zip has no releases folder'
if exists "$site/releases" "$version"; then
    fileop unlink "$site/releases/$version"
fi
fileop move "$stage/ownbook/releases/$version" "$site/releases"
fileop unlink "$stage"

# 3. A one-time ticket, then the switch.
token="$(openssl rand -hex 32)"
ticket="$(jq -cn --arg r "$version" --arg t "$(printf '%s' "$token" | sha256sum | cut -d' ' -f1)" \
    --arg m "$manifest" --arg z "$name" --arg f "$active" \
    '{release:$r, token_sha256:$t, manifest_sha256:$m, zip:$z, from:$f, expires:(now|floor) + 900}')"
uapi Fileman save_file_content --data-urlencode dir="$site/shared/update" --data-urlencode file=ticket.json \
    --data-urlencode content="$ticket" >/dev/null

echo "Switching the site to $version"
page="$(mktemp)"
code="$(curl -sS -o "$page" -w '%{http_code}' --max-time 300 -X POST --data-urlencode "token=$token" "$url/ownbook-update")" || code=000
text="$(sed -e 's/<[^>]*>/ /g' "$page" | tr -s ' \n' ' ')"
echo "  HTTP $code: ${text:0:1500}"
[ "$code" = 200 ] || fail "the update did not finish (HTTP $code)"

up="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 30 "$url/up" || true)"
echo "  $url/up answers HTTP $up"
[ "$up" = 200 ] || fail "$url/up answers HTTP $up"
echo "Deployed Ownbook $version to $url"
