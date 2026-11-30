(() => {
  const POLL_MS = 4000;
  const GALLERY_MS = 15000;
  let defaultMs = Number(document.body.dataset.seconds || 10) * 1000;
  let showTimer = true;
  let layout = document.body.dataset.layout || 'slideshow';
  let gallerySize = 48;

  const $ = (id) => document.getElementById(id);
  const imgs = [$('imgA'), $('imgB')];
  const backdrop = $('backdrop');
  const gallery = $('gallery');
  const empty = $('empty');
  const message = $('message');
  const timer = $('timer');
  const timerNum = $('timerNum');
  const progress = $('progress');
  const progressBar = $('progressBar');

  const joinUrl = new URL('index.php', location.href).href;
  $('joinUrlBig').textContent = joinUrl;

  let front = 0;
  let current = null;
  let slideEnd = 0;
  let timerId = null;
  let busy = false;
  let galleryKey = '';

  // Settings come with every slide, so changes made in the admin apply without reloading the TV.
  function applyConfig(c) {
    if (!c) return;
    defaultMs = c.slide_seconds * 1000;
    document.body.dataset.transition = c.transition;
    document.body.dataset.fit = c.fit;
    document.body.dataset.bg = c.background;
    showTimer = !!c.show_timer;
    message.textContent = c.screen_message || '';
    message.hidden = !c.screen_message;
    gallerySize = c.gallery_size || 48;
    if (c.layout !== layout) {
      layout = c.layout;
      document.body.dataset.layout = layout;
      galleryKey = '';
      loadGallery();
    }
    if (current) timer.hidden = !showTimer;
  }

  // ---------- gallery: strip or wall of every visitor's photos ----------
  function sizeWall() {
    if (layout === 'wall' && gallery.children.length) {
      const n = gallery.children.length;
      const cols = Math.max(1, Math.ceil(Math.sqrt(n * (innerWidth / innerHeight))));
      gallery.style.gridTemplateColumns = 'repeat(' + cols + ', 1fr)';
      gallery.style.gridTemplateRows = 'repeat(' + Math.ceil(n / cols) + ', 1fr)';   // every photo fits on screen
    } else {
      gallery.style.gridTemplateColumns = '';
      gallery.style.gridTemplateRows = '';
    }
  }

  function markCurrent() {
    for (const el of gallery.children) {
      const isCurrent = !!current && Number(el.dataset.id) === current.id;
      el.classList.toggle('current', isCurrent);
      if (isCurrent && layout === 'strip') el.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
    }
  }

  async function loadGallery() {
    if (layout === 'slideshow') {
      gallery.replaceChildren();
      galleryKey = '';
      return;
    }
    try {
      const res = await fetch('api/photos.php?limit=' + gallerySize, { cache: 'no-store' });
      const data = await res.json();
      const key = data.photos.map((p) => p.id).join(',');
      if (key !== galleryKey) {
        galleryKey = key;
        gallery.replaceChildren(...data.photos.map((p) => {
          const i = new Image();
          i.src = p.thumb;
          i.alt = '';
          i.dataset.id = p.id;
          return i;
        }));
      }
      sizeWall();
      markCurrent();
    } catch (e) { /* keep what is on screen */ }
  }
  setInterval(loadGallery, GALLERY_MS);
  addEventListener('resize', sizeWall);

  // ---------- slides ----------
  const preload = (url) => new Promise((resolve, reject) => {
    const i = new Image();
    i.onload = () => resolve();
    i.onerror = reject;
    i.src = url;
  });

  function startTimer(ms) {
    slideEnd = Date.now() + ms;
    progress.hidden = false;
    progressBar.style.animation = 'none';
    void progressBar.offsetWidth;   // force a reflow so the animation restarts
    progressBar.style.animation = 'fill ' + ms + 'ms linear forwards';
    timer.hidden = !showTimer;
    tickTimer();
  }

  function tickTimer() {
    if (!current) return;
    timerNum.textContent = Math.max(0, Math.ceil((slideEnd - Date.now()) / 1000));
  }
  setInterval(tickTimer, 250);

  /** Shows the photo and returns how long (ms) it stays: the visitor's own timer or the screen default. */
  function show(photo) {
    const ms = (photo.seconds ? photo.seconds * 1000 : defaultMs);
    const next = imgs[1 - front];
    next.src = photo.url;
    next.classList.add('on');
    imgs[front].classList.remove('on');
    front = 1 - front;
    backdrop.style.backgroundImage = 'url("' + photo.url + '")';
    empty.hidden = true;
    current = photo;
    startTimer(ms);
    if (layout !== 'slideshow') {
      if (photo.kind === 'new') loadGallery();   // make sure the new photo is in the strip or wall
      markCurrent();
    }
    return ms;
  }

  function showEmpty() {
    imgs.forEach((i) => i.classList.remove('on'));
    backdrop.style.backgroundImage = 'none';
    timer.hidden = true;
    progress.hidden = true;
    empty.hidden = false;
    current = null;
    markCurrent();
  }

  async function advance() {
    if (busy) return;
    busy = true;
    clearTimeout(timerId);
    let delay = defaultMs;
    try {
      const res = await fetch('api/next.php', { cache: 'no-store' });
      const data = await res.json();
      applyConfig(data.config);
      delay = defaultMs;
      if (!data.photo) {
        showEmpty();
        delay = POLL_MS;
      } else {
        try {
          await preload(data.photo.url);
          delay = show(data.photo);
        } catch (e) {
          delay = 500;   // broken or missing image: skip to the next one quickly
        }
      }
    } catch (e) {
      delay = POLL_MS;   // server unreachable: keep the current slide and retry
    }
    busy = false;
    timerId = setTimeout(advance, delay);
  }

  // A fresh upload should not wait for a long slide to finish. Every few seconds ask whether new
  // photos are waiting and, unless a new photo is already on screen, jump to it.
  setInterval(async () => {
    if (busy || (current && current.kind === 'new')) return;
    try {
      const res = await fetch('api/status.php', { cache: 'no-store' });
      const data = await res.json();
      if (data.new_waiting > 0) advance();
    } catch (e) { /* ignore; the normal timer keeps running */ }
  }, POLL_MS);

  document.body.addEventListener('dblclick', () => {
    if (document.fullscreenElement) document.exitFullscreen();
    else document.documentElement.requestFullscreen?.();
  });

  loadGallery();
  advance();
})();
