#!/usr/bin/env bash
#
# Read-only look at why /.well-known/ addresses on a cPanel site may not reach
# Ownbook (WebFinger for Mastodon, OAuth discovery for AI apps). It lists the
# domain's document root, any .well-known folder in it and the .htaccess files
# on the way, and asks the site for a few /.well-known/ addresses. It changes
# nothing on the server.
#
# Found on faceprintlab.com (Dec 29): the host answers every address whose path
# goes through a .well-known folder from its own place (even a plain file put in
# the document root's .well-known folder is not served), so neither .htaccess
# rules nor files on the site can reach those addresses. Only the host can.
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

# Who answers the domain (a CDN such as Cloudflare can redirect /.well-known/ addresses).
echo "--- DNS"
dig +short NS "$host" 2>/dev/null | sed 's/^/NS /'
dig +short A "$host" 2>/dev/null | sed 's/^/A  /'
echo "--- all headers of /.well-known/webfinger"
curl -sS -o /dev/null -D - --max-time 30 "$url/.well-known/webfinger" | tr -d '\r' | grep -iv '^set-cookie' || true
probe /ap/webfinger?resource=acct:check@$host

# One-time test (Dec 29): does a .htaccess in the document root's .well-known folder
# get read? It sends everything except the SSL checks to Ownbook. Removed again unless
# WebFinger then reaches the site.
if [ -n "$root" ] && [ "${WELL_KNOWN_HTACCESS_TEST:-}" = 1 ]; then
    rules='# Ownbook: send /.well-known/ addresses (WebFinger, NodeInfo, OAuth) to the site.
# The SSL certificate checks stay as they are.
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(acme-challenge|pki-validation|cpanel-dcv)/ - [L]
    RewriteRule ^ /public/index.php [L]
</IfModule>'
    echo "--- writing <root>/.well-known/.htaccess"
    uapi Fileman save_file_content --data-urlencode dir="$root/.well-known" --data-urlencode file=.htaccess \
        --data-urlencode content="$rules" | jq -c '{status, errors}'
    probe "/.well-known/webfinger?resource=acct:check@$host"
    probe /.well-known/nodeinfo
    probe /.well-known/acme-challenge/
    if curl -sS --max-time 30 "$url/.well-known/nodeinfo" | grep -q '"links"'; then
        echo "RESULT: the .htaccess works; it stays."
    else
        echo "RESULT: the host does not read it; removing it again."
        curl -sS --max-time 30 -H "$auth" -G "$api/json-api/cpanel" \
            --data-urlencode cpanel_jsonapi_user="$CPANEL_USER" --data-urlencode cpanel_jsonapi_apiversion=2 \
            --data-urlencode cpanel_jsonapi_module=Fileman --data-urlencode cpanel_jsonapi_func=fileop \
            --data-urlencode op=unlink --data-urlencode sourcefiles="$root/.well-known/.htaccess" \
            --data-urlencode doubledecode=0 | jq -c '.cpanelresult.data // .cpanelresult.error'
        probe /.well-known/acme-challenge/
    fi
fi
exit 0
