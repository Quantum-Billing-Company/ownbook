/*
 * Reads posts on the owner's Threads profile (threads.com, formerly threads.net).
 * A repost is copied as "Reposted a post by @name." linking to the original; a quote
 * keeps the owner's words and links the quoted post.
 */
(function () {
    'use strict';
    if (window.__obReaders.threads) return;
    var T = window.__obTools;
    var UI_TEXT = /^(translate|see translation|reposted|ترجمة|عرض الترجمة|more|المزيد|\d[\d.,KkMm]*)$/i;

    function profileKey(href) {
        var u;
        try { u = new URL(href, location.href); } catch (e) { return null; }
        if (!/(^|\.)threads\.(com|net)$/i.test(u.hostname)) return null;
        var m = u.pathname.match(/^\/@([A-Za-z0-9._]{1,30})(\/(replies|media|reposts))?\/?$/);
        return m ? 'th:' + m[1].toLowerCase() : null;
    }

    function postUrl(href) {
        var m = String(href || '').match(/^(?:https?:\/\/(?:www\.)?threads\.(?:com|net))?\/@([A-Za-z0-9._]{1,30})\/post\/([A-Za-z0-9_-]{5,40})/i);
        return m ? 'https://www.threads.com/@' + m[1] + '/post/' + m[2] : null;
    }

    // Each post sits in a pressable box; a quoted post is a smaller box inside it.
    function items() {
        var boxes = document.querySelectorAll('div[data-pressable-container="true"]');
        return Array.prototype.filter.call(boxes, function (b) {
            return !(b.parentElement && b.parentElement.closest('div[data-pressable-container="true"]')) && b.querySelector('a[href*="/post/"]');
        });
    }

    function inner(box) {
        var q = box.querySelector('div[data-pressable-container="true"]');
        return q && q !== box ? q : null;
    }

    function outside(node, q) { return !q || !q.contains(node); }

    function ownLink(box, q) {
        var links = box.querySelectorAll('a[href*="/post/"]');
        for (var i = 0; i < links.length; i++) {
            if (outside(links[i], q) && links[i].querySelector('time')) return postUrl(links[i].getAttribute('href'));
        }
        for (var j = 0; j < links.length; j++) {
            if (outside(links[j], q)) return postUrl(links[j].getAttribute('href'));
        }
        return null;
    }

    function author(box, q) {
        var links = box.querySelectorAll('a[href^="/@"], a[href*="threads.com/@"], a[href*="threads.net/@"]');
        for (var i = 0; i < links.length; i++) {
            if (!outside(links[i], q)) continue;
            var k = profileKey(links[i].getAttribute('href'));
            if (k) return k;
        }
        return null;
    }

    // The post's words: the longest piece of written text that is not a name, a date,
    // a button or a count.
    function text(box, q, insideQuote) {
        var best = '';
        box.querySelectorAll('span[dir="auto"], div[dir="auto"]').forEach(function (s) {
            if (insideQuote ? outside(s, q) : !outside(s, q)) return;
            if (s.closest('a, button, [role="button"], time, h1, h2')) return;
            var t = T.readableText(s);
            if (!t || UI_TEXT.test(t)) return;
            if (t.length > best.length) best = t;
        });
        return best;
    }

    function images(box, q) {
        var urls = [];
        box.querySelectorAll('img').forEach(function (img) {
            if (!outside(img, q)) return;
            var src = T.biggestSrc(img);
            if (!/^https:\/\/[^/]*(cdninstagram\.com|fbcdn\.net)\//i.test(src)) return;
            if (/profile picture|صورة الملف الشخصي/i.test(img.getAttribute('alt') || '')) return;
            var w = img.naturalWidth || parseInt(img.getAttribute('width') || '0', 10);
            var h = img.naturalHeight || parseInt(img.getAttribute('height') || '0', 10);
            if ((w && w < 150) || (h && h < 150)) return;
            if (urls.indexOf(src) === -1) urls.push(src);
        });
        return urls.slice(0, 10);
    }

    function urlOf(box) { return ownLink(box, inner(box)); }

    async function read(box, owner) {
        var q = inner(box);
        var link = ownLink(box, q);
        var who = author(box, q);
        if (!link || !who) return { later: true };
        var item = { source_url: link, text: '', images: [], is_video: false };
        if (who !== owner.key) {
            // On the owner's profile, a post by someone else is one the owner reposted.
            if (!owner.onOwnProfile) return { skip: 'someone else' };
            item.text = 'Reposted a post by @' + who.slice(3) + '.';
            item.link_url = link;
            item.shared = true;
            return { post: item };
        }
        var time = box.querySelector('time[datetime]');
        if (time && outside(time, q)) item.created_at = time.getAttribute('datetime');
        var lines = [];
        var own = text(box, q, false);
        if (own) lines.push(own);
        var isVideo = !!Array.prototype.some.call(box.querySelectorAll('video'), function (v) { return outside(v, q); });
        if (isVideo) lines.push('(Video on Threads.)');
        if (q) {
            var qlink = ownLink(q, null);
            var qwho = author(q, null);
            if (qlink) {
                item.link_url = qlink;
                lines.push('Quoting ' + (qwho ? '@' + qwho.slice(3) : 'a post') + '.');
            } else {
                var qt = text(box, q, true);
                lines.push('Quoting ' + (qwho ? '@' + qwho.slice(3) : 'a post') + (qt ? ':' : '.'));
                if (qt) lines.push(qt.split('\n').map(function (l) { return '> ' + l; }).join('\n'));
            }
            item.shared = true;
        }
        item.text = lines.join('\n\n');
        item.images = images(box, q);
        if (!own && !item.images.length && !q && !isVideo) return { skip: 'empty' };
        return { post: item };
    }

    window.__obReaders.threads = { items: items, profileKey: profileKey, urlOf: urlOf, read: read };
})();
