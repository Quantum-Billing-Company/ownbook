#!/usr/bin/env bash
#
# Read-only look at why /.well-known/ addresses on a cPanel site may not reach
# Ownbook (WebFinger for Mastodon, OAuth discovery for AI apps). It lists the
# domain's document root, any .well-known folder in it and the .htaccess files
# on the way, and asks the site for a few /.well-known/ addresses. It changes
# nothing on the server.
#
# Found on faceprintlab.com (Dec 29): the host skips the site's own .htaccess rules for
# any path inside a .well-known folder and answers with its own 404 page. A .htaccess
# inside the document root's .well-known folder is read, though (see below).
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

# faceprintlab.com (Dec 29): the host reads a .htaccess in the document root's
# .well-known folder, but not the site's own rules, for /.well-known/ addresses. This one
# sends them to Ownbook and leaves the SSL checks alone. With WELL_KNOWN_HTACCESS=ensure
# it is written when missing; a different existing file is never replaced.
if [ -n "$root" ] && [ "${WELL_KNOWN_HTACCESS:-}" = ensure ]; then
    rules="$(cat "$(dirname "$0")/../deploy/well-known.htaccess")"
    current="$(uapi Fileman get_file_content -G --data-urlencode dir="$root/.well-known" --data-urlencode file=.htaccess | jq -r '.data.content // empty')"
    if [ -z "$current" ]; then
        echo "--- writing <root>/.well-known/.htaccess"
        uapi Fileman save_file_content --data-urlencode dir="$root/.well-known" --data-urlencode file=.htaccess \
            --data-urlencode content="$rules" | jq -c '{status, errors}'
    elif [ "$current" != "$rules" ]; then
        echo "--- <root>/.well-known/.htaccess exists with other rules; left as it is"
    else
        echo "--- <root>/.well-known/.htaccess is in place"
    fi
fi
probe "/.well-known/webfinger?resource=$url/ap/actor"
probe /.well-known/nodeinfo
probe /.well-known/oauth-protected-resource/mcp/owner
probe /.well-known/acme-challenge/
exit 0
