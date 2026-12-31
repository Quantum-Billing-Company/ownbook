/*
 * The page editor: formatting buttons, pictures (button, paste or drop), players, and an
 * HTML view. The form's <textarea name=html> is what is saved, so the page can be edited
 * as HTML without JavaScript too. The server cleans the HTML again when saving.
 */
(function () {
  'use strict';

  function T(text, repl) {
    var t = (window.OB_T && window.OB_T[text]) || text;
    if (repl) Object.keys(repl).forEach(function (k) { t = t.split(':' + k).join(repl[k]); });
    return t;
  }

  var form = document.getElementById('page-form');
  if (!form) return;
  var editor = form.querySelector('.editor');
  var source = form.querySelector('textarea[name=html]');
  var toolbar = form.querySelector('.toolbar');
  var htmlBtn = toolbar.querySelector('[data-action=html]');
  var picker = document.getElementById('page-image');
  var csrf = (document.querySelector('meta[name=csrf-token]') || {}).content || '';
  var dirty = false;
  var uploading = 0;

  // HTML typed or pasted by hand must not run anything in the owner's own page.
  function safe(html) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('iframe[src]').forEach(function (f) {
      var fig = doc.createElement('figure');
      fig.setAttribute('data-embed', f.getAttribute('src'));
      f.replaceWith(fig);
    });
    doc.querySelectorAll('script,style,iframe,object,embed,link,meta,base,form,input,button,svg,math,template').forEach(function (n) { n.remove(); });
    doc.querySelectorAll('*').forEach(function (n) {
      Array.prototype.slice.call(n.attributes).forEach(function (a) {
        if (/^on/i.test(a.name) || a.name === 'srcdoc' || (/^(href|src|xlink:href|action|formaction)$/i.test(a.name) && /^\s*(javascript|vbscript|data:text)/i.test(a.value.replace(/[\u0000-\u0020]/g, '')))) n.removeAttribute(a.name);
      });
    });
    doc.querySelectorAll('figure[data-embed]').forEach(function (f) { f.textContent = ''; f.setAttribute('contenteditable', 'false'); });
    return doc.body.innerHTML;
  }

  function visual() { return form.classList.contains('visual'); }

  function show(asVisual) {
    if (asVisual) {
      editor.innerHTML = safe(source.value).trim();
    } else {
      toSource();
    }
    form.classList.toggle('visual', asVisual);
    htmlBtn.setAttribute('aria-pressed', asVisual ? 'false' : 'true');
    toolbar.querySelectorAll('button').forEach(function (b) { if (b !== htmlBtn) b.disabled = !asVisual; });
  }

  function toSource() {
    var copy = editor.cloneNode(true);
    copy.querySelectorAll('figure[data-embed]').forEach(function (f) { f.removeAttribute('contenteditable'); });
    source.value = copy.textContent.trim() || copy.querySelector('img,figure,hr,table') ? copy.innerHTML.replace(/(<\/(?:p|div|h[1-6]|ul|ol|li|blockquote|figure|table|tr)>)(?=<)/g, '$1\n') : '';
  }

  toolbar.hidden = false;
  show(true);
  try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* old browser */ }

  // The place in the text to go back to after a dialog or an upload.
  var range = null;
  document.addEventListener('selectionchange', function () {
    var sel = window.getSelection();
    if (sel.rangeCount && editor.contains(sel.anchorNode)) range = sel.getRangeAt(0).cloneRange();
  });
  function restore() {
    editor.focus();
    if (!range) return;
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
  }
  function exec(cmd, value) { restore(); document.execCommand(cmd, false, value || null); dirty = true; }
  function insert(node) {
    restore();
    if (range && editor.contains(range.startContainer)) {
      range.deleteContents();
      range.insertNode(node);
      range.setStartAfter(node);
      range.collapse(true);
    } else {
      editor.appendChild(node);
    }
    dirty = true;
  }

  function upload(file) {
    var data = new FormData();
    data.append('image', file);
    uploading++;
    return fetch(form.dataset.uploadUrl, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (res) {
        if (!res.url) throw new Error(res.error || res.message || T('Upload failed'));
        var img = document.createElement('img');
        img.alt = '';
        img.src = res.url;
        insert(img);
      })
      .catch(function (err) { alert(T('The picture was not added: :reason', { reason: err.message })); })
      .then(function () { uploading--; });
  }
  // One after the other, so several pictures stay in order.
  function uploadAll(files) {
    Array.prototype.filter.call(files, function (f) { return /^image\//.test(f.type); })
      .reduce(function (before, f) { return before.then(function () { return upload(f); }); }, Promise.resolve());
  }

  toolbar.addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
  toolbar.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.cmd) { exec(b.dataset.cmd); return; }
    if (b.dataset.block) { exec('formatBlock', '<' + b.dataset.block + '>'); return; }
    var url;
    if (b.dataset.action === 'html') show(!visual());
    if (b.dataset.action === 'image') picker.click();
    if (b.dataset.action === 'link') {
      url = (prompt(T('Link address (https://…)')) || '').trim();
      if (!/^(https?:\/\/|mailto:|\/(?!\/))/i.test(url)) return;
      restore();
      if (range && !range.collapsed) { exec('createLink', url); return; }
      var a = document.createElement('a');
      a.href = url; a.textContent = url;
      insert(a);
    }
    if (b.dataset.action === 'embed') {
      url = (prompt(T('Video or audio address (YouTube, Vimeo, SoundCloud, Spotify, TikTok, Facebook video…)')) || '').trim();
      if (!/^https?:\/\//i.test(url)) return;
      var fig = document.createElement('figure');
      fig.setAttribute('data-embed', url);
      fig.setAttribute('contenteditable', 'false');
      // A player stands on its own, after the paragraph being written.
      var block = range && range.startContainer;
      while (block && block !== editor && block.parentNode !== editor) block = block.parentNode;
      if (block && block !== editor && editor.contains(block)) block.after(fig); else editor.appendChild(fig);
      dirty = true;
      var p = document.createElement('p');
      p.appendChild(document.createElement('br'));
      fig.after(p);
    }
  });
  picker.addEventListener('change', function () { uploadAll(Array.prototype.slice.call(picker.files)); picker.value = ''; });

  // The first line typed is a paragraph too, not loose text.
  editor.addEventListener('input', function () {
    if (editor.firstChild && editor.firstChild.nodeType === 3 && editor.childNodes.length <= 2) document.execCommand('formatBlock', false, '<p>');
  });
  editor.addEventListener('paste', function (e) {
    var cd = e.clipboardData;
    if (cd && cd.files.length && !cd.getData('text/html')) { e.preventDefault(); uploadAll(Array.prototype.slice.call(cd.files)); }
  });
  editor.addEventListener('dragover', function (e) { e.preventDefault(); });
  editor.addEventListener('drop', function (e) {
    if (e.dataTransfer && e.dataTransfer.files.length) { e.preventDefault(); uploadAll(Array.prototype.slice.call(e.dataTransfer.files)); }
  });

  form.addEventListener('input', function () { dirty = true; });
  form.addEventListener('submit', function (e) {
    if (uploading) { e.preventDefault(); return; }
    if (visual()) toSource();
    dirty = false;
  });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
