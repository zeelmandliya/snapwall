(() => {
  const form = document.getElementById('upload-form');
  const input = document.getElementById('photos');
  const drop = document.getElementById('drop');
  const preview = document.getElementById('preview');
  const consent = document.getElementById('consent');
  const status = document.getElementById('status');
  const bar = document.getElementById('bar');
  const send = document.getElementById('send');
  const duration = document.getElementById('duration');   // absent when the admin turned the choice off

  const maxBytes = Number(form.dataset.maxMb) * 1024 * 1024;
  const maxFiles = Number(form.dataset.maxFiles);
  const okTypes = ['image/jpeg', 'image/png', 'image/webp'];
  let selected = [];

  const keyOf = (f) => f.name + ':' + f.size + ':' + f.lastModified;

  function say(text, kind = '') {
    status.textContent = text;
    status.className = 'notice ' + kind;
    status.hidden = !text;
  }

  // Quick feedback only. The server repeats every check and is the real gatekeeper.
  function problem(file) {
    if (!okTypes.includes(file.type)) return 'Not a JPG, PNG or WebP image';
    if (file.size > maxBytes) return 'Larger than ' + form.dataset.maxMb + ' MB';
    return null;
  }

  function render() {
    preview.replaceChildren();
    selected.forEach((f, i) => {
      const bad = problem(f);
      const li = document.createElement('li');
      if (bad) li.className = 'bad';
      const img = document.createElement('img');
      img.alt = '';
      if (!bad) img.src = URL.createObjectURL(f);
      const x = document.createElement('button');
      x.type = 'button';
      x.className = 'x';
      x.setAttribute('aria-label', 'Remove ' + f.name);
      x.textContent = '\u00d7';
      x.addEventListener('click', () => { selected.splice(i, 1); render(); });
      const cap = document.createElement('span');
      cap.className = 'cap';
      cap.textContent = bad ? bad : f.name;
      li.append(img, x, cap);
      preview.append(li);
    });
  }

  function add(fileList) {
    say('');
    const known = new Set(selected.map(keyOf));
    for (const f of fileList) {
      if (known.has(keyOf(f))) continue;
      if (selected.length >= maxFiles) {
        say('You can add up to ' + maxFiles + ' photos at a time.', 'error');
        break;
      }
      selected.push(f);
      known.add(keyOf(f));
    }
    render();
  }

  drop.addEventListener('click', () => input.click());
  drop.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
  });
  input.addEventListener('change', () => { add(input.files); input.value = ''; });
  ['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.remove('over'); }));
  drop.addEventListener('drop', (e) => add(e.dataTransfer.files));

  form.addEventListener('submit', (ev) => {
    ev.preventDefault();
    if (!selected.length) return say('Choose at least one photo.', 'error');
    if (selected.some(problem)) return say('Remove the photos marked in red, then try again.', 'error');
    if (!consent.checked) return say('Tick the consent box to continue.', 'error');

    const data = new FormData();
    selected.forEach((f) => data.append('photos[]', f));
    data.append('consent', '1');
    if (duration) data.append('duration', duration.value);

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'api/upload.php');
    xhr.setRequestHeader('X-CSRF-Token', form.dataset.csrf);
    xhr.responseType = 'json';
    send.disabled = true;
    bar.style.width = '0%';
    say('Uploading...');

    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable) bar.style.width = Math.round((e.loaded / e.total) * 100) + '%';
    };
    xhr.onerror = () => { send.disabled = false; say('Network problem. Check your connection and try again.', 'error'); };
    xhr.onload = () => {
      send.disabled = false;
      const r = xhr.response;   // null when the server answered with something that is not JSON
      if (!r) return say('The server could not handle that upload (' + xhr.status + ').', 'error');
      if (!r.ok) {
        const detail = (r.results || []).filter((x) => !x.ok).map((x) => x.name + ': ' + x.error).join(' | ');
        return say(r.error || detail || 'Upload failed.', 'error');
      }
      const failed = r.results.filter((x) => !x.ok);
      let text = r.uploaded + (r.uploaded === 1 ? ' photo is' : ' photos are') + ' on its way to the screen. Look up!';
      if (failed.length) text += ' Skipped: ' + failed.map((x) => x.name + ' (' + x.error + ')').join(', ');
      say(text, failed.length ? '' : 'ok');
      selected = [];
      render();
      bar.style.width = '100%';
    };
    xhr.send(data);
  });
})();
