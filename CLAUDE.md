# Notes for Claude

Ownbook is a self-hosted social site that the owner runs through their own AI
assistant over MCP. Read `README.md` first; its **Changes** section lists recent work.

## Stack and layout

- Laravel 13 on PHP 8.5, `laravel/mcp` (MCP servers in `app/Mcp`), `laravel/passport`
  (owner OAuth). SQLite or MySQL/MariaDB. Meant for ordinary shared hosting: no queue
  worker, no cron, no Node build step.
- `app/Support/PostWriter.php` creates and edits posts for the web composer, the owner
  MCP tools and the Facebook extension, so all three behave the same. Put post logic
  there, not in controllers or tools.
- `app/Support/RichText.php` cleans article HTML (Symfony HtmlSanitizer);
  `app/Support/Markdown.php` renders status posts and pages.
- Owner MCP tools: `app/Mcp/Tools/Owner`; public (visitor) tools: `app/Mcp/Tools/Public`.
  Web and MCP share model methods such as `Post::deleteWithEverything` and
  `Comment::deleteWithReplies`.
- Views are plain Blade in `resources/views` with inline CSS in
  `layouts/app.blade.php`. Composer JS is `public/js/composer.js` (no build step).
- `public/install/index.php` is a standalone web installer (no Laravel until it boots
  the app); it writes `.env` and the lock file `storage/installed`.
- `browser-extension/` is the Chrome extension (Ownbook Post Copier) that copies the
  owner's posts from Facebook, X, Instagram and Threads.
  Its own repo is Quantum-Billing-Company/ownbook-extension (Web Store files, tests, notes).
  Keep the extension files the same in both repos.
- `docs/` is the project website (GitHub Pages). `docs/guide/` is the user guide in
  English and Arabic: edit `src/en.html` and `src/ar.html` together, then rebuild the HTML
  and PDF files (`cd docs/guide/src && npm install && npm run build`) and commit them.

## Rules that matter

- Every push to `main` that passes CI is deployed to the owner's live sites
  (faceprintlab.com and general-opinion.sa) by the `deploy` job in `.github/workflows/ci.yml`. Run the CI
  checks locally first (README, "Run the CI checks locally"). There are no automated
  tests beyond the small scripts in `tests/` (CI runs them), so also try the change in a
  running copy.
- `scripts/build-release.sh` builds the zip from git, so new files must be committed
  before they reach a release or a deploy.
- Migrations must work on both SQLite and MySQL/MariaDB, and on hosts where the site's
  database user has limited rights.
- Text must keep emoji (utf8mb4) and line breaks. Facebook draws emoji as `<img alt>`
  pictures; keep the existing conversions to text when touching paste or import code.
- Facebook share links (`/share/p/`, `fb.watch`...) must be resolved with
  `App\Support\FacebookLink` before they reach `Embed`; `Embed::detect` returns null for
  them on purpose. Add a case to `tests/facebook-links.php` when changing link handling.
- The import (`Api\ImportController`) treats a post as already on the site when its
  `source_url` matches or when `posts.content_hash` matches (`App\Support\ContentHash`,
  set by the Post `saving` hook for every post). Facebook's pfbid addresses change
  between visits, so never rely on the address alone. From extension 1.1.2,
  background.js (`textKey`) uses the same rules; change both together.
  `tests/import-dedupe.php`.
- Visitor comments from the website and from AI assistants both go through
  `SocialService::addVisitorComment` (`web => true` for the site's own form). Keep one
  path so moderation and email confirmation stay the same.
- Pinned posts use `posts.pinned_order` (1 is the top). Change it only through
  `Post::pinAt()` / `unpin()`, which keep the numbers 1, 2, 3...
- The owner's profile card in the sidebar is built from `User::owner()` (picture via
  `avatar_path`), `Page::about()` (slug `about`) and `Setting::socialLinks()`. Save
  pictures only through `Uploads::storeAvatar` (re-encodes, strips location) and links
  only through `Setting::putSocialLinks` (validates them).
- Pages are Markdown or HTML (`pages.body_format`). Set the text only through
  `Page::setBody()` (cleans HTML with `RichText::cleanPage`, which allows more than articles:
  layout elements and the inline styles in `StyleAttribute`) and show it with `bodyHtml()`.
  Order with `Page::ordered()` / `move()`; `Page::linkedIn()` gives the header, sidebar and
  footer links. The About page (slug `about`) is also the profile text in the sidebar.
- Sidebar sections are listed in `Setting::SIDEBAR` (default order and names), one view each
  in `resources/views/site/sidebar/<key>.blade.php`. Read the order with
  `Setting::sidebarOrder()` and save it with `putSidebarOrder()`. Never rename a key: owners'
  saved orders use them.
- Favicon and header icon come from `Setting::siteIcon()` (custom upload or the
  default `public/favicon.*`). Don't hard-code `favicon.ico` in views.
- Feed pages must keep working without JavaScript: `#feed-posts .feed-page` blocks and
  the `#feed-pager` links are what `public/js/feed.js` reads, and what search engines
  follow. Keep those ids if you change `site/feed.blade.php`.
- The spam traps are `ob_trap_x7` (join form) and `ob_trap_c4` (comment form). Don't
  rename them to anything browsers autofill (website, url, company, phone...) and don't
  show an error when one is filled.
- Reactions (Like, Love, Care, Haha, Wow, Sad, Angry) live in the `likes` table
  (`reaction` column) with totals in `posts.likes_count` and `posts.reaction_counts`.
  Change them only through `SocialService::react()`, which recounts both; website and
  MCP use it alike.
- Post views are counted only by `App\Support\PostStats::recordView` (called from
  `SiteController::post`): once per person per post per day, never the owner or bots,
  no cookie, no IP stored (`post_viewers` holds a day-salted hash, pruned daily). Views
  are for the owner only; don't show them to visitors or in public MCP tools.
- `/mcp/owner` accepts OAuth (Passport) tokens and owner API keys (`obk_...`,
  `App\Models\ApiKey`, checked by `OwnerApiKey` middleware before `auth:api`). Never
  store or log a key in plain text; it is shown once. Both `.htaccess` files pass the
  `Authorization` header to PHP; keep those lines. `scripts/check-oauth.sh` checks the
  live site after each deploy.
- Deleting must remove uploaded files (`Attachment` deletes its file when deleted) and
  likes on the post and its comments.
- Videos: `VideoUpload` receives them in pieces (`/dashboard/videos`, before the post),
  `VideoFile` checks the file and blanks location data, and `PostWriter` takes the finished
  upload by its id. Never load a video into memory (`file_get_contents`), and let the web
  server send the file from `public/uploads` (range requests), not PHP. There is no ffmpeg
  on shared hosting; size, length and the still picture come from the owner's browser.
- Interface text is translated (12 languages, `lang/<code>.json`, English text as the
  key). Wrap new text in `__()` (or `trans_choice()` for plurals, `t()` in the installer,
  `T()` in `public/js`, adding the text to `Locales::JS_STRINGS`), use `:placeholders`
  instead of joining strings, and add the translation to every `lang/*.json`;
  `tests/translations.php` fails CI when one is missing. Use logical CSS
  (`margin-inline-start`, `text-align:start`), never left/right, so right to left works.
- The Ownbook Reader app (Quantum-Billing-Company/ownbook-app) finds a site through the
  `/app` page: its QR code holds `route('reader-app')`, and the app reads the page's
  `<link rel="alternate">` feed link and `ownbook://add?feed=...` links
  (`App\Support\ReaderApp`). Keep the `/app` and `/feed` routes and that link in
  `layouts/app.blade.php`; change the app repo too if the format changes.
- The site font, base size and line height come from `App\Support\Fonts` and the
  `site_font` (default Zain) / `font_size` / `line_height` settings; the layout loads
  only the chosen font. Use `rem` sizes so the base size scales them. New fonts go in
  `public/fonts/<key>/` (WOFF2 + license).
- The Reader list (`App\Support\Directory`): sites ask the hub (faceprintlab.com) to join;
  the hub checks the site's one-time proof and feed, and the `join-requests.yml` workflow in
  ownbook-feed opens a pull request that the owner merges. Never put a GitHub token in the
  software or in a site's settings. If the request or list format changes, change
  `scripts/join_requests.py` in ownbook-feed too.
- ActivityPub (Mastodon, Threads) lives in `app/Support/ActivityPub` and
  `routes/activitypub.php` (no session or CSRF; inbox requests need an HTTP signature).
  Ids other servers keep must never change: the actor is `/ap/actor`, a post is
  `/ap/posts/{id}`. New posts reach followers through `Outbox::sweep()` (only posts that
  become visible after the feature was on and dated within 48 hours, never old imports);
  edits and deletes through the Post/Attachment events in `ActivityPubServiceProvider`.
  Deliveries go out after the response (`app()->terminating`), there is no queue worker.
  `tests/activitypub.php` covers it with a fake server (`Transport` is swapped in the
  container). faceprintlab.com's host (HostGator) skips the site's rules for `/.well-known/`
  paths; `deploy/well-known.htaccess`, kept in the document root's `.well-known/` folder
  by the deploy, sends them to Ownbook. Don't remove it.
- Write user-facing text in plain, short English. Ask before tagging or releasing; the
  version is in `VERSION`.

## Running it locally

```bash
composer install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate && php artisan passport:keys
cd public && php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

Then open `/install/` for the web installer, or create the owner in tinker as the
README shows. Use `php -S` rather than `php artisan serve`, which restarts when the
installer writes `.env`. Every account needs two-factor sign-in; for scripted tests,
set a known `two_factor_secret` on the user and get codes from `App\Support\Totp::code`.
