/*
 * The sites the extension can copy from. Loaded by background.js (importScripts) and
 * popup.html, so both use the same addresses and permissions.
 *
 * field:   the setting that holds the owner's profile address on that site
 * pages:   tab addresses that belong to the site
 * files:   scripts run in the tab (content.js is Facebook's own, older reader)
 * origins: what Chrome must allow; Facebook's are in the manifest, the others are asked
 *          for when the user enters a profile on that site
 * login:   addresses the site shows instead of the profile when signed out
 */
var OWNBOOK_SITES = {
    facebook: {
        name: 'Facebook',
        field: 'profileUrl',
        example: 'https://www.facebook.com/your.name',
        pages: /^https:\/\/(www\.|web\.|m\.)?facebook\.com\//i,
        files: ['content.js'],
        origins: [],
        login: /\/login|checkpoint/i
    },
    x: {
        name: 'X',
        field: 'xProfileUrl',
        example: 'https://x.com/your_name',
        pages: /^https:\/\/(www\.|mobile\.)?(x|twitter)\.com\//i,
        files: ['sites/common.js', 'sites/x.js'],
        origins: ['https://x.com/*', 'https://twitter.com/*', 'https://pbs.twimg.com/*'],
        login: /\/i\/flow\/login|\/login/i
    },
    instagram: {
        name: 'Instagram',
        field: 'instagramProfileUrl',
        example: 'https://www.instagram.com/your.name',
        pages: /^https:\/\/(www\.)?instagram\.com\//i,
        files: ['sites/common.js', 'sites/instagram.js'],
        origins: ['https://www.instagram.com/*', 'https://*.cdninstagram.com/*'],
        login: /\/accounts\/login/i
    },
    threads: {
        name: 'Threads',
        field: 'threadsProfileUrl',
        example: 'https://www.threads.com/@your.name',
        pages: /^https:\/\/(www\.)?threads\.(com|net)\//i,
        files: ['sites/common.js', 'sites/threads.js'],
        origins: ['https://www.threads.com/*', 'https://www.threads.net/*', 'https://*.cdninstagram.com/*'],
        login: /\/login/i
    }
};

// The site a tab address belongs to, or null.
function ownbookSiteOf(url) {
    for (var k in OWNBOOK_SITES) {
        if (OWNBOOK_SITES[k].pages.test(url || '')) return k;
    }
    return null;
}

// A profile key ("u:name", "id:123", "x:name", "ig:name", "th:name") from a profile
// address on the given site, or null when the address is not a profile.
function ownbookOwnerKey(site, profileUrl) {
    var u;
    try { u = new URL(profileUrl); } catch (e) { return null; }
    var host = u.hostname.toLowerCase().replace(/^(www|web|m|mobile)\./, '');
    var path = u.pathname, m;
    if (site === 'facebook') {
        if (host !== 'facebook.com') return null;
        if (/^\/profile\.php$/i.test(path)) return u.searchParams.get('id') ? 'id:' + u.searchParams.get('id') : null;
        m = path.match(/^\/people\/[^/]+\/(\d+)/i);
        if (m) return 'id:' + m[1];
        m = path.match(/^\/([A-Za-z0-9.\-]{3,})\/?$/);
        return m ? 'u:' + m[1].toLowerCase() : null;
    }
    if (site === 'x') {
        if (host !== 'x.com' && host !== 'twitter.com') return null;
        m = path.match(/^\/([A-Za-z0-9_]{1,15})(\/(with_replies|media))?\/?$/);
        if (!m || /^(home|explore|i|notifications|messages|search|settings|compose|intent|hashtag|share|tos|privacy|login|signup|jobs|lists|bookmarks)$/i.test(m[1])) return null;
        return 'x:' + m[1].toLowerCase();
    }
    if (site === 'instagram') {
        if (host !== 'instagram.com') return null;
        m = path.match(/^\/([A-Za-z0-9._]{1,30})(\/(reels|tagged))?\/?$/);
        if (!m || /^(p|reel|reels|tv|explore|accounts|direct|stories|about|developer|legal|web)$/i.test(m[1])) return null;
        return 'ig:' + m[1].toLowerCase();
    }
    if (site === 'threads') {
        if (host !== 'threads.com' && host !== 'threads.net') return null;
        m = path.match(/^\/@([A-Za-z0-9._]{1,30})(\/(replies|media|reposts))?\/?$/);
        return m ? 'th:' + m[1].toLowerCase() : null;
    }
    return null;
}
