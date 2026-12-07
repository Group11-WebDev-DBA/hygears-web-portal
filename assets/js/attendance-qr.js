(function () {
  'use strict';

  /* Minimal offline QR Code encoder (Version 4-L up to 78 bytes, Version 6-L up to 134 bytes) */
  function makeQrSvg(text) {
    const rawBytes = Array.from(new TextEncoder().encode(text));
    const useV6 = rawBytes.length > 78;
    const maxBytes = useV6 ? 134 : 78;
    const bytes = rawBytes.slice(0, maxBytes);
    const totalData = useV6 ? 136 : 80;
    const blocks = useV6 ? 2 : 1;
    const dataPerBlock = useV6 ? 68 : 80;
    const ecPerBlock = useV6 ? 18 : 20;
    const N = useV6 ? 41 : 33;
    const alignCoord = useV6 ? 34 : 26;

    const bits = [];
    const pushBits = (val, len) => { for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1); };
    pushBits(0b0100, 4);
    pushBits(bytes.length, 8);
    bytes.forEach(b => pushBits(b, 8));
    pushBits(0, Math.min(4, totalData * 8 - bits.length));
    while (bits.length % 8) bits.push(0);

    const data = [];
    for (let i = 0; i < bits.length; i += 8) {
      let v = 0;
      for (let j = 0; j < 8; j++) v = (v << 1) | bits[i + j];
      data.push(v);
    }
    for (let i = 0; data.length < totalData; i++) data.push(i % 2 === 0 ? 0xec : 0x11);

    const exp = new Uint8Array(512), log = new Uint8Array(256);
    for (let x = 1, i = 0; i < 255; i++) {
      exp[i] = x; log[x] = i;
      x <<= 1; if (x & 0x100) x ^= 0x11d;
    }
    for (let i = 255; i < 512; i++) exp[i] = exp[i - 255];
    const mul = (a, b) => (a && b) ? exp[log[a] + log[b]] : 0;

    let gen = [1];
    for (let i = 0; i < ecPerBlock; i++) {
      const next = new Array(gen.length + 1).fill(0);
      for (let j = 0; j < gen.length; j++) {
        next[j] ^= gen[j];
        next[j + 1] ^= mul(gen[j], exp[i]);
      }
      gen = next;
    }

    const dataBlocks = [];
    const ecBlocks = [];
    for (let b = 0; b < blocks; b++) {
      const slice = data.slice(b * dataPerBlock, (b + 1) * dataPerBlock);
      dataBlocks.push(slice);
      const rem = slice.concat(new Array(ecPerBlock).fill(0));
      for (let i = 0; i < dataPerBlock; i++) {
        const f = rem[i];
        if (f) for (let j = 0; j < gen.length; j++) rem[i + j] ^= mul(gen[j], f);
      }
      ecBlocks.push(rem.slice(dataPerBlock));
    }

    const codewords = [];
    for (let i = 0; i < dataPerBlock; i++) {
      for (let b = 0; b < blocks; b++) codewords.push(dataBlocks[b][i]);
    }
    for (let i = 0; i < ecPerBlock; i++) {
      for (let b = 0; b < blocks; b++) codewords.push(ecBlocks[b][i]);
    }

    const mod = Array.from({ length: N }, () => new Uint8Array(N));
    const fn = Array.from({ length: N }, () => new Uint8Array(N));
    const set = (r, c, v, isFn) => {
      if (r >= 0 && r < N && c >= 0 && c < N) {
        mod[r][c] = v ? 1 : 0;
        if (isFn) fn[r][c] = 1;
      }
    };

    [[0, 0], [0, N - 7], [N - 7, 0]].forEach(([r0, c0]) => {
      for (let r = -1; r <= 7; r++) for (let c = -1; c <= 7; c++) {
        const inside = r >= 0 && r <= 6 && c >= 0 && c <= 6;
        const dark = inside && (r === 0 || r === 6 || c === 0 || c === 6 || (r >= 2 && r <= 4 && c >= 2 && c <= 4));
        set(r0 + r, c0 + c, dark, true);
      }
    });
    for (let r = -2; r <= 2; r++) for (let c = -2; c <= 2; c++) {
      set(alignCoord + r, alignCoord + c, Math.max(Math.abs(r), Math.abs(c)) !== 1, true);
    }
    for (let i = 8; i < N - 8; i++) {
      set(6, i, i % 2 === 0, true);
      set(i, 6, i % 2 === 0, true);
    }
    set(N - 8, 8, true, true);
    for (let i = 0; i < 9; i++) { fn[8][i] = 1; fn[i][8] = 1; }
    for (let i = N - 8; i < N; i++) { fn[8][i] = 1; fn[i][8] = 1; }

    let bitIdx = 0;
    for (let col = N - 1; col > 0; col -= 2) {
      if (col === 6) col--;
      const upward = ((col > 6 ? N - 1 - col : N - 2 - col) / 2) % 2 === 0;
      for (let step = 0; step < N; step++) {
        const r = upward ? N - 1 - step : step;
        for (let dx = 0; dx < 2; dx++) {
          const c = col - dx;
          if (fn[r][c]) continue;
          const b = bitIdx < codewords.length * 8 ? (codewords[bitIdx >> 3] >> (7 - (bitIdx & 7))) & 1 : 0;
          bitIdx++;
          mod[r][c] = b ^ ((r + c) % 2 === 0 ? 1 : 0);
        }
      }
    }

    const fmt = 0x77c4; // EC Level L (01) + Mask 0 (000)
    const fBit = i => (fmt >> i) & 1;
    for (let i = 0; i <= 5; i++) set(8, i, fBit(14 - i), true);
    set(8, 7, fBit(8), true); set(8, 8, fBit(7), true); set(7, 8, fBit(6), true);
    for (let i = 9; i <= 14; i++) set(14 - i, 8, fBit(14 - i), true);
    for (let i = 0; i <= 6; i++) set(N - 1 - i, 8, fBit(14 - i), true);
    for (let i = 7; i <= 14; i++) set(8, N - 15 + i, fBit(14 - i), true);

    const q = 4, total = N + q * 2;
    let rects = '';
    for (let r = 0; r < N; r++) {
      for (let c = 0; c < N; c++) {
        if (mod[r][c] === 1) rects += `<rect x="${c + q}" y="${r + q}" width="1" height="1"/>`;
      }
    }
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${total} ${total}" shape-rendering="crispEdges"><rect width="${total}" height="${total}" fill="#ffffff"/><g fill="#14161a">${rects}</g></svg>`;
  }

  const $ = (id) => document.getElementById(id);
  const pad = (n) => String(n).padStart(2, '0');
  const toLocalInput = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;

  const statusEl = $('att-status');
  const setStatus = (msg) => {
    if (!statusEl) return;
    statusEl.textContent = msg;
    statusEl.hidden = !msg;
  };

  /* Active QR session rendering & controls */
  const activeCard = $('active-qr-card');
  if (activeCard) {
    const qrUrl = activeCard.dataset.qrUrl || '';
    const opensAt = activeCard.dataset.opensAt || '';
    const closesAt = activeCard.dataset.closesAt || '';
    if (qrUrl) {
      const svg = makeQrSvg(qrUrl);
      const wrap = $('qr-svg-wrap');
      const dialogWrap = $('qr-dialog-svg');
      if (wrap) wrap.innerHTML = svg;
      if (dialogWrap) dialogWrap.innerHTML = svg;
    }

    const updateCountdown = () => {
      const countdownEl = $('qr-countdown');
      if (!countdownEl || !opensAt || !closesAt) return;
      const now = Date.now();
      const openMs = new Date(opensAt).getTime();
      const closeMs = new Date(closesAt).getTime();
      if (now < openMs) {
        countdownEl.textContent = 'Opens at the scheduled start time.';
      } else if (now > closeMs) {
        countdownEl.textContent = 'This QR window has ended.';
      } else {
        const minsLeft = Math.max(0, Math.round((closeMs - now) / 60000));
        countdownEl.textContent = `Accepting clubroom scans · closes in ${minsLeft} min`;
      }
    };
    updateCountdown();
    window.setInterval(updateCountdown, 30000);

    const printBtn = $('print-qr-btn');
    if (printBtn) printBtn.addEventListener('click', () => window.print());

    const dialog = $('qr-dialog');
    const displayBtn = $('display-qr-btn');
    const closeDialogBtn = $('close-dialog-btn');
    if (displayBtn && dialog && typeof dialog.showModal === 'function') {
      displayBtn.addEventListener('click', () => dialog.showModal());
    }
    if (closeDialogBtn && dialog) {
      closeDialogBtn.addEventListener('click', () => dialog.close());
    }
    if (dialog) {
      dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
    }

    const copyBtn = $('copy-qr-btn');
    if (copyBtn) {
      copyBtn.addEventListener('click', () => {
        if (!qrUrl) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(qrUrl).then(
            () => setStatus('Check-in link copied to clipboard.'),
            () => setStatus('Clipboard access was blocked by the browser.')
          );
        } else {
          setStatus('Copy link: ' + qrUrl);
        }
      });
    }
  }

  /* Toggle Generate QR form panel */
  const qrPanel = $('qr-panel');
  const toggleBtn = $('toggle-qr-btn');
  const cancelBtn = $('cancel-qr-btn');
  const qrForm = $('qr-form');

  const clearFormErrors = () => {
    ['qr-title-err', 'qr-purpose-err', 'qr-opens-err', 'qr-closes-err'].forEach(id => {
      const el = $(id);
      if (el) el.hidden = true;
    });
  };

  const setPanelOpen = (open) => {
    if (!qrPanel || !toggleBtn) return;
    qrPanel.hidden = !open;
    toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      clearFormErrors();
      const now = new Date();
      const opensInput = $('qr-opens');
      const closesInput = $('qr-closes');
      if (opensInput && !opensInput.value) opensInput.value = toLocalInput(now);
      if (closesInput && !closesInput.value) closesInput.value = toLocalInput(new Date(now.getTime() + 2 * 60 * 60 * 1000));
      const titleInput = $('qr-title');
      if (titleInput) titleInput.focus();
    }
  };

  if (toggleBtn) toggleBtn.addEventListener('click', () => setPanelOpen(qrPanel.hidden));
  if (cancelBtn) cancelBtn.addEventListener('click', () => setPanelOpen(false));

  if (qrForm) {
    qrForm.addEventListener('submit', (e) => {
      const title = ($('qr-title')?.value || '').trim();
      const purpose = $('qr-purpose')?.value || '';
      const opensAt = $('qr-opens')?.value || '';
      const closesAt = $('qr-closes')?.value || '';
      const validRange = Boolean(opensAt && closesAt && new Date(closesAt) > new Date(opensAt));
      if ($('qr-title-err')) $('qr-title-err').hidden = Boolean(title);
      if ($('qr-purpose-err')) $('qr-purpose-err').hidden = Boolean(purpose);
      if ($('qr-opens-err')) $('qr-opens-err').hidden = Boolean(opensAt);
      if ($('qr-closes-err')) $('qr-closes-err').hidden = validRange;
      if (!title || !purpose || !opensAt || !validRange) e.preventDefault();
    });
  }
})();
