/*
 * Reads posts on the owner's Instagram profile. The profile shows only small squares,
 * so each post is opened (Instagram shows it over the page), read and closed again:
 * caption, date, every picture of a carousel. Videos and reels stay on Instagram; the
 * site shows Instagram's own player from the post's address.
 */
(function () {
    'use strict';
    if (window.__obReaders.instagram) return;
    var T = window.__obTools;
    var RESERVED = /^(p|reel|reels|tv|explore|accounts|direct|stories|about|developer|legal|web)$/i;
    var NEXT = ['next', 'التالي', 'suivant', 'weiter', 'siguiente', 'próximo', 'avanti', 'sonraki'];
    var CLOSE = ['close', 'إغلاق', 'fermer', 'schließen', 'cerrar', 'fechar', 'chiudi', 'kapat'];

    function profileKey(href) {
        var u;
        try { u = new URL(href, location.href); } catch (e) { return null; }
        if (!/(^|\.)instagram\.com$/i.test(u.hostname)) return null;
        var m = u.pathname.match(/^\/([A-Za-z0-9._]{1,30})(\/(reels|tagged))?\/?$/);
        return m && !RESERVED.test(m[1]) ? 'ig:' + m[1].toLowerCase() : null;
    }

    // https://www.instagram.com/p/CODE/ from /p/CODE/, /name/p/CODE/ or /reel/CODE/.
    function postUrl(href) {
        var m = String(href || '').match(/^(?:https?:\/\/(?:www\.)?instagram\.com)?(?:\/[A-Za-z0-9._]{1,30})?\/(p|reel|tv)\/([A-Za-z0-9_-]{5,40})/i);
        return m ? 'https://www.instagram.com/' + (m[1].toLowerCase() === 'tv' ? 'p' : m[1].toLowerCase()) + '/' + m[2] + '/' : null;
    }

    function dialog() {
        var ds = document.querySelectorAll('div[role="dialog"]');
        for (var i = ds.length - 1; i >= 0; i--) {
            if (ds[i].querySelector('time, article, img')) return ds[i];
        }
        return null;
    }

    // The squares on the profile, not the links inside an open post.
    function items() {
        return Array.from(document.querySelectorAll('a[href*="/p/"], a[href*="/reel/"]')).filter(function (a, i, all) {
            return all.indexOf(a) === i && !a.closest('div[role="dialog"]') && !!postUrl(a.getAttribute('href'));
        });
    }

    function urlOf(a) { return postUrl(a.getAttribute('href')); }

    function labelled(root, words) {
        var els = root.querySelectorAll('[aria-label], svg[aria-label]');
        for (var i = 0; i < els.length; i++) {
            var l = (els[i].getAttribute('aria-label') || '').trim().toLowerCase();
            if (words.indexOf(l) !== -1) return els[i].closest('button, [role="button"]') || els[i];
        }
        return null;
    }

    async function waitFor(test, ms) {
        var end = Date.now() + ms;
        while (Date.now() < end) {
            var v = test();
            if (v) return v;
            await T.sleep(150);
        }
        return test();
    }

    async function close(d) {
        var btn = labelled(d, CLOSE) || labelled(document, CLOSE);
        if (btn) btn.click();
        else document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', keyCode: 27, bubbles: true }));
        var gone = await waitFor(function () { return !dialog(); }, 2500);
        if (!gone) history.back();
        await waitFor(function () { return !dialog(); }, 2500);
    }

    function pictures(scope, urls) {
        scope.querySelectorAll('img').forEach(function (img) {
            var src = T.biggestSrc(img);
            if (!/^https:\/\/[^/]*(cdninstagram\.com|fbcdn\.net)\//i.test(src)) return;
            if (/profile picture|صورة الملف الشخصي/i.test(img.getAttribute('alt') || '')) return;
            var w = img.naturalWidth || parseInt(img.getAttribute('width') || '0', 10);
            var h = img.naturalHeight || parseInt(img.getAttribute('height') || '0', 10);
            if ((w && w < 150) || (h && h < 150) || img.closest('header')) return;
            if (urls.indexOf(src) === -1) urls.push(src);
        });
    }

    async function read(a, owner) {
        var url = urlOf(a);
        if (!url) return { later: true };
        if (!owner.onOwnProfile) return { skip: 'someone else' };
        a.scrollIntoView({ block: 'center' });
        a.click();
        var d = await waitFor(function () {
            var x = dialog();
            return x && x.querySelector('time[datetime]') ? x : null;
        }, 6000);
        if (!d) { if (dialog()) await close(dialog()); return { later: true }; }
        try {
            var post = d.querySelector('article') || d;
            // Collaborations name more than one account; the owner must be one of them.
            var authors = [];
            (post.querySelector('header') || post).querySelectorAll('a[href]').forEach(function (l) {
                var k = profileKey(l.getAttribute('href'));
                if (k && authors.indexOf(k) === -1) authors.push(k);
            });
            if (authors.length && authors.indexOf(owner.key) === -1) return { skip: 'someone else' };

            // The caption is the first item of the comment list, written in an h1.
            var cap = post.querySelector('h1');
            var text = cap ? T.readableText(cap) : '';
            var time = post.querySelector('time[datetime]');
            var item = { source_url: url, text: text, images: [], is_video: false };
            if (time) item.created_at = time.getAttribute('datetime');

            // Pictures of a carousel: press its Next arrow until it is gone.
            var media = post.querySelector('div[role="presentation"], ul') ? post : d;
            var urls = [];
            pictures(media, urls);
            for (var i = 0; i < 12; i++) {
                var next = labelled(post, NEXT);
                if (!next || next.closest('div[role="dialog"]') !== d || (post !== d && !post.contains(next))) break;
                next.click();
                await T.sleep(450);
                pictures(media, urls);
            }
            item.images = urls.slice(0, 10);
            if (post.querySelector('video') || /\/reel\//.test(url)) {
                item.is_video = true;
                if (!item.text) item.text = '(Video on Instagram.)';
            }
            if (!item.text && !item.images.length) return { skip: 'empty' };
            return { post: item };
        } finally {
            await close(d);
        }
    }

    window.__obReaders.instagram = { items: items, profileKey: profileKey, urlOf: urlOf, read: read };
})();
