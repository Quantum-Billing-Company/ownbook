/*
 * Runs inside a Facebook tab when the extension asks. It scrolls the page,
 * opens "See more" on long posts, and returns the posts written by the owner
 * (the profile set in the extension). Posts by anyone else, shares of other
 * people's posts, comments, ads and suggestions are left out.
 *
 * Facebook changes its page layout often, so this reads several known layouts
 * and skips anything it can't place with confidence.
 */
(function () {
    'use strict';
    if (window.__llmSocialCollect) return;

    var SEE_MORE = ['see more', 'عرض المزيد', 'المزيد', 'voir plus', 'mehr anzeigen', 'ver más', 'ver mais', 'devamını gör', 'lihat selengkapnya', 'और देखें'];
    var POST_SELECTORS = ['div[aria-posinset]', '[data-pagelet^="TimelineFeedUnit"]', '[data-pagelet^="FeedUnit"]', 'div[role="article"]'];
    var SKIP_PATHS = /^\/(groups|events|pages|watch|marketplace|gaming|photo|photos|hashtag|stories|reel|share|sharer|login|help|privacy|policies|settings|notifications|messages|friends|bookmarks|saved|ads|business|search)(\/|$)/i;

    function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

    // A profile key: "u:username" or "id:12345".
    function profileKey(href) {
        var u;
        try { u = new URL(href, location.href); } catch (e) { return null; }
        if (!/(^|\.)facebook\.com$/i.test(u.hostname)) return null;
        if (/^\/profile\.php$/i.test(u.pathname)) {
            var id = u.searchParams.get('id');
            return id ? 'id:' + id : null;
        }
        var m = u.pathname.match(/^\/people\/[^/]+\/(\d+)/i);
        if (m) return 'id:' + m[1];
        m = u.pathname.match(/^\/([A-Za-z0-9.\-]{3,})\/?$/);
        if (m && !SKIP_PATHS.test(u.pathname)) return 'u:' + m[1].toLowerCase();
        return null;
    }

    function topLevelPosts() {
        var found = [];
        POST_SELECTORS.forEach(function (sel) {
            document.querySelectorAll(sel).forEach(function (el) { found.push(el); });
        });
        // Keep the outermost element of each post, and drop comment boxes.
        return found.filter(function (el, i) {
            if (found.indexOf(el) !== i) return false;
            var label = (el.getAttribute('aria-label') || '').toLowerCase();
            if (/comment|تعليق|reply|رد/.test(label)) return false;
            return !found.some(function (other) { return other !== el && other.contains(el); });
        });
    }

    // The post's own article: the element itself, or the first article inside a feed wrapper.
    function mainArticle(post) {
        if (post.__llmMain !== undefined && post.__llmMainRun === runId) return post.__llmMain;
        post.__llmMainRun = runId;
        var main = post.matches('div[role="article"]') ? post : post.querySelector('div[role="article"]');
        post.__llmMain = main || post;
        return post.__llmMain;
    }

    // Comments and nested shared posts live in articles inside the post's own article.
    function insideInner(post, node) {
        var main = mainArticle(post);
        var a = node.parentElement && node.parentElement.closest('div[role="article"]');
        return !!(a && a !== post && a !== main && post.contains(a));
    }

    function authorLinks(post) {
        var out = [];
        post.querySelectorAll('h2 a[href], h3 a[href], h4 a[href], strong a[href], [data-ad-rendering-role="profile_name"] a[href]').forEach(function (a) {
            if (insideInner(post, a)) return;
            var key = profileKey(a.getAttribute('href'));
            if (key && out.indexOf(key) === -1) out.push(key);
        });
        return out;
    }

    function authorName(post) {
        var h = post.querySelector('h2 strong, h3 strong, h4 strong, h2 a, h3 a, h4 a, [data-ad-rendering-role="profile_name"]');
        return h ? h.textContent.trim() : '';
    }

    function cleanPermalink(href) {
        var u;
        try { u = new URL(href, location.href); } catch (e) { return null; }
        if (!/(^|\.)facebook\.com$/i.test(u.hostname)) return null;
        var keep = new URL('https://www.facebook.com' + u.pathname);
        ['story_fbid', 'id', 'v', 'fbid', 'set'].forEach(function (p) {
            if (u.searchParams.get(p)) keep.searchParams.set(p, u.searchParams.get(p));
        });
        return keep.toString();
    }

    function permalink(post) {
        var links = post.querySelectorAll('a[href]');
        for (var i = 0; i < links.length; i++) {
            var a = links[i];
            if (insideInner(post, a)) continue;
            var href = a.getAttribute('href') || '';
            if (/\/posts\/|\/permalink\.php|story_fbid=|\/videos\/|\/reel\/|\/watch\/?\?v=|pfbid/i.test(href)) {
                var clean = cleanPermalink(href);
                if (clean) return clean;
            }
        }
        return null;
    }

    async function expand(post) {
        var buttons = post.querySelectorAll('div[role="button"], span[role="button"]');
        for (var i = 0; i < buttons.length; i++) {
            var t = (buttons[i].textContent || '').trim().toLowerCase();
            if (t.length < 25 && SEE_MORE.indexOf(t.replace(/[.…]+$/, '')) !== -1 && !insideInner(post, buttons[i])) {
                try { buttons[i].click(); } catch (e) { /* ignore */ }
                await sleep(250);
            }
        }
    }

    // innerText leaves out pictures, and Facebook draws emoji as small pictures with the
    // emoji as alt text. Read a copy where those pictures are swapped for their alt text.
    function readableText(el) {
        if (!el.querySelector('img[alt]')) return el.innerText.trim();
        var copy = el.cloneNode(true);
        copy.querySelectorAll('img[alt]').forEach(function (img) {
            var alt = (img.getAttribute('alt') || '').trim();
            var w = parseInt(img.getAttribute('width') || '0', 10);
            var h = parseInt(img.getAttribute('height') || '0', 10);
            var src = img.getAttribute('src') || '';
            if (alt && alt.length <= 16 && /[^\x00-\x7F]/.test(alt) && (/emoji/i.test(src) || (w && w <= 48) || (h && h <= 48))) {
                img.replaceWith(document.createTextNode(alt));
            }
        });
        var box = document.createElement('div');
        box.style.cssText = 'position:fixed;left:-10000px;top:0;width:' + (el.clientWidth || 600) + 'px;white-space:normal';
        box.appendChild(copy);
        document.body.appendChild(box);
        var text = copy.innerText.trim();
        box.remove();
        return text;
    }

    function postText(post) {
        var msg = post.querySelector('[data-ad-preview="message"], [data-ad-comet-preview="message"], [data-ad-rendering-role="story_message"]');
        if (msg && !insideInner(post, msg)) return readableText(msg);
        // Fallback: the longest block of user text outside the header and comments.
        var best = '';
        post.querySelectorAll('div[dir="auto"]').forEach(function (d) {
            if (insideInner(post, d) || d.closest('h2, h3, h4, a, [role="button"]')) return;
            var t = readableText(d);
            if (t.length > best.length) best = t;
        });
        return best;
    }

    function postImages(post) {
        var urls = [];
        post.querySelectorAll('img[src]').forEach(function (img) {
            if (insideInner(post, img)) return;
            var src = img.currentSrc || img.src;
            if (!/^https:\/\/[^/]*(fbcdn\.net|scontent)[^/]*\//i.test(src)) return;
            if (/\/(emoji|rsrc|static)\b|\.php\?/i.test(src)) return;
            var w = img.naturalWidth || parseInt(img.getAttribute('width') || '0', 10);
            var h = img.naturalHeight || parseInt(img.getAttribute('height') || '0', 10);
            if (w && w < 160 && h && h < 160) return;
            if (img.closest('svg, h2, h3, h4')) return;
            if (urls.indexOf(src) === -1) urls.push(src);
        });
        return urls.slice(0, 10);
    }

    function isSponsored(post) {
        var t = (post.querySelector('h2, h3, h4') || {}).parentElement;
        var text = t ? t.innerText.toLowerCase() : '';
        return /sponsored|مُموَّل|ممول|sponsorisé|gesponsert|patrocinado/.test(text);
    }

    function readPost(post, owner) {
        if (isSponsored(post)) return { skip: 'ad' };
        var authors = authorLinks(post);
        var ownerKey = owner.key;
        var nameMatch = owner.name && authorName(post) === owner.name && owner.onOwnProfile;
        if (!authors.length && !nameMatch) return { skip: 'no author' };
        if (authors.length && authors[0] !== ownerKey && !nameMatch) return { skip: 'someone else' };
        // A second author heading means a share of someone else's post, or a post by someone else on this timeline.
        // On the owner's own profile, Facebook may link the owner's name with the numeric id instead of the user name.
        var selfKey = authors.length && nameMatch ? authors[0] : ownerKey;
        if (authors.filter(function (k) { return k !== ownerKey && k !== selfKey; }).length) return { skip: 'shared or with others' };
        var link = permalink(post);
        if (!link) return { skip: 'no link' };
        var text = postText(post);
        var images = postImages(post);
        var isVideo = !!post.querySelector('video') || /\/videos\/|\/reel\/|\/watch/i.test(link);
        if (!text && !images.length && !isVideo) return { skip: 'empty' };
        return { post: { source_url: link, text: text, images: images, is_video: isVideo } };
    }

    // Marks left on page elements belong to one run only. The page keeps them after a run
    // ends, so without this a second "Copy from this tab" in the same tab found nothing.
    var runId = 0;

    window.__llmSocialCollect = async function (opts) {
        opts = opts || {};
        runId++;
        var owner = {
            key: opts.ownerKey,
            name: (opts.ownerName || '').trim(),
            onOwnProfile: profileKey(location.href) === opts.ownerKey
        };
        var max = Math.max(1, Math.min(opts.maxPosts || 20, 200));
        var rounds = Math.max(1, Math.min(opts.scrolls || 15, 80));
        var seen = {};
        var posts = [];
        var skipped = {};
        var known = opts.known || {};
        var older = opts.seen || {};
        var quiet = 0;

        for (var r = 0; r < rounds && posts.length < max; r++) {
            var list = topLevelPosts();
            var before = posts.length;
            for (var i = 0; i < list.length && posts.length < max; i++) {
                var el = list[i];
                if (el.__llmRead === runId) continue;
                await expand(el);
                var res = readPost(el, owner);
                if (res.skip === 'no link' || res.skip === 'no author') continue; // may load later
                el.__llmRead = runId;
                if (res.skip) { skipped[res.skip] = (skipped[res.skip] || 0) + 1; continue; }
                if (seen[res.post.source_url]) continue;
                seen[res.post.source_url] = true;
                if (known[res.post.source_url]) { skipped['already sent'] = (skipped['already sent'] || 0) + 1; continue; }
                if (older[res.post.source_url]) { skipped['older'] = (skipped['older'] || 0) + 1; continue; }
                posts.push(res.post);
            }
            quiet = posts.length === before ? quiet + 1 : 0;
            if (opts.stopWhenKnown && quiet >= 3 && (skipped['already sent'] || skipped['older'])) break;
            window.scrollBy(0, Math.round(window.innerHeight * 1.6));
            await sleep(1400 + Math.random() * 600);
        }
        return { posts: posts, skipped: skipped, url: location.href, ownerFound: owner.onOwnProfile };
    };

    window.__llmSocialProfileKey = profileKey;
})();
