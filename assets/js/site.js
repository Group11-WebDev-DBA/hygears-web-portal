(function () {
  'use strict';
  const welcome = document.querySelector('#welcome-dialog');
  if (welcome && typeof welcome.showModal === 'function') {
    const welcomePanel = welcome.querySelector('.welcome__panel');
    const welcomeActions = welcome.querySelectorAll('.welcome__action');
    const canAutoOpen = welcome.hasAttribute('data-welcome-auto');
    let shouldOpen = false;
    if (canAutoOpen) {
      try {
        const seen = window.sessionStorage.getItem('welcomeSeen') === '1';
        const modalEntry = Boolean(window.history.state && window.history.state.welcomeModal);
        shouldOpen = !seen || modalEntry;
      } catch (error) {
        shouldOpen = true;
      }
    }
    const markEntry = function (open) {
      if (!canAutoOpen) return;
      try {
        window.history.replaceState(Object.assign({}, window.history.state || {}, { welcomeModal: open }), '');
      } catch (error) {}
    };
    let handoff = false;
    try {
      const rawLeave = window.sessionStorage.getItem('welcomeLeave');
      if (rawLeave) {
        const leave = JSON.parse(rawLeave);
        handoff = Date.now() - Number(leave.at) < 10000 && leave.path === window.location.pathname;
        window.sessionStorage.removeItem('welcomeLeave');
      }
    } catch (error) {
      handoff = false;
    }
    let closing = false;
    const closeWelcome = function () {
      if (closing) return;
      closing = true;
      const finish = function () {
        welcome.classList.remove('is-closing');
        welcome.close();
      };
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        finish();
        return;
      }
      let settled = false;
      const done = function () {
        if (settled) return;
        settled = true;
        welcomePanel.removeEventListener('animationend', onEnd);
        finish();
      };
      const onEnd = function (event) {
        if (event.target === welcomePanel) done();
      };
      welcomePanel.addEventListener('animationend', onEnd);
      welcome.classList.add('is-closing');
      window.setTimeout(done, 360);
    };
    welcomeActions.forEach(function (action) {
      const activate = function () {
        welcomeActions.forEach(function (item) { item.classList.remove('is-active'); });
        action.classList.add('is-active');
      };
      action.addEventListener('pointerenter', activate);
      action.addEventListener('focus', activate);
      if (action.tagName === 'A') {
        action.addEventListener('click', function (event) {
          if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
          event.preventDefault();
          if (handoff || closing) return;
          try {
            window.sessionStorage.setItem('welcomeLeave', JSON.stringify({ at: Date.now(), path: new URL(action.href).pathname }));
          } catch (error) {}
          window.location.href = action.href;
        });
      }
    });
    window.addEventListener('pageshow', function (event) {
      if (!event.persisted || !canAutoOpen) return;
      if (!window.history.state || !window.history.state.welcomeModal) return;
      closing = false;
      welcome.classList.remove('is-closing');
      if (!welcome.open) welcome.showModal();
      document.body.classList.add('has-dialog');
    });
    welcome.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      closeWelcome();
    });
    welcome.addEventListener('cancel', function (event) {
      event.preventDefault();
      closeWelcome();
    });
    welcome.addEventListener('close', function () {
      document.body.classList.remove('has-dialog');
      markEntry(false);
    });
    welcome.querySelectorAll('[data-welcome-close]').forEach(function (button) {
      button.addEventListener('click', function () { closeWelcome(); });
    });
    welcome.addEventListener('click', function (event) {
      if (event.target !== welcome) return;
      const box = welcome.getBoundingClientRect();
      const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
      if (outside) closeWelcome();
    });
    if (shouldOpen) {
      welcome.showModal();
      document.body.classList.add('has-dialog');
      markEntry(true);
      try { window.sessionStorage.setItem('welcomeSeen', '1'); } catch (error) {}
    } else if (handoff) {
      welcome.classList.add('is-closing', 'is-handoff');
      welcome.inert = true;
      welcome.showModal();
      document.body.classList.add('has-dialog');
      let settled = false;
      const finishHandoff = function () {
        if (settled) return;
        settled = true;
        welcome.close();
        document.body.classList.remove('has-dialog');
      };
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        finishHandoff();
      } else {
        welcomePanel.addEventListener('animationend', function (event) {
          if (event.target === welcomePanel) finishHandoff();
        });
        window.setTimeout(finishHandoff, 360);
      }
    }
  }
  const nav = document.querySelector('.nav');
  const toggle = document.querySelector('.nav__toggle');
  if (nav && toggle) {
    toggle.addEventListener('click', function () {
      const open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    nav.querySelectorAll('.nav__links a').forEach(function (link) {
      link.addEventListener('click', function () {
        nav.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
      });
    });
  }
  const markRequiredFields = function (form) {
    form.querySelectorAll('.required-mark').forEach(function (marker) { marker.remove(); });
    const oldLegend = form.querySelector('.required-legend');
    if (oldLegend) oldLegend.remove();
    const required = form.querySelectorAll('input[required]:not([type="hidden"]), select[required], textarea[required]');
    if (!required.length) return;
    required.forEach(function (field) {
      if (!field.labels) return;
      Array.from(field.labels).forEach(function (label) {
        if (!label.querySelector('.required-mark')) {
          const marker = document.createElement('span');
          marker.className = 'required-mark';
          marker.setAttribute('aria-hidden', 'true');
          marker.textContent = ' *';
          label.appendChild(marker);
        }
      });
    });
    if (!form.querySelector('.required-legend')) {
      const legend = document.createElement('p');
      legend.className = 'required-legend';
      legend.innerHTML = '<span class="required-mark" aria-hidden="true">*</span> Required fields';
      const heading = form.querySelector('h2, h3');
      if (heading) heading.insertAdjacentElement('afterend', legend);
      else form.insertBefore(legend, form.firstChild);
    }
  };
  document.querySelectorAll('.form-card select[name="status"]').forEach(function (field) { field.required = true; });
  document.querySelectorAll('form').forEach(markRequiredFields);
  document.querySelectorAll('.application-review-form').forEach(function (form) {
    const status = form.querySelector('select[name="status"]');
    const names = form.querySelectorAll('input[name="applicant_first_name"], input[name="applicant_last_name"]');
    if (!status || !names.length) return;
    const updateNameRequirement = function () {
      names.forEach(function (field) { field.required = status.value === 'accepted'; });
      markRequiredFields(form);
    };
    status.addEventListener('change', updateNameRequirement);
    updateNameRequirement();
  });
  document.querySelectorAll('[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
  document.querySelectorAll('[data-image-preview]').forEach(function (input) {
    input.addEventListener('change', function () {
      const preview = document.querySelector(input.dataset.imagePreview);
      const file = input.files && input.files[0];
      if (preview && file && file.type.startsWith('image/')) preview.src = URL.createObjectURL(file);
    });
  });
  const coverInput = document.querySelector('#cover');
  const coverAlt = document.querySelector('#cover_alt');
  const removeCover = document.querySelector('#remove_cover');
  if (coverInput && coverAlt) {
    const updateCoverAlt = function () {
      const hasNewFile = Boolean(coverInput.files && coverInput.files.length);
      const keepsOldCover = coverInput.dataset.currentCover === '1' && !(removeCover && removeCover.checked);
      coverAlt.required = hasNewFile || keepsOldCover;
      markRequiredFields(coverInput.form);
    };
    coverInput.addEventListener('change', updateCoverAlt);
    if (removeCover) removeCover.addEventListener('change', updateCoverAlt);
    updateCoverAlt();
  }
  const itemSelect = document.querySelector('#item_id');
  const returnField = document.querySelector('#return-field');
  const returnInput = document.querySelector('#return_date');
  if (itemSelect && returnField && returnInput) {
    const updateReturn = function () {
      const option = itemSelect.options[itemSelect.selectedIndex];
      const consumable = option && option.dataset.type === 'consumable';
      returnField.hidden = consumable;
      returnInput.required = !consumable && Boolean(option && option.value);
      markRequiredFields(itemSelect.form);
    };
    itemSelect.addEventListener('change', updateReturn);
    updateReturn();
  }
  document.querySelectorAll('.role-control[data-has-account]').forEach(function (form) {
    const roleSelect = form.querySelector('select[name="role_id"]');
    const emailWrap = form.querySelector('.role-control__email');
    if (!roleSelect || !emailWrap || form.dataset.hasAccount === '1') return;
    const toggleEmail = function () {
      const opt = roleSelect.options[roleSelect.selectedIndex];
      emailWrap.hidden = !(opt && opt.dataset.canApprove === '1');
    };
    roleSelect.addEventListener('change', toggleEmail);
    toggleEmail();
  });
})();
