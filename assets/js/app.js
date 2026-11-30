/* PUP Hygears Web Portal prototype: one plain script for every page.
   The sample data below stands in for the MySQL tables. Changes are saved in this
   browser (localStorage) so the pages agree with each other, e.g. a request sent on
   reserve.html shows up on officer.html, and an officer's decision shows on track.html. */
(function () {
  'use strict';

  /* ---------- Helpers ---------- */
  function $(selector, root) { return (root || document).querySelector(selector); }
  function $$(selector, root) { return Array.from((root || document).querySelectorAll(selector)); }

  // makes typed text safe to put inside HTML (PHP: htmlspecialchars)
  function esc(text) {
    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  // Dates are kept as "YYYY-MM-DD" text, built from the phone's own clock.
  // toISOString() is not used because it gives the UTC date, which is still
  // yesterday in Manila before 8 AM.
  function localDate(d) {
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${d.getFullYear()}-${month}-${day}`;
  }
  function today() { return localDate(new Date()); }
  function daysFromToday(n) {
    const d = new Date();
    d.setDate(d.getDate() + n);
    return localDate(d);
  }
  // "2026-11-30" becomes "Mon, 30 Nov 2026"; T00:00 makes it read as a local date
  function fmtDate(iso) {
    return new Date(iso + 'T00:00').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
  }
  function shortDate(iso) {
    return new Date(iso + 'T00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
  }
  function longDate(iso) {
    return new Date(iso + 'T00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
  }

  // A saved list, or the samples when nothing is saved yet.
  // try/catch because some browsers block storage on file:// pages.
  function loadList(key, samples) {
    try {
      const saved = localStorage.getItem(key);
      if (saved) return JSON.parse(saved);
    } catch (err) { /* use the samples */ }
    return samples.slice();
  }
  // returns false when the browser refuses to save (blocked or full)
  function saveList(key, list) {
    try {
      localStorage.setItem(key, JSON.stringify(list));
      return true;
    } catch (err) {
      return false;
    }
  }

  const params = new URLSearchParams(location.search);
  const page = document.body.dataset.page;

  /* ---------- Icons and status badges (always an icon plus a word) ---------- */
  const ICON = {
    clock: '<svg class="ic" viewBox="0 0 16 16" aria-hidden="true"><circle cx="8" cy="8" r="6"/><path d="M8 4.5V8l2.5 1.5"/></svg>',
    check: '<svg class="ic" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8.5l3 3 7-7"/></svg>',
    x: '<svg class="ic" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg>',
    alert: '<svg class="ic" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.5 14 13H2z"/><path d="M8 6.5v3M8 11.2v.1"/></svg>',
    box: '<svg class="ic" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 5 8 2.5 13.5 5v6L8 13.5 2.5 11z"/><path d="M2.5 5 8 7.5 13.5 5M8 7.5v6"/></svg>',
    cam: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-2.5h6L17 8h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>',
    arrow: '<svg class="arrow" viewBox="0 0 12 12" aria-hidden="true"><path d="M1 6h8"/><path d="M4.5 2.5 8 6l-3.5 3.5"/></svg>'
  };
  const BADGES = {
    'Pending': `<span class="badge">${ICON.clock}Pending</span>`,
    'Approved': `<span class="badge badge--done">${ICON.check}Approved</span>`,
    'Declined': `<span class="badge badge--declined">${ICON.x}Declined</span>`,
    'Picked up': `<span class="badge">${ICON.box}Picked up</span>`,
    'Returned': `<span class="badge badge--done">${ICON.check}Returned</span>`,
    'New': `<span class="badge">${ICON.clock}New</span>`
  };
  function badge(status) { return BADGES[status] || `<span class="badge">${esc(status)}</span>`; }

  /* ---------- Items (PHP: the items table). Sample list; the real one comes from the officers ---------- */
  // stock = units the org owns; how many are free right now is worked out from the requests
  const ITEMS = [
    { id: 'multimeter', name: 'Digital multimeter', cat: 'Electrical', type: 'tool', stock: 5, unit: 'units', icon: 'multimeter.svg', use: 'Measures voltage, current and resistance when you test a circuit.' },
    { id: 'soldering', name: 'Soldering station', cat: 'Electrical', type: 'tool', stock: 3, unit: 'units', icon: 'soldering.svg', use: 'Joins wires and parts on a board. Temperature-controlled iron with stand.' },
    { id: 'drill', name: 'Cordless drill', cat: 'Power tools', type: 'tool', stock: 2, unit: 'units', icon: 'drill.svg', use: 'Drills holes and drives screws in wood, plastic and thin metal.' },
    { id: 'torque', name: 'Torque wrench', cat: 'Hand tools', type: 'tool', stock: 1, unit: 'unit', icon: 'torque.svg', use: 'Tightens bolts to a set torque, for wheels and chassis parts.' },
    { id: 'crimper', name: 'Wire crimper', cat: 'Electrical', type: 'tool', stock: 3, unit: 'units', icon: 'crimper.svg', use: 'Crimps terminals and connectors onto wire ends.' },
    { id: 'heatgun', name: 'Heat gun', cat: 'Power tools', type: 'tool', stock: 1, unit: 'unit', icon: 'heatgun.svg', use: 'Shrinks tubing and softens plastic.' },
    { id: 'goggles', name: 'Safety goggles', cat: 'Safety', type: 'tool', stock: 10, unit: 'pairs', icon: 'goggles.svg', use: 'Eye protection for drilling, cutting and soldering.' },
    { id: 'pla', name: 'PLA filament 1kg', cat: 'Fabrication', type: 'consumable', stock: 5, unit: 'spools', icon: 'pla.svg', use: 'For 3D printing prototypes and brackets.' },
    { id: 'heatshrink', name: 'Heat-shrink tubing pack', cat: 'Electrical', type: 'consumable', stock: 6, unit: 'packs', icon: 'heatshrink.svg', use: 'Covers soldered joints. Mixed sizes.' },
    { id: 'zipties', name: 'Zip ties pack', cat: 'Fabrication', type: 'consumable', stock: 12, unit: 'packs', icon: 'zipties.svg', use: 'Bundles and holds wires in place.' },
    { id: 'tape', name: 'Electrical tape', cat: 'Electrical', type: 'consumable', stock: 8, unit: 'rolls', icon: 'tape.svg', use: 'Insulates and bundles wiring.' },
    { id: 'epoxy', name: 'Epoxy resin kit', cat: 'Fabrication', type: 'consumable', stock: 2, unit: 'kits', icon: 'epoxy.svg', use: 'Bonds and fills parts. Two-part resin.' }
  ];
  function itemById(id) { return ITEMS.find(function (i) { return i.id === id; }) || null; }
  function typeWord(item) { return item.type === 'tool' ? 'Tool' : 'Consumable'; }
  // "1 unit", "2 spools": units are stored plural, so drop the s for one
  function qtyText(item, qty) { return `${qty} ${qty === 1 ? item.unit.replace(/s$/, '') : item.unit}`; }

  /* ---------- Requests (PHP: the reservations table) ---------- */
  // Statuses in order: Pending, then Approved or Declined, then Picked up, then Returned (tools only).
  // Sample dates are set from today so the samples always make sense.
  const SAMPLE_REQUESTS = [
    { ref: 'HYG-2026-0118', item: 'heatgun', qty: 1, pickup: daysFromToday(-12), ret: daysFromToday(-9), status: 'Picked up', name: 'M. Garcia', course: 'BSME 3-1' },
    { ref: 'HYG-2026-0121', item: 'torque', qty: 1, pickup: daysFromToday(-10), ret: daysFromToday(-6), status: 'Picked up', name: 'P. Mendoza', course: 'BSEE 4-1' },
    { ref: 'HYG-2026-0129', item: 'drill', qty: 1, pickup: daysFromToday(2), ret: daysFromToday(4), status: 'Declined', name: 'J. Reyes', course: 'BSIE 2-2', note: 'The purpose was left as "project". Send a new request that says what the drill is for.' },
    { ref: 'HYG-2026-0134', item: 'soldering', qty: 1, pickup: daysFromToday(-2), ret: daysFromToday(2), status: 'Picked up', name: 'D. Cruz', course: 'BSECE 2-1' },
    { ref: 'HYG-2026-0137', item: 'soldering', qty: 1, pickup: daysFromToday(3), ret: daysFromToday(7), status: 'Pending', name: 'A. Santos', course: 'BSECE 3-2' },
    { ref: 'HYG-2026-0142', item: 'multimeter', qty: 1, pickup: daysFromToday(1), ret: daysFromToday(5), status: 'Approved', name: 'L. Navarro', course: 'BSCpE 3-1' },
    { ref: 'HYG-2026-0146', item: 'pla', qty: 2, pickup: daysFromToday(4), ret: '', status: 'Pending', name: 'R. Dela Cruz', course: 'BSME 4-1' },
    { ref: 'HYG-2026-0147', item: 'multimeter', qty: 1, pickup: daysFromToday(5), ret: daysFromToday(8), status: 'Pending', name: 'K. Ramos', course: 'BSEE 2-1' },
    { ref: 'HYG-2026-0148', item: 'crimper', qty: 1, pickup: daysFromToday(6), ret: daysFromToday(10), status: 'Pending', name: 'J. Villanueva', course: 'BSCpE 3-1' }
  ];
  function getRequests() { return loadList('hyg-requests', SAMPLE_REQUESTS); }
  function findRequest(ref, list) { return list.find(function (r) { return r.ref === ref; }) || null; }

  // units free now = stock minus units approved for pickup or already picked up
  function availableNow(item, requests) {
    let out = 0;
    requests.forEach(function (r) {
      if (r.item === item.id && (r.status === 'Approved' || r.status === 'Picked up')) out += r.qty;
    });
    return Math.max(item.stock - out, 0);
  }
  function isOverdue(r) {
    const item = itemById(r.item);
    return r.status === 'Picked up' && item && item.type === 'tool' && r.ret < today();
  }
  // next reference number: one more than the highest so far (PHP: the AUTO_INCREMENT id)
  function nextRef(requests) {
    let max = 0;
    requests.forEach(function (r) { max = Math.max(max, Number(r.ref.slice(-4))); });
    return `HYG-${new Date().getFullYear()}-${String(max + 1).padStart(4, '0')}`;
  }

  // the 4 stages a request goes through, marked done / now / stop for its status
  function timeline(r) {
    const item = itemById(r.item);
    const tool = item && item.type === 'tool';
    const stages = [
      { name: 'Sent', note: 'You got a reference number' },
      { name: 'Officer review', note: 'An officer approves or declines it' },
      { name: 'Pick up', note: `Bring your PUP ID on ${fmtDate(r.pickup)}` },
      { name: tool ? 'Return' : 'Use', note: tool ? `Bring it back by ${fmtDate(r.ret)}` : 'Consumables are used up, nothing to return' }
    ];
    const marks = {
      'Pending': ['done', 'now', '', ''],
      'Approved': ['done', 'done', 'now', ''],
      'Declined': ['done', 'stop'],
      'Picked up': tool ? ['done', 'done', 'done', 'now'] : ['done', 'done', 'done', 'done'],
      'Returned': ['done', 'done', 'done', 'done']
    }[r.status] || [];
    const words = { done: 'done', now: 'current step', stop: 'declined', '': 'not yet' };
    let html = '<ol class="timeline">';
    marks.forEach(function (mark, k) {
      const icon = mark === 'done' ? ICON.check : mark === 'stop' ? ICON.x : '';
      let note = stages[k].note;
      if (mark === 'stop') note = 'Declined';
      if (mark === 'done' && k === 1) note = 'Approved';
      if (mark === 'done' && k === 2) note = `Picked up, ${fmtDate(r.pickup)}`;
      if (mark === 'done' && k === 3) note = tool ? 'Returned' : 'Used up, nothing to return';
      html += `<li class="${mark ? 'is-' + mark : ''}"><span class="dot">${icon}</span><span><strong>${stages[k].name}<span class="visually-hidden"> (${words[mark]})</span></strong><span class="note">${esc(note)}</span></span></li>`;
    });
    return html + '</ol>';
  }

  /* ---------- Menu (under 1024px) ---------- */
  const nav = $('.nav');
  const toggle = $('.nav__toggle');
  if (nav && toggle) {
    function setMenu(open) {
      nav.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', open ? 'Close menu' : 'Menu');
      document.body.style.overflow = open ? 'hidden' : '';
    }
    toggle.addEventListener('click', function () { setMenu(!nav.classList.contains('is-open')); });
    $$('.nav__links a').forEach(function (a) { a.addEventListener('click', function () { setMenu(false); }); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && nav.classList.contains('is-open')) { setMenu(false); toggle.focus(); }
    });
    window.addEventListener('resize', function () { if (window.innerWidth >= 1024) setMenu(false); });
  }

  /* ---------- Form validation: each error shows under its field ---------- */
  const RULES = {
    email: function (v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); },
    sn: function (v) { return /^\d{4}-\d{5}-[A-Z]{2}-\d$/i.test(v); },          // PUP format, e.g. 2023-00123-MN-0
    long: function (v) { return v.length >= 30; },
    ref: function (v) { return /^HYG-\d{4}-\d{4}$/i.test(v); },
    future: function (v) { return v >= today(); }
  };
  // Checks every visible field inside root. extra(el, value) can add a check: return false = error.
  function validate(root, extra) {
    const bad = [];
    $$('input, select, textarea', root).forEach(function (el) {
      if (el.type === 'checkbox' || el.type === 'radio' || el.closest('[hidden]')) return;
      const v = el.value.trim();
      let ok = true;
      if (el.required && !v) ok = false;
      else if (v && el.dataset.rule && RULES[el.dataset.rule]) ok = RULES[el.dataset.rule](v);
      if (ok && extra && extra(el, v) === false) ok = false;
      const err = document.getElementById(el.id + '-err');
      if (ok) el.removeAttribute('aria-invalid'); else el.setAttribute('aria-invalid', 'true');
      if (err) err.hidden = ok;
      if (!ok) bad.push(el);
    });
    const form = root.closest('form') || root;
    const status = $('[data-form-status]', form);
    if (status) status.textContent = bad.length ? `${bad.length} ${bad.length === 1 ? 'field needs' : 'fields need'} fixing.` : '';
    if (bad.length) bad[0].focus();
    return bad.length === 0;
  }

  /* ---------- Tool card (tools.html and the home page) ---------- */
  function toolCard(item, requests) {
    const free = availableNow(item, requests);
    let pegs = '';
    for (let n = 0; n < item.stock; n++) pegs += `<span class="peg${n < free ? '' : ' is-off'}"></span>`;
    return `<li class="card tool${free ? '' : ' is-out'}">
        <div class="tool__art"><img src="assets/tools/${item.icon}" alt="" width="64" height="64"></div>
        <h3>${esc(item.name)}</h3>
        <div class="tool__meta"><span class="badge">${typeWord(item)}</span><span class="t-small muted">${esc(item.cat)}</span></div>
        <p class="tool__use">${esc(item.use)}</p>
        <p class="tool__stock"><span class="pegs" aria-hidden="true">${pegs}</span>${free ? `${free} of ${item.stock} ${item.unit} available now` : 'None available now'}</p>
        ${free
          ? `<a class="btn btn--secondary" href="reserve.html?item=${item.id}">Reserve<span class="visually-hidden"> ${esc(item.name)}</span>${ICON.arrow}</a>`
          : '<button class="btn" type="button" disabled>Not available now</button>'}
      </li>`;
  }

  /* ---------- Tools page: search and filters ---------- */
  if (page === 'tools') {
    const list = $('#items'), count = $('#count'), empty = $('#empty');
    const q = $('#q'), cat = $('#cat');
    const requests = getRequests();
    function render() {
      const term = q.value.trim().toLowerCase();
      const type = $('input[name="type"]:checked').value;
      const shown = ITEMS.filter(function (i) {
        return (!term || (i.name + ' ' + i.cat).toLowerCase().includes(term)) &&
          (!cat.value || i.cat === cat.value) && (!type || i.type === type);
      });
      list.innerHTML = shown.map(function (i) { return toolCard(i, requests); }).join('');
      empty.hidden = shown.length > 0;
      count.textContent = `Showing ${shown.length} of ${ITEMS.length} sample items`;
    }
    q.addEventListener('input', render);
    cat.addEventListener('change', render);
    $$('input[name="type"]').forEach(function (r) { r.addEventListener('change', render); });
    $('#clear-filters').addEventListener('click', function () {
      q.value = ''; cat.value = ''; $('input[name="type"]').checked = true;
      render(); q.focus();
    });
    render();
  }

  /* ---------- Reserve: the 4-step form ---------- */
  if (page === 'reserve') {
    const form = $('#reserve-form');
    const steps = $$('.step', form);
    const sel = $('#r-item'), qty = $('#r-qty'), pickup = $('#r-pickup'), ret = $('#r-return');
    const requests = getRequests();
    let current = 0;

    sel.insertAdjacentHTML('beforeend', ITEMS.map(function (i) {
      const free = availableNow(i, requests);
      return `<option value="${i.id}"${free ? '' : ' disabled'}>${esc(i.name)} (${free ? free + ' available' : 'none available'})</option>`;
    }).join(''));
    pickup.min = today();
    ret.min = today();
    const pre = itemById(params.get('item'));
    if (pre && availableNow(pre, requests)) sel.value = pre.id;

    // "remember my details": fills step 3 from the last request on this device
    try {
      const me = JSON.parse(localStorage.getItem('hyg-me') || 'null');
      if (me) {
        $('#r-name').value = me.name; $('#r-sn').value = me.sn; $('#r-course').value = me.course; $('#r-email').value = me.email;
        $('#r-remember').checked = true;
      }
    } catch (err) { /* nothing remembered */ }

    // when the item changes: the stock hint, the max quantity, and no return date for consumables
    function syncItem() {
      const item = itemById(sel.value);
      const box = $('#picked');
      if (!item) {
        box.hidden = true;
        $('#r-qty-hint').textContent = 'Choose an item first';
        return;
      }
      const free = availableNow(item, requests);
      box.hidden = false;
      box.innerHTML = `<div class="tool__art"><img src="assets/tools/${item.icon}" alt="" width="64" height="64"></div>
        <div><b>${esc(item.name)}</b><p class="muted">${typeWord(item)}, ${free} of ${item.stock} ${item.unit} available now</p></div>`;
      qty.max = free;
      $('#r-qty-hint').textContent = `From 1 to ${free}`;
      const consumable = item.type === 'consumable';
      $('#r-return-field').hidden = consumable;
      $('#r-consumable-note').hidden = !consumable;
      ret.required = !consumable;
      if (consumable) ret.value = '';
    }
    sel.addEventListener('change', syncItem);
    syncItem();

    // extra checks the "required" and data-rule checks cannot do
    function extraChecks(el, v) {
      if (el === qty) {
        const item = itemById(sel.value), n = Number(v);
        return Number.isInteger(n) && n >= 1 && (!item || n <= availableNow(item, requests));
      }
      if (el === ret && v) return v >= pickup.value;
    }

    function showStep(n) {
      current = n;
      steps.forEach(function (s, k) { s.hidden = k !== n; });
      $$('.stepper li').forEach(function (li, k) {
        li.className = k < n ? 'is-done' : k === n ? 'is-now' : '';
        if (k === n) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
      });
      $('[data-form-status]', form).textContent = '';
      if (n === 3) fillReview();
      const title = $('.step__title', steps[n]);
      title.setAttribute('tabindex', '-1');
      title.focus();
    }

    // step 4: everything the student typed, with an Edit button back to its step
    function fillReview() {
      const item = itemById(sel.value);
      const rows = [
        ['Item', `${item.name}, ${qtyText(item, Number(qty.value))}`, 0],
        ['Pickup date', fmtDate(pickup.value), 1],
        ['Return date', item.type === 'tool' ? fmtDate(ret.value) : 'None, consumable', 1],
        ['Purpose', $('#r-purpose').value.trim(), 1],
        ['Name', $('#r-name').value.trim(), 2],
        ['Student number', $('#r-sn').value.trim().toUpperCase(), 2],
        ['Course and section', $('#r-course').value.trim(), 2],
        ['Email', $('#r-email').value.trim(), 2]
      ];
      $('#review').innerHTML = rows.map(function (row) {
        return `<div><dt>${row[0]}</dt><dd>${esc(row[1])} <button class="edit" type="button" data-goto="${row[2]}">Edit<span class="visually-hidden"> ${row[0].toLowerCase()}</span></button></dd></div>`;
      }).join('');
    }

    $$('[data-next]', form).forEach(function (b) {
      b.addEventListener('click', function () { if (validate(steps[current], extraChecks)) showStep(current + 1); });
    });
    $$('[data-back]', form).forEach(function (b) {
      b.addEventListener('click', function () { showStep(current - 1); });
    });
    $('#review').addEventListener('click', function (e) {
      const b = e.target.closest('[data-goto]');
      if (b) showStep(Number(b.dataset.goto));
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      // check every step again; jump to the first one with a problem
      for (let k = 0; k < 3; k++) {
        steps[k].hidden = false;
        const ok = validate(steps[k], extraChecks);
        steps[k].hidden = k !== current;
        if (!ok) { showStep(k); validate(steps[k], extraChecks); return; }
      }
      const item = itemById(sel.value);
      const r = {
        ref: nextRef(requests), item: item.id, qty: Number(qty.value), pickup: pickup.value,
        ret: item.type === 'tool' ? ret.value : '', status: 'Pending',
        name: $('#r-name').value.trim(), course: $('#r-course').value.trim(),
        sn: $('#r-sn').value.trim().toUpperCase(), email: $('#r-email').value.trim(), purpose: $('#r-purpose').value.trim()
      };
      requests.push(r);
      const saved = saveList('hyg-requests', requests);
      try {
        if ($('#r-remember').checked) localStorage.setItem('hyg-me', JSON.stringify({ name: r.name, sn: r.sn, course: r.course, email: r.email }));
        else localStorage.removeItem('hyg-me');
      } catch (err) { /* storage blocked */ }

      $('#done-ref').textContent = r.ref;
      $('#done-facts').innerHTML = [['Item', `${item.name}, ${qtyText(item, r.qty)}`], ['Pickup', fmtDate(r.pickup)], ['Return', r.ret ? fmtDate(r.ret) : 'None, consumable'], ['Name', r.name]]
        .map(function (f) { return `<div><dt>${f[0]}</dt><dd>${esc(f[1])}</dd></div>`; }).join('');
      $('#done-timeline').innerHTML = timeline(r);
      $('#done-track').href = `track.html?ref=${encodeURIComponent(r.ref)}`;
      $('#done-note').textContent = saved
        ? 'Prototype: the request is saved in this browser only. The PHP build saves it to the database.'
        : 'This browser blocked saving, so Track will not find this number. The PHP build saves it to the database.';
      form.hidden = true;
      $('.stepper').hidden = true;
      $('#picked').hidden = true;
      $('#next-aside').hidden = true;
      const done = $('#reserve-done');
      done.hidden = false;
      done.focus();
    });

    // without JavaScript all four steps show as one long form; with it, one step at a time
    steps.forEach(function (s, k) { s.hidden = k !== 0; });
    $$('.step-nav, [data-back]', form).forEach(function (n) { n.hidden = false; });
  }

  /* ---------- Track: look up a reference number ---------- */
  if (page === 'track') {
    const form = $('#track-form'), input = $('#t-ref'), out = $('#track-result'), err = $('#t-ref-err');
    const MESSAGES = {
      'Pending': 'Waiting for an officer to review it. Check this page again before your pickup date.',
      'Returned': 'Returned. Thank you for bringing it back.'
    };
    function message(r) {
      const item = itemById(r.item);
      if (r.status === 'Declined') return r.note || 'Declined by an officer. Email puphygears@gmail.com if you want to know why.';
      if (r.status === 'Approved') return `Approved. Pick it up on ${fmtDate(r.pickup)} and bring your PUP ID.`;
      if (r.status === 'Picked up' && item.type === 'consumable') return 'Picked up. Consumables are used up, so there is nothing to return.';
      if (r.status === 'Picked up') return isOverdue(r) ? `Overdue: it was due on ${fmtDate(r.ret)}. Please return it as soon as you can.` : `You have it. Return it by ${fmtDate(r.ret)}.`;
      return MESSAGES[r.status];
    }
    function show(ref) {
      ref = ref.trim().toUpperCase();
      const r = findRequest(ref, getRequests());
      if (!r) {
        input.setAttribute('aria-invalid', 'true');
        err.textContent = `No request found for ${ref}. Check the number on your confirmation.`;
        err.hidden = false;
        out.innerHTML = '';
        input.focus();
        return;
      }
      const item = itemById(r.item);
      input.removeAttribute('aria-invalid');
      err.hidden = true;
      out.innerHTML = `<div class="ticket" tabindex="-1" id="ticket">
        <div class="ticket__head"><div><p class="t-label">Reservation</p><p class="ticket__ref">${esc(r.ref)}</p></div>${isOverdue(r) ? `<span class="badge badge--alert">${ICON.alert}Overdue</span>` : badge(r.status)}</div>
        <div class="ticket__body">
          <p>${esc(message(r))}</p>
          ${timeline(r)}
          <dl class="facts"><div><dt>Item</dt><dd>${esc(item.name)}</dd></div><div><dt>Quantity</dt><dd>${qtyText(item, r.qty)}</dd></div><div><dt>Pickup</dt><dd>${fmtDate(r.pickup)}</dd></div><div><dt>Return</dt><dd>${r.ret ? fmtDate(r.ret) : 'None, consumable'}</dd></div></dl>
          ${r.status === 'Declined' ? '<div class="btn-row"><a class="btn btn--secondary" href="tools.html">Reserve again</a></div>' : ''}
        </div></div>`;
    }
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      err.textContent = 'Write the reference number like HYG-2026-0142.';
      if (validate(form)) { show(input.value); $('#ticket') && $('#ticket').focus(); }
    });
    $$('[data-sample]').forEach(function (b) {
      b.addEventListener('click', function () { input.value = b.dataset.sample; show(b.dataset.sample); $('#ticket').focus(); });
    });
    if (params.get('ref')) { input.value = params.get('ref'); show(params.get('ref')); }
  }

  /* ---------- Join: applications (PHP: the applications table) ---------- */
  const SAMPLE_APPS = [
    { name: 'L. Torres', course: 'BSME', year: '2-1', committee: 'Innovation and Research', reason: 'Wants hands-on work on the drivetrain.', status: 'New' },
    { name: 'C. Bautista', course: 'BS Marketing', year: '1-2', committee: 'Creative Media and Design', reason: 'Can make posts and pubmats for the org.', status: 'New' },
    { name: 'E. Aquino', course: 'BSIE', year: '3-1', committee: 'Finance and Operations', reason: 'Wants to help plan and track the build budget.', status: 'New' }
  ];
  function getApps() { return loadList('hyg-apps', SAMPLE_APPS); }

  if (page === 'join') {
    // recruitment is seasonal; the real site reads an officer setting. join.html?season=closed previews closed.
    const open = params.get('season') !== 'closed';
    $('#apps-open').hidden = !open;
    $('#apps-closed').hidden = open;
    $('#apply').hidden = !open;

    const form = $('#join-form');
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!validate(form)) return;
      const f = form.elements;
      const apps = getApps();
      apps.push({ name: f.full_name.value.trim(), course: f.course.value.trim(), year: f.year_section.value.trim(), committee: f.committee.value, reason: f.reason.value.trim(), status: 'New' });
      saveList('hyg-apps', apps);
      $('#join-msg').textContent = `Thanks, ${f.full_name.value.trim().split(' ')[0]}. Your application for ${f.committee.value} is with the officers. They will reply to ${f.email.value.trim()}.`;
      form.hidden = true;
      const done = $('#join-done');
      done.hidden = false;
      done.focus();
    });
  }

  /* ---------- News posts (PHP: the posts table) ---------- */
  // Sample posts written from events on the Hygears Facebook page; dates are sample dates.
  const SAMPLE_POSTS = [
    {
      id: 1, category: 'Competition', date: '2026-11-21', status: 'published', sample: true,
      title: 'A PUP student is a finalist in the 1st National SOLIDWORKS Mechanical Design Challenge',
      summary: 'A PUP student reached the finals of the first national SOLIDWORKS Mechanical Design Challenge. Hygears is cheering them on.',
      cover: '', coverAlt: '', captionBy: '',
      body: 'PUP Hygears congratulates a PUP student who was named a finalist in the 1st National SOLIDWORKS Mechanical Design Challenge 2026.\n\n' +
        'SOLIDWORKS is the 3D design software engineering students use to model parts and assemblies before anything is cut or printed. A design challenge built around it tests how well students can turn an idea into a working mechanical design.\n\n' +
        'Reaching the finals of the first edition of a national challenge is a big step for a student from our university, and it shows the kind of design work PUP engineering students can do.\n\n' +
        'At Hygears the same skill goes into the Luna cars: every part starts as a model on screen before the team builds it.\n\n' +
        'The results of the final round will be posted here once they are announced.'
    },
    {
      id: 2, category: 'Progress report', date: '2026-11-17', status: 'published', sample: true,
      title: 'Luna team progress report (sample)',
      summary: 'A sample that shows how the Luna team\'s progress reports will look. The real report comes from the team.',
      cover: 'assets/luna-night.jpg', coverAlt: 'The black Luna car parked at night beside the PUP Lagoon sign, under string lights and trees.', captionBy: '',
      body: 'This is a sample post. No real details of the current Luna build are known yet, so this text only shows where a progress report goes and how it reads.\n\n' +
        'A real report would start with where the build stands: which parts of the car the team is working on, such as the chassis, the motor and controller, the battery or the body.\n\n' +
        'Next it would say what changed since the last report, what was tested and what the team learned. Photos from the workshop fit here, each with a caption.\n\n' +
        'It would end with what comes next and how members and supporters can help.'
    },
    {
      id: 3, category: 'Recruitment', date: '2026-11-12', status: 'published', sample: true,
      title: 'ASCEND 2026: meet the five committees',
      summary: 'Hygears is recruiting for ASCEND 2026. Here are the five committees you can pick from when you apply.',
      cover: 'assets/team-2.jpg', coverAlt: 'More than twenty Hygears members in matching red and black team shirts stand in a line on the PUP campus.', captionBy: '',
      photos: [{ after: 3, src: 'assets/team-luna.jpg', alt: 'Hygears members gather around their black Luna car on a tree-lined road on the PUP campus.', caption: 'The team with a Luna car on campus.' }],
      body: 'ASCEND 2026 is the Hygears recruitment season, and applications are open to PUP students. When you apply, you pick the committee you would most like to work in.\n\n' +
        'Finance and Operations keeps the organization running: budgets, purchases and the paperwork behind every project.\n\n' +
        'Internal Affairs looks after the members, from welcoming new ones to the activities that keep everyone together.\n\n' +
        'Innovation and Research works on the technical side: the research and engineering behind the Luna cars and the team\'s projects.\n\n' +
        'External Affairs works with partners and other organizations outside Hygears.\n\n' +
        'Creative Media and Design makes the posts, photos and designs that tell people what Hygears is doing.\n\n' +
        'Members come from Mechanical, Electronics and Communications, Industrial, Electrical and Computer Engineering, and Marketing. Apply from the Join page.'
    },
    {
      id: 4, category: 'Announcement', date: '2026-11-05', status: 'published', sample: true,
      title: 'General Assembly: "The Force Awakens: Refining Our Legacy"',
      summary: 'The Hygears General Assembly brought the Merakis together under the theme "The Force Awakens: Refining Our Legacy".',
      cover: '', coverAlt: '', captionBy: '',
      body: 'Hygears held its General Assembly under the theme "The Force Awakens: Refining Our Legacy".\n\n' +
        'The General Assembly is where the members, whom Hygears calls Merakis, meet as one organization: to hear where Hygears is headed, meet the officers and committees, and start the year\'s work.\n\n' +
        'Photos and highlights from the assembly will be added here by the Creative Media and Design committee.'
    },
    {
      id: 5, category: 'Workshop', date: '2026-10-25', status: 'published', sample: true,
      title: 'PHYNIX 2026: PUP Hygears Research Workshop',
      summary: 'PHYNIX 2026 is the Hygears research workshop for "Nex-thinkers, N-explorers, Nex-creators".',
      cover: 'assets/team-luna.jpg', coverAlt: 'Hygears members gather around their black Luna car on a tree-lined road on the PUP campus, some kneeling in front.', captionBy: '',
      photos: [{ after: 1, src: 'assets/luna-night.jpg', alt: 'The black Luna car parked at night beside the PUP Lagoon sign, under string lights.', caption: 'A Luna car at PUP.' }],
      body: 'PHYNIX 2026 is the PUP Hygears Research Workshop. Its tagline says who it is for: "Nex-thinkers, N-explorers, Nex-creators".\n\n' +
        'Research is part of why Hygears exists. In the organization\'s own words, it aims to further enhance the awareness of PUP students in the field of research.\n\n' +
        'This sample article will be replaced with the real program: the topics, the speakers, the schedule and photos from the day.\n\n' +
        'Watch this page and the Hygears Facebook page for updates.'
    }
  ];
  function getPosts() { return loadList('hyg-posts', SAMPLE_POSTS); }
  function findPost(id, posts) { return posts.find(function (p) { return p.id === id; }) || null; }

  // newest first: by date, then the higher id for posts on the same day
  function sortNewest(posts) {
    return posts.sort(function (a, b) {
      if (a.date !== b.date) return a.date < b.date ? 1 : -1;
      return b.id - a.id;
    });
  }
  function publishedPosts() {
    return sortNewest(getPosts().filter(function (p) { return p.status === 'published'; }));
  }
  // a blank line in the body starts a new paragraph
  function toParagraphs(text) {
    return text.split(/\n\s*\n/).map(function (t) { return t.trim(); }).filter(function (t) { return t !== ''; });
  }
  // the summary, or the start of the body when the officer left it empty
  function summaryOf(post) {
    if (post.summary) return post.summary;
    const text = post.body.replace(/\s+/g, ' ').trim();
    return text.length > 160 ? text.slice(0, 157) + '...' : text;
  }

  // one post card; the photo has empty alt because the title under it says the same
  function postCard(p) {
    return `<li class="card post">
      ${p.cover ? `<img class="post__cover" src="${esc(p.cover)}" alt="" loading="lazy">` : `<div class="slot">${ICON.cam}Photo from Hygears</div>`}
      <div class="post__meta"><span class="badge">${esc(p.category)}</span><time class="t-small muted" datetime="${p.date}">${longDate(p.date)}</time></div>
      <h3><a href="article.html?id=${p.id}">${esc(p.title)}</a></h3>
      <p>${esc(summaryOf(p))}</p>
      <a class="card__go" href="article.html?id=${p.id}">Read more<span class="visually-hidden">: ${esc(p.title)}</span>${ICON.arrow}</a>
    </li>`;
  }

  /* ---------- Home: latest news and featured tools ---------- */
  if (page === 'index') {
    $('#latest-posts').innerHTML = publishedPosts().slice(0, 3).map(postCard).join('');
    const requests = getRequests();
    $('#featured-tools').innerHTML = ['soldering', 'multimeter', 'drill', 'pla'].map(function (id) {
      return toolCard(itemById(id), requests);
    }).join('');
  }

  /* ---------- News page: list with a category filter ---------- */
  if (page === 'news') {
    const cat = $('#n-cat');
    function renderNews() {
      const shown = publishedPosts().filter(function (p) { return !cat.value || p.category === cat.value; });
      $('#news-list').innerHTML = shown.map(postCard).join('');
      $('#news-empty').hidden = shown.length > 0;
      $('#news-count').textContent = cat.value
        ? `Showing ${shown.length} ${cat.value.toLowerCase()} post${shown.length === 1 ? '' : 's'}`
        : `Showing all ${shown.length} posts, newest first`;
    }
    cat.addEventListener('change', renderNews);
    renderNews();
  }

  /* ---------- Article page: article.html?id=N ---------- */
  if (page === 'article') {
    const published = publishedPosts();
    const post = params.get('id') ? findPost(Number(params.get('id')), published) : published[0];
    if (!post) {
      $('#article').innerHTML = `<h1 id="article-title">This post is not available</h1>
        <p class="t-lead">It may have been unpublished, or the link is wrong.</p>
        <p class="article__by"><a class="link" href="news.html">See all news</a></p>`;
    } else {
      document.title = `${post.title}, PUP Hygears`;
      // paragraphs, with each inline photo placed after paragraph number "after"
      const body = toParagraphs(post.body).map(function (text, k) {
        const photos = (post.photos || []).filter(function (ph) { return ph.after === k + 1; });
        return `<p>${esc(text)}</p>` + photos.map(function (ph) {
          return `<figure><img src="${esc(ph.src)}" alt="${esc(ph.alt)}" loading="lazy"><figcaption>${esc(ph.caption)}</figcaption></figure>`;
        }).join('');
      }).join('');
      $('#article').innerHTML = `
        <div class="post__meta"><span class="badge">${esc(post.category)}</span><time class="t-small muted" datetime="${post.date}">${longDate(post.date)}</time>${post.sample ? '<span class="badge badge--sample">Sample article</span>' : ''}</div>
        <h1 id="article-title">${esc(post.title)}</h1>
        <p class="t-lead">${esc(summaryOf(post))}</p>
        ${post.cover ? `<figure><img src="${esc(post.cover)}" alt="${esc(post.coverAlt || '')}"></figure>` : ''}
        <div class="article__body">${body}</div>
        <p class="article__by">Caption by ${post.captionBy ? `<strong>${esc(post.captionBy)}</strong>` : '<span class="fill">writer\'s name to come</span>'} for PUP Hygears.</p>`;
    }
    $('#more-posts').innerHTML = published.filter(function (p) { return p !== post; }).slice(0, 3).map(postCard).join('');
  }

  /* ---------- Officer dashboard ---------- */
  if (page === 'officer') {
    const dash = $('#dash'), note = $('#dash-status');

    function tell(html) { note.innerHTML = html; note.focus(); }

    function stockBadge(item, free) {
      if (free === 0) return `<span class="badge badge--declined">${ICON.x}Out</span>`;
      // consumables get used up, so they warn early
      if (item.type === 'consumable' && free <= 2) return `<span class="badge badge--alert">${ICON.alert}Low</span>`;
      return `<span class="badge">${ICON.check}OK</span>`;
    }
    function twoButtons(id, kind, label) {
      return `<div class="btn-row"><button class="btn btn--primary btn--sm" type="button" data-${kind}="${id}" data-act="yes">Approve<span class="visually-hidden"> ${esc(label)}</span></button>` +
        `<button class="btn btn--secondary btn--sm" type="button" data-${kind}="${id}" data-act="no">Decline<span class="visually-hidden"> ${esc(label)}</span></button></div>`;
    }
    function itemLine(r) {
      const item = itemById(r.item);
      return `${esc(item.name)}, ${qtyText(item, r.qty)}`;
    }

    // draws every table from the saved lists, so a decision moves the row at once
    function drawDash() {
      const requests = getRequests(), apps = getApps();
      const pending = requests.filter(function (r) { return r.status === 'Pending'; });
      const out = requests.filter(function (r) {
        return r.status === 'Approved' || (r.status === 'Picked up' && itemById(r.item).type === 'tool');
      });
      const overdue = requests.filter(isOverdue);
      const newApps = apps.filter(function (a) { return a.status === 'New'; });
      const outOfStock = ITEMS.filter(function (i) { return availableNow(i, requests) === 0; });

      $('#stats').innerHTML = [[pending.length, 'requests to review'], [overdue.length, 'items overdue'], [newApps.length, 'new applications'], [outOfStock.length, 'items out of stock']]
        .map(function (s) { return `<div class="stat"><strong>${s[0]}</strong><span class="t-small">${s[1]}</span></div>`; }).join('');

      $('#t-pending').innerHTML = pending.length ? pending.map(function (r) {
        return `<tr><td data-label="Reference"><span class="mono">${r.ref}</span></td><td data-label="Student">${esc(r.name)}, ${esc(r.course)}</td>
          <td data-label="Item">${itemLine(r)}</td><td data-label="Dates" class="nowrap">${shortDate(r.pickup)}${r.ret ? ' to ' + shortDate(r.ret) : ', no return'}</td>
          <td>${twoButtons(r.ref, 'req', r.ref)}</td></tr>`;
      }).join('') : '<tr><td colspan="5">No requests waiting. New ones from the reservation form show here.</td></tr>';

      $('#t-out').innerHTML = out.length ? sortByDate(out).map(function (r) {
        let state, action;
        if (r.status === 'Approved') {
          state = `<span class="badge">${ICON.clock}Pickup ${shortDate(r.pickup)}</span>`;
          action = `<button class="btn btn--secondary btn--sm" type="button" data-move="${r.ref}">Mark picked up<span class="visually-hidden"> ${r.ref}</span></button>`;
        } else {
          state = isOverdue(r) ? `<span class="badge badge--alert">${ICON.alert}Overdue, was due ${shortDate(r.ret)}</span>` : `<span class="badge">${ICON.box}Due ${shortDate(r.ret)}</span>`;
          action = `<button class="btn btn--secondary btn--sm" type="button" data-move="${r.ref}">Mark returned<span class="visually-hidden"> ${r.ref}</span></button>`;
        }
        return `<tr><td data-label="Reference"><span class="mono">${r.ref}</span></td><td data-label="Student">${esc(r.name)}</td><td data-label="Item">${itemLine(r)}</td>
          <td data-label="Status">${state}</td><td>${action}</td></tr>`;
      }).join('') : '<tr><td colspan="5">Nothing is out right now.</td></tr>';

      $('#t-stock').innerHTML = ITEMS.map(function (i) {
        const free = availableNow(i, requests);
        return `<tr><td data-label="Item">${esc(i.name)}</td><td data-label="Type">${typeWord(i)}</td><td data-label="Available">${free} of ${i.stock}</td><td data-label="Level">${stockBadge(i, free)}</td></tr>`;
      }).join('');

      $('#t-apps').innerHTML = apps.map(function (a, k) {
        return `<tr><td data-label="Name">${esc(a.name)}</td><td data-label="Course">${esc(a.course)} ${esc(a.year)}</td><td data-label="Committee">${esc(a.committee)}</td>
          <td data-label="Reason">${esc(a.reason)}</td><td>${a.status === 'New' ? twoButtons(k, 'app', a.name) : badge(a.status)}</td></tr>`;
      }).join('');
    }
    // the request that needs action soonest goes first
    function sortByDate(list) {
      return list.sort(function (a, b) {
        const da = a.status === 'Approved' ? a.pickup : a.ret, db = b.status === 'Approved' ? b.pickup : b.ret;
        return da < db ? -1 : da > db ? 1 : 0;
      });
    }

    // one listener for every button in the dashboard tables
    dash.addEventListener('click', function (e) {
      const b = e.target.closest('button');
      if (!b) return;
      const requests = getRequests();
      if (b.dataset.req) {
        const r = findRequest(b.dataset.req, requests), item = itemById(r.item);
        if (b.dataset.act === 'yes') {
          const free = availableNow(item, requests);
          if (r.qty > free) { tell(`Cannot approve ${r.ref}: it asks for ${r.qty} and only ${free} ${item.name.toLowerCase()} ${free === 1 ? 'is' : 'are'} free. Decline it or wait for a return.`); return; }
          r.status = 'Approved';
          saveList('hyg-requests', requests);
          tell(`Approved ${r.ref}. It moved to Approved and out, waiting for pickup on ${shortDate(r.pickup)}.`);
        } else {
          r.status = 'Declined';
          saveList('hyg-requests', requests);
          tell(`Declined ${r.ref}. The student sees it on the Track page.`);
        }
      }
      if (b.dataset.move) {
        const r = findRequest(b.dataset.move, requests);
        r.status = r.status === 'Approved' ? 'Picked up' : 'Returned';
        saveList('hyg-requests', requests);
        tell(r.status === 'Picked up' ? `${r.ref} marked as picked up.` : `${r.ref} marked as returned. The ${itemById(r.item).name.toLowerCase()} is back in stock.`);
      }
      if (b.dataset.app) {
        const apps = getApps(), a = apps[Number(b.dataset.app)];
        a.status = b.dataset.act === 'yes' ? 'Approved' : 'Declined';
        saveList('hyg-apps', apps);
        tell(`${a.status} the application from ${esc(a.name)}.`);
      }
      if (b.dataset.req || b.dataset.move || b.dataset.app) drawDash();
    });

    const login = $('#login-form');
    login.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!validate(login)) return;
      $('#login-block').hidden = true;
      dash.hidden = false;
      drawDash();
      drawPosts();
      $('#dash-h').focus();
    });
    $('#signout').addEventListener('click', function () {
      dash.hidden = true;
      $('#login-block').hidden = false;
      login.reset();
      $('#o-email').focus();
    });

    /* ----- Posts: list and the New post form ----- */
    const form = $('#post-form'), rows = $('#t-posts'), postNote = $('#post-status');
    const cover = $('#np-cover'), coverErr = $('#np-cover-err'), box = $('#np-preview-box'), preview = $('#np-preview');
    const MAX_PHOTO = 2 * 1024 * 1024;                 // 2 MB, the same limit PHP checks
    const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    let coverData = '';                                // the chosen photo as a data URL
    let coverBad = false;
    let editingId = null;                              // id of the post being edited
    let publish = true;                                // which submit button was pressed

    function postBadge(s) {
      return s === 'published' ? `<span class="badge badge--done">${ICON.check}Published</span>` : `<span class="badge">${ICON.clock}Draft</span>`;
    }
    function drawPosts() {
      const posts = sortNewest(getPosts());
      rows.innerHTML = posts.length ? posts.map(function (p) {
        const flip = p.status === 'published' ? 'Unpublish' : 'Publish';
        return `<tr><td data-label="Title"><b>${esc(p.title)}</b></td><td data-label="Category">${esc(p.category)}</td>
          <td data-label="Date" class="nowrap">${shortDate(p.date)}</td><td data-label="Status">${postBadge(p.status)}</td>
          <td><div class="btn-row"><button class="btn btn--secondary btn--sm" type="button" data-post-edit="${p.id}">Edit<span class="visually-hidden"> ${esc(p.title)}</span></button><button class="btn btn--secondary btn--sm" type="button" data-post-toggle="${p.id}">${flip}<span class="visually-hidden"> ${esc(p.title)}</span></button></div></td></tr>`;
      }).join('') : '<tr><td colspan="5">No posts yet. Write the first one below.</td></tr>';
    }
    function showPreview(src) { coverData = src; preview.src = src; box.hidden = !src; }

    // cover photo: check the type and size, then preview it with FileReader
    cover.addEventListener('change', function () {
      const file = cover.files[0];
      coverBad = false;
      if (file && PHOTO_TYPES.indexOf(file.type) === -1) { coverBad = true; coverErr.textContent = 'That file is not a JPG, PNG or WebP photo.'; }
      else if (file && file.size > MAX_PHOTO) { coverBad = true; coverErr.textContent = `That photo is ${(file.size / 1048576).toFixed(1)} MB. Use one under 2 MB.`; }
      coverErr.hidden = !coverBad;
      if (coverBad) cover.setAttribute('aria-invalid', 'true'); else cover.removeAttribute('aria-invalid');
      if (!file || coverBad) { if (coverBad) cover.value = ''; showPreview(''); return; }
      const reader = new FileReader();
      reader.addEventListener('load', function () { showPreview(reader.result); });
      reader.readAsDataURL(file);
    });
    $('#np-remove').addEventListener('click', function () { cover.value = ''; showPreview(''); cover.focus(); });

    function resetPostForm() {
      form.reset();
      showPreview('');
      coverBad = false;
      editingId = null;
      $('#np-date').value = today();
      $('#post-form-h').textContent = 'New post';
      $('#np-cancel').hidden = true;
      $$('.field__error', form).forEach(function (el) { el.hidden = true; });
      $$('[aria-invalid]', form).forEach(function (el) { el.removeAttribute('aria-invalid'); });
      $('[data-form-status]', form).textContent = '';
    }

    $$('button[type="submit"]', form).forEach(function (b) {
      b.addEventListener('click', function () { publish = b.dataset.status === 'published'; });
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      const ok = validate(form, function (el, v) {
        if (el === cover) return !coverBad;
        if (el.id === 'np-alt') return !(coverData && !v);
      });
      if (!ok) return;
      const f = form.elements, posts = getPosts();
      let post = editingId === null ? null : findPost(editingId, posts);
      const verb = post ? 'Saved changes to' : 'Published';
      if (!post) {
        let max = 0;
        posts.forEach(function (p) { max = Math.max(max, p.id); });
        post = { id: max + 1, sample: false };           // PHP: AUTO_INCREMENT
        posts.push(post);
      }
      post.title = f.title.value.trim();
      post.category = f.category.value;
      post.date = f.date.value;
      post.cover = coverData;
      post.coverAlt = coverData ? f.cover_alt.value.trim() : '';
      post.summary = f.summary.value.trim();
      post.body = f.body.value.trim();
      post.captionBy = f.caption_by.value.trim();
      post.status = publish ? 'published' : 'draft';
      if (!saveList('hyg-posts', posts)) {
        $('[data-form-status]', form).textContent = 'This browser would not save the post. The photo may be too big for browser storage: try a smaller one, or remove it.';
        return;
      }
      postNote.innerHTML = publish
        ? `${verb} "${esc(post.title)}". It shows on <a class="link" href="news.html">News</a> in this browser.`
        : `Saved "${esc(post.title)}" as a draft. It stays off News until you publish it.`;
      resetPostForm();
      drawPosts();
      postNote.focus();
    });

    $('#np-cancel').addEventListener('click', function () { resetPostForm(); $('#post-form-h').focus(); });

    rows.addEventListener('click', function (e) {
      const b = e.target.closest('button');
      if (!b) return;
      const posts = getPosts();
      if (b.dataset.postEdit) {
        const p = findPost(Number(b.dataset.postEdit), posts), f = form.elements;
        resetPostForm();
        editingId = p.id;
        f.title.value = p.title; f.category.value = p.category; f.date.value = p.date;
        f.cover_alt.value = p.coverAlt || ''; f.summary.value = p.summary || ''; f.body.value = p.body; f.caption_by.value = p.captionBy || '';
        showPreview(p.cover || '');
        $('#post-form-h').textContent = 'Edit post';
        $('#np-cancel').hidden = false;
        form.scrollIntoView();
        $('#post-form-h').focus();
      }
      if (b.dataset.postToggle) {
        const p = findPost(Number(b.dataset.postToggle), posts);
        p.status = p.status === 'published' ? 'draft' : 'published';
        postNote.innerHTML = !saveList('hyg-posts', posts) ? 'This browser would not save the change.'
          : p.status === 'published' ? `Published "${esc(p.title)}". It shows on <a class="link" href="news.html">News</a> again.`
          : `Unpublished "${esc(p.title)}". It no longer shows on News.`;
        drawPosts();
        postNote.focus();
      }
    });

    $('#np-date').value = today();
  }
})();
