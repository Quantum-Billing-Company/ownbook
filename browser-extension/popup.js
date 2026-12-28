'use strict';

var FIELDS = ['siteUrl', 'token', 'profileUrl', 'ownerName', 'publishNow', 'maxPosts', 'autoMinutes', 'onlyNew'];
var $ = function (id) { return document.getElementById(id); };

function say(text, isError) {
    var m = $('msg');
    m.textContent = text || '';
    m.className = 'msg' + (isError ? ' err' : '');
}

function showLog(list) {
    $('log').textContent = (list || []).join('\n') || 'Nothing copied yet.';
}

// The values as typed, tidied but not checked, so half-filled settings can be kept.
function read() {
    return {
        siteUrl: $('siteUrl').value.trim().replace(/\/+$/, ''),
        token: $('token').value.trim(),
        profileUrl: $('profileUrl').value.trim().replace(/^https:\/\/(web\.|m\.)?facebook\.com/i, 'https://www.facebook.com'),
        ownerName: $('ownerName').value.trim(),
        publishNow: $('publishNow').checked,
        maxPosts: Math.max(1, Math.min(200, parseInt($('maxPosts').value, 10) || 20)),
        autoMinutes: parseInt($('autoMinutes').value, 10) || 0,
        onlyNew: $('onlyNew').checked
    };
}

function siteProblem(v) {
    if (!v.siteUrl) return 'your site\'s address';
    try {
        var site = new URL(v.siteUrl);
        if (site.protocol !== 'https:' && site.hostname !== 'localhost') return 'your site\'s https:// address';
    } catch (e) {
        return 'your site\'s full address, starting with https://';
    }
    return '';
}

// What is still missing for each kind of action.
function missing(v, needProfile) {
    var out = [];
    var site = siteProblem(v);
    if (site) out.push(site);
    if (!v.token) out.push('the key from your site\'s dashboard');
    if (needProfile && !/^https:\/\/www\.facebook\.com\/.+/i.test(v.profileUrl)) out.push('your Facebook profile address, like https://www.facebook.com/your.name');
    return out;
}

function list(items) {
    if (items.length < 2) return items.join('');
    return items.slice(0, -1).join(', ') + ' and ' + items[items.length - 1];
}

function originPattern(url) {
    var u = new URL(url);
    return u.protocol + '//' + u.host + '/*';
}

function send(msg) {
    return new Promise(function (resolve) { chrome.runtime.sendMessage(msg, resolve); });
}

async function load() {
    var s = await chrome.storage.local.get(FIELDS.concat(['log', 'progress']));
    FIELDS.forEach(function (f) {
        if (s[f] === undefined) return;
        var el = $(f);
        if (el.type === 'checkbox') el.checked = !!s[f]; else el.value = s[f];
    });
    showLog(s.log);
    if (s.progress) say(s.progress);
}

// Keeps what is typed right away. Chrome closes this window as soon as it loses focus,
// so waiting for the Save button lost everything typed before a click elsewhere.
// background.js reacts to the stored change (schedule, automatic-copying start point),
// so nothing here has to finish after the window closes.
var keeping = Promise.resolve();
function keep() {
    keeping = chrome.storage.local.set(read());
    return keeping;
}

FIELDS.forEach(function (f) {
    var el = $(f);
    el.addEventListener(el.type === 'checkbox' || el.tagName === 'SELECT' ? 'change' : 'input', keep);
});

// Asks Chrome for access to the site once its address is right. Chrome allows this only
// right after a button press, so call it before waiting on anything else.
function allowSite(v) {
    if (siteProblem(v)) return Promise.resolve(true);
    return chrome.permissions.request({ origins: [originPattern(v.siteUrl)] });
}

$('save').addEventListener('click', async function () {
    var v = read();
    var allowed = allowSite(v);
    await keep();
    if (!(await allowed)) {
        say('Saved. Chrome still needs your permission to send posts to your site; press Save again and allow it.', true);
        return;
    }
    var still = missing(v, true);
    if (still.length) say('Saved. To copy posts, also enter ' + list(still) + '.', true);
    else say('Saved.');
});

$('test').addEventListener('click', async function () {
    var v = read();
    var still = missing(v, false);
    var allowed = still.length ? null : allowSite(v);
    await keep();
    if (still.length) { say('To test the connection, enter ' + list(still) + '.', true); return; }
    if (!(await allowed)) { say('Chrome needs your permission to reach your site.', true); return; }
    say('Testing…');
    var r = await send({ type: 'test' });
    say(r.text, !r.ok);
});

$('importTab').addEventListener('click', async function () {
    var v = read();
    var still = missing(v, true);
    var allowed = still.length ? null : allowSite(v);
    await keep();
    if (still.length) { say('To copy posts, enter ' + list(still) + '.', true); return; }
    if (!(await allowed)) { say('Chrome needs your permission to send posts to your site.', true); return; }
    var tabs = await chrome.tabs.query({ active: true, currentWindow: true });
    var tab = tabs[0];
    if (!tab || !/^https:\/\/(www\.|web\.)?facebook\.com\//i.test(tab.url || '')) {
        say('Open your Facebook profile in this tab first.', true);
        return;
    }
    $('importTab').disabled = true;
    say('Scrolling and copying. Keep this tab open…');
    var r = await send({ type: 'importTab', tabId: tab.id, scrolls: 15 });
    $('importTab').disabled = false;
    say(r.text, !r.ok);
});

$('autoNow').addEventListener('click', async function () {
    var v = read();
    var still = missing(v, true);
    var allowed = still.length ? null : allowSite(v);
    await keep();
    if (still.length) { say('To check for new posts, enter ' + list(still) + '.', true); return; }
    if (!(await allowed)) { say('Chrome needs your permission to send posts to your site.', true); return; }
    var r = await send({ type: 'autoNow' });
    say(r.text, !r.ok);
});

$('stop').addEventListener('click', async function () {
    var r = await send({ type: 'stop' });
    say(r.text, !r.ok);
});

chrome.storage.onChanged.addListener(function (changes) {
    if (changes.log) showLog(changes.log.newValue);
    if (changes.progress && changes.progress.newValue) say(changes.progress.newValue);
});

load();
