/*
 * Owner composer: several pictures, pasted pictures, audio upload and recording, documents,
 * link previews and players, pasted Facebook posts, and a rich article editor.
 * No build step and no libraries, so it runs on any shared host.
 */
(function () {
  'use strict';

  // Interface text in the site's language (from the page; English if missing).
  function T(text, repl) {
    var t = (window.OB_T && window.OB_T[text]) || text;
    if (repl) Object.keys(repl).forEach(function (k) { t = t.split(':' + k).join(repl[k]); });
    return t;
  }

  var box = document.getElementById('composer');
  if (!box) return;

  var form = document.getElementById('composer-form');
  var csrf = (document.querySelector('meta[name=csrf-token]') || {}).content || '';
  var previewUrl = box.dataset.previewUrl;
  var uploadUrl = box.dataset.uploadUrl;
  var uploadLimit = parseInt(box.dataset.uploadLimit || '0', 10);

  var modeInput = form.querySelector('[name=mode]');
  var textarea = form.querySelector('textarea[name=body]');
  var titleInput = form.querySelector('[name=title]');
  var editor = form.querySelector('.editor');
  var htmlInput = form.querySelector('[name=html]');
  var linkInput = form.querySelector('[name=link_url]');
  var sourceInput = form.querySelector('[name=source_url]');
  var linkBox = form.querySelector('.link-box');
  var fbNote = form.querySelector('.fb-note');
  var thumbs = form.querySelector('.thumbs');
  var remoteInputs = form.querySelector('.remote-inputs');
  var audioBox = form.querySelector('.audio-box');
  var fileList = form.querySelector('.file-list');
  var imagesInput = document.getElementById('c-images');
  var audioInput = document.getElementById('c-audio');
  var filesInput = document.getElementById('c-files');
  var recordBtn = document.getElementById('c-record');

  var videoBox = form.querySelector('.video-box');
  var videoInput = document.getElementById('c-video');
  var videoPoster = form.querySelector('[name=video_poster]');
  var videoUrl = box.dataset.videoUrl;

  var MAX_IMAGES = 10;
  var MAX_FILES = 10;
  var state = { images: [], remote: [], audio: null, files: [], dismissedUrl: null, previewFor: null };

  function el(tag, attrs, text) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
    if (text) e.textContent = text;
    return e;
  }

  function sizeText(n) {
    if (n < 1024) return n + ' B';
    if (n < 1048576) return (n / 1024).toFixed(0) + ' KB';
    return (n / 1048576).toFixed(1) + ' MB';
  }

  // Keep each <input type=file> in step with what is shown, so a normal form submit sends it all.
  function syncInputs() {
    try {
      var dt = new DataTransfer();
      state.images.forEach(function (f) { dt.items.add(f); });
      imagesInput.files = dt.files;
      dt = new DataTransfer();
      if (state.audio) dt.items.add(state.audio);
      audioInput.files = dt.files;
      dt = new DataTransfer();
      state.files.forEach(function (f) { dt.items.add(f); });
      filesInput.files = dt.files;
    } catch (e) {
      // Very old browsers: the last picked files are still sent.
    }
    render();
  }

  function render() {
    thumbs.innerHTML = '';
    state.images.forEach(function (file, i) {
      var t = el('div', { class: 'thumb' });
      var img = el('img', { alt: file.name });
      img.src = URL.createObjectURL(file);
      var x = el('button', { type: 'button', title: T('Remove') }, '×');
      x.onclick = function () { state.images.splice(i, 1); syncInputs(); };
      t.appendChild(img); t.appendChild(x); thumbs.appendChild(t);
    });
    remoteInputs.innerHTML = '';
    state.remote.forEach(function (url, i) {
      var t = el('div', { class: 'thumb', title: T('Copied from the pasted post') });
      var img = el('img', { alt: '', referrerpolicy: 'no-referrer' });
      img.src = url;
      var x = el('button', { type: 'button', title: T('Remove') }, '×');
      x.onclick = function () { state.remote.splice(i, 1); render(); };
      t.appendChild(img); t.appendChild(x); thumbs.appendChild(t);
      remoteInputs.appendChild(el('input', { type: 'hidden', name: 'remote_images[]', value: url }));
    });

    if (state.audio) {
      audioBox.hidden = false;
      audioBox.querySelector('.audio-name').textContent = '🎙 ' + state.audio.name + ' · ' + sizeText(state.audio.size);
      var a = audioBox.querySelector('audio');
      if (a.dataset.for !== state.audio.name + state.audio.size) {
        a.src = URL.createObjectURL(state.audio);
        a.dataset.for = state.audio.name + state.audio.size;
      }
    } else {
      audioBox.hidden = true;
    }

    fileList.innerHTML = '';
    state.files.forEach(function (file, i) {
      var li = el('li');
      li.appendChild(el('span', {}, '📄 ' + file.name));
      li.appendChild(el('span', { class: 'meta' }, sizeText(file.size)));
      var x = el('button', { type: 'button', title: T('Remove') }, '×');
      x.onclick = function () { state.files.splice(i, 1); syncInputs(); };
      li.appendChild(x);
      fileList.appendChild(li);
    });
  }

  function addImages(list) {
    var skipped = 0;
    Array.prototype.forEach.call(list, function (f) {
      if (!/^image\/(jpeg|png|gif|webp)$/.test(f.type)) { skipped++; return; }
      if (state.images.length + state.remote.length >= MAX_IMAGES) { skipped++; return; }
      if (!f.name || f.name === 'image.png') {
        f = new File([f], 'pasted-' + Date.now() + '.' + f.type.split('/')[1], { type: f.type });
      }
      state.images.push(f);
    });
    if (skipped) alert(T('Some pictures were not added. A post takes up to 10 JPEG, PNG, GIF or WebP pictures.'));
    syncInputs();
  }

  // Pickers
  form.querySelectorAll('[data-pick]').forEach(function (btn) {
    btn.addEventListener('click', function () { document.getElementById(btn.dataset.pick).click(); });
  });
  imagesInput.addEventListener('change', function () {
    var picked = Array.prototype.slice.call(imagesInput.files);
    imagesInput.value = '';
    addImages(picked);
  });
  audioInput.addEventListener('change', function () {
    if (audioInput.files[0]) state.audio = audioInput.files[0];
    syncInputs();
  });
  filesInput.addEventListener('change', function () {
    Array.prototype.forEach.call(filesInput.files, function (f) {
      if (state.files.length < MAX_FILES) state.files.push(f);
    });
    syncInputs();
  });
  audioBox.querySelector('[data-remove-audio]').addEventListener('click', function () {
    state.audio = null; syncInputs();
  });

  // Video: sent in small pieces before the post, so the host's upload limits don't apply.
  // After a lost connection, or the same file picked again later, it goes on where it stopped.
  var video = null; // { file, id, offset, done, waiting }
  var postAfterVideo = false;

  function videoField(name, value) { form.querySelector('[name=video_' + name + ']').value = value || ''; }

  function videoStatus(text, percent) {
    videoBox.querySelector('.video-status').textContent = text;
    var bar = videoBox.querySelector('.video-progress');
    bar.hidden = percent === null;
    if (percent !== null) bar.value = percent;
  }

  function videoStore(key, value) {
    try {
      if (value === undefined) return localStorage.getItem(key);
      if (value === null) localStorage.removeItem(key); else localStorage.setItem(key, value);
    } catch (e) { /* storage is off: the upload just can't go on after a reload */ }
    return null;
  }

  function videoCall(url, method, body) {
    return fetch(url, { method: method, body: body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
  }

  // Size, length and a still picture, read by the browser (the server can't open videos).
  function readVideo(file) {
    return new Promise(function (resolve) {
      var v = document.createElement('video');
      var info = { playable: false };
      var finished = false;
      var timer = setTimeout(finish, 10000);
      function finish() {
        if (finished) return;
        finished = true;
        clearTimeout(timer);
        URL.revokeObjectURL(v.src);
        resolve(info);
      }
      v.muted = true; v.playsInline = true; v.preload = 'auto';
      v.onerror = finish;
      v.onloadeddata = function () {
        if (!v.videoWidth) { finish(); return; }
        info.playable = true;
        info.width = v.videoWidth; info.height = v.videoHeight;
        if (isFinite(v.duration)) info.duration = Math.round(v.duration);
        v.onseeked = function () {
          var scale = Math.min(1, 1280 / Math.max(v.videoWidth, v.videoHeight));
          var c = document.createElement('canvas');
          c.width = Math.round(v.videoWidth * scale); c.height = Math.round(v.videoHeight * scale);
          try {
            c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
            c.toBlob(function (blob) { info.poster = blob; finish(); }, 'image/jpeg', 0.8);
          } catch (e) { finish(); }
        };
        v.currentTime = isFinite(v.duration) ? Math.min(1, v.duration / 4) : 0;
      };
      v.src = URL.createObjectURL(file);
    });
  }

  function clearVideo() {
    video = null;
    postAfterVideo = false;
    ['upload', 'width', 'height', 'duration'].forEach(function (n) { videoField(n, ''); });
    videoPoster.value = '';
    var v = videoBox.querySelector('video');
    if (v.src) URL.revokeObjectURL(v.src);
    v.removeAttribute('src'); v.load();
    videoBox.hidden = true;
    submitButton(false);
  }

  function addVideo(file) {
    if (video && video.id) videoCall(videoUrl + '/' + video.id, 'DELETE');
    clearVideo();
    var job = video = { file: file, id: null, offset: 0, done: false, key: 'ob-video:' + file.name + ':' + file.size + ':' + file.lastModified };
    videoBox.hidden = false;
    videoBox.querySelector('video').hidden = false;
    videoBox.querySelector('video').src = URL.createObjectURL(file);
    videoStatus(T('Uploading :name: :percent%', { percent: 0, name: file.name }), 0);

    readVideo(file).then(function (info) {
      if (video !== job) return;
      if (!info.playable && !confirm(T('This browser cannot play this video, so some visitors may not be able to either. MP4 with H.264 plays everywhere. Upload it anyway?'))) {
        clearVideo();
        return;
      }
      videoField('width', info.width);
      videoField('height', info.height);
      videoField('duration', info.duration);
      if (info.poster) {
        try {
          var dt = new DataTransfer();
          dt.items.add(new File([info.poster], 'poster.jpg', { type: 'image/jpeg' }));
          videoPoster.files = dt.files;
        } catch (e) { /* no still picture */ }
      }
      sendVideo(job, 0);
    });
  }

  function sendVideo(job, failures) {
    if (video !== job) return;
    var body = new FormData();
    var url = videoUrl;
    if (!job.id) {
      body.append('name', job.file.name);
      body.append('size', job.file.size);
      body.append('resume', videoStore(job.key) || '');
    } else {
      url += '/' + job.id;
      body.append('offset', job.offset);
      body.append('piece', job.file.slice(job.offset, job.offset + job.piece), 'piece');
    }

    videoCall(url, 'POST', body).then(function (r) {
      if (r.status === 413 && job.piece > 65536) { job.piece = Math.ceil(job.piece / 2); return null; }
      if (r.status >= 500 || r.status === 429 || r.status === 408) throw new Error('HTTP ' + r.status);
      return r.json().catch(function () { throw new Error('HTTP ' + r.status); }).then(function (data) {
        if (!r.ok && r.status !== 409) {
          var stop = new Error(data.error || data.message || 'HTTP ' + r.status);
          stop.final = true;
          throw stop;
        }
        return { data: data, conflict: r.status === 409 };
      });
    }).then(function (res) {
      if (video !== job) {
        if (res && res.data.id) videoCall(videoUrl + '/' + res.data.id, 'DELETE');
        return;
      }
      if (!res) { sendVideo(job, failures); return; }
      if (!job.id) { job.id = res.data.id; job.piece = res.data.piece; videoStore(job.key, job.id); }
      // The server and the browser disagreed about where the file ends, and nothing moved.
      if (res.conflict && res.data.offset === job.offset) throw new Error('piece not accepted');
      job.offset = res.data.offset;
      if (job.offset >= job.file.size) { videoDone(job); return; }
      videoStatus(videoText(job), job.offset / job.file.size * 100);
      sendVideo(job, 0);
    }).catch(function (err) {
      if (video !== job) return;
      if (err.final) {
        videoStore(job.key, null);
        clearVideo();
        alert(T('The video was not uploaded: :reason', { reason: err.message }));
        return;
      }
      videoStatus(T('Connection lost. Trying again…'), job.offset / job.file.size * 100);
      setTimeout(function () { sendVideo(job, failures + 1); }, Math.min(30000, 1000 * Math.pow(2, failures)));
    });
  }

  function videoText(job) {
    var text = T('Uploading :name: :percent%', { percent: Math.floor(job.offset / job.file.size * 100), name: job.file.name });
    return postAfterVideo ? text + ' · ' + T('The post is sent when the video is ready.') : text;
  }

  function videoDone(job) {
    job.done = true;
    videoStore(job.key, null);
    videoField('upload', job.id);
    videoStatus(T('Video ready: :name', { name: job.file.name }), null);
    if (postAfterVideo) { postAfterVideo = false; submitButton(false); form.requestSubmit(); }
  }

  function submitButton(busy) {
    var btn = form.querySelector('button[type=submit]');
    if (!btn.dataset.text) btn.dataset.text = btn.textContent;
    btn.disabled = busy;
    btn.textContent = busy ? T('Posting…') : btn.dataset.text;
  }

  videoInput.addEventListener('change', function () {
    var file = videoInput.files[0];
    videoInput.value = '';
    if (file) addVideo(file);
  });
  videoBox.querySelector('[data-remove-video]').addEventListener('click', function () {
    if (video) videoStore(video.key || '', null);
    if (video && video.id) videoCall(videoUrl + '/' + video.id, 'DELETE');
    clearVideo();
  });
  window.addEventListener('beforeunload', function (e) {
    if (video && !video.done) { e.preventDefault(); e.returnValue = ''; }
  });

  // The form came back with an error: the video sent before is still on the server.
  var keptVideo = form.querySelector('[name=video_upload]').value;
  if (keptVideo) {
    videoCall(videoUrl + '/' + keptVideo, 'GET').then(function (r) { return r.ok ? r.json() : null; }).then(function (data) {
      if (video) return;
      if (!data || data.offset !== data.size) { clearVideo(); return; }
      video = { id: data.id, done: true };
      videoBox.hidden = false;
      videoBox.querySelector('video').hidden = true;
      videoStatus(T('Video ready: :name', { name: data.name }), null);
    }).catch(function () {});
  }

  // Tabs
  box.querySelectorAll('.tabs button').forEach(function (tab) {
    tab.addEventListener('click', function () {
      box.querySelectorAll('.tabs button').forEach(function (t) { t.classList.toggle('on', t === tab); });
      var article = tab.dataset.mode === 'article';
      modeInput.value = tab.dataset.mode;
      form.querySelector('.mode-status').hidden = article;
      form.querySelector('.mode-article').hidden = !article;
      if (article && textarea.value.trim() && !editor.textContent.trim()) {
        textarea.value.split(/\n{2,}/).forEach(function (para) {
          var p = el('p'); p.textContent = para; editor.appendChild(p);
        });
        textarea.value = '';
      }
      (article ? titleInput : textarea).focus();
    });
  });

  // Links: a pasted or typed address gets a player or a preview card.
  var URL_RE = /https?:\/\/[^\s<>"'\]\[]+/i;
  function firstUrl(text) {
    var m = (text || '').match(URL_RE);
    return m ? m[0].replace(/[.,;:!?)»”]+$/, '') : null;
  }

  function showLink(url) {
    if (!url || url === state.previewFor || url === state.dismissedUrl) return;
    state.previewFor = url;
    linkInput.value = url;
    linkBox.hidden = false;
    linkBox.innerHTML = '';
    linkBox.appendChild(el('div', { class: 'meta' }, T('Reading :url…', { url: url })));
    fetch(previewUrl + '?url=' + encodeURIComponent(url), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (state.previewFor !== url) return;
        linkBox.innerHTML = '';
        if (data.embed) {
          // Built by the server from a fixed list of providers.
          var wrap = el('div');
          wrap.innerHTML = data.embed.html;
          linkBox.appendChild(wrap);
          linkBox.appendChild(el('div', { class: 'meta' }, T(':provider player', { provider: data.embed.provider })));
        } else if (data.preview) {
          var a = el('a', { class: 'preview', href: url, target: '_blank', rel: 'noopener' });
          if (data.preview.image) { var im = el('img', { alt: '' }); im.src = data.preview.image; a.appendChild(im); }
          var pv = el('div', { class: 'pv' });
          pv.appendChild(el('div', { class: 'site' }, data.preview.site_name || ''));
          pv.appendChild(el('div', { class: 'pt' }, data.preview.title || url));
          if (data.preview.description) pv.appendChild(el('div', { class: 'pd' }, data.preview.description));
          a.appendChild(pv);
          linkBox.appendChild(a);
        } else {
          linkBox.appendChild(el('a', { class: 'linkcard', href: url, target: '_blank', rel: 'noopener' }, '🔗 ' + url));
          if (data.note) linkBox.appendChild(el('div', { class: 'meta' }, T('No preview: :reason', { reason: data.note })));
        }
        var x = el('button', { type: 'button', class: 'x', title: T('Remove the link') }, '×');
        x.onclick = function () { state.dismissedUrl = url; state.previewFor = null; linkInput.value = ''; linkBox.hidden = true; linkBox.innerHTML = ''; };
        linkBox.appendChild(x);
      })
      .catch(function () {
        linkBox.innerHTML = '';
        linkBox.appendChild(el('a', { class: 'linkcard', href: url, target: '_blank', rel: 'noopener' }, '🔗 ' + url));
      });
  }

  var typingTimer;
  textarea.addEventListener('input', function () {
    clearTimeout(typingTimer);
    typingTimer = setTimeout(function () {
      if (!linkInput.value) showLink(firstUrl(textarea.value));
    }, 700);
  });

  // An emoji drawn as a small picture, with the emoji itself as its alt text.
  function isEmojiImage(img) {
    var alt = (img.getAttribute('alt') || '').trim();
    if (!alt || alt.length > 16 || /^[\x00-\x7F]*$/.test(alt)) return false;
    var src = img.getAttribute('src') || '';
    var w = parseInt(img.getAttribute('width') || '0', 10);
    var h = parseInt(img.getAttribute('height') || '0', 10);
    return /\/(emoji|rsrc\.php)\b|static\.xx\.fbcdn\.net|\/images\/emoji|emoji\.php/.test(src) || (w && w <= 48) || (h && h <= 48) || /\bemoji\b/i.test(img.className || '');
  }

  // Facebook posts copied from facebook.com arrive as HTML with fbcdn pictures.
  function readPastedHtml(html) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('script,style,noscript,svg').forEach(function (n) { n.remove(); });

    var images = [];
    doc.querySelectorAll('img').forEach(function (img) {
      var src = img.getAttribute('src') || '';
      if (!/^https?:\/\//.test(src)) return;
      if (/\/(emoji|rsrc\.php)\b|static\.xx\.fbcdn\.net|\/images\/emoji/.test(src)) return;
      var w = parseInt(img.getAttribute('width') || '0', 10);
      var h = parseInt(img.getAttribute('height') || '0', 10);
      if ((w && w < 80) || (h && h < 80)) return;
      if (images.indexOf(src) === -1) images.push(src);
    });

    var permalink = null;
    doc.querySelectorAll('a[href]').forEach(function (a) {
      var href = a.getAttribute('href');
      if (!permalink && /facebook\.com\/.*(\/posts\/|permalink\.php|story\.php|\/videos\/|\/reel\/|story_fbid=)/.test(href)) {
        permalink = href.split('#')[0];
      }
    });

    // Facebook shows emoji as small pictures; keep them as the emoji characters.
    doc.querySelectorAll('img').forEach(function (img) {
      if (isEmojiImage(img)) img.replaceWith(img.getAttribute('alt'));
    });

    // Readable text with line breaks between blocks.
    doc.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
    doc.querySelectorAll('p,div,li,h1,h2,h3,h4,blockquote').forEach(function (b) { b.append('\n'); });
    var text = (doc.body.textContent || '').replace(/ /g, ' ').replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();

    var fromFacebook = /fbcdn\.net|facebook\.com/.test(html);
    return { text: text, images: images, permalink: permalink, facebook: fromFacebook };
  }

  function insertAtCursor(field, text) {
    var start = field.selectionStart || 0;
    var end = field.selectionEnd || 0;
    field.value = field.value.slice(0, start) + text + field.value.slice(end);
    field.selectionStart = field.selectionEnd = start + text.length;
    field.dispatchEvent(new Event('input'));
  }

  textarea.addEventListener('paste', function (e) {
    var cd = e.clipboardData;
    if (!cd) return;
    var files = Array.prototype.filter.call(cd.files || [], function (f) { return /^image\//.test(f.type); });
    var html = cd.getData('text/html');
    var text = cd.getData('text/plain');

    if (html && /<img/i.test(html)) {
      var read = readPastedHtml(html);
      if (read.images.length || read.facebook) {
        e.preventDefault();
        insertAtCursor(textarea, read.text || text);
        read.images.forEach(function (src) {
          if (state.remote.length + state.images.length < MAX_IMAGES && state.remote.indexOf(src) === -1) state.remote.push(src);
        });
        if (files.length) addImages(files);
        if (read.permalink) {
          if (!sourceInput.value && read.facebook) sourceInput.value = read.permalink;
        }
        if (read.facebook) {
          fbNote.hidden = false;
          fbNote.textContent = T("Copied the text and :count picture(s) from Facebook. The site saves its own copy of the pictures when you post. Videos stay on Facebook and show with Facebook's player if the post is public.", { count: read.images.length });
        }
        render();
        return;
      }
    }

    if (files.length) {
      e.preventDefault();
      addImages(files);
      if (text) insertAtCursor(textarea, text);
      return;
    }

    if (text && !linkInput.value) {
      setTimeout(function () { showLink(firstUrl(text)); }, 0);
    }
  });

  // Pictures and a video can also be dropped onto the composer.
  box.addEventListener('dragover', function (e) { e.preventDefault(); });
  box.addEventListener('drop', function (e) {
    if (!e.dataTransfer || !e.dataTransfer.files.length) return;
    e.preventDefault();
    var imgs = [], other = [];
    Array.prototype.forEach.call(e.dataTransfer.files, function (f) {
      if (/^image\//.test(f.type)) imgs.push(f);
      else if (/^video\//.test(f.type)) addVideo(f);
      else if (/^audio\//.test(f.type) && !state.audio) state.audio = f;
      else if (state.files.length < MAX_FILES) state.files.push(f);
    });
    if (imgs.length) addImages(imgs); else syncInputs();
  });

  // Recording straight from the microphone (stored as the browser records it: WebM/Opus or MP4/AAC).
  var recorder = null, chunks = [], recTimer = null, recStart = 0;
  var MAX_SECONDS = 15 * 60;
  recordBtn.addEventListener('click', function () {
    if (recorder && recorder.state === 'recording') { recorder.stop(); return; }
    if (!navigator.mediaDevices || !window.MediaRecorder) {
      alert(T('This browser cannot record audio. Try a recent Chrome, Edge, Firefox or Safari.'));
      return;
    }
    if (!window.isSecureContext) {
      alert(T('Recording needs the site to open over https.'));
      return;
    }
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
      var type = types.filter(function (t) { return MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t); })[0];
      recorder = type ? new MediaRecorder(stream, { mimeType: type }) : new MediaRecorder(stream);
      chunks = [];
      recorder.ondataavailable = function (ev) { if (ev.data && ev.data.size) chunks.push(ev.data); };
      recorder.onstop = function () {
        clearInterval(recTimer);
        stream.getTracks().forEach(function (t) { t.stop(); });
        var mime = (recorder.mimeType || 'audio/webm').split(';')[0];
        var ext = mime.indexOf('mp4') > -1 ? 'm4a' : (mime.indexOf('ogg') > -1 ? 'ogg' : 'webm');
        var stamp = new Date().toISOString().slice(0, 16).replace('T', ' ').replace(':', '.');
        state.audio = new File(chunks, 'Recording ' + stamp + '.' + ext, { type: mime });
        recordBtn.textContent = '🎙 ' + T('Record');
        recordBtn.classList.remove('rec');
        syncInputs();
      };
      recorder.start(1000);
      recStart = Date.now();
      recordBtn.classList.add('rec');
      recTimer = setInterval(function () {
        var s = Math.round((Date.now() - recStart) / 1000);
        recordBtn.textContent = '■ ' + T('Stop') + ' ' + Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
        if (s >= MAX_SECONDS) recorder.stop();
      }, 500);
    }).catch(function () {
      alert(T('The microphone could not be used. Allow it in the browser and try again.'));
    });
  });

  // Rich article editor
  function exec(cmd, value) {
    editor.focus();
    document.execCommand(cmd, false, value || null);
  }

  function uploadInline(file) {
    var data = new FormData();
    data.append('image', file);
    return fetch(uploadUrl, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.url) throw new Error(res.error || T('Upload failed'));
        editor.focus();
        var img = el('img', { alt: '' });
        img.src = res.url;
        insertNode(img);
      })
      .catch(function (err) { alert(T('The picture was not added: :reason', { reason: err.message })); });
  }

  function insertNode(node) {
    var sel = window.getSelection();
    if (!sel.rangeCount || !editor.contains(sel.anchorNode)) {
      editor.appendChild(node);
      return;
    }
    var range = sel.getRangeAt(0);
    range.deleteContents();
    range.insertNode(node);
    range.setStartAfter(node);
    range.collapse(true);
    sel.removeAllRanges();
    sel.addRange(range);
  }

  form.querySelectorAll('.toolbar [data-cmd]').forEach(function (b) {
    b.addEventListener('click', function () { exec(b.dataset.cmd); });
  });
  form.querySelectorAll('.toolbar [data-block]').forEach(function (b) {
    b.addEventListener('click', function () { exec('formatBlock', '<' + b.dataset.block + '>'); });
  });
  var inlineImage = document.getElementById('c-inline-image');
  var savedRange = null;
  function saveRange() {
    var sel = window.getSelection();
    savedRange = sel.rangeCount && editor.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null;
  }
  function restoreRange() {
    if (!savedRange) return;
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(savedRange);
  }
  form.querySelector('[data-action=link]').addEventListener('click', function () {
    saveRange();
    var url = prompt(T('Link address (https://…)'));
    restoreRange();
    if (url && /^(https?:\/\/|mailto:)/i.test(url.trim())) exec('createLink', url.trim());
  });
  form.querySelector('[data-action=image]').addEventListener('click', function () { saveRange(); inlineImage.click(); });
  inlineImage.addEventListener('change', function () {
    if (inlineImage.files[0]) { restoreRange(); uploadInline(inlineImage.files[0]); }
    inlineImage.value = '';
  });
  form.querySelector('[data-action=embed]').addEventListener('click', function () {
    saveRange();
    var url = prompt(T('Video or audio address (YouTube, Vimeo, SoundCloud, Spotify, TikTok, Facebook video…)'));
    restoreRange();
    if (!url || !/^https?:\/\//i.test(url.trim())) return;
    var fig = el('figure', { 'data-embed': url.trim(), contenteditable: 'false' });
    fig.appendChild(el('div', { class: 'embed-ph' }, '▶ ' + url.trim()));
    editor.focus();
    insertNode(fig);
    var p = el('p'); p.appendChild(el('br')); fig.after(p);
  });

  editor.addEventListener('paste', function (e) {
    var cd = e.clipboardData;
    if (!cd) return;
    var files = Array.prototype.filter.call(cd.files || [], function (f) { return /^image\//.test(f.type); });
    if (files.length && !cd.getData('text/html')) {
      e.preventDefault();
      files.forEach(uploadInline);
      return;
    }
    var pasted = cd.getData('text/html');
    if (pasted && /<img/i.test(pasted)) {
      // Turn emoji pictures (as Facebook draws them) back into emoji characters.
      var doc = new DOMParser().parseFromString(pasted, 'text/html');
      var changed = false;
      doc.querySelectorAll('img').forEach(function (img) {
        if (isEmojiImage(img)) { img.replaceWith(img.getAttribute('alt')); changed = true; }
      });
      if (changed) {
        e.preventDefault();
        doc.querySelectorAll('script,style,noscript').forEach(function (n) { n.remove(); });
        document.execCommand('insertHTML', false, doc.body.innerHTML);
      }
    }
    // Other pasted HTML is kept; the server removes anything unsafe and copies outside pictures.
  });

  // Submit
  form.addEventListener('submit', function (e) {
    if (modeInput.value === 'article') {
      htmlInput.value = editor.innerHTML;
      if (!titleInput.value.trim() && !editor.textContent.trim() && !video) { e.preventDefault(); alert(T('Write a title or some text first.')); return; }
    } else if (!textarea.value.trim() && !linkInput.value && !state.images.length && !state.remote.length && !state.audio && !video && !state.files.length) {
      e.preventDefault();
      textarea.focus();
      return;
    }
    var total = 0;
    state.images.concat(state.files).forEach(function (f) { total += f.size; });
    if (state.audio) total += state.audio.size;
    if (uploadLimit && total > uploadLimit) {
      e.preventDefault();
      alert(T('These files add up to :total, but this server takes up to :limit per post. Remove some, or raise post_max_size and upload_max_filesize in your hosting control panel.', { total: sizeText(total), limit: sizeText(uploadLimit) }));
      return;
    }
    submitButton(true);
    if (video && !video.done) {
      e.preventDefault();
      postAfterVideo = true;
      videoStatus(videoText(video), video.offset / video.file.size * 100);
    }
  });

  if (linkInput.value) showLink(linkInput.value);
})();
