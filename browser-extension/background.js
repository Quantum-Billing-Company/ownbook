/*
 * Sends the posts that the page readers found (content.js for Facebook, sites/*.js for
 * X, Instagram and Threads) to the site's import address, one post per request, and
 * runs the automatic checks on a timer.
 */
'use strict';

if (typeof OWNBOOK_SITES === 'undefined') importScripts('sites/list.js');

var ALARM = 'llm-social-auto';
var KNOWN_LIMIT = 3000;
var LOG_LIMIT = 60;

function getSettings() {
    return chrome.storage.local.get({
        siteUrl: '', token: '', profileUrl: '', xProfileUrl: '', instagramProfileUrl: '', threadsProfileUrl: '', ownerName: '',
        publishNow: false, maxPosts: 20, autoMinutes: 0, onlyNew: true,
        baselineDone: false, known: [], seen: [], knownText: [], seenText: [], log: [], running: 0
    });
}

// "known" holds only posts the site confirmed (created, or already there).
// "seen" holds posts that automatic copying found when it was turned on: they are
// left out of automatic checks, but Copy from this tab still sends them.
// Before 1.0.3 both went into "known", so a post marked when automatic copying was
// turned on was skipped as "already sent" though it never reached the site. On the
// first run after the update, move the old marks to "seen"; the site refuses
// duplicates, so posts that really were sent are only confirmed again.
async function migrate() {
    var s = await chrome.storage.local.get({ storeVersion: 1, known: [], seen: [] });
    if (s.storeVersion >= 2) return;
    var seen = Array.from(new Set(s.seen.concat(s.known))).slice(-KNOWN_LIMIT);
    await chrome.storage.local.set({ storeVersion: 2, known: [], seen: seen });
}

// A fingerprint of a post's own words, the same as the site's App\Support\ContentHash:
// letters and digits only, the extension's own share/quote lines and Facebook's
// "See more" label left out, nothing for texts under 20 letters. Facebook gives one post
// different addresses on different visits (pfbid links change, photo posts come as photo
// or post addresses), so the address alone can't tell that a post was already copied.
async function textKey(text) {
    if (!text) return null;
    var kept = String(text).split(/\r\n|\r|\n/).map(function (l) { return l.trim(); }).filter(function (l) {
        return !/^(>|Shared a post by |Reposted a post by |Quoting |\((Video on|The rest of this post is on) )/.test(l);
    }).join(' ').replace(/\b(See more|See less)\b/g, ' ');
    var letters = (kept.toLowerCase().match(/[\p{L}\p{N}]+/gu) || []).join('');
    if (Array.from(letters).length < 20) return null;
    var digest = await crypto.subtle.digest('SHA-1', new TextEncoder().encode(letters));
    return Array.from(new Uint8Array(digest)).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
}

async function log(line) {
    var s = await chrome.storage.local.get({ log: [] });
    var entry = new Date().toLocaleString() + ' · ' + line;
    var list = [entry].concat(s.log).slice(0, LOG_LIMIT);
    await chrome.storage.local.set({ log: list });
}

function siteBase(url) {
    return String(url || '').trim().replace(/\/+$/, '');
}

// The owner's profile key on a site, from the profile address in the settings.
function ownerKeyFor(settings, site) {
    return ownbookOwnerKey(site, settings[OWNBOOK_SITES[site].field]);
}

// Facebook's automatic-copying start point keeps its old name; the others have their own.
function baselineKey(site) {
    return site === 'facebook' ? 'baselineDone' : 'baselineDone_' + site;
}

async function siteAllowed(site) {
    var origins = OWNBOOK_SITES[site].origins;
    if (!origins.length || !chrome.permissions || !chrome.permissions.contains) return true;
    return chrome.permissions.contains({ origins: origins });
}

async function api(settings, path, body) {
    var res = await fetch(siteBase(settings.siteUrl) + path, {
        method: body ? 'POST' : 'GET',
        headers: {
            'Authorization': 'Bearer ' + settings.token,
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        },
        credentials: 'omit',
        body: body ? JSON.stringify(body) : undefined
    });
    var data = null;
    try { data = await res.json(); } catch (e) { /* not JSON */ }
    return { status: res.status, data: data };
}

function toBase64(buffer) {
    var bytes = new Uint8Array(buffer);
    var chunk = 0x8000;
    var parts = [];
    for (var i = 0; i < bytes.length; i += chunk) {
        parts.push(String.fromCharCode.apply(null, bytes.subarray(i, i + chunk)));
    }
    return btoa(parts.join(''));
}

async function fetchImage(url) {
    try {
        var res = await fetch(url, { credentials: 'omit' });
        if (!res.ok) return null;
        var type = res.headers.get('content-type') || '';
        if (!/^image\/(jpeg|png|gif|webp)/i.test(type)) return null;
        var buf = await res.arrayBuffer();
        if (buf.byteLength > 9 * 1024 * 1024) return null;
        return toBase64(buf);
    } catch (e) {
        return null;
    }
}

async function sendPost(settings, post) {
    var images = [];
    for (var i = 0; i < post.images.length; i++) {
        var b = await fetchImage(post.images[i]);
        if (b) images.push(b);
    }
    var body = { source_url: post.source_url, text: post.text, images: images, is_video: post.is_video, publish: !!settings.publishNow };
    // A shared post: the site shows the original post from its address.
    if (post.link_url) body.link_url = post.link_url;
    // X, Instagram and Threads show each post's date; the site keeps it as the post's date.
    if (post.created_at) body.created_at = post.created_at;
    var res = await api(settings, '/api/import', body);
    // Hosts with a small upload limit: try again with fewer pictures.
    while (res.status === 413 && body.images.length > 1) {
        body.images = body.images.slice(0, Math.ceil(body.images.length / 2));
        res = await api(settings, '/api/import', body);
    }
    return res;
}

async function remember(urls, key) {
    key = key || 'known';
    var d = {}; d[key] = [];
    var s = await chrome.storage.local.get(d);
    var set = new Set(s[key]);
    urls.forEach(function (u) { set.add(u); });
    var out = {}; out[key] = Array.from(set).slice(-KNOWN_LIMIT);
    await chrome.storage.local.set(out);
}

// One piece of a run: content.js scrolls a few times and returns the posts it found
// since the last piece. The same run id carries on where the last piece stopped.
async function collectPiece(tabId, settings, site, opts, useSeen) {
    var known = {}, seen = {};
    settings.known.forEach(function (u) { known[u] = true; });
    if (useSeen) settings.seen.forEach(function (u) { if (!known[u]) seen[u] = true; });
    await chrome.scripting.executeScript({ target: { tabId: tabId }, files: OWNBOOK_SITES[site].files });
    var results = await chrome.scripting.executeScript({
        target: { tabId: tabId },
        func: function (o) { return o.site === 'facebook' ? window.__llmSocialCollect(o) : window.__obCollect(o); },
        args: [Object.assign({ site: site, ownerKey: ownerKeyFor(settings, site), ownerName: settings.ownerName, known: known, seen: seen }, opts)]
    });
    return results && results[0] ? results[0].result : null;
}

var SKIP_WORDS = {
    'already sent': 'already on your site',
    'older': 'older than automatic copying (Copy from this tab sends these)',
    'someone else': 'written by someone else',
    'ad': 'ads',
    'empty': 'with nothing to copy',
    'no link': 'whose address the page didn\'t show'
};

function withOlder(skipped, n) {
    var out = Object.assign({}, skipped || {});
    if (n) out.older = (out.older || 0) + n;
    return out;
}

function skippedText(skipped) {
    var parts = Object.keys(skipped || {}).map(function (k) { return skipped[k] + ' ' + (SKIP_WORDS[k] || k); });
    return parts.length ? ' Left out: ' + parts.join(', ') + '.' : '';
}

async function progress(text) {
    await chrome.storage.local.set({ progress: text, running: text ? Date.now() : 0 });
}

// Copy from this tab scrolls to the end of the profile (up to MANUAL_LIMIT posts),
// sending posts as it finds them. Automatic checks look at the newest posts only.
var MANUAL_LIMIT = 2000;
var MANUAL_PIECES = 80; // 10 scrolls each, about 20 minutes in all

async function importFromTab(tabId, options) {
    options = options || {};
    var site = options.site || 'facebook';
    var siteName = OWNBOOK_SITES[site].name;
    var settings = await getSettings();
    if (!settings.siteUrl || !settings.token || !ownerKeyFor(settings, site)) {
        throw new Error('Set the site address, the key and your ' + siteName + ' profile address first.');
    }
    if (settings.running && Date.now() - settings.running < 10 * 60 * 1000) throw new Error('Copying is already running.');
    await chrome.storage.local.set({ running: Date.now(), stopRequested: false });

    var run = 'run-' + Date.now() + '-' + Math.random().toString(36).slice(2);
    var manual = !options.auto;
    // Instagram opens each post to read it, so its pieces stop after fewer posts.
    var pieceMax = site === 'instagram' ? 12 : 40;
    var piece = manual
        ? { run: run, rounds: 10, maxPosts: MANUAL_LIMIT, pieceMax: pieceMax }
        : Object.assign({ run: run, maxPosts: settings.maxPosts }, options.collect || {});
    var pieces = manual ? MANUAL_PIECES : 1;
    var where = settings.publishNow ? 'published' : 'saved as drafts';
    var found = 0, sent = 0, already = 0, failed = 0, shares = 0, lastError = '', stopped = false;
    var last = null, baseline = [], baselineText = [], olderText = 0;

    try {
        await migrate();
        settings = await getSettings();
        for (var n = 0; n < pieces; n++) {
            // Only automatic checks leave out posts marked when automatic copying was turned on.
            var got = await collectPiece(tabId, settings, site, piece, !manual);
            if (!got) throw new Error('Could not read this ' + siteName + ' page.');
            last = got;
            found += got.posts.length;
            if (options.baselineOnly) {
                baseline = baseline.concat(got.posts.map(function (p) { return p.source_url; }));
                for (var b = 0; b < got.posts.length; b++) {
                    var bk = await textKey(got.posts[b].text);
                    if (bk) baselineText.push(bk);
                }
            } else {
                var done = [], doneText = [];
                var knownText = new Set(settings.knownText), seenText = new Set(settings.seenText);
                for (var i = 0; i < got.posts.length; i++) {
                    var post = got.posts[i];
                    // The same words as a post the site already confirmed: the same post under
                    // a new address. Nothing to send, and no pictures to download.
                    var key = await textKey(post.text);
                    if (key && knownText.has(key)) { already++; done.push(post.source_url); continue; }
                    if (key && !manual && seenText.has(key)) { olderText++; continue; }
                    var res = await sendPost(settings, post);
                    if (res.status === 201) { sent++; done.push(post.source_url); if (key) doneText.push(key); if (post.shared) shares++; }
                    else if (res.status === 200 && res.data && res.data.skipped) { already++; done.push(post.source_url); if (key) doneText.push(key); }
                    else if (res.status === 401) { throw new Error('The site refused the key. Make a new key in the dashboard and paste it here.'); }
                    else { failed++; lastError = (res.data && (res.data.message || res.data.error)) || ('error ' + res.status); }
                    if ((await chrome.storage.local.get({ stopRequested: false })).stopRequested) { stopped = true; break; }
                }
                await remember(done);
                await remember(doneText, 'knownText');
                settings = await getSettings();
            }
            if (got.done || stopped) break;
            if ((await chrome.storage.local.get({ stopRequested: false })).stopRequested) { stopped = true; break; }
            if (manual) await progress(siteName + ': found ' + found + ' of your posts so far, sent ' + sent + '. Still scrolling your profile…');
        }

        if (options.baselineOnly) {
            await remember(baseline, 'seen');
            await remember(baselineText, 'seenText');
            var mark = {}; mark[baselineKey(site)] = true;
            await chrome.storage.local.set(mark);
            await log(siteName + ': automatic copying is on. It will copy posts newer than the ' + found + ' it found now. To copy older posts, open your profile and press Copy from this tab.');
            return { sent: 0, found: found };
        }

        var end = stopped ? ' Stopped before the end of your profile.'
            : (manual && last && !last.done ? ' Stopped after ' + found + ' posts; press Copy from this tab again to go on.' : '');
        await log(siteName + ': ' + (options.auto ? 'automatic check: ' : '') + 'found ' + found + ' of your posts. Sent ' + sent + ' (' + where + ')' +
            (shares ? ', ' + shares + ' of them shares' : '') +
            (already ? ', ' + already + ' were already on the site' : '') +
            (failed ? ', ' + failed + ' failed (' + lastError + ')' : '') + '.' + skippedText(withOlder(last && last.skipped, olderText)) + end);
        return { sent: sent, already: already, failed: failed, found: found, stopped: stopped };
    } finally {
        await chrome.storage.local.set({ running: 0, progress: '', stopRequested: false });
    }
}

function waitForLoad(tabId, timeoutMs) {
    return new Promise(function (resolve) {
        var timer = setTimeout(done, timeoutMs);
        function done() {
            clearTimeout(timer);
            chrome.tabs.onUpdated.removeListener(listener);
            resolve();
        }
        function listener(id, info) {
            if (id === tabId && info.status === 'complete') done();
        }
        chrome.tabs.onUpdated.addListener(listener);
    });
}

// Checks each site that has a profile address, one after another, each in a background tab.
async function autoRun() {
    var settings = await getSettings();
    if (!settings.autoMinutes || !settings.siteUrl || !settings.token) return;
    for (var site in OWNBOOK_SITES) {
        if (!ownerKeyFor(settings, site)) continue;
        await autoRunSite(site);
    }
}

async function autoRunSite(site) {
    var settings = await getSettings();
    var info = OWNBOOK_SITES[site];
    if (!(await siteAllowed(site))) {
        await log(info.name + ': automatic check skipped. Open the extension, go to ' + info.name + ' and press Save to allow it.');
        return;
    }
    var tab;
    try {
        tab = await chrome.tabs.create({ url: settings[info.field], active: false });
        await waitForLoad(tab.id, 30000);
        await new Promise(function (r) { setTimeout(r, 4000); });
        var current = await chrome.tabs.get(tab.id);
        if (info.login.test(current.url || '')) {
            await log(info.name + ': automatic check: ' + info.name + ' asked to sign in, so nothing was copied. Sign in to ' + info.name + ' in Chrome.');
            return;
        }
        var baseline = settings.onlyNew && !settings[baselineKey(site)];
        await importFromTab(tab.id, { site: site, auto: true, baselineOnly: baseline, collect: { scrolls: baseline ? 10 : 6, stopWhenKnown: true, pieceMax: site === 'instagram' ? 12 : 40 } });
    } catch (e) {
        await log(info.name + ': automatic check failed: ' + (e && e.message || e));
    } finally {
        if (tab) { try { await chrome.tabs.remove(tab.id); } catch (e) { /* already closed */ } }
    }
}

async function scheduleAlarm() {
    var s = await getSettings();
    await chrome.alarms.clear(ALARM);
    if (s.autoMinutes > 0) {
        chrome.alarms.create(ALARM, { delayInMinutes: 1, periodInMinutes: Math.max(15, s.autoMinutes) });
    }
}

chrome.alarms.onAlarm.addListener(function (alarm) {
    if (alarm.name === ALARM) autoRun();
});

// The window saves each field as it is typed, so react to the stored values here.
chrome.storage.onChanged.addListener(function (changes, area) {
    if (area !== 'local') return;
    if (changes.autoMinutes && changes.autoMinutes.oldValue !== changes.autoMinutes.newValue) {
        scheduleAlarm();
        // Turning automatic copying on starts from the posts that are there now.
        if (!changes.autoMinutes.oldValue && changes.autoMinutes.newValue > 0) {
            var all = {};
            Object.keys(OWNBOOK_SITES).forEach(function (site) { all[baselineKey(site)] = false; });
            chrome.storage.local.set(all);
        }
    }
    Object.keys(OWNBOOK_SITES).forEach(function (site) {
        var f = OWNBOOK_SITES[site].field;
        if (changes[f] && changes[f].oldValue !== changes[f].newValue) {
            var one = {}; one[baselineKey(site)] = false;
            chrome.storage.local.set(one);
        }
    });
});

chrome.runtime.onInstalled.addListener(async function () {
    await migrate();
    await scheduleAlarm();
});
chrome.runtime.onStartup.addListener(function () {
    chrome.storage.local.set({ running: 0 });
    scheduleAlarm();
});

chrome.runtime.onMessage.addListener(function (msg, sender, reply) {
    (async function () {
        try {
            if (msg.type === 'test') {
                var s = await getSettings();
                var res = await api(s, '/api/import/ping');
                if (res.status === 200 && res.data) {
                    reply({ ok: true, text: 'Connected to ' + (res.data.site || 'your site') + '.' });
                } else if (res.status === 401) {
                    reply({ ok: false, text: 'The site refused the key.' });
                } else {
                    reply({ ok: false, text: 'The site answered ' + res.status + '. Check the address.' });
                }
            } else if (msg.type === 'importTab') {
                var site = msg.site;
                if (!site && chrome.tabs.get) {
                    try { site = ownbookSiteOf((await chrome.tabs.get(msg.tabId)).url); } catch (e) { /* unknown tab */ }
                }
                var r = await importFromTab(msg.tabId, { site: site || 'facebook' });
                reply({ ok: true, text: (r.stopped ? 'Stopped. ' : '') + 'Sent ' + r.sent + ' of ' + r.found + ' posts found.' });
            } else if (msg.type === 'stop') {
                await chrome.storage.local.set({ stopRequested: true });
                reply({ ok: true, text: 'Stopping after the post being sent now.' });
            } else if (msg.type === 'schedule') {
                await scheduleAlarm();
                reply({ ok: true });
            } else if (msg.type === 'autoNow') {
                autoRun();
                reply({ ok: true, text: 'Checking your profiles in a background tab.' });
            } else {
                reply({ ok: false, text: 'Unknown request.' });
            }
        } catch (e) {
            await log('Error: ' + (e && e.message || e));
            reply({ ok: false, text: String(e && e.message || e) });
        }
    })();
    return true;
});
