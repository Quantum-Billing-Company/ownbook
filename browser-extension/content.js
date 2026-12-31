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
        var hasMain = !!document.querySelector('[role="main"]');
        // Keep the outermost element of each post, and drop comment boxes. Messages in an
        // open Messenger chat are articles too, but they sit outside the page's main part.
        return found.filter(function (el, i) {
            if (found.indexOf(el) !== i) return false;
            if (hasMain && !el.closest('[role="main"]')) return false;
            var label = (el.getAttribute('aria-label') || '').toLowerCase();
            if (/comment|تعليق|reply|رد/.test(label)) return false;
            return !found.some(function (other) { return other !== el && other.contains(el); });
        });
    }

    // The post's own article: the element itself, or the first article inside a feed wrapper.
    function mainArticle(post) {
        if (post.__llmMain !== undefined && post.__llmMainRun === runId) return post.__llmMain;
        post.__llmMainRun = runId;
        var main = post;
        if (!post.matches('div[role="article"]')) {
            // On profiles the wrapper itself is the post and the articles in it are comments,
            // so an article counts as the post only when it holds the post's heading.
            var head = post.querySelector('h2, h3, h4');
            var art = head ? head.closest('div[role="article"]') : post.querySelector('div[role="article"]');
            if (art && art !== post && post.contains(art)) main = art;
        }
        post.__llmMain = main;
        return post.__llmMain;
    }

    // Comments and nested shared posts live in articles inside the post's own article.
    function insideInner(post, node) {
        var main = mainArticle(post);
        var a = node.parentElement && node.parentElement.closest('div[role="article"]');
        return !!(a && a !== post && a !== main && post.contains(a));
    }

    // Profile links in post headers, in page order: [{ key, el, name }].
    function authorAnchors(post) {
        var out = [];
        post.querySelectorAll('h2 a[href], h3 a[href], h4 a[href], strong a[href], [data-ad-rendering-role="profile_name"] a[href]').forEach(function (a) {
            if (insideInner(post, a)) return;
            var key = profileKey(a.getAttribute('href'));
            if (!key || out.some(function (o) { return o.el === a; })) return;
            out.push({ key: key, el: a, name: (a.textContent || '').trim() });
        });
        return out;
    }

    // true when node a comes before node b in the page.
    function before(a, b) {
        return !!(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);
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

    var POST_LINK = /\/posts\/|\/permalink\.php|story_fbid=|\/videos\/|\/reel\/|\/watch\/?\?v=|pfbid/i;
    var PHOTO_LINK = /\/photo(\.php)?\/?\?(.*&)?fbid=|\/photos\//i;

    // The post's own address. Only links before `stop` (the start of a shared post) count.
    // A photo address is the fallback for photo posts whose date link can't be read.
    function permalink(post, stop) {
        var photo = null;
        var links = post.querySelectorAll('a[href]');
        for (var i = 0; i < links.length; i++) {
            var a = links[i];
            if (insideInner(post, a) || (stop && !before(a, stop))) continue;
            var href = a.getAttribute('href') || '';
            if (POST_LINK.test(href)) {
                var clean = cleanPermalink(href);
                if (clean) return clean;
            } else if (!photo && PHOTO_LINK.test(href)) {
                photo = cleanPermalink(href);
            }
        }
        return photo;
    }

    // A shared post's own address: the first post link after its author's name.
    function sharedLink(post, from) {
        var links = post.querySelectorAll('a[href]');
        for (var i = 0; i < links.length; i++) {
            var a = links[i];
            if (insideInner(post, a) || !before(from, a)) continue;
            var href = a.getAttribute('href') || '';
            if (POST_LINK.test(href) || PHOTO_LINK.test(href)) {
                var clean = cleanPermalink(href);
                if (clean) return clean;
            }
        }
        return null;
    }

    // Facebook fills in the address of a post's date link only when the mouse is over it.
    // Until then it is empty, "#", or (since Dec 2026) the profile's own address with a
    // "#" part at the end: "/moh700?__cft__[0]=...#?abc".
    function isHiddenLink(a) {
        var href = a.getAttribute('href');
        if (href === null || href === '' || href.charAt(0) === '#') return true;
        return href.indexOf('#') !== -1 && !POST_LINK.test(href) && !PHOTO_LINK.test(href) && profileKey(href) !== null;
    }

    // Point at those links so the real address appears.
    async function reveal(post) {
        var hidden = Array.prototype.filter.call(post.querySelectorAll('a'), function (a) {
            return isHiddenLink(a) && !insideInner(post, a);
        }).slice(0, 8);
        if (!hidden.length) return;
        hidden.forEach(function (a) {
            ['pointerover', 'mouseover', 'mouseenter', 'focusin', 'focus'].forEach(function (type) {
                var ev = /^focus/.test(type) ? new FocusEvent(type, { bubbles: type === 'focusin' }) : new MouseEvent(type, { bubbles: type !== 'mouseenter', view: window });
                try { a.dispatchEvent(ev); } catch (e) { /* ignore */ }
            });
        });
        // The address appears a moment later, and later still in a background tab.
        var until = Date.now() + 1500;
        do { await sleep(100); } while (Date.now() < until && hidden.some(function (a) { return a.isConnected && isHiddenLink(a); }));
        hidden.forEach(function (a) {
            try { a.dispatchEvent(new MouseEvent('mouseout', { bubbles: true, view: window })); } catch (e) { /* ignore */ }
        });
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

    var MESSAGE = '[data-ad-preview="message"], [data-ad-comet-preview="message"], [data-ad-rendering-role="story_message"]';

    // Text of the post. With `stop`, only text before it (the owner's own words above a
    // shared post); with `from`, only text after it (the shared post's words).
    function postText(post, stop, from) {
        function inRange(node) {
            if (insideInner(post, node)) return false;
            if (stop && !before(node, stop)) return false;
            if (from && !before(from, node)) return false;
            return true;
        }
        var msgs = Array.prototype.filter.call(post.querySelectorAll(MESSAGE), inRange);
        if (msgs.length) return readableText(msgs[0]);
        if (post.querySelector(MESSAGE) && stop && !from) return ''; // only the shared post has text
        // Fallback: the longest block of user text outside the header and comments.
        var best = '';
        post.querySelectorAll('div[dir="auto"]').forEach(function (d) {
            if (!inRange(d) || d.closest('h2, h3, h4, a, [role="button"]')) return;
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

    function isOwner(a, owner) {
        return a.key === owner.key || (!!owner.name && a.name === owner.name) || owner.alias[a.key] === true;
    }

    function readPost(post, owner) {
        if (isSponsored(post)) return { skip: 'ad' };
        var authors = authorAnchors(post);
        if (!authors.length) return { skip: 'no author' };
        var first = authors[0];
        if (!isOwner(first, owner)) return { skip: 'someone else' };
        // On the owner's own profile Facebook may link the name with the numeric id.
        owner.alias[first.key] = true;

        // Another name outside the owner's own heading line starts a shared post. Names in
        // the same line are people tagged with the owner ("Mo is with Sam"), which is still his post.
        var line = first.el.closest('h2, h3, h4') || first.el.parentElement;
        var shared = null;
        for (var i = 1; i < authors.length; i++) {
            if (!line.contains(authors[i].el) && !isOwner(authors[i], owner)) { shared = authors[i]; break; }
        }

        var link = permalink(post, shared && shared.el);
        if (!link) return { skip: 'no link' };
        var isVideo = /\/videos\/|\/reel\/|\/watch/i.test(link) || (!shared && !!post.querySelector('video'));
        var item = { source_url: link, text: '', images: [], is_video: isVideo };

        if (shared) {
            var own = postText(post, shared.el, null);
            var theirs = postText(post, null, shared.el);
            var original = sharedLink(post, shared.el);
            var lines = [];
            if (own) lines.push(own);
            if (original) {
                // The site shows the shared post itself from this address.
                item.link_url = original;
                lines.push('Shared a post by ' + shared.name + '.');
            } else {
                lines.push('Shared a post by ' + shared.name + (theirs ? ':' : '.'));
                if (theirs) lines.push(theirs.split('\n').map(function (l) { return '> ' + l; }).join('\n'));
                item.images = postImages(post);
            }
            item.text = lines.join('\n\n');
            item.shared = true;
            return { post: item };
        }

        item.text = postText(post);
        item.images = postImages(post);
        if (!item.text && !item.images.length && !isVideo) return { skip: 'empty' };
        return { post: item };
    }

    // The name at the top of a profile page.
    function profileName() {
        var hs = document.querySelectorAll('h1');
        for (var i = 0; i < hs.length; i++) {
            var t = (hs[i].textContent || '').trim();
            if (t && t.length < 80) return t;
        }
        return '';
    }

    function atBottom() {
        return window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 40;
    }

    // A profile shows highlights, friends and photos above the posts, and loads slowly in a
    // background tab. Wait for the first post, then go to it, so the scrolls are spent on posts.
    async function goToFirstPost() {
        var until = Date.now() + 20000;
        var first = topLevelPosts()[0];
        while (!first && Date.now() < until) {
            window.scrollBy(0, Math.round(window.innerHeight * 0.85));
            await sleep(700);
            first = topLevelPosts()[0];
        }
        if (!first) return;
        for (var i = 0; i < 20; i++) {
            var top = first.isConnected ? first.getBoundingClientRect().top : window.innerHeight;
            if (first.isConnected && first.getBoundingClientRect().bottom < 0) return; // already past it
            // Parts above it can still load and push it down, so check again.
            if (top > window.innerHeight * 0.5) window.scrollBy(0, top - 80);
            else if ((first.innerText || '').trim()) return;
            await sleep(500);
            first = topLevelPosts()[0] || first;
        }
    }

    // Each run is called again and again with the same run id, a few scrolls at a time, so
    // posts can be sent while the page keeps scrolling. A new run id starts again from the
    // posts on the page now. Marks left on page elements belong to one run only: the page
    // keeps them after a run ends, so a later run must not skip them.
    var runId = 0;
    var runs = {};

    window.__llmSocialCollect = async function (opts) {
        opts = opts || {};
        var token = opts.run || ('r' + Math.random());
        var st = runs[token];
        if (!st) {
            runId++;
            st = runs[token] = { id: runId, seen: {}, skipped: {}, pending: [], total: 0, quiet: 0, elements: 0, height: 0, alias: {}, done: false };
            await goToFirstPost();
        }
        var id = st.id;
        var onOwnProfile = profileKey(location.href) === opts.ownerKey;
        var owner = {
            key: opts.ownerKey,
            name: (opts.ownerName || '').trim() || (onOwnProfile ? profileName() : ''),
            alias: st.alias
        };
        var max = Math.max(1, Math.min(opts.maxPosts || 20, 2000));
        var rounds = Math.max(1, Math.min(opts.rounds || opts.scrolls || 15, 80));
        var known = opts.known || {};
        var older = opts.seen || {};
        var posts = [];

        function count(k) { st.skipped[k] = (st.skipped[k] || 0) + 1; }

        for (var r = 0; r < rounds && st.total < max && !st.done; r++) {
            var list = topLevelPosts();
            var had = st.total;
            for (var i = 0; i < list.length && st.total < max; i++) {
                var el = list[i];
                if (el.__llmRead === id) continue;
                if (!(el.innerText || '').trim()) continue; // Facebook emptied it while off screen
                await reveal(el);
                await expand(el);
                var res = readPost(el, owner);
                if (res.skip === 'no link' || res.skip === 'no author') { // may load later
                    if (st.pending.indexOf(el) === -1) st.pending.push(el);
                    continue;
                }
                el.__llmRead = id;
                var p = st.pending.indexOf(el);
                if (p !== -1) st.pending.splice(p, 1);
                if (res.skip) { count(res.skip); continue; }
                var url = res.post.source_url;
                if (st.seen[url]) continue;
                st.seen[url] = true;
                if (known[url]) { count('already sent'); continue; }
                if (older[url]) { count('older'); continue; }
                posts.push(res.post);
                st.total++;
            }
            // The end of the profile: nothing new on the page for several scrolls.
            var elements = document.querySelectorAll(POST_SELECTORS.join(',')).length;
            var height = document.documentElement.scrollHeight;
            var grew = elements > st.elements || height > st.height || st.total > had;
            st.elements = Math.max(st.elements, elements);
            st.height = Math.max(st.height, height);
            st.quiet = grew ? 0 : st.quiet + 1;
            if (st.quiet >= 5 && atBottom()) st.done = true;
            if (opts.stopWhenKnown && st.quiet >= 3 && (st.skipped['already sent'] || st.skipped['older'])) st.done = true;
            if (st.done) break;
            window.scrollBy(0, Math.round(window.innerHeight * 0.85));
            await sleep(1100 + Math.random() * 500);
        }
        var skipped = Object.assign({}, st.skipped);
        // Posts still on the page whose address never appeared.
        var noLink = st.pending.filter(function (el) { return el.isConnected && el.__llmRead !== id; }).length;
        if (noLink) skipped['no link'] = noLink;
        if (st.done || st.total >= max) delete runs[token];
        return { posts: posts, skipped: skipped, total: st.total, done: st.done || st.total >= max, url: location.href, ownerFound: onOwnProfile };
    };

    window.__llmSocialProfileKey = profileKey;
})();
