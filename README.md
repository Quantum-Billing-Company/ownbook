# Ownbook

Your own social site, run by your AI.

Ownbook is a personal social site that you host yourself, on ordinary shared PHP
hosting, like WordPress. It looks and works like a Facebook profile: posts with
photos, videos, audio, files and long articles, plus comments, reactions and shares.

What makes it different is that AI assistants are first-class users:

- **You run it through your own AI.** Claude, ChatGPT or any app that supports MCP
  connects to your site as its owner. Ask it to post, write a page, answer comments,
  sort posts into categories and hashtags, or moderate.
- **Visitors use their AI too.** A visitor's assistant can read, like, comment and share
  with no account on your site. People who want one can still join as members.
- **Every page works with browser assistants** (WebMCP), so an assistant built into the
  browser finds the same tools.

Each person runs their own copy. There is no central server and no feed owned by
someone else.

Website: [quantum-billing-company.github.io/ownbook](https://quantum-billing-company.github.io/ownbook/)

## Contents

- [Requirements](#requirements)
- [Install](#install)
- [Update](#update)
- [How Ownbook uses shared hosting](#how-ownbook-uses-shared-hosting)
- [Connect your AI assistant](#connect-your-ai-assistant)
- [Daily use](#daily-use)
- [Two-factor sign-in and members](#two-factor-sign-in-and-members)
- [Uploads](#uploads)
- [Reader app and QR code](#reader-app-and-qr-code)
- [Facebook](#facebook)
- [Email](#email)
- [Languages](#languages)
- [Mastodon and the fediverse](#mastodon-and-the-fediverse)
- [Build a release from source](#build-a-release-from-source)
- [Development](#development)
- [Changes](#changes)
- [Security](#security)

## Requirements

- PHP 8.5 or newer with `pdo_mysql` (or `pdo_sqlite`), `openssl`, `mbstring`,
  `fileinfo`, `tokenizer`, `xml`, `ctype` and `json`
- `zip` for one-click updates, `curl` for link previews and copying pictures from
  links, `gd` to shrink big photos and remove their location data
- MySQL or MariaDB (SQLite also works)
- Apache or LiteSpeed with `mod_rewrite`, which is what most shared hosting has
- HTTPS on your domain, because AI apps only connect to https sites

No terminal, SSH, Composer, Node or cron job is needed on the host.

## Install

1. In your hosting panel, create an empty MySQL database and a user for it.
2. Download [ownbook.zip](https://quantum-billing-company.github.io/ownbook/download/ownbook.zip)
   (a direct link to the latest build of `main`, ready to install), upload it to your hosting and extract it. You get a folder named `ownbook`.
   - Best: point your domain or subdomain at `ownbook/public`.
   - If you can't change where it points, move everything inside `ownbook` into the
     domain's folder (for example `public_html`), including the hidden `.htaccess`
     files. They send every request into `public/` and keep everything else private.
   - Install it at the root of a domain or subdomain, not in a sub-folder, so AI apps
     can find the sign-in settings.
3. Open your domain in a browser. The installer opens.
4. Fill in the site name, the database details, your owner account and how to send
   email, then press Install.
5. Sign in at `https://your-site/login`. The first time, you set up two-factor sign-in
   with an authenticator app on your phone.

The installer locks itself after it runs. To run it again, delete
`shared/storage/installed`.

## Update

Your posts, uploads and settings live in `shared/` and `public/uploads/`, which an
update never touches.

1. Download the new `ownbook-<version>.zip`.
2. In the dashboard, open **Updates** and give it the zip. If the zip is bigger than
   your host's upload limit, put it in `shared/updates/` with FTP or the file manager
   and pick it from the list instead.
3. Ownbook unpacks the new version next to the running one and checks every file
   against its checksum list. Press **Install version …**.
4. The site goes into maintenance mode for a moment, the database tables are updated,
   the caches are rebuilt and the site switches to the new version. If the update fails
   or the site does not answer afterwards, it switches back by itself.

The running version and the one before it are kept on the server. Database changes are
never undone, so each new version's migrations are written to work with the version
before it. Each update is logged in `shared/storage/logs/update.log`.

## How Ownbook uses shared hosting

Shared hosting usually means FTP, a file manager, a database and PHP, with no terminal,
no long-running processes and a limit on database connections. Ownbook is built around
that, using the same approach as the single-archive deployment of
[Xoope](https://github.com/codejq/xoope-accounting).

### Code and data are kept apart

```
ownbook/
├── .htaccess                   sends every request into public/
├── public/                     the only folder the web can reach
│   ├── index.php               reads .ownbook-release.php and loads that release
│   ├── .ownbook-release.php    points at the running release (hidden from the web)
│   ├── install/                the web installer
│   └── uploads/                your pictures, videos and audio (scripts can't run here)
├── releases/
│   └── 0.1.0/                  one complete version: code and vendor/, never edited
│       ├── SHA256SUMS          the checksum of every file
│       └── PUBLIC_MANIFEST     which files belong in public/
└── shared/                     kept across every update
    ├── .env                    settings written by the installer
    ├── storage/                sessions, cache, logs, sign-in keys, private files
    ├── database/               the SQLite file, if you chose SQLite
    └── updates/                zips waiting to be installed
```

A release is never changed after it is unpacked. An update adds a new folder in
`releases/`, and switching versions only rewrites the small pointer file. The code
finds `shared/` by itself (`app/Support/ReleaseLayout.php`), so nothing has to be
configured.

### Composer runs before the zip is made, not on the host

The release zip already holds `vendor/`. It is built with production packages only and
an authoritative class map, and the tests, docs and CI files inside packages are
removed. That keeps the zip at about 14 MB and makes class loading fast, with no
Composer on the server.

### Migrations run from PHP

Many shared hosts switch off `exec()`, so neither the installer nor the updater calls
the command line. They boot the app inside the web request and run `migrate --force`
directly. The updater does this from the new release's own `deploy/activate.php`,
reached through `public/index.php` before the old code loads, with a one-time token
that only the signed-in owner gets. Migrations are forward-only: a failed update
restores the code, not the database.

### Caching

- **Settings, routes, views and events are cached** (`optimize`) at install and after
  every update, so each request reads a handful of files instead of dozens. After you
  edit `shared/.env` by hand, press **Rebuild caches** on the Updates page.
- **The cache store is files** (`CACHE_STORE=file`), not the database, so a cache hit
  costs no database query on hosts that limit connections. Sessions stay in the
  database.
- **PHP's opcache** is cleared for the files an update replaces.
- **Browsers keep static files**: pictures, videos and audio for 30 days, scripts and styles
  for 7. Script addresses carry the version (`?v=0.1.0`), so an update is picked up at
  once.

### Nothing runs in the background

Email is sent during the request (the `sync` queue), so no cron job or worker is
needed. Posts for fediverse followers go out right after a page has been sent to its
visitor (see [Mastodon and the fediverse](#mastodon-and-the-fediverse)). Sorting posts into categories runs from your AI assistant on a schedule you set
there.

## Connect your AI assistant

- **Owner connector:** `https://your-site/mcp/owner`. Your assistant gets full control
  of the site. Let it in one of two ways:
  - **API key** (easiest): in the dashboard, **Connect your AI assistant**, make a key
    (named, optional expiry, shown once). In Claude: Settings, Connectors, Add custom
    connector, paste the URL, choose **API key** as the sign-in method, paste the key,
    keep **Send as: Authorization: Bearer**. For Claude Code:
    `claude mcp add --transport http ownbook https://your-site/mcp/owner --header "Authorization: Bearer obk_..."`.
    The dashboard shows ready-to-copy setups for Cursor, VS Code and other apps, lists
    your keys with when each was last used, and revokes them.
  - **Sign in (OAuth)**: add the URL as a custom connector and sign in with your owner
    account and the code from your phone.
- **Public connector:** `https://your-site/mcp`. Share it with visitors, so their
  assistant can read, comment, like and share with no account.
- **Browser assistants (WebMCP):** every page offers the public tools through
  `navigator.modelContext`. While you are signed in as the owner, the owner tools
  work too, through `/webmcp/owner` and your session.

You can see and remove connected apps in the dashboard.

## Daily use

- Ask your AI to post, add a photo, write a page or answer comments.
- Give your AI app a scheduled task such as: "Every morning, check my site for
  uncategorized posts, give each one a category and hashtags, and list comments
  waiting for approval."
- Sign in at `https://your-site/login` for the dashboard: settings, moderation,
  members, connected apps and updates.
- Post from the dashboard or the home page: upload a video, paste pictures, links, YouTube, Vimeo,
  SoundCloud and other players, record audio, attach PDFs and documents, or switch to
  Article for a long post with headings, pictures and videos.
- Write pages (About us, Privacy policy...) under **Pages** on the dashboard, and choose
  whether each one is linked in the header, the sidebar or the footer.
- Delete things you own from the site while signed in: **Delete post** under a post
  (its comments, likes and uploaded files go with it), **Remove a picture or file** on
  a post's own page, **Delete page** on a page, and **Delete** under any comment or in
  the dashboard's moderation list. Each one asks you to confirm first. Your AI can do
  the same with `delete_post`, `delete_page`, `update_post` (`remove_attachment_ids`)
  and `moderate_comment` (`delete`).
- Pin posts to the top of the sidebar with **Pin to sidebar** under a post. Unpin them
  with **✕ Unpin** on the post in the sidebar or under the post, reorder them in the
  dashboard's **Pinned posts** box, or ask your AI (`pin_post`).
- Your profile card tops the sidebar: picture and name (Account page), and, when you
  fill them in, an About text and social links (dashboard, **Your profile in the
  sidebar**). Your AI can change all of it with `update_profile`. The About text is
  also its own page at `/p/about`.
- Drafts and posts set for later are listed in the dashboard under **Drafts and
  scheduled posts**, with Publish and Delete. Under a live post, **Move to drafts**
  hides it again.
- Upload a site icon in the dashboard: it becomes the browser tab icon and shows next to
  the site name. Without one, the Ownbook "O" is used.
- Change your name on the Account page (it shows on your posts and comments), or ask
  your AI (`site_settings` with `owner_name`). Members change theirs there too.
- Posts take reactions like Facebook's: Like, Love, Care, Haha, Wow, Sad and Angry.
  Hover over **Like** (or long-press it on a phone, or tab to it) to pick one; one
  reaction per person, and picking it again removes it. Each post shows its top three
  reactions and the total. Click that total to see who reacted with what. Visitors'
  assistants react with the `like` tool (`reaction`: `love`, `haha`...).
- See how posts are doing in the dashboard's **Post stats** box: views, reactions and
  comments for the last 7 days, 30 days, 12 months or all time, views per day, and the
  most viewed, most reacted and most commented posts. Under each post you (and only you)
  see its views. Ask your AI too: "Which posts did people like this week?" (`post_stats`).
  Views are counted on your own server: one view per person per post each day; search
  engines, link previews, feed readers and your own visits don't count. No cookies, no
  trackers, nothing sent anywhere.
- Pick the site's font (Zain, Cairo, Noto Kufi Arabic or the device's own), base text
  size and line height in the dashboard under **Settings**, **Look**. There you can also hide the
  "Want a site like this?" box in the sidebar.
- Choose the site's language and text direction in the dashboard (see
  [Languages](#languages)), or ask your AI (`site_settings` with `site_locale` and
  `text_direction`).

## Two-factor sign-in and members

Every account signs in with a password and a 6-digit code from an authenticator app.
The first sign-in shows a QR code to scan, then 8 recovery codes. Each one signs you in
once if you lose your phone. New codes are on the Account page.

Visitors can comment under a post without an account. With **Allow anonymous
comments** on (the dashboard's Settings), the name and email are optional; with it off,
an email is needed and the comment appears once they open the link sent to it.
**Hold comments without a confirmed email** keeps anonymous comments for your approval.

People can join at `https://your-site/register` with their name and email (the setting
**Let people join with their name and email**). They choose a
password, set up two-factor sign-in, and can then comment and like on the website.
Members can delete their own comments.
Switch joining off in the dashboard settings, and block, unblock or remove members
there.

## Uploads

Pictures up to 10 MB (10 per post), audio up to 25 MB, files up to 20 MB (PDF, Office,
OpenDocument, text, CSV, EPUB). Your host's `upload_max_filesize` and `post_max_size`
may be lower; the dashboard shows the host's limit.

**Video** can be up to 4 GB (one per post: MP4, MOV or WebM). The browser sends it in
pieces of up to 8 MB, always under the host's limits, before the post itself. After a
lost connection, or when you pick the same file again within 2 days, it goes on where it
stopped. The web server sends the video to visitors directly, so it starts at once, they
can jump to any point, and only the part they watch is downloaded. Location and device
details are removed from MP4 and MOV files.

Videos are not converted, because shared hosting has no tool for it: everyone gets the
file you uploaded, in one quality. MP4 with H.264 plays everywhere; the composer warns you
when your browser can't play the file (iPhone "High Efficiency" videos, for example).
Videos count toward your host's disk space and traffic. YouTube, Vimeo and other links
still show with their own player.

## Reader app and QR code

**Ownbook Reader** is a free Android app (package `com.quantumbilling.ownbook`, by
Quantum Billing; code in Quantum-Billing-Company/ownbook-app) that reads Ownbook sites,
and any RSS feed, in one place and offline. Its suggested sites come from
Quantum-Billing-Company/ownbook-feed (`feeds.json`).

Every Ownbook site helps visitors find it:

- **`/app`**: "Read this site in the app", with a QR code, the Google Play badge, an
  "Open in the app" button (`ownbook://add?feed=<this site's feed>`) and the feed address.
- **Sidebar card** with the same QR code and badge, and **footer links** "Get the app" and
  "Get your own free site".
- **`/get-ownbook`**: "Want a site like this? It's free.", a short guide to getting
  Ownbook (what you need, four steps, download and install links).

The QR code holds the `/app` address. A phone camera opens that page; the app's scanner
opens it too and finds the feed from the page's `<link rel="alternate">`.

The badge links to `https://play.google.com/store/apps/details?id=com.quantumbilling.ownbook`.
To use another address, set `OWNBOOK_READER_PLAY_URL` in `.env`. Code:
`App\Support\ReaderApp`, views `site/reader-app`, `site/get-ownbook`, `site/_play_badge`.

### Joining the app's list of sites

A new site can ask to be in the app's list of suggested sites. The installer has a box
**Ask to list my site in the Ownbook Reader app** (off by default), and the dashboard has
an **Ownbook Reader list** box with **Ask to join the list** / **Ask to leave the list**.
Nothing is listed until the owner of ownbook-feed approves it, and no Ownbook install
holds a GitHub key:

1. The site saves a one-time proof for 10 minutes and sends its address to the directory
   hub, `POST https://faceprintlab.com/api/directory/join` (only the site's address and
   Ownbook version; the hub reads the title and description from the site's feed).
2. The hub fetches `<site>/api/directory/proof/<token>` (so only the site itself, or its
   owner, can ask for it) and `<site>/feed` (it must say `<generator>Ownbook</generator>`),
   then keeps the request. Only https sites, public addresses (`SafeFetcher`), 6 requests
   an hour per address, 200 a day in all.
3. `GET https://faceprintlab.com/api/directory/requests` lists the checked requests. The
   workflow `join-requests.yml` in ownbook-feed reads it every 6 hours, reads each feed
   again and opens one pull request per site. **Merging** it lists the site (or takes it
   off); **closing** it turns the request down for 30 days.

The hub is the site whose `APP_URL` has the host of `OWNBOOK_DIRECTORY_HUB` (default
`https://faceprintlab.com`); its dashboard shows the requests with a Remove button. The
dashboard of every other site reads `feeds.json` (`OWNBOOK_DIRECTORY_LIST`, kept for 6
hours) to show whether the site is listed. Code: `App\Support\Directory`,
`DirectoryController`, table `directory_requests` (used on the hub only).

## Facebook

- Paste a Facebook post into the box on the dashboard: its text, line breaks, emoji
  and pictures are copied. (Facebook draws emoji as small pictures; Ownbook turns them
  back into emoji characters.)
- The Chrome extension ([Chrome Web Store](https://chromewebstore.google.com/detail/mkpgneekkcickjbkghlakhbjcnngekde),
  [ownbook-extension.zip](https://quantum-billing-company.github.io/ownbook/download/ownbook-extension.zip),
  or the `browser-extension` folder here), called Ownbook Post Copier since 1.1.0,
  copies the posts you wrote yourself on Facebook, X, Instagram and Threads, and can
  check for new ones every so often while Chrome is open.
  1. In the dashboard, under Ownbook Post Copier, press Make a key and copy it.
  2. Open `chrome://extensions`, turn on Developer mode, press Load unpacked and
     choose the unzipped extension folder.
  3. Open the extension. Under Your site, enter your site address and the key, and
     press Test connection. On the Facebook, X, Instagram or Threads tab, enter your
     profile address and press Save.
  4. Open that profile and press Copy from this tab, or choose how often to copy new
     posts automatically.
- Facebook and Instagram videos are shown with their own player, not copied. Posts from
  X, Instagram and Threads keep their date.
- These sites change their page layout often; if the extension finds no posts, it may
  need an update.

## Email

Visitors who leave an email get a link that confirms them and reserves their name.
Choose `sendmail` (most shared hosts) or SMTP in the installer. With `log`, no email is
sent and messages are written to `shared/storage/logs/mail.log` instead. To change it
later, edit the `MAIL_` lines in `shared/.env`, then press **Rebuild caches** on the
Updates page.

## Languages

The site, dashboard, installer and emails come in 12 languages: English, Arabic,
Simplified Chinese, Hindi, Spanish, French, Bengali, Portuguese, Russian, Urdu,
Indonesian and Filipino.

- **Site language**: the installer asks for it first, and you can change it any time in
  the dashboard (**Settings**, **Language**). Visitors see this language.
- **Text direction**: Arabic and Urdu are shown right to left, the others left to right.
  **Text direction** in the same place lets you force right to left or left to right.
- **Visitors** can pick another language from the 🌐 menu in the top bar (also in the
  sidebar and the footer). The
  site remembers it in a cookie (`ob_lang`) for a year.
- Posts, comments and pages are shown as written. Text in another script lines up by
  itself (`dir="auto"`).
- The connections for AI assistants (`/mcp`, `/mcp/owner`) stay in English.

**The translations are machine translations.** They were written by an AI and have not
been checked by native speakers yet. Corrections are welcome: each language is one file,
`lang/<code>.json` (English text on the left, the translation on the right), plus
`lang/<code>/validation.php` for form errors. Plural texts such as
`":count comment|:count comments"` need the number of forms the language uses (Chinese and
Indonesian 1, Russian 3, Arabic 6, the others 2), separated by `|`.
`php tests/translations.php` checks that every file is complete.

## Mastodon and the fediverse

People on Mastodon, Threads and other fediverse apps (anything that speaks ActivityPub,
including other Ownbook sites) can follow your site and see your new posts in their own
feeds. It is on by default; turn it off, or change your user name, in the dashboard under
**Mastodon and the fediverse**. The AI tool `site_settings` changes the same settings.

- **Your address** is `@name@your-site`, for example `@sara@example.com`. People
  search for it in their app and press Follow. The sidebar shows it, with a box where a
  visitor types their own server (for example `mastodon.social`) to follow from there.
- **What followers get**: posts that become visible from now on, including scheduled
  ones when their time comes. Edits and deletions reach them too. Posts that were already
  on the site, and posts dated more than two days back (such as old Facebook posts copied
  by the extension), are never sent, so followers are not flooded with old posts.
  Long articles go as their title, the first lines and a link to the site.
- **Who follows you** is listed in the dashboard, where you can remove someone. The list
  is not shown to anyone else; the site only tells other servers how many there are.
- **Replies, likes and boosts** from the fediverse are not shown on the site yet.
- **No cron needed**: deliveries wait in the `ap_deliveries` table and go out after a
  page has been answered (PHP-FPM and LiteSpeed answer the visitor first). A failed
  delivery is tried again over about two days. A site with no visits sends nothing until
  the next visit; a follow arriving counts as a visit.
- The site's signing key is made on first use and kept in
  `storage/app/activitypub/` (`shared/storage/...` on a release install). Keep it in
  your backups; with a new key, followers' servers fetch the new one by themselves.

**Some hosts keep `/.well-known/` for themselves.** Fediverse apps find
`@name@your-site` through `https://your-site/.well-known/webfinger`, and AI apps find the
owner sign-in through `/.well-known/oauth-...`. Some shared hosts (HostGator, for one)
skip the site's own `.htaccess` rules for any address inside a `.well-known` folder and
answer with their own "page not found". The dashboard's **Check that Mastodon can find
this site** button tells you. The fix is one more `.htaccess` file, inside the
`.well-known` folder of the folder your domain points at (show hidden files in your
host's file manager; the folder usually exists already, for SSL):

- your domain points at the `ownbook` folder (the one with `public/` inside): copy
  [`deploy/well-known.htaccess`](deploy/well-known.htaccess) there as
  `.well-known/.htaccess`;
- your domain points at `ownbook/public`: use the same file, but change
  `/public/index.php` to `/index.php`.

It leaves `/.well-known/acme-challenge/` (SSL certificates) as it is. If your host still
answers with its own page, ask it to let those addresses reach your site. If the domain
uses Cloudflare, a redirect rule also works: send `/.well-known/webfinger` (keeping the
query string) to `/ap/webfinger`, and `/.well-known/nodeinfo` to `/ap/nodeinfo`. Mastodon
follows redirects there.

Addresses the site answers: `/.well-known/webfinger` (also `/ap/webfinger`),
`/.well-known/nodeinfo`, `/nodeinfo/2.1`, `/.well-known/host-meta`, the profile
`/ap/actor` (also the home page when asked for `application/activity+json`), its inbox
`/ap/actor/inbox` and the shared inbox `/ap/inbox` (HTTP signatures required), the
outbox, followers and following collections, and each post at `/ap/posts/{id}` (also its
page address). `php tests/activitypub.php` checks follows, signatures and deliveries
against a pretend server.

## Build a release from source

You need git, PHP 8.5, Composer, `zip` and `sha256sum`.

```bash
git clone https://github.com/Quantum-Billing-Company/ownbook.git
cd ownbook
scripts/build-release.sh
```

`dist/` then holds `ownbook-<version>.zip`, its `.sha256` file and
`ownbook-extension-<version>.zip`. The version comes from the `VERSION` file. Pushing
a tag such as `v0.1.0` that matches `VERSION` makes GitHub Actions build the zips and
attach them to a GitHub release.

### Automatic deploys to faceprintlab.com and general-opinion.sa

Every push to `main` that passes CI is built and installed on
[faceprintlab.com](https://faceprintlab.com) and
[general-opinion.sa](https://general-opinion.sa) by the `deploy` job in
`.github/workflows/ci.yml`. It builds a zip with its own version (`VERSION` plus
the run number, such as `0.1.0-12`) and runs `scripts/deploy-cpanel.sh`, which
sends it through the cPanel API and switches the site the same way
**Dashboard > Updates** does: the release's `deploy/activate.php` checks every
file, runs the migrations and goes back to the previous version if the site does
not answer. Run the CI workflow by hand to deploy again.

Each site has its own repository secrets: the cPanel user, a cPanel API token and the
site folder on the server. A site whose token is not set is skipped with a warning.

| Site | Secrets |
| --- | --- |
| faceprintlab.com | `CPANEL_USER`, `CPANEL_TOKEN`, `DEPLOY_SITE_DIR` |
| general-opinion.sa | `GENERAL_OPINION_CPANEL_USER`, `GENERAL_OPINION_CPANEL_TOKEN`, `GENERAL_OPINION_DEPLOY_SITE_DIR` |

To add a site, add an entry to the job's `matrix` and its three secrets. The job only
updates a site that is already installed; the first install is done once with the web
installer. The sites share the code, not their posts, settings or accounts.

Step-by-step instructions for HostGator and other cPanel hosts, including the
first install and these automatic deploys, are on the website:
[Publish Ownbook on HostGator](https://quantum-billing-company.github.io/ownbook/hostgator.html).

## Development

A plain checkout runs like any Laravel app, with its own `.env` and `storage/`, and
updates the usual way (`git pull`, `composer install`, `php artisan migrate`):

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan passport:keys
php artisan serve
```

Then create the owner account with `php artisan tinker`:

```php
$u = App\Models\User::create(['name' => 'You', 'email' => 'you@example.com', 'password' => Hash::make('a-long-password')]);
$u->forceFill(['email_verified_at' => now(), 'is_owner' => true])->save();
touch(storage_path('installed'));
```

Built with Laravel 13, `laravel/mcp` for the MCP endpoints and `laravel/passport` for
the owner's OAuth sign-in. The project website is in `docs/`.

If you use the web installer on a local checkout, run the site with PHP's own server
from `public/` rather than `php artisan serve`, because `artisan serve` restarts when
the installer writes `.env` and cuts the install request off:

```bash
cd public && php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

### Run the CI checks locally

There is no test framework yet; `tests/*.php` are small scripts that print their
checks and fail CI if one fails. CI (`.github/workflows/ci.yml`) runs these steps on
PHP 8.5, and they are worth running before every push, because every push to `main`
that passes CI is deployed to the live sites:

```bash
composer validate --strict
composer audit --locked --no-dev
composer install --no-interaction --no-progress --prefer-dist
git ls-files -z '*.php' | xargs -0 -n 50 php -l > /dev/null
touch /tmp/ci.sqlite
DB_CONNECTION=sqlite DB_DATABASE=/tmp/ci.sqlite php artisan migrate --force --no-interaction
php artisan route:list > /dev/null
php artisan optimize && php artisan optimize:clear
for f in tests/*.php; do php "$f"; done   # small checks, no network
scripts/build-release.sh   # files must be committed: the zip is built from git
```

On Ubuntu, PHP 8.5 comes from `ppa:ondrej/php` (`php8.5-cli php8.5-mbstring
php8.5-sqlite3 php8.5-xml php8.5-zip php8.5-gd php8.5-curl php8.5-mysql`). To test
MySQL behaviour, `mariadb-server` from Ubuntu works; point `DB_CONNECTION=mysql` and the
`DB_` lines at a test database.

## Changes

### 2027-01-02 (edit a post from the site)

- Posts have an **Edit** button next to **Delete post**, for the site owner only. It opens
  `/dashboard/posts/{post}/edit` (`ComposerController::edit` / `update`, view
  `site/edit-post.blade.php`): the text (Markdown posts) or the article editor (HTML
  posts, same editor as pages), the title, link, category, hashtags, comments on or off,
  and the pictures and files (tick to remove, or add more). Saving goes through
  `PostWriter::update`, so `posts.content_hash` is refreshed by the same `saving` hook.
  The date and the original-post address (`source_url`) are never changed. An emptied
  category takes the post out of its category so the daily sorting picks it up again.
- The row under a post now wraps on narrow screens, so the owner's buttons no longer make
  the page wider than a phone.

### 2027-01-02 (the same Facebook post copied twice)

- Facebook shows one post under different addresses on different visits (its `pfbid`
  links change, and a photo post can come as a photo address or a post address). The
  import knew posts only by address, so an old post could be copied again as new. Each
  post now also has a fingerprint of its words (`posts.content_hash`,
  `App\Support\ContentHash`: letters and digits only, 20 or more), filled for existing
  posts by the migration. The import answers "already here" when a post with the same
  words exists, including one the owner wrote on the site first. Short posts (under 20
  letters) are still known by address only, since they can honestly repeat.

### 2027-01-01 (second site)

- Each push to `main` is now also deployed to general-opinion.sa, next to faceprintlab.com.
  See [Automatic deploys](#automatic-deploys-to-faceprintlabcom-and-general-opinionsa).

### 2026-12-31 (page editor)

- Dashboard, **Pages**: write pages such as About us, Jobs, Privacy policy, Terms of service
  and Cookie policy in an editor with pictures, players and an **HTML** view. Tick where each
  one is linked: header, sidebar or footer. Move pages up or down; the links follow that order.
- Page HTML keeps layout elements and safe inline styles (`StyleAttribute`). Scripts, forms
  and outside frames are removed; a pasted YouTube or Vimeo frame becomes a player.
- `save_page` (owner AI tool) takes `body_format`, `show_in_sidebar` and `show_in_footer`.
- New sidebar section **Pages**, new columns `pages.body_format`, `show_in_sidebar` and
  `show_in_footer`, new test `tests/pages.php`. Existing pages stay as they are.

### 2026-12-31 (sidebar order)

- Dashboard, **Sidebar order**: move the sidebar's sections up or down, or go back to the
  default. Your AI can do it with `site_settings` (`sidebar_order`).
- **Topics** is now the second section by default, right after the profile.
- Each section is its own view in `resources/views/site/sidebar/`; new test
  `tests/sidebar.php`.

### 2026-12-31 (video uploads)

- **Video** button in the composer: upload an MP4, MOV or WebM of up to 4 GB. It is sent
  in small pieces that go on after a lost connection, so `upload_max_filesize` and
  `post_max_size` don't limit it. See [Uploads](#uploads).
- Visitors stream it from the site: it starts at once, they can jump to any point, one
  video plays at a time, and longer videos go on where each visitor stopped.
- Location and device details are removed from the file. A still picture is made by the
  browser while uploading.
- Videos are in the RSS feed, in fediverse posts and in the data search engines read.
- New columns `attachments.poster_path` and `attachments.duration`; new test
  `tests/video.php`.

### 2026-12-29 (Ownbook Post Copier)

- The Chrome extension is now **Ownbook Post Copier** (1.1.0). It copies from X,
  Instagram and Threads as well as Facebook, with each post's date; reposts and quotes
  link to the original. Its window has one tab per site. The dashboard card and the
  website use the new name.

### 2026-12-29 (Mastodon and the fediverse)

- Mastodon, Threads and other fediverse apps can follow the site (ActivityPub). New posts,
  edits and deletions reach followers; older posts and old imports are never sent. See
  [Mastodon and the fediverse](#mastodon-and-the-fediverse).
- Dashboard: **Mastodon and the fediverse** card (on/off, user name, followers, remove a
  follower, a check that Mastodon can find the site). Sidebar: a **Follow on Mastodon**
  card with the address and a "follow from your server" box. All 12 languages.
- `site_settings` (owner AI tool) takes `fediverse_enabled` and `fediverse_username`;
  `site_info` shows the fediverse address.
- New tables `ap_followers`, `ap_deliveries` and the column `posts.federated_at`.
- `deploy/well-known.htaccess`: for hosts that keep `/.well-known/` for themselves (see
  above). The faceprintlab.com deploy puts it in place when it is missing, and
  `scripts/check-well-known.sh` checks the `/.well-known/` addresses after each deploy.

### 2026-12-29 (deploys in order)

- An older CI run could finish after a newer one and put an older build back on the
  live site (0.1.0-39 replaced 0.1.0-41 and -42). Now the `deploy` and `website` jobs
  stop when main already has a newer commit, and `scripts/deploy-cpanel.sh` refuses to
  replace a newer build of the same version with an older one (`FORCE_DEPLOY=1` for a
  deliberate rollback).

### 2026-12-29 (Reader list)

- New sites can ask to join the Ownbook Reader app's list of sites: a box in the installer
  (off by default) and an **Ownbook Reader list** box in the dashboard (join, leave, and
  whether the site is listed now). See "Joining the app's list of sites". The request goes
  to faceprintlab.com, which checks it came from the site and lists it for the
  `join-requests.yml` workflow in ownbook-feed; that workflow opens a pull request, and
  the site is listed only when it is merged. No GitHub key is shipped.
- Migration `2026_12_29_020100_create_directory_requests_table`, `tests/directory.php`.

### 2026-12-29 (post stats)

- **Simple stats**: views and reactions per post, counted on the site itself
  (`App\Support\PostStats`). A view is a visit to a post's page, once per person per
  post per day. Not counted: the owner, drafts, browsers that only prefetch, and
  anything whose browser name doesn't start with `Mozilla/` or names a bot, preview
  fetcher, feed reader or script (`PostStats::isBot`).
- Privacy: no cookie, no IP address stored. To count a person once a day, `post_viewers`
  keeps a hash of day, post, IP and browser name mixed with the app key; rows older than
  yesterday are deleted (once a day, on the next view). Totals live in
  `posts.views_count` and `post_view_days` (post, day, views).
- Dashboard: **Post stats** box (period 7 days / 30 days / 12 months / all time, totals,
  views per day chart, posts sorted by views, reactions, comments or newest), works
  without JavaScript. "Views, last 30 days" in the Site box. Under each post the owner
  sees "👁 N views".
- Owner MCP: new `post_stats` tool (period, sort, limit, views per day); `get_post`
  returns `stats` and `list_posts` returns `views` for the owner only; `site_overview`
  has views for 7 days, 30 days and all time. Visitors' tools show no view counts.
- Migration `2026_12_29_000100_add_post_views` (SQLite and MySQL/MariaDB);
  `tests/post-stats.php`.

### 2026-12-29 (Zain, line height)

- Zain is the default font now (was Cairo). Sites that already saved a font keep it.
- **Line height** setting `line_height` (1, 1.5, 2, 2.5, 3 or 4; default 1.5) in
  Dashboard, Settings, Look and the `site_settings` MCP tool (`Fonts::LINE_HEIGHTS`).
- **Link to the original post**: posts copied from elsewhere (`source_url`, such as the
  Facebook post the extension copied) show "See the original post on Facebook" under the
  post, and "from Facebook" next to the date (`Post::sourceLink()`, which names the site
  and accepts only http(s) addresses). Setting `show_source_link`, on by default, in
  Dashboard, Settings, Look and `site_settings`.

### 2026-12-29 (look)

- **Language menu in the top bar** (`site/_lang_menu.blade.php`), because infinite
  scroll keeps the footer out of reach. The same menu is in the sidebar and the footer.
- **Fonts**: Cairo (default), Zain and Noto Kufi Arabic in `public/fonts/<key>/` (WOFF2,
  regular and bold, with their SIL Open Font License files), or the device's own font.
  `App\Support\Fonts` lists them; settings `site_font` and `font_size` (14 to 20 px,
  sets the root size so everything in `rem` scales). Only the chosen font is loaded
  (preloaded, `font-display: swap`). Dashboard **Settings, Look** has a preview of each.
  The `site_settings` MCP tool takes `site_font` and `font_size` too.
- **Sidebar**: a "Want a site like this? Get it here for free." box (setting
  `show_get_site_box`, on by default), and a links box with icons: home, RSS feed, Get
  the app, Powered by Ownbook, AI assistants address, language. The footer keeps its
  links; "Get your own free site" there now reads "Powered by Ownbook".
- **Select boxes** have their own style (rounded, chevron, focus ring), mirrored for right
  to left.

### 2026-12-28 (Facebook "See less")

- **Import.** Posts copied from Facebook no longer keep its "See less" button label
  (`App\Support\FacebookText`). It is cleaned on the site, so extensions that are
  already installed need no update.
- **Existing posts.** The migration `2026_12_28_000600_remove_see_less_from_facebook_posts`
  removes the label from posts already imported. The rest of the text and the post
  addresses stay the same. Checks: `tests/facebook-text.php`.

### 2026-12-28 (website and direct downloads)

- **Direct downloads.** The `website` job in CI builds the ready-to-install zip and the
  Chrome extension from every push to `main` and publishes them with the website:
  `download/ownbook.zip` (+ `.sha256`), `download/ownbook-extension.zip` and
  `download/latest.json`. GitHub Pages now deploys from GitHub Actions, not from `/docs`.
  Every "Download" link on the website, in the guide and here points there.
- **Website.** "Everything in Ownbook" on the home page: the website, the Chrome
  extension (Web Store), the Android app Ownbook Reader (Google Play) and the AI
  connection. Shorter menu with a Download button; the other pages are in the footer.
- **Easy guide.** `guide/` is now a four-step "Start here" page in English and Arabic,
  with the full guide and PDFs below it. The full guide starts with a short version
  box, and its PDFs are rebuilt.

### 2026-12-28 (guide)

- **The Ownbook guide** in English and Arabic, in `docs/guide/` (on the website as
  `guide/`): why own your social media, installing, daily use, the Chrome extension,
  connecting Claude with an API key, a daily Claude scheduled task that sorts posts, the
  Ownbook Reader app (including "This is my site"), and troubleshooting. Each language is
  one self-contained HTML file (pictures and fonts inside) plus a PDF.
- Sources are `docs/guide/src/<lang>.html` and `guide.css`, screenshots in
  `docs/guide/img/`, fonts (Inter, Noto Sans Arabic, OFL) in `docs/guide/fonts/`. Rebuild
  with `cd docs/guide/src && npm install && npm run build`. The PDF is printed chapter by
  chapter and joined, because printing the whole Arabic guide at once made Chromium drop
  Arabic letter joining on later pages.
- "Guide" link in the website's menu.

### 2026-12-28 (API keys)

- **Owner API keys** for `/mcp/owner` (`App\Models\ApiKey`, table `api_keys`): made in
  the dashboard (name, expiry: never, 30 days, 90 days or a year), shown once, stored as
  a keyed hash (HMAC with `APP_KEY`) with a short hint for the list, revocable, last use
  recorded. Keys start with `obk_`.
- `App\Http\Middleware\OwnerApiKey` runs before `auth:api` on `/mcp/owner`: a valid key
  signs the owner in for that request; a wrong, expired or revoked key gets a 401 with
  `invalid_token` and a plain message. OAuth tokens work as before.
- The dashboard's **Connect your AI assistant** box now explains both ways (API key
  first, then sign-in) and has copyable setups for Claude, Claude Code, Cursor/Windsurf,
  VS Code, any other app and curl, filled in with the new key right after it is made.
- `scripts/check-oauth.sh` (run by the deploy job after each deploy) checks the live
  site: the 401 and `WWW-Authenticate` header on `/mcp/owner`, the OAuth discovery
  addresses, and that the `Authorization` header reaches PHP (so API keys work).

### 2026-12-28 (reader app)

- **`/app` page, sidebar card and footer link** for the new Ownbook Reader Android app:
  QR code (holds the `/app` address), Google Play badge built from the package name
  `com.quantumbilling.ownbook` (`OWNBOOK_READER_PLAY_URL` overrides it), and an
  "Open in the app" button (`ownbook://add?feed=...`). See
  [Reader app and QR code](#reader-app-and-qr-code).
- **`/get-ownbook` page**: "Want a site like this? It's free." with a short guide.
- Both pages are in the sitemap and translated into all 12 languages.

### 2026-12-28 (reactions)

- **Reactions** on posts: Like, Love, Care, Haha, Wow, Sad, Angry (`App\Support\Reactions`,
  standard emoji). One per person; a new one replaces the old. Stored in the existing
  `likes` table (new `reaction` column, default `like`, so old likes are Likes); each
  post keeps `reaction_counts` (JSON) next to `likes_count` (the total), so feed pages
  need no extra queries. Migration `2026_12_28_000400_add_reactions` fills the counts
  for existing posts (tested on SQLite and MariaDB).
- **One code path**: `SocialService::react()` for the website (members and the owner),
  the visitor MCP tool `like` (new `reaction` argument; `action: unlike` removes it)
  and WebMCP. `toggleLike()` still works and means Like. Comments still take likes only.
- **Picker** on the Like button: opens on hover and keyboard focus (CSS), long-press on
  touch screens (`public/js/reactions.js`, signed-in users only). A plain click on
  **Like** likes, or removes whatever reaction you gave. After reacting you land back
  where you were (`#post-<id>`).
- **Who reacted**: the owner clicks a post's reaction total to open
  `/dashboard/posts/{post}/reactions`, with a tab per reaction.
- `get_post` / `list_posts` include `reactions` (counts per reaction). The dashboard
  setting is now **Allow reactions** (`likes_enabled`).
- Post cards no longer set `dir="auto"` on the whole card, only on the post's own
  text, so buttons follow the site's direction in Arabic and Urdu.

### 2026-12-28 (languages)

- **12 languages**: English plus Arabic, Simplified Chinese, Hindi, Spanish, French,
  Bengali, Portuguese, Russian, Urdu, Indonesian and Filipino (machine translated, see
  [Languages](#languages)). Interface text is wrapped in `__()` / `trans_choice()` and
  translated in `lang/<code>.json` (Laravel JSON files, English text as the key), with
  form errors in `lang/<code>/validation.php`.
- **Site language** is the `site_locale` setting (dashboard, installer, `site_settings`
  tool). **Text direction** is `text_direction` (`auto`, `rtl`, `ltr`); `auto` uses
  right to left for Arabic and Urdu. `App\Support\Locales` lists the languages and works
  out the direction.
- **Visitors' choice**: `/lang/{code}` sets the `ob_lang` cookie (menu in the footer).
  `App\Http\Middleware\SetLocale` (web routes) uses the cookie, else the site language,
  and sets Carbon's language for dates like "2 hours ago". Emails go out in the
  visitor's language (`Locales::forMail()`).
- **JavaScript text** (composer, infinite scroll) comes from `window.OB_T`, filled from
  `Locales::JS_STRINGS`.
- **Installer** asks for the language first (menu at the top, or the browser's language)
  and saves it as the site language. It reads the same `lang/*.json` files with its own
  `t()`.
- **Right to left**: the layout CSS uses logical properties, so it mirrors by itself;
  Arabic text uses Noto Sans Arabic or Segoe UI / Tahoma when installed. Addresses,
  code and email fields stay left to right.
- `tests/translations.php` checks that every language file is valid, complete, keeps the
  `:placeholders` and has the right number of plural forms.

### 2026-12-28 (RSS)

- **RSS** (`/feed`, `site/rss.blade.php`) now carries each whole post in
  `content:encoded` (CDATA): its pictures, the full text (Markdown or article HTML),
  players as links, the link card, audio, files and hashtags, all with full addresses
  (`Post::feedHtml()`). Each item also has a short `description`, `dc:creator`,
  categories and hashtags as `category`, and for pictures an `enclosure`,
  `media:thumbnail` and one `media:content` per picture with size and type. The channel
  has `language`, `atom:link rel="self"`, `lastBuildDate` and the site icon as `image`.
  `tests/seo.php` checks it is well-formed.

### 2026-12-28 (drafts)

- **Drafts**: the dashboard lists drafts and posts set to publish later
  (**Drafts and scheduled posts**, with a count), each with Publish (or Publish now)
  and Delete. Under each post the owner sees **Publish** on a draft or **Move to
  drafts** on a live one (`POST /dashboard/posts/{post}/publish`). The home page tells
  the owner how many drafts are waiting. Drafts show a red "Draft · only you can see it"
  label. `Post::scopeUnpublished()`, `isScheduled()`; `tests/drafts.php`. The owner's AI
  already had this: `list_posts` with `status: draft`, and `update_post` with
  `status: published`.

### 2026-12-28 (site icon)

- **Site icon**: upload it in the dashboard (**Site icon**) or with `update_profile`
  (`site_icon_url`, `remove_site_icon`). `Uploads::storeSiteIcon` makes square PNGs of
  32, 180 and 192 pixels (transparency kept), stored in the `site_icon` setting;
  `Setting::siteIcon()` gives them, or the default Ownbook "O" when none is set. The
  icon is the favicon and the apple-touch icon, and shows next to the site name in the
  header.

### 2026-12-28 (night)

- **Profile picture** for the owner and members (Account page, `POST`/`DELETE
  /account/avatar`, `users.avatar_path`, migration `2026_12_28_000300`).
  `Uploads::storeAvatar` crops to a 256px square JPEG, which also removes camera data
  and location. Shown on posts, comments (owner and members), the header and the
  sidebar.
- **Profile card** at the top of the sidebar: picture, name, About excerpt with a link,
  and social links as small round badges. The About part and the links are hidden when
  empty.
- **Social links**: `Setting::SOCIAL` lists the networks; `Setting::putSocialLinks()`
  cleans them (adds https://, turns a WhatsApp number into a wa.me link, refuses
  anything that isn't a web address) and stores JSON in the `social_links` setting.
- **About page**: the Page with slug `about` (`Page::about()`, `Page::saveAbout()`);
  saving empty text removes it.
- **Unpin from the sidebar**: the owner sees ✕ Unpin on each pinned post there.
- MCP tool `update_profile` (name, about, social_links, avatar_url, avatar_base64,
  remove_avatar). `tests/profile.php` checks links and the About page.
- **Infinite scroll** on the home, topic, hashtag and search pages (`public/js/feed.js`).
  The HTML still has real **Newer** / **Older** links (`?page=N`) with `rel="prev"` and
  `rel="next"`, so it works without JavaScript and search engines can reach every
  page. With JavaScript the links are hidden, the next page is added as you near the
  end, and the address bar follows the page you are reading (`history.replaceState`).
  Each page has its own canonical link and title ("Page 2"); search results are
  `noindex`; a page number past the end is a 404.
- **sitemap.xml** (home, posts, pages, topics, hashtags) and a generated
  **robots.txt** that points to it and keeps crawlers out of the dashboard, account and
  installer (`public/robots.txt` was removed so the route answers).
  `tests/seo.php` checks them.

### 2026-12-28 (evening)

- **Name**: the owner and members change their own name on the Account page
  (`POST /account/name`); members can't take a reserved name. The owner's AI can set it
  with `site_settings` `owner_name`.
- **Anonymous comments**: signed-out visitors get a comment form under each post
  (`GuestCommentController`, `POST /posts/{post}/guest-comments`, spam trap
  `ob_trap_c4`, 10 per 10 minutes). It goes through `SocialService::addVisitorComment`
  with `web => true`, so the same rules apply as for visitors' AI assistants. The
  dashboard shows **Allow anonymous comments**, stored as the opposite of
  `require_email_for_comments`.
- **Joining**: the setting reads "Let people join with their name and email (they
  confirm by an email link)"; the flow itself was already there and was checked end to
  end.
- **Pinned posts**: `posts.pinned_order` (migration `2026_12_28_000200`, tested on SQLite
  and MariaDB), `Post::pinAt()`, `unpin()`, `scopePinned()`; a Pinned card at the top of
  the sidebar; Pin/Unpin under posts and up, down and unpin in the dashboard
  (`POST /dashboard/posts/{post}/pin`); MCP tool `pin_post`. `tests/pinned-posts.php`
  checks the ordering.
- **Wider on big screens**: the page is 1320px wide from 1400px screens and 1560px from
  1800px screens (it was 1100px), with a wider sidebar. Phones are unchanged.

### 2026-12-28 (later)

- **Facebook share links** (`facebook.com/share/p/...`, `/share/v/`, `/share/r/`,
  `fb.watch`, also on `m.` and `web.` hosts) showed Facebook's "This Facebook post is no
  longer available", because Facebook's players don't accept them. `App\Support\FacebookLink`
  follows the link once when a post is saved (through `SafeFetcher`, which can now stop
  at the first redirect that matches) and stores the post's own address without
  tracking parts. This happens in the composer, its live preview, article embeds and
  the `fetch_link_preview` tool. Posts saved earlier are fixed the first time their page
  is opened (tried at most once a day).
- A Facebook link that can't be followed (for example the post isn't public and
  Facebook asks to log in) is shown as a plain link card, not a broken player. Every
  Facebook player has an "Open on Facebook" link under it.
- `tests/facebook-links.php` checks this without network; CI runs `tests/*.php`.

### 2026-12-28

- **Locked packages** updated (phpseclib 4.0.5, guzzle 8.9.1, carbon 3.17.0,
  commonmark 2.11.5, symfony translation/clock 8, nette/utils) so
  `composer audit --locked --no-dev` passes.
- **Join form**: the hidden spam-trap field is now `ob_trap_x7` (was `website`, which
  Chrome autofilled, so real people got "The website field must not be greater than
  0 characters"). A filled trap gets the normal "link is on its way" answer and no
  email; no error is shown. See `RegisterController::store`.
- **Emoji**: pasted Facebook emoji pictures become emoji characters in the composer
  (`public/js/composer.js`, `isEmojiImage`), in saved article HTML
  (`RichText::emojiImagesToText`) and in the Chrome extension (`readableText` in
  `browser-extension/content.js`). The migration
  `2026_12_28_000100_convert_tables_to_utf8mb4` converts a MySQL/MariaDB database and
  any table or column that is not utf8mb4 (older installs or a host default of utf8 or
  latin1); it does nothing on SQLite.
- **Line breaks**: Markdown posts and pages keep single line breaks (`soft_break` in
  `App\Support\Markdown`), the feed's short version keeps them
  (`Post::excerptWithLines`), and pending comments keep them on the dashboard.
- **Favicon**: `public/favicon.ico`, `favicon.svg` and `apple-touch-icon.png`, linked
  from the site layout and the installer.
- **Delete**: owner routes `DELETE /dashboard/posts/{post}`,
  `/dashboard/attachments/{attachment}`, `/dashboard/pages/{page}`, plus `delete` in
  dashboard moderation; `DELETE /comments/{comment}` for the owner or the member who
  wrote it (`Comment::canBeDeletedBy`). `Post::deleteWithEverything` and
  `Comment::deleteWithReplies` remove likes and replies too; the MCP tools
  `delete_post` and `moderate_comment` use them.
- `storage/installed` (the installer's lock file) is now in `.gitignore`.

## Security

- Two-factor sign-in for every account, with rate limits on sign-in.
- Uploaded files are checked by their content, given random names, and stored where
  scripts can't run.
- Link previews and copied pictures are fetched only from public addresses.
- Posts and comments are cleaned with Symfony's HTML sanitizer.
- Updates are checked file by file against SHA-256 checksums, refuse unsafe paths and
  links inside the zip, and need a one-time token that only the signed-in owner gets.

Please report security problems privately to the repository owners instead of opening
a public issue.
