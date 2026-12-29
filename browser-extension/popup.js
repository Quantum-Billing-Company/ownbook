'use strict';

var SITES = OWNBOOK_SITES; // from sites/list.js
var FIELDS = ['siteUrl', 'token', 'profileUrl', 'xProfileUrl', 'instagramProfileUrl', 'threadsProfileUrl', 'ownerName', 'publishNow', 'maxPosts', 'autoMinutes', 'onlyNew'];
var $ = function (id) { return document.getElementById(id); };
var activeTab = null; // the browser tab this window was opened over

function say(text, isError) {
    var m = $('msg');
    m.textContent = text || '';
    m.className = 'msg' + (isError ? ' err' : '');
}

function showLog(list) {
    $('log').textContent = (list || []).join('\n') || 'Nothing copied yet.';
}

// A profile address as typed, tidied: one address form per site, and a bare
// name or @name becomes the profile address on X, Instagram and Threads.
function tidyProfile(site, value) {
    var v = String(value || '').trim();
    if (!v) return '';
    if (site !== 'facebook' && /^@?[A-Za-z0-9._]{1,30}$/.test(v) && !/\.(com|net)$/i.test(v)) {
        var name = v.replace(/^@/, '');
        if (site === 'x') return 'https://x.com/' + name;
        if (site === 'instagram') return 'https://www.instagram.com/' + name;
        if (site === 'threads') return 'https://www.threads.com/@' + name;
    }
    if (!/^https?:\/\//i.test(v) && /^(www\.|m\.|web\.|mobile\.)?(facebook|x|twitter|instagram|threads)\.(com|net)\//i.test(v)) v = 'https://' + v;
    if (site === 'facebook') return v.replace(/^https?:\/\/(www\.|web\.|m\.)?facebook\.com/i, 'https://www.facebook.com');
    if (site === 'x') return v.replace(/^https?:\/\/(www\.|mobile\.)?(x|twitter)\.com/i, 'https://x.com');
    if (site === 'instagram') return v.replace(/^https?:\/\/(www\.)?instagram\.com/i, 'https://www.instagram.com');
    if (site === 'threads') return v.replace(/^https?:\/\/(www\.)?threads\.(com|net)/i, 'https://www.threads.com');
    return v;
}

// The values as typed, tidied but not checked, so half-filled settings can be kept.
function read() {
    var v = {
        siteUrl: $('siteUrl').value.trim().replace(/\/+$/, ''),
        token: $('token').value.trim(),
        ownerName: $('ownerName').value.trim(),
        publishNow: $('publishNow').checked,
        maxPosts: Math.max(1, Math.min(200, parseInt($('maxPosts').value, 10) || 20)),
        autoMinutes: parseInt($('autoMinutes').value, 10) || 0,
        onlyNew: $('onlyNew').checked
    };
    Object.keys(SITES).forEach(function (site) {
        var f = SITES[site].field;
        v[f] = tidyProfile(site, $(f).value);
    });
    return v;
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

function hasProfile(v, site) {
    return !!ownbookOwnerKey(site, v[SITES[site].field]);
}

function profileWords(site) {
    return 'your ' + SITES[site].name + ' profile address, like ' + SITES[site].example;
}

// What is still missing. `site`: a site whose profile is needed; 'any': at least one profile.
function missing(v, site) {
    var out = [];
    var problem = siteProblem(v);
    if (problem) out.push(problem);
    if (!v.token) out.push('the key from your site\'s dashboard');
    if (site === 'any' && !Object.keys(SITES).some(function (s) { return hasProfile(v, s); })) {
        out.push('your profile address on at least one site (Facebook, X, Instagram or Threads)');
    } else if (site && site !== 'any' && !hasProfile(v, site)) {
        out.push(profileWords(site));
    }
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

// Shows a check mark on the tab of each site that has a profile address.
function markTabs(v) {
    Object.keys(SITES).forEach(function (site) {
        var b = $('tab-' + site);
        var mark = b.querySelector('.ok');
        if (hasProfile(v, site) && !mark) {
            mark = document.createElement('span');
            mark.className = 'ok';
            mark.textContent = '✓';
            b.appendChild(mark);
        } else if (!hasProfile(v, site) && mark) {
            mark.remove();
        }
    });
    var siteMark = $('tab-site').querySelector('.ok');
    var siteReady = !siteProblem(v) && !!v.token;
    if (siteReady && !siteMark) {
        siteMark = document.createElement('span');
        siteMark.className = 'ok';
        siteMark.textContent = '✓';
        $('tab-site').appendChild(siteMark);
    } else if (!siteReady && siteMark) {
        siteMark.remove();
    }
}

function showTab(name) {
    document.querySelectorAll('.tabs button').forEach(function (b) {
        var on = b.getAttribute('data-tab') === name;
        b.classList.toggle('active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    document.querySelectorAll('.panel').forEach(function (p) {
        p.classList.toggle('active', p.id === 'panel-' + name);
    });
}

document.querySelectorAll('.tabs button').forEach(function (b) {
    b.addEventListener('click', function () {
        var name = b.getAttribute('data-tab');
        showTab(name);
        chrome.storage.local.set({ popupTab: name });
    });
});

async function load() {
    var s = await chrome.storage.local.get(FIELDS.concat(['log', 'progress', 'popupTab']));
    FIELDS.forEach(function (f) {
        if (s[f] === undefined) return;
        var el = $(f);
        if (el.type === 'checkbox') el.checked = !!s[f]; else el.value = s[f];
    });
    showLog(s.log);
    markTabs(read());
    if (s.progress) say(s.progress);
    try {
        var tabs = await chrome.tabs.query({ active: true, currentWindow: true });
        activeTab = tabs && tabs[0] || null;
    } catch (e) { activeTab = null; }
    var here = activeTab && ownbookSiteOf(activeTab.url);
    // Open on the site of the page you are on; the first time, on Your site.
    showTab(siteProblem(read()) || !read().token ? 'site' : (here || s.popupTab || 'site'));
}

// Keeps what is typed right away. Chrome closes this window as soon as it loses focus,
// so waiting for the Save button lost everything typed before a click elsewhere.
// background.js reacts to the stored change (schedule, automatic-copying start point),
// so nothing here has to finish after the window closes.
var keeping = Promise.resolve();
function keep() {
    var v = read();
    markTabs(v);
    keeping = chrome.storage.local.set(v);
    return keeping;
}

FIELDS.forEach(function (f) {
    var el = $(f);
    el.addEventListener(el.type === 'checkbox' || el.tagName === 'SELECT' ? 'change' : 'input', keep);
});

// Asks Chrome for access to the site and to the social sites the user entered (or the
// one named). Chrome allows this only right after a button press, so call it before
// waiting on anything else.
function allow(v, sites) {
    var origins = [];
    if (!siteProblem(v)) origins.push(originPattern(v.siteUrl));
    (sites || []).forEach(function (site) { origins = origins.concat(SITES[site].origins); });
    if (!origins.length) return Promise.resolve(true);
    return chrome.permissions.request({ origins: origins });
}

function enteredSites(v) {
    return Object.keys(SITES).filter(function (site) { return hasProfile(v, site); });
}

$('save').addEventListener('click', async function () {
    var v = read();
    var allowed = allow(v, enteredSites(v));
    await keep();
    if (!(await allowed)) {
        say('Saved. Chrome still needs your permission to reach your site and the sites you entered; press Save again and allow it.', true);
        return;
    }
    var still = missing(v, 'any');
    if (still.length) say('Saved. To copy posts, also enter ' + list(still) + '.', true);
    else say('Saved.');
});

$('test').addEventListener('click', async function () {
    var v = read();
    var still = missing(v, null);
    var allowed = still.length ? null : allow(v, []);
    await keep();
    if (still.length) { say('To test the connection, enter ' + list(still) + '.', true); return; }
    if (!(await allowed)) { say('Chrome needs your permission to reach your site.', true); return; }
    say('Testing…');
    var r = await send({ type: 'test' });
    say(r.text, !r.ok);
});

$('importTab').addEventListener('click', async function () {
    var v = read();
    var tab = activeTab;
    if (!tab) { // pressed before the window finished opening
        try { tab = (await chrome.tabs.query({ active: true, currentWindow: true }))[0]; } catch (e) { tab = null; }
    }
    var site = tab && ownbookSiteOf(tab.url);
    var still = site ? missing(v, site) : [];
    var allowed = site && !still.length ? allow(v, [site]) : null;
    await keep();
    if (!site) { say('Open your profile on Facebook, X, Instagram or Threads in this tab first.', true); return; }
    if (still.length) { showTab(siteProblem(v) || !v.token ? 'site' : site); say('To copy posts, enter ' + list(still) + '.', true); return; }
    if (!(await allowed)) { say('Chrome needs your permission to read ' + SITES[site].name + ' and send posts to your site.', true); return; }
    $('importTab').disabled = true;
    say('Scrolling and copying. Keep this tab open…');
    var r = await send({ type: 'importTab', tabId: tab.id, site: site });
    $('importTab').disabled = false;
    say(r.text, !r.ok);
});

$('autoNow').addEventListener('click', async function () {
    var v = read();
    var still = missing(v, 'any');
    var allowed = still.length ? null : allow(v, enteredSites(v));
    await keep();
    if (still.length) { say('To check for new posts, enter ' + list(still) + '.', true); return; }
    if (!(await allowed)) { say('Chrome needs your permission to reach your site and the sites you entered.', true); return; }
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
