/*
 * Reads posts on the owner's X (Twitter) profile. A repost is copied as
 * "Reposted a post by @name." linking to the original; a quote keeps the owner's
 * words and quotes the other post. Replies by other people and ads are left out.
 */
(function () {
    'use strict';
    if (window.__obReaders.x) return;
    var T = window.__obTools;
    var RESERVED = /^(home|explore|i|notifications|messages|search|settings|compose|intent|hashtag|share|tos|privacy|login|signup|jobs|lists|bookmarks)$/i;

    function profileKey(href) {
        var u;
        try { u = new URL(href, location.href); } catch (e) { return null; }
        if (!/(^|\.)(x|twitter)\.com$/i.test(u.hostname)) return null;
        var m = u.pathname.match(/^\/([A-Za-z0-9_]{1,15})(\/(with_replies|media))?\/?$/);
        return m && !RESERVED.test(m[1]) ? 'x:' + m[1].toLowerCase() : null;
    }

    // https://x.com/name/status/123 from any link to a post (photo, analytics...).
    function statusUrl(href) {
        var m = String(href || '').match(/^(?:https?:\/\/(?:www\.|mobile\.)?(?:x|twitter)\.com)?\/([A-Za-z0-9_]{1,15})\/status\/(\d+)/i);
        return m ? 'https://x.com/' + m[1] + '/status/' + m[2] : null;
    }

    function items() {
        return Array.prototype.filter.call(document.querySelectorAll('article[data-testid="tweet"], article[role="article"]'), function (a) {
            return !a.parentElement || !a.parentElement.closest('article');
        });
    }

    // The quoted post inside a post: a clickable box with its own author line.
    function quoteBox(article) {
        var names = article.querySelectorAll('[data-testid="User-Name"]');
        for (var i = 0; i < names.length; i++) {
            var box = names[i].closest('div[role="link"]');
            if (box && article.contains(box) && box !== article) return box;
        }
        return null;
    }

    function outside(node, box) { return !box || !box.contains(node); }

    // The post's own date link holds its address.
    function ownLink(article, box) {
        var links = article.querySelectorAll('a[href*="/status/"]');
        for (var i = 0; i < links.length; i++) {
            if (outside(links[i], box) && links[i].querySelector('time')) return statusUrl(links[i].getAttribute('href'));
        }
        for (var j = 0; j < links.length; j++) {
            if (outside(links[j], box)) return statusUrl(links[j].getAttribute('href'));
        }
        return null;
    }

    function author(article, box) {
        var names = article.querySelectorAll('[data-testid="User-Name"]');
        for (var i = 0; i < names.length; i++) {
            if (!outside(names[i], box)) continue;
            var links = names[i].querySelectorAll('a[href]');
            for (var j = 0; j < links.length; j++) {
                var key = profileKey(links[j].getAttribute('href'));
                if (key) return { key: key, handle: key.slice(2), name: (names[i].querySelector('span') || names[i]).textContent.trim() };
            }
        }
        return null;
    }

    function text(article, box, inside) {
        var parts = article.querySelectorAll('[data-testid="tweetText"]');
        for (var i = 0; i < parts.length; i++) {
            if (inside ? !outside(parts[i], box) : outside(parts[i], box)) return T.readableText(parts[i]);
        }
        return '';
    }

    // Pictures at full size (name=large). A video's still picture is kept so the copy
    // shows something; the video itself stays on X.
    function images(article, box) {
        var urls = [];
        article.querySelectorAll('[data-testid="tweetPhoto"] img, video[poster]').forEach(function (el) {
            if (!outside(el, box)) return;
            var src = el.tagName === 'VIDEO' ? el.getAttribute('poster') : (el.currentSrc || el.getAttribute('src'));
            if (!/^https:\/\/pbs\.twimg\.com\//i.test(src || '')) return;
            try {
                var u = new URL(src);
                if (/^\/media\//.test(u.pathname)) u.searchParams.set('name', 'large');
                src = u.toString();
            } catch (e) { return; }
            if (urls.indexOf(src) === -1) urls.push(src);
        });
        return urls.slice(0, 10);
    }

    function isAd(article) {
        var spans = article.querySelectorAll('span');
        for (var i = 0; i < spans.length; i++) {
            var t = spans[i].textContent.trim();
            if (t === 'Ad' || t === 'Promoted' || t === 'إعلان' || t === 'مُروَّج') return true;
        }
        return false;
    }

    function urlOf(article) { return ownLink(article, quoteBox(article)); }

    async function read(article, owner) {
        if (isAd(article)) return { skip: 'ad' };
        var box = quoteBox(article);
        var link = ownLink(article, box);
        var who = author(article, box);
        if (!link || !who) return { later: true };
        var context = article.querySelector('[data-testid="socialContext"]');
        var reposted = !!context && who.key !== owner.key;
        if (who.key !== owner.key && !reposted) return { skip: 'someone else' };
        // A repost shows the other person's post with "You reposted" above it.
        if (reposted && !owner.onOwnProfile) return { skip: 'someone else' };

        var isVideo = !!article.querySelector('[data-testid="videoPlayer"], [data-testid="videoComponent"], video');
        var item = { source_url: link, text: '', images: [], is_video: false };
        var time = article.querySelector('a[href*="/status/"] time[datetime]');
        if (time && outside(time, box)) item.created_at = time.getAttribute('datetime');

        if (reposted) {
            item.text = 'Reposted a post by @' + who.handle + '.';
            item.link_url = link;
            item.shared = true;
            delete item.created_at; // the other person's date, not when it was reposted
            return { post: item };
        }

        var lines = [];
        var own = text(article, box, false);
        if (own) lines.push(own);
        if (article.querySelector('[data-testid="tweet-text-show-more-link"]')) lines.push('(The rest of this post is on X.)');
        if (isVideo) lines.push('(Video on X.)');
        if (box) {
            var quoted = author(box, null);
            var qlink = null;
            box.querySelectorAll('a[href*="/status/"]').forEach(function (a) { qlink = qlink || statusUrl(a.getAttribute('href')); });
            var qtext = text(article, box, true);
            if (qlink) {
                item.link_url = qlink;
                lines.push('Quoting @' + (quoted ? quoted.handle : '') + '.');
            } else {
                lines.push('Quoting ' + (quoted ? '@' + quoted.handle : 'a post') + (qtext ? ':' : '.'));
                if (qtext) lines.push(qtext.split('\n').map(function (l) { return '> ' + l; }).join('\n'));
            }
            item.shared = true;
        }
        item.text = lines.join('\n\n');
        item.images = images(article, box);
        if (!own && !item.images.length && !box && !isVideo) return { skip: 'empty' };
        return { post: item };
    }

    window.__obReaders.x = { items: items, profileKey: profileKey, urlOf: urlOf, read: read };
})();
