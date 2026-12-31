/*
 * Uploaded videos: only one plays at a time, and a longer video goes on where this
 * visitor stopped (kept in their own browser). Listens on the whole page, so posts added
 * by infinite scroll work too. Without JavaScript the browser's player works as usual.
 */
(function () {
  'use strict';

  var MIN_SECONDS = 60; // shorter videos always start from the beginning
  var saved = {};

  function mine(e) { return e.target && e.target.matches && e.target.matches('article video.video') ? e.target : null; }
  function key(v) { return 'ob-watched:' + new URL(v.currentSrc || v.src, location.href).pathname; }
  function store(k, value) {
    try {
      if (value === undefined) return localStorage.getItem(k);
      if (value === null) localStorage.removeItem(k); else localStorage.setItem(k, value);
    } catch (err) { /* storage is off */ }
    return null;
  }

  document.addEventListener('play', function (e) {
    if (!mine(e)) return;
    document.querySelectorAll('article video.video').forEach(function (v) { if (v !== e.target) v.pause(); });
  }, true);

  document.addEventListener('loadedmetadata', function (e) {
    var v = mine(e);
    if (!v || !(v.duration >= MIN_SECONDS)) return;
    var at = parseFloat(store(key(v)) || '0');
    if (at > 5 && at < v.duration - 10 && v.currentTime < 1) v.currentTime = at;
  }, true);

  document.addEventListener('timeupdate', function (e) {
    var v = mine(e);
    if (!v || !(v.duration >= MIN_SECONDS)) return;
    var k = key(v);
    if (Math.abs((saved[k] || 0) - v.currentTime) < 5) return;
    saved[k] = v.currentTime;
    store(k, String(Math.floor(v.currentTime)));
  }, true);

  document.addEventListener('ended', function (e) {
    var v = mine(e);
    if (v) store(key(v), null);
  }, true);
})();
