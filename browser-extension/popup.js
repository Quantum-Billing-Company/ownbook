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

function read() {
    return {
        siteUrl: $('siteUrl').value.trim().replace(/\/+$/, ''),
        token: $('token').value.trim(),
        profileUrl: $('profileUrl').value.trim(),
        ownerName: $('ownerName').value.trim(),
        publishNow: $('publishNow').checked,
        maxPosts: Math.max(1, Math.min(200, parseInt($('maxPosts').value, 10) || 20)),
        autoMinutes: parseInt($('autoMinutes').value, 10) || 0,
        onlyNew: $('onlyNew').checked
    };
}

function originPattern(url) {
    var u = new URL(url);
    return u.protocol + '//' + u.host + '/*';
}

function send(msg) {
    return new Promise(function (resolve) { chrome.runtime.sendMessage(msg, resolve); });
}

async function load() {
    var s = await chrome.storage.local.get(FIELDS.concat(['log']));
    FIELDS.forEach(function (f) {
        if (s[f] === undefined) return;
        var el = $(f);
        if (el.type === 'checkbox') el.checked = !!s[f]; else el.value = s[f];
    });
    showLog(s.log);
}

async function save() {
    var v = read();
    try {
        var site = new URL(v.siteUrl);
        if (site.protocol !== 'https:' && site.hostname !== 'localhost') {
            say('Use your site\'s https:// address, so the key is sent safely.', true);
            return false;
        }
    } catch (e) {
        say('Enter your site\'s full address, starting with https://', true);
        return false;
    }
    if (!/^https:\/\/(www\.|web\.|m\.)?facebook\.com\/.+/i.test(v.profileUrl)) {
        say('Enter your Facebook profile address, like https://www.facebook.com/your.name', true);
        return false;
    }
    v.profileUrl = v.profileUrl.replace(/^https:\/\/(web\.|m\.)?facebook\.com/i, 'https://www.facebook.com');
    var granted = await chrome.permissions.request({ origins: [originPattern(v.siteUrl)] });
    if (!granted) {
        say('Chrome needs your permission to send posts to your site.', true);
        return false;
    }
    var before = await chrome.storage.local.get({ autoMinutes: 0, profileUrl: '' });
    if (v.autoMinutes > 0 && (before.autoMinutes === 0 || before.profileUrl !== v.profileUrl)) {
        v.baselineDone = false;
    }
    await chrome.storage.local.set(v);
    await send({ type: 'schedule' });
    say('Saved.');
    return true;
}

$('save').addEventListener('click', save);

$('test').addEventListener('click', async function () {
    if (!(await save())) return;
    say('Testing…');
    var r = await send({ type: 'test' });
    say(r.text, !r.ok);
});

$('importTab').addEventListener('click', async function () {
    if (!(await save())) return;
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
    if (!(await save())) return;
    var r = await send({ type: 'autoNow' });
    say(r.text, !r.ok);
});

chrome.storage.onChanged.addListener(function (changes) {
    if (changes.log) showLog(changes.log.newValue);
});

load();
