/*
 * Sends the posts that content.js found to the site's import address,
 * one post per request, and runs the automatic check on a timer.
 */
'use strict';

var ALARM = 'llm-social-auto';
var KNOWN_LIMIT = 3000;
var LOG_LIMIT = 60;

function getSettings() {
    return chrome.storage.local.get({
        siteUrl: '', token: '', profileUrl: '', ownerName: '',
        publishNow: false, maxPosts: 20, autoMinutes: 0, onlyNew: true,
        baselineDone: false, known: [], seen: [], log: [], running: 0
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

async function log(line) {
    var s = await chrome.storage.local.get({ log: [] });
    var entry = new Date().toLocaleString() + ' · ' + line;
    var list = [entry].concat(s.log).slice(0, LOG_LIMIT);
    await chrome.storage.local.set({ log: list });
}

function siteBase(url) {
    return String(url || '').trim().replace(/\/+$/, '');
}

function ownerKeyOf(profileUrl) {
    try {
        var u = new URL(profileUrl);
        if (/^\/profile\.php$/i.test(u.pathname)) return u.searchParams.get('id') ? 'id:' + u.searchParams.get('id') : null;
        var m = u.pathname.match(/^\/people\/[^/]+\/(\d+)/i);
        if (m) return 'id:' + m[1];
        m = u.pathname.match(/^\/([A-Za-z0-9.\-]{3,})\/?$/);
        return m ? 'u:' + m[1].toLowerCase() : null;
    } catch (e) {
        return null;
    }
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
async function collectPiece(tabId, settings, opts, useSeen) {
    var known = {}, seen = {};
    settings.known.forEach(function (u) { known[u] = true; });
    if (useSeen) settings.seen.forEach(function (u) { if (!known[u]) seen[u] = true; });
    await chrome.scripting.executeScript({ target: { tabId: tabId }, files: ['content.js'] });
    var results = await chrome.scripting.executeScript({
        target: { tabId: tabId },
        func: function (o) { return window.__llmSocialCollect(o); },
        args: [Object.assign({ ownerKey: ownerKeyOf(settings.profileUrl), ownerName: settings.ownerName, known: known, seen: seen }, opts)]
    });
    return results && results[0] ? results[0].result : null;
}

var SKIP_WORDS = {
    'already sent': 'already on your site',
    'older': 'older than automatic copying (Copy from this tab sends these)',
    'someone else': 'written by someone else',
    'ad': 'ads',
    'empty': 'with nothing to copy',
    'no link': 'whose address Facebook didn\'t show'
};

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
    var settings = await getSettings();
    if (!settings.siteUrl || !settings.token || !ownerKeyOf(settings.profileUrl)) {
        throw new Error('Set the site address, the key and your Facebook profile address first.');
    }
    if (settings.running && Date.now() - settings.running < 10 * 60 * 1000) throw new Error('Copying is already running.');
    await chrome.storage.local.set({ running: Date.now(), stopRequested: false });

    var run = 'run-' + Date.now() + '-' + Math.random().toString(36).slice(2);
    var manual = !options.auto;
    var piece = manual
        ? { run: run, rounds: 10, maxPosts: MANUAL_LIMIT }
        : Object.assign({ run: run, maxPosts: settings.maxPosts }, options.collect || {});
    var pieces = manual ? MANUAL_PIECES : 1;
    var where = settings.publishNow ? 'published' : 'saved as drafts';
    var found = 0, sent = 0, already = 0, failed = 0, shares = 0, lastError = '', stopped = false;
    var last = null, baseline = [];

    try {
        await migrate();
        settings = await getSettings();
        for (var n = 0; n < pieces; n++) {
            // Only automatic checks leave out posts marked when automatic copying was turned on.
            var got = await collectPiece(tabId, settings, piece, !manual);
            if (!got) throw new Error('Could not read this Facebook page.');
            last = got;
            found += got.posts.length;
            if (options.baselineOnly) {
                baseline = baseline.concat(got.posts.map(function (p) { return p.source_url; }));
            } else {
                var done = [];
                for (var i = 0; i < got.posts.length; i++) {
                    var post = got.posts[i];
                    var res = await sendPost(settings, post);
                    if (res.status === 201) { sent++; done.push(post.source_url); if (post.shared) shares++; }
                    else if (res.status === 200 && res.data && res.data.skipped) { already++; done.push(post.source_url); }
                    else if (res.status === 401) { throw new Error('The site refused the key. Make a new key in the dashboard and paste it here.'); }
                    else { failed++; lastError = (res.data && (res.data.message || res.data.error)) || ('error ' + res.status); }
                    if ((await chrome.storage.local.get({ stopRequested: false })).stopRequested) { stopped = true; break; }
                }
                await remember(done);
                settings = await getSettings();
            }
            if (got.done || stopped) break;
            if ((await chrome.storage.local.get({ stopRequested: false })).stopRequested) { stopped = true; break; }
            if (manual) await progress('Copying: found ' + found + ' of your posts so far, sent ' + sent + '. Still scrolling your profile…');
        }

        if (options.baselineOnly) {
            await remember(baseline, 'seen');
            await chrome.storage.local.set({ baselineDone: true });
            await log('Automatic copying is on. It will copy posts newer than the ' + found + ' it found now. To copy older posts, open your profile and press Copy from this tab.');
            return { sent: 0, found: found };
        }

        var end = stopped ? ' Stopped before the end of your profile.'
            : (manual && last && !last.done ? ' Stopped after ' + found + ' posts; press Copy from this tab again to go on.' : '');
        await log((options.auto ? 'Automatic check: ' : '') + 'Found ' + found + ' of your posts. Sent ' + sent + ' (' + where + ')' +
            (shares ? ', ' + shares + ' of them shares' : '') +
            (already ? ', ' + already + ' were already on the site' : '') +
            (failed ? ', ' + failed + ' failed (' + lastError + ')' : '') + '.' + skippedText(last && last.skipped) + end);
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

async function autoRun() {
    var settings = await getSettings();
    if (!settings.autoMinutes || !settings.siteUrl || !settings.token || !ownerKeyOf(settings.profileUrl)) return;
    var tab;
    try {
        tab = await chrome.tabs.create({ url: settings.profileUrl, active: false });
        await waitForLoad(tab.id, 30000);
        await new Promise(function (r) { setTimeout(r, 4000); });
        var current = await chrome.tabs.get(tab.id);
        if (/\/login|checkpoint/i.test(current.url || '')) {
            await log('Automatic check: Facebook asked to sign in, so nothing was copied. Sign in to Facebook in Chrome.');
            return;
        }
        var baseline = settings.onlyNew && !settings.baselineDone;
        await importFromTab(tab.id, { auto: true, baselineOnly: baseline, collect: { scrolls: baseline ? 10 : 6, stopWhenKnown: true } });
    } catch (e) {
        await log('Automatic check failed: ' + (e && e.message || e));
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
        if (!changes.autoMinutes.oldValue && changes.autoMinutes.newValue > 0) chrome.storage.local.set({ baselineDone: false });
    }
    if (changes.profileUrl && changes.profileUrl.oldValue !== changes.profileUrl.newValue) {
        chrome.storage.local.set({ baselineDone: false });
    }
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
                var r = await importFromTab(msg.tabId);
                reply({ ok: true, text: (r.stopped ? 'Stopped. ' : '') + 'Sent ' + r.sent + ' of ' + r.found + ' posts found.' });
            } else if (msg.type === 'stop') {
                await chrome.storage.local.set({ stopRequested: true });
                reply({ ok: true, text: 'Stopping after the post being sent now.' });
            } else if (msg.type === 'schedule') {
                await scheduleAlarm();
                reply({ ok: true });
            } else if (msg.type === 'autoNow') {
                autoRun();
                reply({ ok: true, text: 'Checking your profile in a background tab.' });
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
