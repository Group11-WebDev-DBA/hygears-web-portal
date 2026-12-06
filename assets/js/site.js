(function () {
  'use strict';
  const welcome = document.querySelector('#welcome-dialog');
  if (welcome && typeof welcome.showModal === 'function') {
    welcome.addEventListener('close', function () {
      document.body.classList.remove('has-dialog');
    });
    welcome.querySelectorAll('[data-welcome-close]').forEach(function (button) {
      button.addEventListener('click', function () { welcome.close(); });
    });
    welcome.addEventListener('click', function (event) {
      if (event.target !== welcome) return;
      const box = welcome.getBoundingClientRect();
      const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
      if (outside) welcome.close();
    });
    welcome.showModal();
    document.body.classList.add('has-dialog');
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
})();
