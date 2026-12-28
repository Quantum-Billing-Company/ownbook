#!/usr/bin/env bash
# Checks that AI apps can find the owner connector's OAuth sign-in on a live site:
#   scripts/check-oauth.sh https://example.com
# Prints what each discovery address answers. Exits 1 if one is wrong.
set -u
site="${1%/}"
bad=0
ok()   { echo "ok    $*"; }
fail() { echo "FAIL  $*"; bad=1; }

hdr="$(mktemp)"; body="$(mktemp)"
code="$(curl -sS -o "$body" -D "$hdr" -w '%{http_code}' --max-time 30 -X POST "$site/mcp/owner" \
    -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
    -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"ownbook-check","version":"1"}}}' || echo 000)"
echo "--- POST /mcp/owner without sign-in: HTTP $code"
grep -i '^www-authenticate:\|^server:\|^content-type:' "$hdr" || true
head -c 300 "$body"; echo
[ "$code" = 401 ] && ok "answers 401" || fail "should answer 401, answered $code"
meta="$(grep -i '^www-authenticate:' "$hdr" | grep -o 'resource_metadata="[^"]*"' | cut -d'"' -f2)"
[ -n "$meta" ] && ok "WWW-Authenticate points to $meta" || fail "no WWW-Authenticate resource_metadata header"
case "$meta" in "$site"/*) ;; "") ;; *) fail "resource_metadata is not on $site";; esac

for path in "${meta#"$site"}" /.well-known/oauth-protected-resource /.well-known/oauth-authorization-server; do
    [ -z "$path" ] && continue
    code="$(curl -sS -o "$body" -D "$hdr" -w '%{http_code}' --max-time 30 "$site$path" || echo 000)"
    echo "--- GET $path: HTTP $code $(grep -i '^content-type:' "$hdr" | tr -d '\r')"
    head -c 400 "$body"; echo
    if [ "$code" = 200 ] && jq -e . "$body" > /dev/null 2>&1; then ok "$path is JSON"; else fail "$path should answer 200 with JSON"; fi
done
jq -e '.registration_endpoint and .authorization_endpoint and .token_endpoint' "$body" > /dev/null 2>&1 \
    && ok "authorization server lists sign-in, token and registration addresses" || fail "authorization server metadata is incomplete"

# The Authorization header must reach PHP (some Apache setups drop it), or API keys
# cannot work. A made-up key must get the "not valid" answer, not the plain sign-in one.
code="$(curl -sS -o "$body" -w '%{http_code}' --max-time 30 -X POST "$site/mcp/owner" \
    -H 'Authorization: Bearer obk_checkcheckcheckcheckcheckcheckcheckcheckcheckche' \
    -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
    -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' || echo 000)"
echo "--- POST /mcp/owner with a made-up API key: HTTP $code"
head -c 300 "$body"; echo
grep -q 'invalid_token' "$body" && ok "the Authorization header reaches the site" || fail "the Authorization header does not reach the site (API keys cannot work)"

rm -f "$hdr" "$body"
exit $bad
