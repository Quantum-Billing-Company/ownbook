#!/usr/bin/env bash
#
# Read-only look at why /.well-known/ addresses on a cPanel site may not reach
# Ownbook (WebFinger for Mastodon, OAuth discovery for AI apps). It lists the
# domain's document root, any .well-known folder in it and the .htaccess files
# on the way, and asks the site for a few /.well-known/ addresses. It changes
# nothing on the server.
#
#   scripts/check-well-known.sh
#
# Uses the same variables as deploy-cpanel.sh: CPANEL_HOST, CPANEL_USER,
# CPANEL_TOKEN, SITE_DIR, SITE_URL.
set -u
for v in CPANEL_HOST CPANEL_USER CPANEL_TOKEN SITE_DIR SITE_URL; do
    [ -n "${!v:-}" ] || { echo "check-well-known: $v is not set"; exit 0; }
done
api="https://$CPANEL_HOST:2083"
auth="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"
site="${SITE_DIR%/}"
url="${SITE_URL%/}"
host="${url#https://}"; host="${host%%/*}"

uapi() { curl -sS --max-time 30 -H "$auth" "$api/execute/$1/$2" "${@:3}"; }
list() { # list <dir>
    echo "--- files in ${1/#$site/<site>}"
    uapi Fileman list_files -G --data-urlencode dir="$1" --data-urlencode show_hidden=1 \
        | jq -r '(.errors // [])[], (.data // [])[] | if type == "object" then "\(.type)\t\(.file)" else . end' | head -60
}
show() { # show <dir> <file>
    echo "--- ${1/#$site/<site>}/$2"
    uapi Fileman get_file_content -G --data-urlencode dir="$1" --data-urlencode file="$2" \
        | jq -r '.data.content // (.errors | tostring)' | head -80
}

root="$(uapi DomainInfo single_domain_data -G --data-urlencode domain="$host" | jq -r '.data.documentroot // empty')"
echo "Document root of $host: ${root/#$site/<site>}"
[ -n "$root" ] || root="$site"

list "$root"
show "$root" .htaccess
list "$root/.well-known"
show "$root/.well-known" .htaccess
if [ "$root" != "$site/public" ]; then
    list "$site/public/.well-known"
fi
parent="$(dirname "$root")"
show "$parent" .htaccess

probe() { # probe <path>
    code="$(curl -sS -o /tmp/wk.body -D /tmp/wk.hdr -w '%{http_code}' --max-time 30 "$url$1" || echo 000)"
    echo "--- GET $1: HTTP $code"
    grep -i '^content-type:\|^server:\|^x-powered-by:\|^location:\|^x-litespeed\|^set-cookie: [a-z_]*session' /tmp/wk.hdr | tr -d '\r' | sed 's/=.*/=.../'
    head -c 160 /tmp/wk.body | tr '\n' ' '; echo
}
for path in "/.well-known/webfinger?resource=acct:check@$host" /.well-known/nodeinfo /.well-known/host-meta \
    /.well-known/oauth-protected-resource /.well-known/acme-challenge/ /.well-known/ /.well-known \
    /public/.well-known/oauth-protected-resource /index.php/.well-known/oauth-protected-resource \
    /.Well-Known/oauth-protected-resource /%2Ewell-known/oauth-protected-resource \
    /ownbook-no-such-page /up; do
    probe "$path"
done

# Does the host serve a plain file from the document root's .well-known folder?
# Writes a small test file, asks for it, and removes it again.
if [ -n "$root" ]; then
    uapi Fileman save_file_content --data-urlencode dir="$root/.well-known" --data-urlencode file=ownbook-test \
        --data-urlencode content='{"ownbook":"test"}' | jq -c '{status, errors}'
    probe /.well-known/ownbook-test
    probe "/.well-known/ownbook-test?resource=acct:x@$host"
    curl -sS --max-time 30 -H "$auth" -G "$api/json-api/cpanel" \
        --data-urlencode cpanel_jsonapi_user="$CPANEL_USER" --data-urlencode cpanel_jsonapi_apiversion=2 \
        --data-urlencode cpanel_jsonapi_module=Fileman --data-urlencode cpanel_jsonapi_func=fileop \
        --data-urlencode op=unlink --data-urlencode sourcefiles="$root/.well-known/ownbook-test" \
        --data-urlencode doubledecode=0 | jq -c '.cpanelresult.data // .cpanelresult.error'
    probe /.well-known/ownbook-test
fi
exit 0
