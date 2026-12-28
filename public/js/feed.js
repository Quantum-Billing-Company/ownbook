/*
 * Infinite scroll for the feed, topic and hashtag pages.
 *
 * The page itself has normal "Newer" / "Older" links (?page=N), so it works without
 * JavaScript and search engines can reach every page. With JavaScript, the next page is
 * loaded and added below when you get near the end, and the address bar follows the page
 * you are reading, so a refresh or a shared link opens the same place.
 */
(function () {
  'use strict';

  var list = document.getElementById('feed-posts');
  var pager = document.getElementById('feed-pager');
  if (!list || !pager || !('IntersectionObserver' in window) || !window.fetch || !window.DOMParser) return;

  function T(text) { return (window.OB_T && window.OB_T[text]) || text; }

  var nextUrl = pager.getAttribute('data-next');
  if (!nextUrl) return;

  var loading = false;
  var status = document.createElement('div');
  status.className = 'meta feed-status';
  status.setAttribute('aria-live', 'polite');
  pager.parentNode.insertBefore(status, pager);
  pager.hidden = true; // the links stay in the HTML for search engines and come back on an error

  function loadNext() {
    if (loading || !nextUrl) return;
    loading = true;
    status.textContent = T('Loading more posts…');

    fetch(nextUrl, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var page = doc.querySelector('#feed-posts .feed-page');
        var newPager = doc.getElementById('feed-pager');
        if (!page) throw new Error('no posts');

        list.appendChild(document.importNode(page, true));
        watchPage(list.lastElementChild);

        nextUrl = newPager ? newPager.getAttribute('data-next') : '';
        if (newPager) pager.innerHTML = newPager.innerHTML;
        status.textContent = nextUrl ? '' : T('You have reached the oldest post.');
        loading = false;
        if (!nextUrl) observer.disconnect();
      })
      .catch(function () {
        status.textContent = T('More posts could not be loaded. Use the links below.');
        pager.hidden = false;
        observer.disconnect();
        loading = false;
      });
  }

  // Load the next page a little before the end of the list comes into view.
  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { if (e.isIntersecting) loadNext(); });
  }, { rootMargin: '800px 0px' });
  observer.observe(status);

  // Keep the address bar on the page being read.
  var current = location.href;
  var pageObserver = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) {
      if (!e.isIntersecting) return;
      var url = e.target.getAttribute('data-url');
      if (url && url !== current) {
        current = url;
        try { history.replaceState({ page: e.target.getAttribute('data-page') }, '', url); } catch (err) { /* ignore */ }
      }
    });
  }, { rootMargin: '-45% 0px -45% 0px' });

  function watchPage(el) { if (el && el.classList.contains('feed-page')) pageObserver.observe(el); }
  Array.prototype.forEach.call(list.querySelectorAll('.feed-page'), watchPage);
})();
