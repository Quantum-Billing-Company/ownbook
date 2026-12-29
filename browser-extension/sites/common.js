/*
 * The scrolling and reading loop for X, Instagram and Threads (Facebook has its own,
 * in content.js). Each site's file adds a reader to window.__obReaders; background.js
 * calls window.__obCollect(opts) again and again with the same run id, a few scrolls at
 * a time, so posts can be sent while the page keeps scrolling.
 *
 * A reader has:
 *   items()            the post elements on the page now
 *   profileKey(href)   "x:name" etc. for a profile address on this site
 *   urlOf(el)          the post's address, if it can be read without opening it
 *   read(el, owner)    async; { post } or { skip: reason } or { later: true }
 *   ownerName()        optional; the name on the profile page
 */
(function () {
    'use strict';
    if (window.__obCollect) return;
    window.__obReaders = window.__obReaders || {};

    function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

    function atBottom() {
        return window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 40;
    }

    // Text of an element with emoji pictures (img alt) turned back into text, and links
    // that the site shortens shown in full where the page holds the full address.
    function readableText(el) {
        var copy = el.cloneNode(true);
        copy.querySelectorAll('img[alt]').forEach(function (img) {
            var alt = (img.getAttribute('alt') || '').trim();
            if (alt && alt.length <= 16 && /[^\x00-\x7F]/.test(alt)) img.replaceWith(document.createTextNode(alt));
        });
        copy.querySelectorAll('a[href^="https://t.co/"]').forEach(function (a) {
            var full = (a.textContent || '').replace(/…$/, '').trim();
            if (/^https?:\/\/\S+$/.test(full)) a.replaceWith(document.createTextNode(full));
        });
        var box = document.createElement('div');
        box.style.cssText = 'position:fixed;left:-10000px;top:0;width:' + (el.clientWidth || 600) + 'px;white-space:normal';
        box.appendChild(copy);
        document.body.appendChild(box);
        var text = copy.innerText.trim();
        box.remove();
        return text;
    }

    // The largest picture address of an img (srcset first).
    function biggestSrc(img) {
        var best = img.currentSrc || img.getAttribute('src') || '', bestW = 0;
        (img.getAttribute('srcset') || '').split(',').forEach(function (part) {
            var bits = part.trim().split(/\s+/);
            var w = parseInt((bits[1] || '').replace(/w$/, ''), 10) || 0;
            if (bits[0] && w > bestW) { best = bits[0]; bestW = w; }
        });
        return best;
    }

    window.__obTools = { sleep: sleep, readableText: readableText, biggestSrc: biggestSrc };

    var runs = {};
    var runCount = 0;

    window.__obCollect = async function (opts) {
        opts = opts || {};
        var reader = window.__obReaders[opts.site];
        if (!reader) throw new Error('No reader for ' + opts.site);
        var token = opts.run || ('r' + Math.random());
        var st = runs[token];
        if (!st) {
            runCount++;
            st = runs[token] = { id: runCount, seen: {}, skipped: {}, pending: [], total: 0, quiet: 0, elements: 0, height: 0, done: false };
        }
        var id = st.id;
        var onOwnProfile = reader.profileKey(location.href) === opts.ownerKey;
        var owner = { key: opts.ownerKey, onOwnProfile: onOwnProfile };
        var max = Math.max(1, Math.min(opts.maxPosts || 20, 2000));
        var rounds = Math.max(1, Math.min(opts.rounds || opts.scrolls || 15, 80));
        // Sites where each post must be opened (Instagram) return after this many posts,
        // so the extension can send them and the Stop button is not kept waiting.
        var pieceMax = opts.pieceMax || 40;
        var known = opts.known || {};
        var older = opts.seen || {};
        var posts = [];

        function count(k) { st.skipped[k] = (st.skipped[k] || 0) + 1; }

        for (var r = 0; r < rounds && st.total < max && !st.done && posts.length < pieceMax; r++) {
            var list = reader.items();
            var had = st.total;
            for (var i = 0; i < list.length && st.total < max && posts.length < pieceMax; i++) {
                var el = list[i];
                if (el.__obRead === id) continue;
                if (!(el.innerText || '').trim() && !el.querySelector('img')) continue; // emptied while off screen
                var quick = reader.urlOf ? reader.urlOf(el) : null;
                if (quick && (st.seen[quick] || known[quick] || older[quick])) {
                    el.__obRead = id;
                    if (!st.seen[quick]) { st.seen[quick] = true; count(known[quick] ? 'already sent' : 'older'); }
                    continue;
                }
                var res;
                try { res = await reader.read(el, owner); } catch (e) { res = { later: true }; }
                if (res.later) { // may load later
                    if (st.pending.indexOf(el) === -1) st.pending.push(el);
                    continue;
                }
                el.__obRead = id;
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
            if (posts.length >= pieceMax) break;
            var elements = list.length + document.querySelectorAll('img').length;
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
        var noLink = st.pending.filter(function (el) { return el.isConnected && el.__obRead !== id; }).length;
        if (noLink) skipped['no link'] = noLink;
        if (st.done || st.total >= max) delete runs[token];
        return { posts: posts, skipped: skipped, total: st.total, done: st.done || st.total >= max, url: location.href, ownerFound: onOwnProfile };
    };
})();
