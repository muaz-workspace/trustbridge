// TrustBridge web app: the small scripts the pages need. Plain JavaScript, no build step.
//   1. Location: read the browser's GPS once and send it (the server keeps only "Kajang, Selangor").
//   2. Unboxing video: record with the camera in the page (no file picker), then upload.
//   3. Chat: reload the message list every 10 seconds.
//   4. "Continue with Google": post Google's ID token to the server (the server checks it).
//   5. Profile photo: picking a picture from the photo uploads it straight away.

document.addEventListener('DOMContentLoaded', () => {
  setupLocation();
  setupRecorder();
  setupChat();
});

// ---------- 1. Location ----------
function setupLocation() {
  const form = document.querySelector('[data-geo-form]');
  if (!form) return;
  const button = form.querySelector('[data-geo-start]');
  const status = form.querySelector('[data-geo-status]');

  button.addEventListener('click', () => {
    if (!('geolocation' in navigator)) {
      status.textContent = 'This browser cannot share its location. Try another browser or the app.';
      return;
    }
    button.disabled = true;
    status.textContent = 'Finding your location. Allow it when the browser asks.';
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        form.elements.latitude.value = pos.coords.latitude;
        form.elements.longitude.value = pos.coords.longitude;
        status.textContent = 'Found. Saving...';
        form.submit();
      },
      (err) => {
        button.disabled = false;
        status.textContent = err.code === err.PERMISSION_DENIED
          ? 'Location is blocked for this site. Allow it in the browser settings (the icon next to the address), then try again.'
          : 'Could not find your location. Turn on location (GPS) and try again.';
      },
      { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
    );
  });
}

// ---------- 2. Unboxing video ----------
function setupRecorder() {
  const form = document.querySelector('[data-recorder]');
  if (!form) return;
  const preview = form.querySelector('[data-preview]');
  const time = form.querySelector('[data-time]');
  const status = form.querySelector('[data-rec-status]');
  const btn = (name) => form.querySelector(`[data-${name}]`);
  const MAX_SECONDS = 300; // 5 minutes, same as the app

  let stream = null;
  let recorder = null;
  let chunks = [];
  let video = null;
  let timer = null;

  // Browsers record different formats: webm (Chrome, Firefox) or mp4 (Safari). The server accepts both.
  const type = ['video/webm;codecs=vp8', 'video/webm', 'video/mp4'].find((t) => window.MediaRecorder && MediaRecorder.isTypeSupported(t));

  if (!navigator.mediaDevices || !window.MediaRecorder || !type) {
    btn('start').disabled = true;
    status.textContent = 'This browser cannot record video. Use Chrome or Safari, or record it in the TrustBridge app.';
    return;
  }

  const show = (...names) => ['start', 'stop', 'upload', 'again'].forEach((n) => { btn(n).hidden = !names.includes(n); });
  const clock = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

  async function start() {
    try {
      // Back camera on phones; no sound (same as the app: the video may be shown to the other party in a dispute).
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 854 }, height: { ideal: 480 } }, audio: false });
    } catch {
      status.textContent = 'Camera is blocked or missing. Allow the camera for this site and try again.';
      return;
    }
    preview.srcObject = stream;
    preview.controls = false;
    await preview.play();

    chunks = [];
    recorder = new MediaRecorder(stream, { mimeType: type, videoBitsPerSecond: 1_000_000 });
    recorder.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
    recorder.onstop = finish;
    recorder.start(1000);

    let seconds = 0;
    time.textContent = clock(0);
    timer = setInterval(() => {
      seconds += 1;
      time.textContent = clock(seconds);
      if (seconds >= MAX_SECONDS) stop();
    }, 1000);
    status.textContent = 'Recording. Show the sealed parcel, open it, and show the item working.';
    show('stop');
  }

  function stop() {
    clearInterval(timer);
    if (recorder && recorder.state !== 'inactive') recorder.stop();
    stream?.getTracks().forEach((t) => t.stop());
  }

  function finish() {
    video = new Blob(chunks, { type: type.split(';')[0] });
    preview.srcObject = null;
    preview.src = URL.createObjectURL(video);
    preview.controls = true;
    status.textContent = `Recorded ${(video.size / 1_000_000).toFixed(1)} MB. Watch it, then upload it.`;
    show('upload', 'again');
  }

  btn('start').addEventListener('click', start);
  btn('stop').addEventListener('click', stop);
  btn('again').addEventListener('click', () => { video = null; start(); });

  // Upload with fetch, because a recorded video cannot be put in a normal file field.
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!video) return;
    if (video.size > 60 * 1024 * 1024) {
      status.textContent = 'The video is over 60 MB. Record a shorter one.';
      return;
    }
    const data = new FormData();
    data.append('_token', form.elements._token.value);
    data.append('video', video, type.startsWith('video/mp4') ? 'unboxing.mp4' : 'unboxing.webm');
    btn('upload').disabled = true;
    status.textContent = 'Uploading...';
    try {
      // redirect: 'manual' so the success message waits in the session for the page we open next
      const res = await fetch(form.action, { method: 'POST', body: data, redirect: 'manual' });
      if (res.type !== 'opaqueredirect' && !res.ok) throw new Error('upload failed');
      window.location.href = form.dataset.back;
    } catch {
      btn('upload').disabled = false;
      status.textContent = 'Upload failed. Check the connection and try again.';
    }
  });
}

// ---------- 3. Chat refresh ----------
function setupChat() {
  const box = document.querySelector('[data-chat]');
  if (!box) return;
  box.scrollTop = box.scrollHeight;

  setInterval(async () => {
    if (document.hidden) return;
    try {
      const res = await fetch(box.dataset.chat, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!res.ok) return;
      const html = await res.text();
      const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 40;
      const last = (el) => el.querySelector('[data-last-id]')?.dataset.lastId;
      const next = document.createElement('div');
      next.innerHTML = html;
      if (last(next) !== last(box)) { // only when there is a new message (photo links change on every load)
        box.innerHTML = html;
        if (atBottom) box.scrollTop = box.scrollHeight;
      }
    } catch { /* offline for a moment: try again next time */ }
  }, 10000);
}

// ---------- 4. Continue with Google ----------
// Google's button (accounts.google.com/gsi/client) calls this by name after the user picks an account.
// The ID token goes into a normal form with Laravel's CSRF token; POST /app/auth/google verifies it.
window.trustbridgeGoogleCredential = (response) => {
  const form = document.querySelector('[data-google-form]');
  if (!form || !response.credential) return;
  form.elements.credential.value = response.credential;
  form.submit();
};

// ---------- 5. Profile photo ----------
// The photo on the Profile page is the label of a hidden file input. Once a picture is picked the form is sent,
// so no separate Upload button is needed (without scripting that button stays visible).
const avatarForm = document.querySelector('[data-avatar-form]');
if (avatarForm) {
  avatarForm.querySelector('[data-avatar-submit]').hidden = true;
  avatarForm.elements.avatar.addEventListener('change', (event) => {
    if (!event.target.files.length) return;
    avatarForm.classList.add('is-uploading');
    avatarForm.querySelector('[data-avatar-status]').textContent = 'Uploading...';
    avatarForm.submit();
  });
}
