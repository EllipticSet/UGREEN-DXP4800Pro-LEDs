// SPDX-License-Identifier: MIT
(() => {
  document.querySelectorAll('.nas-front-settings').forEach(panel => {
    if (panel.dataset.initialized) return;
    panel.dataset.initialized = 'true';
    const validColour = color => /^#[0-9a-f]{6}$/i.test(color || '') && color.toLowerCase() !== '#000000';
    panel.querySelectorAll('input[type="color"]').forEach(input => {
      let previous = input.value;
      function acceptColour() {
        const notice = (input.closest?.('.nas-colour-row')?.parentElement || input.parentElement).querySelector('.nas-color-feedback');
        const valid = validColour(input.value);
        if (valid) previous = input.value;
        else input.value = previous;
        if (notice) notice.hidden = valid;
      }
      // Restore unsupported choices before the bubbled event updates the preview.
      ['input', 'change'].forEach(event => input.addEventListener(event, acceptColour));
    });
    // Unraid owns the inline_help click binding and animation. Its native
    // initialization replaces help IDs; keep accessibility references in sync.
    panel.querySelectorAll('blockquote.inline_help').forEach(help => {
      const row = help.previousElementSibling;
      const button = row.querySelector('.nas-help-toggle');
      const input = row.querySelector('input, select');
      const sync = () => {
        button.setAttribute('aria-controls', help.id);
        button.setAttribute('aria-expanded', String(help.style.display !== 'none'));
        input.setAttribute('aria-describedby', help.id);
      };
      new MutationObserver(sync).observe(help, { attributes: true, attributeFilter: ['id', 'style'] });
      sync();
    });
    panel.querySelectorAll('.nas-feedback.success').forEach(notice => {
      setTimeout(() => notice.remove(), 5000);
    });
    panel.querySelectorAll('.nas-feedback-close').forEach(button => {
      button.addEventListener('click', () => button.closest('.nas-feedback').remove());
    });
  });
})();
(() => {
  // Collapsible sections start closed unless the page opens one, e.g. for a mapping error.
  document.querySelectorAll('.nas-collapsible').forEach(section => {
    if (section.dataset.initialized) return;
    section.dataset.initialized = 'true';
    const content = section.querySelector('.nas-collapsible-content');
    const toggle = section.querySelector('.nas-collapsible-toggle');
    const initial = toggle.getAttribute('aria-expanded') === 'true';
    let expanded = initial;
    function updateButton() {
      toggle.textContent = expanded ? 'Hide' : 'Show';
      toggle.setAttribute('aria-expanded', String(expanded));
    }
    function restore() {
      expanded = initial;
      if (expanded) $(content).stop(true, true).show();
      else $(content).stop(true, true).hide();
      updateButton();
    }
    restore();
    // Also reset when browser history restores this page from its cache.
    window.addEventListener('pageshow', restore);
    toggle.addEventListener('click', () => {
      expanded = !expanded;
      updateButton();
      // Use the same jQuery animation as Unraid's native inline help.
      $(content).stop(true, true).toggle('slow');
    });
  });
})();
(() => {
  // Night mode settings are shown only while night mode is enabled; URL and
  // interval fields only for the connectivity methods that use them.
  const mode = document.querySelector('select[name="NIGHT_MODE"]');
  if (!mode || mode.dataset.initialized) return;
  mode.dataset.initialized = 'true';
  const toggle = (row, visible) => {
    // An invalid value stays visible: the browser cannot point to a hidden field and would block Apply silently.
    const field = row.querySelector?.('input, select');
    if (!visible && field && field.validity && !field.validity.valid) visible = true;
    row.hidden = !visible;
    const help = row.nextElementSibling;
    if (help && help.matches('blockquote.inline_help')) help.hidden = !visible;
  };
  function update() {
    document.querySelectorAll('[data-night-field]').forEach(row => toggle(row, mode.value === '1'));
    document.querySelectorAll('[data-show-when]').forEach(row => {
      const [key, values] = row.dataset.showWhen.split('=');
      const field = document.querySelector(`[name="${key}"]`);
      toggle(row, !field || values.split(',').includes(field.value));
    });
  }
  document.addEventListener?.('change', event => { if (event.target.closest?.('.nas-front-settings')) update(); });
  update();
})();
(() => {
  // Richer controls on top of the native fields, which stay in the form and
  // keep their names: colour swatches, brightness sliders and segmented choices.
  if (typeof window === 'undefined' || window.ugreenControls) return;
  window.ugreenControls = true;
  const SWATCHES = ['#ffffff', '#3ba8ff', '#22c55e', '#ffa500', '#ff0000', '#a855f7'];
  const SEGMENTED = ['LED_CONTROL', 'PREVIEW_LIVE_DEFAULT', 'DISK_COLOR_PER_BAY', 'DISK_STANDBY_BREATHING', 'DISK_SECTOR_WARNINGS', 'DISK_ACTIVITY_STYLE', 'BRIGHTNESS_MODE', 'NIGHT_MODE', 'NIGHT_KEEP_WARNINGS'];
  const fire = field => ['input', 'change'].forEach(type => field.dispatchEvent(new Event(type, { bubbles: true })));
  const make = (tag, className, text) => {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  };
  function colours(input) {
    const hex = make('span', 'nas-hex');
    const swatches = make('span', 'nas-swatches');
    swatches.setAttribute('role', 'group');
    swatches.setAttribute('aria-label', 'Colour presets');
    const sync = () => {
      hex.textContent = input.value.toUpperCase();
      swatches.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.colour === input.value.toLowerCase())));
    };
    SWATCHES.forEach(colour => {
      const button = make('button', 'nas-swatch');
      button.type = 'button';
      button.dataset.colour = colour;
      button.style.setProperty('--swatch', colour);
      button.setAttribute('aria-label', `Use ${colour.toUpperCase()}`);
      button.addEventListener('click', () => { input.value = colour; fire(input); });
      swatches.appendChild(button);
    });
    // Unraid 7 stacks field children in a column; keep the hex code on the colour input's line.
    const row = make('span', 'nas-colour-row');
    input.before(row);
    row.append(input, hex);
    row.after(swatches);
    ['input', 'change'].forEach(type => input.addEventListener(type, sync));
    sync();
  }
  function slider(field) {
    const range = make('input', 'nas-range');
    range.type = 'range';
    range.setAttribute('aria-labelledby', field.getAttribute('aria-labelledby') || '');
    const output = make('output', 'nas-range-value');
    const wrap = make('span', 'nas-range-wrap');
    if (field.tagName === 'SELECT') {
      range.min = '0';
      range.max = String(field.options.length - 1);
      range.step = '1';
      const sync = () => {
        range.value = String(field.selectedIndex);
        output.textContent = field.options[field.selectedIndex]?.text || '';
        range.setAttribute('aria-valuetext', output.textContent);
      };
      range.addEventListener('input', () => { field.selectedIndex = Number(range.value); fire(field); });
      field.addEventListener('change', sync);
      field.classList.add('nas-native-hidden');
      wrap.append(range, output);
      field.after(wrap);
      sync();
    } else {
      range.min = field.min || '0';
      range.max = field.max || '255';
      range.step = field.step || '1';
      const sync = () => { range.value = field.value; };
      range.addEventListener('input', () => { field.value = range.value; fire(field); });
      field.addEventListener('input', sync);
      field.classList.add('nas-range-number');
      field.before(wrap);
      wrap.append(range, field);
      sync();
    }
  }
  function segmented(select) {
    const group = make('span', 'nas-segmented');
    group.setAttribute('role', 'group');
    group.setAttribute('aria-labelledby', select.getAttribute('aria-labelledby') || '');
    const buttons = [...select.options].map(option => {
      // The first part of a long label is enough on a button; help keeps the details.
      const button = make('button', '', option.text.split(',')[0].replace(/\s*\(.*\)$/, ''));
      button.type = 'button';
      button.dataset.value = option.value;
      button.title = option.text;
      button.addEventListener('click', () => { select.value = option.value; fire(select); });
      group.appendChild(button);
      return button;
    });
    const sync = () => buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.value === select.value)));
    select.addEventListener('change', sync);
    select.classList.add('nas-native-hidden');
    select.after(group);
    sync();
  }
  // Enabling Colour per bay starts each bay from the healthy colour while the bays still have the default white.
  function perBayColours(form) {
    const toggle = form.elements.namedItem('DISK_COLOR_PER_BAY');
    const common = form.elements.namedItem('DISK_COLOR');
    const bays = [1, 2, 3, 4].map(bay => form.elements.namedItem(`DISK_COLOR_BAY${bay}`));
    if (!toggle || !common || bays.some(input => !input)) return;
    let copied = '';
    toggle.addEventListener('change', () => {
      // Disabling the option again undoes the copy, so no hidden unsaved change remains.
      if (toggle.value !== '1' && copied && bays.every(input => input.value.toLowerCase() === copied)) {
        bays.forEach(input => { input.value = '#ffffff'; fire(input); });
      }
      copied = '';
      if (toggle.value !== '1' || bays.some(input => input.value.toLowerCase() !== '#ffffff') || common.value.toLowerCase() === '#ffffff') return;
      copied = common.value.toLowerCase();
      bays.forEach(input => { input.value = common.value; fire(input); });
    });
  }
  function init() {
    document.querySelectorAll('.nas-front-form').forEach(form => {
      if (form.dataset.enhanced) return;
      form.dataset.enhanced = 'true';
      // form.elements also holds the bay colours placed in the bay cards with the form attribute.
      [...form.elements].filter(field => field.type === 'color').forEach(colours);
      form.querySelectorAll('[name$="_BRIGHTNESS"]').forEach(slider);
      SEGMENTED.forEach(key => { const select = form.querySelector(`select[name="${key}"]`); if (select) segmented(select); });
      perBayColours(form);
    });
    // A bay card selects its bay in the preview.
    document.querySelectorAll('.nas-bay[data-bay]').forEach(card => {
      if (card.dataset.selectable) return;
      card.dataset.selectable = 'true';
      card.addEventListener('click', event => { if (!event.target.closest('button')) window.ugreenPreview?.selectBay?.(Number(card.dataset.bay)); });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
(() => {
  // One Apply for all tabs: edits in several tabs are saved together. Without
  // JavaScript each tab form still saves its own tab.
  if (typeof window === 'undefined' || typeof document === 'undefined' || window.ugreenApplyBar) return;
  window.ugreenApplyBar = true;
  const META = ['csrf_token', 'ugreen_pro_group', 'ugreen_pro_groups', 'ugreen_pro_action'];
  const fieldsOf = form => [...form.elements].filter(field => field.name && !META.includes(field.name) && !field.disabled && !field.dataset?.carried);
  const fire = field => ['input', 'change'].forEach(type => field.dispatchEvent(new Event(type, { bubbles: true })));
  let forms = [], saved = new Map(), bar = null, submitting = false, resultTimer = null;

  function dirtyForms() {
    return forms.filter(form => fieldsOf(form).some(field => saved.get(form).get(field.name) !== field.value));
  }
  function tabOf(form) {
    const panel = form.closest('[role="tabpanel"]');
    return panel?.id ? document.querySelector(`[role="tab"][aria-controls="${panel.id}"]`) : null;
  }
  function visibleForm() {
    return forms.find(form => form.offsetParent !== null) || forms[0];
  }
  function update() {
    const dirty = dirtyForms();
    forms.forEach(form => {
      const tab = tabOf(form);
      tab?.classList.toggle('nas-tab-dirty', dirty.includes(form));
      tab?.classList.toggle('nas-tab-error', !!form.querySelector('.field-error'));
    });
    if (!bar) return;
    if (bar.classList.contains('is-result')) {
      if (!dirty.length) return;
      endResult();
    }
    bar.hidden = !dirty.length;
    bar.querySelector('.nas-apply-text').textContent = dirty.length ?
      `Unsaved changes in ${dirty.map(form => form.dataset.group).join(', ')}.` : '';
    document.body.classList.toggle('nas-apply-open', !!dirty.length);
    // The bar offers Apply only while it lists unsaved changes, not while it shows a result.
    document.body.classList.toggle('nas-apply-pending', !!dirty.length);
  }
  // The outcome of Apply or Restore tab defaults appears in the bar; successes
  // close after a few seconds, errors stay until closed or the next edit.
  function showResult(notice) {
    const success = notice.classList.contains('success');
    bar.classList.add('is-result', success ? 'is-success' : 'is-error');
    bar.setAttribute('role', success ? 'status' : 'alert');
    bar.querySelector('.nas-apply-text').textContent = notice.querySelector('span')?.textContent || '';
    bar.hidden = false;
    document.body.classList.add('nas-apply-open');
    document.body.classList.remove('nas-apply-pending');
    if (success) {
      notice.hidden = true;
      resultTimer = setTimeout(() => { endResult(); update(); }, 5000);
    }
    placeBar();
  }
  function endResult() {
    clearTimeout(resultTimer);
    bar.classList.remove('is-result', 'is-success', 'is-error');
    bar.setAttribute('role', 'region');
    bar.hidden = true;
    document.body.classList.remove('nas-apply-open', 'nas-apply-pending');
  }
  function discard() {
    forms.forEach(form => fieldsOf(form).forEach(field => {
      const value = saved.get(form).get(field.name);
      if (field.value !== value) { field.value = value; fire(field); }
    }));
    update();
  }
  function onSubmit(event) {
    const form = event.target;
    if (!forms.includes(form)) return;
    const action = event.submitter?.value || 'save';
    if (action === 'save') {
      const others = dirtyForms().filter(other => other !== form);
      // The browser checks only the submitted form; show an invalid field in another tab first.
      const invalid = others.find(other => !other.checkValidity());
      if (invalid) {
        event.preventDefault();
        tabOf(invalid)?.click();
        // Centre the field first: at the bottom of the window the Apply bar covers it.
        setTimeout(() => {
          invalid.querySelector(':invalid')?.scrollIntoView?.({ block: 'center' });
          invalid.reportValidity();
        }, 0);
        return;
      }
      form.querySelectorAll('input[data-carried]').forEach(input => input.remove());
      others.forEach(other => fieldsOf(other).forEach(field => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = field.name;
        input.value = field.value;
        input.dataset.carried = 'true';
        form.appendChild(input);
      }));
      form.querySelector('input[name="ugreen_pro_groups"]').value = others.map(other => other.dataset.group).join(',');
    }
    submitting = true;
  }
  // Keep the bar above a fixed Unraid footer.
  function placeBar() {
    if (!bar || bar.hidden || typeof document.elementsFromPoint !== 'function') return;
    let offset = 0;
    bar.style.visibility = 'hidden';
    for (const element of document.elementsFromPoint(window.innerWidth / 2, window.innerHeight - 2)) {
      if (bar.contains(element)) continue;
      for (let node = element; node && node !== document.body; node = node.parentElement) {
        if (getComputedStyle(node).position === 'fixed') { offset = Math.max(offset, window.innerHeight - node.getBoundingClientRect().top); break; }
      }
    }
    bar.style.visibility = '';
    bar.style.setProperty('--nas-apply-bottom', `${Math.max(0, Math.min(offset, 120))}px`);
  }
  // Page colours of the active Unraid theme, for the Apply bar and the sticky LED strip.
  function themeColours() {
    const solid = colour => colour && !/^rgba\(.*,\s*0\)$|^transparent$/.test(colour);
    const background = [document.body, document.documentElement].map(node => getComputedStyle(node).backgroundColor).find(solid);
    const root = document.documentElement.style;
    if (background) root.setProperty('--nas-page-bg', background);
    root.setProperty('--nas-page-fg', getComputedStyle(document.body).color);
  }
  function init() {
    if (typeof getComputedStyle === 'function') themeColours();
    forms = [...document.querySelectorAll('form.nas-front-form[data-group]')];
    if (!forms.length) return;
    // data-saved-value marks a field that shows a value rejected by the last Apply.
    forms.forEach(form => saved.set(form, new Map(fieldsOf(form).map(field => [field.name, field.dataset.savedValue ?? field.value]))));
    bar = document.createElement('div');
    bar.className = 'nas-apply-bar';
    bar.hidden = true;
    bar.setAttribute('role', 'region');
    bar.setAttribute('aria-label', 'Unsaved LED settings');
    bar.innerHTML = '<span class="nas-apply-text" aria-live="polite"></span><button type="button" class="nas-apply-save">Apply</button><button type="button" class="nas-apply-discard">Discard</button><button type="button" class="nas-apply-close" aria-label="Dismiss message">&times;</button>';
    bar.querySelector('.nas-apply-save').addEventListener('click', () => {
      const form = visibleForm();
      form.requestSubmit(form.querySelector('button[value="save"]'));
    });
    bar.querySelector('.nas-apply-discard').addEventListener('click', discard);
    bar.querySelector('.nas-apply-close').addEventListener('click', () => { endResult(); update(); });
    document.body.appendChild(bar);
    ['input', 'change'].forEach(type => document.addEventListener(type, event => {
      if (forms.includes(event.target.form)) { update(); placeBar(); }
    }));
    document.addEventListener('submit', onSubmit, true);
    window.addEventListener('beforeunload', event => {
      if (submitting || !dirtyForms().length) return;
      event.preventDefault();
      event.returnValue = '';
    });
    window.addEventListener('resize', placeBar);
    // A page restored from the browser history still holds the fields carried by the last Apply.
    window.addEventListener('pageshow', event => {
      if (!event.persisted) return;
      submitting = false;
      document.querySelectorAll('input[data-carried]').forEach(input => input.remove());
      update();
    });
    update();
    const notice = document.querySelector('.nas-feedback[data-action="save"], .nas-feedback[data-action="reset"]');
    if (notice) showResult(notice);
  }
  window.UgreenApply = { dirtyForms: () => dirtyForms(), discard: () => discard(), update: () => update() };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
(() => {
  // Structured current state on the Power, LAN, Drives and Advanced tabs,
  // updated from each status.php response.
  if (typeof window === 'undefined' || window.ugreenStateViews) return;
  const BAYS = { active: ['Active', 'ok'], standby: ['Standby', 'muted'], failed: ['Warning', 'bad'], off: ['Off', 'muted'], empty: ['Empty', 'muted'],
    disabled: ['Disabled', 'muted'], identify: ['Identifying', 'warn'], starting: ['Starting', 'muted'] };
  const METHODS = { https: 'HTTPS', gateway: 'Gateway ping', none: 'Always online when linked' };
  let last = null, pendingCheck = null;
  const saved = () => {
    try { return JSON.parse(document.querySelector('.nas-front-figure[data-saved]')?.dataset.saved || '{}'); } catch (error) { return {}; }
  };
  const setText = (selector, text, tone) => document.querySelectorAll(selector).forEach(element => {
    // Unchanged text is not written again: live regions would announce it at every refresh.
    if (element.textContent !== text) element.textContent = text;
    element.classList.remove('ok', 'warn', 'bad', 'muted');
    if (tone) element.classList.add(tone);
  });
  const ago = seconds => seconds < 60 ? `${seconds} s ago` : seconds < 3600 ? `${Math.floor(seconds / 60)} min ago` : `${Math.floor(seconds / 3600)} h ago`;
  const speed = mbps => mbps >= 1000 ? `${(mbps / 1000).toLocaleString('en', { maximumFractionDigits: 1 })} Gb/s` : `${mbps} Mb/s`;
  const minutes = time => { const [hours, mins] = String(time || '').split(':').map(Number); return (hours || 0) * 60 + (mins || 0); };

  function night(data) {
    const box = document.querySelector('[data-night-summary]');
    if (!box) return;
    const field = key => document.querySelector(`[name="${key}"]`)?.value || '';
    const enabled = field('NIGHT_MODE') === '1';
    // Like the other night settings, the summary is shown only while night mode is enabled.
    box.hidden = !enabled;
    if (!enabled) return;
    const text = box.querySelector('[data-night-text]');
    // The monitor follows the Unraid time zone, so the server clock decides.
    const now = data?.time ? Math.floor(((data.time + (data.utc_offset || 0)) / 60) % 1440) : new Date().getHours() * 60 + new Date().getMinutes();
    const start = minutes(field('NIGHT_START')), end = minutes(field('NIGHT_END'));
    const active = start < end ? now >= start && now < end : now >= start || now < end;
    text.textContent = active ? `Active now, until ${field('NIGHT_END')} (Unraid time).` : `Inactive, starts at ${field('NIGHT_START')} (Unraid time).`;
    const [first, second] = box.querySelectorAll('.nas-night-segment');
    const percent = value => `${(value / 14.4).toFixed(2)}%`;
    if (start < end) {
      Object.assign(first.style, { left: percent(start), width: percent(end - start) });
      Object.assign(second.style, { left: '0', width: '0' });
    } else {
      Object.assign(first.style, { left: percent(start), width: percent(1440 - start) });
      Object.assign(second.style, { left: '0', width: percent(end) });
    }
    box.querySelector('.nas-night-now').style.left = percent(now);
  }

  function update(data) {
    if (data) last = data;
    data = last;
    night(data);
    const state = data?.state;
    if (!state) return;
    const values = saved();
    if (state.running) setText('[data-live="monitor"]', `Running, controller ${state.controller || 'unknown'}${state.missing_driver ? ', direct LED access' : ''}`, 'ok');
    else document.querySelectorAll('[data-live="monitor"], [data-live="lan"]').forEach(element => { element.classList.remove('ok', 'bad', 'muted'); element.classList.add(state.control_off ? 'muted' : 'bad'); });
    setText('[data-state="night"]', values.NIGHT_MODE !== '1' ? 'Disabled' : state.night ? 'Active' : 'Inactive', state.night ? 'warn' : '');
    const network = state.network;
    if (network) {
      setText('[data-state="link"]', network.carrier ? `Up${network.speed ? `, ${speed(network.speed)}` : ''}` : 'No link', network.carrier ? 'ok' : 'bad');
      setText('[data-state="interface"]', network.interface || 'None');
      const internet = { online: ['Available', 'ok'], offline: ['Unavailable', 'bad'], down: ['Unavailable (no link)', 'bad'], off: ['LED off (brightness 0)', 'muted'] }[network.mode] || ['Starting', 'muted'];
      setText('[data-live="lan"]', internet[0], internet[1]);
      const method = values.CONNECTIVITY_METHOD;
      setText('[data-state="checked"]', method === 'none' ? 'Not checked (always online when linked)' :
        network.checked ? `${ago(Math.max(0, data.time - network.checked))}, ${METHODS[method] || method}` : 'Not yet');
      document.querySelectorAll('[data-state="problem"]').forEach(element => { if (element.textContent !== (network.problem || '')) element.textContent = network.problem || ''; element.hidden = !network.problem; });
      // Only the check that answered this request counts, not an earlier scheduled one.
      if (pendingCheck && network.request === pendingCheck.request) {
        pendingCheck.done(`Checked: Internet ${network.mode === 'online' ? 'available' : 'unavailable'}.`);
      }
    } else {
      ['link', 'interface', 'checked'].forEach(key => setText(`[data-state="${key}"]`, '—'));
      document.querySelectorAll('[data-state="problem"]').forEach(element => { element.textContent = ''; element.hidden = true; });
    }
    document.querySelectorAll('.nas-bay[data-bay]').forEach(card => {
      const bay = state.bays?.[card.dataset.bay];
      const [label, tone] = !state.running ? [state.control_off ? 'Off' : state.missing_driver ? 'No driver' : 'Stopped', 'muted'] : BAYS[bay?.mode] || [bay?.mode || 'Starting', 'muted'];
      setText(`.nas-bay[data-bay="${card.dataset.bay}"] [data-bay-pill]`, label, tone);
      if (bay) setText(`.nas-bay[data-bay="${card.dataset.bay}"] [data-bay-role]`, bay.role || (bay.device ? 'Not in the array' : bay.mode === 'disabled' ? 'Bay disabled' : 'No drive'));
    });
  }
  window.ugreenStateViews = update;
  document.addEventListener?.('change', event => { if (event.target.name?.startsWith('NIGHT_')) update(); });

  function checkNow() {
    document.querySelectorAll('.nas-check-now').forEach(button => {
      if (button.dataset.initialized) return;
      button.dataset.initialized = 'true';
      const actions = button.closest('.nas-state-actions');
      const result = actions.querySelector('.nas-check-result');
      // Without a connectivity check the LED follows the link alone.
      actions.hidden = actions.dataset.connectivity === 'none';
      let clearTimer;
      button.addEventListener('click', async () => {
        button.disabled = true;
        clearTimeout(clearTimer);
        result.textContent = 'Checking…';
        let timer;
        const done = message => {
          clearTimeout(timer);
          pendingCheck = null;
          button.disabled = false;
          result.textContent = message;
          // Last check above keeps the time; the message would soon be outdated.
          clearTimer = setTimeout(() => { result.textContent = ''; }, 10000);
        };
        try {
          // URL-encoded like Unraid's own requests; a multipart body was never answered behind a reverse proxy.
          const body = new URLSearchParams({ csrf_token: button.dataset.csrf || '' });
          const controller = typeof AbortController === 'function' ? new AbortController() : null;
          const abort = setTimeout(() => controller?.abort(), 10000);
          const response = await fetch('/plugins/UGREEN-DXP4800Pro-LEDs/check.php', { method: 'POST', body, credentials: 'same-origin', signal: controller?.signal }).finally(() => clearTimeout(abort));
          const reply = response.ok ? await response.json() : null;
          if (!reply?.ok) {
            done({ off: 'Check not started: the LAN LED is off (brightness 0), so no connectivity check runs.',
              down: 'Check not started: no network link. The check runs when the link returns.',
              starting: 'Check not started: the LED monitor is starting. Try again in a few seconds.' }[reply?.reason] || 'Check not started: the LED monitor is not running.');
            return;
          }
          pendingCheck = { request: String(reply.request || ''), done };
          if (!pendingCheck.request) { done('Check requested; the result appears under Last check.'); return; }
          timer = setTimeout(() => done('No result yet; the LED shows the next check.'), 20000);
          window.ugreenRefreshLive?.();
        } catch (error) {
          done('Check not started: LED Settings could not reach the server.');
        }
      });
    });
  }
  function init() {
    checkNow();
    update();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
(() => {
  // One request refreshes the live labels on all tabs and the front-panel preview.
  if (typeof window === 'undefined' || typeof fetch !== 'function' || window.ugreenLiveStatus) return;
  window.ugreenLiveStatus = true;
  async function refresh() {
    const fields = document.querySelectorAll('[data-live]');
    const preview = window.ugreenPreview;
    if (document.hidden || (!fields.length && !preview && !window.ugreenStateViews)) return;
    try {
      const response = await fetch('/plugins/UGREEN-DXP4800Pro-LEDs/status.php', { cache: 'no-store', credentials: 'same-origin' });
      if (!response.ok) return;
      const data = await response.json();
      const labels = data?.labels || {};
      fields.forEach(field => {
        const label = labels[field.dataset.live];
        // While the monitor runs, the state summary writes shorter texts for these two.
        if (data.state?.running && (field.dataset.live === 'monitor' || (field.dataset.live === 'lan' && data.state.network))) return;
        if (typeof label === 'string' && field.textContent !== label) field.textContent = label;
      });
      if (preview && data?.state && typeof data.state === 'object') preview.setLive(data.state);
      if (data?.state && typeof data.state === 'object') window.ugreenStateViews?.(data);
    } catch (error) {
      // Keep the last known state when the server is briefly unavailable.
    }
  }
  window.ugreenRefreshLive = refresh;
  setInterval(refresh, 2000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
(() => {
  // Shared front-panel preview. Without JavaScript every tab keeps its own
  // static colour preview; with it, one figure follows the active tab.
  if (typeof window === 'undefined' || window.ugreenPreviewScheduled) return;
  window.ugreenPreviewScheduled = true;
  const GROUPS = { power: ['power'], lan: ['lan'], drives: ['disk1', 'disk2', 'disk3', 'disk4'], advanced: [] };
  // Indication shown for each tab while no setting is being edited.
  const BASE = { power: 'normal', lan: 'normal', drives: 'activity', advanced: 'normal' };
  // Editing one of these settings shows its indication for a few seconds, then the tab's normal indication returns.
  const FIELD_SCENARIOS = { NETWORK_COLOR_OFFLINE: 'offline', DISK_COLOR_FAILED: 'failure', DISK_STANDBY_BREATHING: 'standby',
    DISK_ACTIVITY_STYLE: 'activity', DISK_PULSE_MS: 'activity', NIGHT_MODE: 'night', NIGHT_START: 'night', NIGHT_END: 'night',
    NIGHT_BRIGHTNESS: 'night', NIGHT_KEEP_WARNINGS: 'night' };
  const SCENARIO_LABELS = { offline: 'Internet unavailable', failure: 'SMART failure', standby: 'Standby', night: 'Night' };
  const SCENARIO_MS = 5000;
  const KEYS = ['POWER_COLOR', 'POWER_BRIGHTNESS', 'NETWORK_COLOR_ONLINE', 'NETWORK_COLOR_OFFLINE', 'NETWORK_BRIGHTNESS',
    'DISK_COLOR', 'DISK_COLOR_PER_BAY', 'DISK_COLOR_BAY1', 'DISK_COLOR_BAY2', 'DISK_COLOR_BAY3', 'DISK_COLOR_BAY4',
    'DISK_COLOR_FAILED', 'DISK_BRIGHTNESS', 'DISK_STANDBY_BREATHING', 'DISK_ACTIVITY_STYLE', 'DISK_PULSE_MS',
    'BRIGHTNESS_MODE', 'NIGHT_MODE', 'NIGHT_BRIGHTNESS', 'NIGHT_KEEP_WARNINGS'];
  const BAY_STATES = { active: 'active', standby: 'standby', failed: 'warning', off: 'off', empty: 'empty', disabled: 'disabled', identify: 'identifying', starting: 'starting' };

  // Same rule as the monitor: night mode caps the level, warnings optionally excepted.
  function level(settings, base, night, warning) {
    let value = Math.max(0, Math.min(255, Number(base) || 0));
    if (night && !(warning && settings.NIGHT_KEEP_WARNINGS === '1')) value = Math.min(value, Number(settings.NIGHT_BRIGHTNESS) || 0);
    return value;
  }

  // LED model for one view. mode: preview (form values and scenario) or live
  // (saved values and monitor state). Returns colour, level 0-255 and animation.
  function model(settings, view) {
    const live = view.mode === 'live' ? view.live : null;
    const leds = {};
    if (view.mode === 'live' && !live?.running) {
      // LED control off leaves only Power on, without night mode.
      ['power', 'lan', 'disk1', 'disk2', 'disk3', 'disk4'].forEach(key => { leds[key] = { color: settings.DISK_COLOR, level: 0, anim: '', state: 'off' }; });
      if (live?.control_off) leds.power = { color: settings.POWER_COLOR, level: level(settings, settings.POWER_BRIGHTNESS, false), anim: '', state: 'on' };
      return { leds, night: false };
    }
    const scenario = live ? '' : view.scenario;
    const night = live ? Boolean(live.night) : scenario === 'night';
    leds.power = { color: settings.POWER_COLOR, level: level(settings, settings.POWER_BRIGHTNESS, night), anim: scenario === 'shutdown' ? 'blink' : '', state: scenario === 'shutdown' ? 'shutdown' : 'on' };
    let lanMode = live ? (live.network?.mode || '') : scenario === 'offline' ? 'offline' : 'online';
    if (Number(settings.NETWORK_BRIGHTNESS) === 0) lanMode = 'off';
    const lanWarning = lanMode !== 'online';
    leds.lan = { color: lanWarning ? settings.NETWORK_COLOR_OFFLINE : settings.NETWORK_COLOR_ONLINE,
      level: ['off', ''].includes(lanMode) ? 0 : level(settings, settings.NETWORK_BRIGHTNESS, night, lanWarning),
      anim: !live && scenario === 'traffic' ? 'traffic' : '', state: lanMode || 'starting' };
    const selected = view.bay || 1;
    for (let bay = 1; bay <= 4; ++bay) {
      const known = view.live?.bays?.[bay];
      let state = known?.mode || 'active';
      if (!live) {
        // Bays without a drive stay off in every scenario.
        if (!['empty', 'disabled'].includes(state)) state = 'active';
        if (scenario === 'standby' && state === 'active') state = 'standby';
        if (scenario === 'failure' && bay === selected) state = 'failed';
        if (scenario === 'identify' && bay === selected) state = 'identify';
      }
      const healthy = settings.DISK_COLOR_PER_BAY === '1' && settings[`DISK_COLOR_BAY${bay}`] ? settings[`DISK_COLOR_BAY${bay}`] : settings.DISK_COLOR;
      const led = { color: healthy, level: level(settings, settings.DISK_BRIGHTNESS, night), anim: '', state };
      if (state === 'identify') Object.assign(led, { level: 255, anim: 'identify' });
      else if (state === 'failed') Object.assign(led, { color: settings.DISK_COLOR_FAILED, level: level(settings, settings.DISK_BRIGHTNESS, night, true), anim: 'blink' });
      else if (state === 'standby' && settings.DISK_STANDBY_BREATHING === '1') led.anim = 'breathe';
      else if (state === 'active' || state === 'standby') {
        led.idle = settings.DISK_ACTIVITY_STYLE === 'solid' ? 'on' : 'off';
        if (!live && scenario === 'activity' && state === 'active') led.anim = 'activity';
      } else led.level = 0;
      leds[`disk${bay}`] = led;
    }
    return { leds, night };
  }

  const percent = (settings, value) => settings.BRIGHTNESS_MODE === 'raw' ? String(value) : `${Math.round(value * 100 / 255 / 10) * 10}%`;
  function caption(settings, view, result) {
    const source = view.mode === 'live' ? 'Live state' : 'Settings preview';
    if (view.mode === 'live' && !view.live) return [source, 'Waiting for the LED monitor state.'];
    if (view.mode === 'live' && !view.live.running) {
      if (view.live.control_off) return [source, 'LED control is off: Power keeps its colour, the LAN and drive LEDs are off, unless another program changes them.'];
      return [source, view.live.missing_driver ? `LED driver missing for kernel ${view.live.missing_driver} and direct LED access is not running; all LEDs are off.` : 'LED monitor stopped; the LEDs keep their last state or are off.'];
    }
    const { leds } = result;
    const lit = led => led.level > 0 ? percent(settings, led.level) : 'off';
    let body;
    if (view.tab === 'power') body = `Power LED: ${leds.power.state === 'shutdown' ? 'flashing 500 ms on/off (shutdown)' : 'on'}, ${lit(leds.power)}.`;
    else if (view.tab === 'lan') {
      const text = { online: 'Internet available', offline: 'Internet unavailable', down: 'no link', off: 'off', starting: 'starting' }[leds.lan.state] || leds.lan.state;
      body = `LAN LED: ${text}${leds.lan.anim === 'traffic' ? ', traffic flashes it briefly off' : ''}, ${lit(leds.lan)}.`;
    } else if (view.tab === 'drives') {
      body = [1, 2, 3, 4].map(bay => {
        const led = leds[`disk${bay}`];
        const role = view.live?.bays?.[bay]?.role;
        const detail = led.anim === 'breathe' ? ' (breathing)' : led.anim === 'identify' ? ' (fast flashing)' : led.idle === 'off' && led.level > 0 && led.anim !== 'activity' ? ' (dark when idle)' : '';
        return `Bay ${bay}${role ? ` (${role})` : ''}: ${BAY_STATES[led.state] || led.state}${detail}`;
      }).join('; ') + '.';
    } else body = 'All front-panel LEDs with the current brightness settings.';
    if (view.mode === 'live' && view.tab === 'drives') body += ' Activity pulses are not shown live.';
    if (view.mode !== 'live' && view.scenario === 'night' && settings.NIGHT_MODE !== '1') body += ' Night mode is disabled in Advanced Settings.';
    if (view.reducedMotion) body += ' Animations are paused (reduced motion).';
    const shown = view.mode !== 'live' && view.scenario !== BASE[view.tab] ? SCENARIO_LABELS[view.scenario] : '';
    return [source + (shown ? `: ${shown}` : '') + (result.night ? ', night brightness' : ''), body];
  }

  function createPreview(figure, fixedTab) {
    const image = figure.querySelector('.nas-front-image');
    const markers = new Map([...figure.querySelectorAll('.nas-led-marker')].map(led => [led.className.match(/nas-led-(power|lan|disk\d)/)[1], led]));
    const outline = figure.querySelector('.nas-led-outline');
    let saved = {};
    try { saved = JSON.parse(figure.dataset.saved || '{}'); } catch (error) { saved = {}; }
    let live = null;
    try { live = JSON.parse(figure.dataset.liveState || 'null'); } catch (error) { live = null; }
    const motion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
    // Live state by default (Advanced Settings) decides the view when the page opens.
    const startMode = figure.dataset.startMode === 'preview' ? 'preview' : 'live';
    const view = { tab: fixedTab || figure.closest('.nas-front-settings')?.dataset.ledTab || 'power', mode: startMode, scenario: '', bay: 1, live };
    // True while an edit, not the preview source buttons, switched Live state to Settings preview.
    let autoPreview = false;
    view.scenario = BASE[view.tab];

    const make = (tag, className, text) => {
      const element = document.createElement(tag);
      if (className) element.className = className;
      if (text) element.textContent = text;
      return element;
    };
    // Controls are added by script so the page without JavaScript stays unchanged.
    const modes = make('div', 'nas-preview-mode');
    modes.setAttribute('role', 'group');
    modes.setAttribute('aria-label', 'Preview source');
    const modeButtons = [['live', 'Live state'], ['preview', 'Settings preview']].map(([value, label]) => {
      const button = make('button', '', label);
      button.type = 'button';
      button.dataset.mode = value;
      button.addEventListener('click', () => { view.mode = value; autoPreview = false; render(); });
      modes.appendChild(button);
      return button;
    });
    figure.insertBefore(modes, image);
    const hotspots = [
      // Positions follow the power button, the LAN LED and the outer edge of each drive tray in the image.
      // The drive LEDs have no hotspot: the bays above them open the same tab.
      ['power', 'Power LED settings', 'nas-hot-led nas-hot-power', 'left:10.62%;width:8.63%'],
      ['lan', 'LAN LED settings', 'nas-hot-led', 'left:23.9%;width:3.8%'],
      ...[8.01, 29.66, 51.3, 72.95].map((left, index) => ['drives', `Bay ${index + 1}`, 'nas-hot-bay', `left:${left}%`, index + 1]),
    ].map(([tab, label, className, style, bay]) => {
      const button = make('button', `nas-hot ${className}`);
      button.type = 'button';
      button.setAttribute('aria-label', label);
      button.setAttribute('style', style);
      button.dataset.tab = tab;
      if (bay) button.dataset.bay = String(bay);
      button.addEventListener('click', () => {
        if (bay) view.bay = bay;
        if (view.tab !== tab && preview.selectTab) preview.selectTab(tab);
        else render();
        if (bay) document.querySelector(`.nas-bay[data-bay="${bay}"]`)?.scrollIntoView?.({ block: 'nearest', behavior: motion.matches ? 'auto' : 'smooth' });
      });
      image.appendChild(button);
      return button;
    });
    const badges = [17.47, 39.08, 60.72, 82.36].map(left => {
      const badge = make('span', 'nas-bay-badge');
      badge.setAttribute('style', `left:${left}%`);
      badge.setAttribute('aria-hidden', 'true');
      image.appendChild(badge);
      return badge;
    });
    // Narrow screens show a strip of the six LEDs instead of the front-panel image.
    const strip = make('div', 'nas-led-strip');
    strip.setAttribute('role', 'group');
    strip.setAttribute('aria-label', 'Front-panel LEDs');
    const twins = new Map();
    [['power', 'Power', 'power'], ['lan', 'LAN', 'lan'], ['disk1', '1', 'drives', 1], ['disk2', '2', 'drives', 2], ['disk3', '3', 'drives', 3], ['disk4', '4', 'drives', 4]]
      .forEach(([key, label, tab, bay]) => {
        const button = make('button', 'nas-strip-item');
        button.type = 'button';
        button.dataset.tab = tab;
        if (bay) button.dataset.bay = String(bay);
        button.setAttribute('aria-label', bay ? `Drive bay ${bay} LED` : `${label} LED settings`);
        const light = make('span', `nas-led-marker nas-led-${key}`);
        light.setAttribute('aria-hidden', 'true');
        button.append(light, make('span', 'nas-strip-label', label));
        button.addEventListener('click', () => {
          if (bay) view.bay = bay;
          if (view.tab !== tab && preview.selectTab) preview.selectTab(tab);
          else render();
        });
        twins.set(markers.get(key), light);
        strip.appendChild(button);
      });
    figure.insertBefore(strip, image.nextSibling);
    const captionBox = make('p', 'nas-preview-caption');
    captionBox.setAttribute('aria-live', 'polite');
    const staticCaption = figure.querySelector('figcaption');
    figure.insertBefore(captionBox, staticCaption);

    function settings() {
      const values = {};
      KEYS.forEach(key => {
        const field = view.mode === 'preview' ? document.querySelector(`.nas-front-settings [name="${key}"]`) : null;
        values[key] = field ? String(field.value) : String(saved[key] ?? '');
      });
      return values;
    }
    let scenarioTimer = null;
    function showScenario(field) {
      let scenario = FIELD_SCENARIOS[field.name];
      if (field.name === 'NIGHT_MODE' && field.value !== '1') scenario = BASE[view.tab];
      if (!scenario || view.mode === 'live') return;
      view.scenario = scenario;
      clearTimeout(scenarioTimer);
      scenarioTimer = setTimeout(() => { view.scenario = BASE[view.tab]; render(); }, SCENARIO_MS);
    }
    // Activity and traffic pulses: random short pulses of the configured length.
    let pulseTimer = null;
    function pulses() {
      const animated = [...markers.values()].filter(marker => /is-(activity-dark|activity-solid|traffic)/.test(marker.className));
      if (motion.matches || !animated.length || document.hidden) return;
      animated.forEach(marker => {
        if (marker.classList.contains('is-pulse') || Math.random() > 0.25) return;
        const twin = twins.get(marker);
        marker.classList.add('is-pulse');
        twin?.classList.add('is-pulse');
        const length = marker.classList.contains('is-traffic') ? 70 : parseInt(marker.style.getPropertyValue('--pulse-ms'), 10) || 80;
        setTimeout(() => { marker.classList.remove('is-pulse'); twin?.classList.remove('is-pulse'); }, length);
      });
    }
    function render() {
      view.reducedMotion = motion.matches;
      if (view.scenario !== BASE[view.tab] && !Object.values(FIELD_SCENARIOS).includes(view.scenario)) view.scenario = BASE[view.tab];
      const values = settings();
      const result = model(values, view);
      const group = GROUPS[view.tab];
      markers.forEach((marker, key) => {
        const led = result.leds[key];
        if (/^#[0-9a-f]{6}$/i.test(led.color || '')) marker.style.setProperty('--led-color', led.color);
        // Visible light scales with brightness; the lowest non-zero level stays visible.
        marker.style.setProperty('--led-brightness', led.level > 0 ? (0.3 + 0.7 * led.level / 255).toFixed(3) : 0);
        marker.style.setProperty('--pulse-ms', `${Math.max(30, Number(values.DISK_PULSE_MS) || 80)}ms`);
        ['blink', 'identify', 'breathe', 'traffic'].forEach(name => marker.classList.toggle(`is-${name}`, led.anim === name));
        marker.classList.toggle('is-activity-dark', led.anim === 'activity' && led.idle === 'off');
        marker.classList.toggle('is-activity-solid', led.anim === 'activity' && led.idle === 'on');
        marker.classList.toggle('is-idle-dark', led.anim !== 'activity' && led.idle === 'off');
        marker.classList.toggle('is-muted', group.length > 0 && !group.includes(key));
        const twin = twins.get(marker);
        if (twin) {
          twin.className = marker.className;
          twin.style.cssText = marker.style.cssText;
        }
      });
      strip.querySelectorAll('.nas-strip-item').forEach(button => {
        const current = button.dataset.tab === view.tab && (!button.dataset.bay || Number(button.dataset.bay) === view.bay);
        button.classList.toggle('is-current', current);
        if (current) button.setAttribute('aria-current', 'true'); else button.removeAttribute('aria-current');
      });
      if (outline) outline.className = `nas-led-outline nas-led-outline-${view.tab}`;
      modeButtons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.mode === view.mode)));
      hotspots.forEach(button => {
        const current = button.dataset.tab === view.tab && (!button.dataset.bay || view.tab !== 'drives' || Number(button.dataset.bay) === view.bay);
        button.classList.toggle('is-selected', view.tab === 'drives' && button.classList.contains('nas-hot-bay') && Number(button.dataset.bay) === view.bay);
        if (current) button.setAttribute('aria-current', 'true'); else button.removeAttribute('aria-current');
      });
      badges.forEach((badge, index) => {
        const bay = view.live?.bays?.[index + 1];
        badge.hidden = view.tab !== 'drives' || !bay;
        badge.textContent = bay ? (bay.role || (['empty', 'disabled'].includes(bay.mode) ? (bay.mode === 'empty' ? 'Empty' : 'Disabled') : 'Unassigned')) : '';
      });
      document.querySelectorAll('.nas-bay[data-bay]').forEach(row => row.classList.toggle('is-selected', Number(row.dataset.bay) === view.bay));
      const animated = [...markers.values()].some(marker => /is-(activity-dark|activity-solid|traffic)/.test(marker.className));
      if (animated && !motion.matches && !pulseTimer) pulseTimer = setInterval(pulses, 200);
      if ((!animated || motion.matches) && pulseTimer) { clearInterval(pulseTimer); pulseTimer = null; }
      const [title, body] = caption(values, view, result);
      if (captionBox.dataset.shown !== `${title}\n${body}`) {
        captionBox.dataset.shown = `${title}\n${body}`;
        captionBox.replaceChildren(make('strong', '', title), make('span', '', body));
      }
      if (staticCaption) staticCaption.hidden = true;
    }
    const preview = {
      figure,
      view,
      render,
      setTab(tab) { if (!GROUPS[tab]) return; if (tab !== view.tab) { clearTimeout(scenarioTimer); view.tab = tab; view.scenario = BASE[tab]; } render(); },
      setLive(state) { view.live = state; render(); },
      selectBay(bay) { if (bay >= 1 && bay <= 4) { view.bay = bay; render(); } },
      selectTab: null,
    };
    ['input', 'change'].forEach(type => document.addEventListener(type, event => {
      if (!event.target.closest?.('.nas-front-settings')) return;
      const edit = event.target.name && event.target.form?.classList.contains('nas-front-form') && event.target.name !== 'PREVIEW_LIVE_DEFAULT';
      // Live state cannot show unsaved values: an edit switches to Settings preview,
      // and Live state returns once no unsaved changes remain (edits undone or discarded).
      if (edit && view.mode === 'live') { view.mode = 'preview'; autoPreview = true; }
      if (edit && autoPreview && window.UgreenApply && !window.UgreenApply.dirtyForms().length) { view.mode = 'live'; autoPreview = false; }
      const bayColour = /^DISK_COLOR_BAY([1-4])$/.exec(event.target.name || '');
      if (bayColour) view.bay = Number(bayColour[1]);
      if (event.target.name) showScenario(event.target);
      render();
    }));
    motion.addEventListener?.('change', render);
    render();
    return preview;
  }

  function init() {
    const panels = [...document.querySelectorAll('.nas-front-settings[data-led-tab]')];
    const figure = document.querySelector('.nas-front-settings .nas-front-figure');
    if (!panels.length || !figure) return;
    const tabPanel = panel => panel.closest('[role="tabpanel"]');
    if (panels.length < 2 || !panels.every(tabPanel)) {
      // Without native tabs each page section keeps its own preview.
      document.querySelectorAll('.nas-front-settings .nas-front-figure').forEach(item => {
        const preview = createPreview(item);
        window.ugreenPreview = window.ugreenPreview || preview;
      });
      return;
    }
    // Native tabs: keep one figure and move it into the visible tab.
    document.querySelectorAll('.nas-front-settings .nas-front-figure').forEach(item => { if (item !== figure) item.remove(); });
    const preview = createPreview(figure);
    window.ugreenPreview = preview;
    const visible = panel => tabPanel(panel).style.display !== 'none';
    preview.selectTab = tab => {
      const panel = panels.find(item => item.dataset.ledTab === tab);
      const button = panel && document.getElementById(tabPanel(panel).getAttribute('aria-labelledby'));
      if (button) button.click();
      else preview.setTab(tab);
    };
    function follow() {
      const panel = panels.find(visible);
      if (!panel) return;
      // Advanced Settings has no LEDs of its own: the figure stays hidden there.
      const shown = panel.dataset.ledTab !== 'advanced';
      const layout = panel.querySelector('.nas-front-layout');
      if (shown && layout && figure.parentElement !== layout) layout.insertBefore(figure, layout.firstChild);
      figure.hidden = !shown;
      panels.forEach(item => item.querySelector('.nas-front-layout')?.classList.toggle('has-shared-figure', shown && item === panel));
      preview.setTab(panel.dataset.ledTab);
    }
    // Keep the sticky figure below Unraid's top bars. Unraid fixes its menu
    // bar only after scrolling, so the bars are found at the top edge each time.
    let queued = false;
    function stickyTop() {
      queued = false;
      let bottom = 0;
      [0.25, 0.5, 0.75].forEach(share => {
        (document.elementsFromPoint?.(window.innerWidth * share, 2) || []).forEach(element => {
          for (let node = element; node && node !== document.body; node = node.parentElement) {
            if (figure.contains(node) || !['fixed', 'sticky'].includes(getComputedStyle(node).position)) continue;
            const rect = node.getBoundingClientRect();
            if (rect.top <= 2 && rect.bottom < window.innerHeight / 3) bottom = Math.max(bottom, rect.bottom);
          }
        });
      });
      figure.style.setProperty('--nas-sticky-top', `${Math.round(bottom) + 16}px`);
    }
    const queueStickyTop = () => { if (!queued) { queued = true; requestAnimationFrame(stickyTop); } };
    window.addEventListener('scroll', queueStickyTop, { passive: true });
    window.addEventListener('resize', queueStickyTop);
    stickyTop();
    const observer = new MutationObserver(follow);
    panels.forEach(panel => observer.observe(tabPanel(panel), { attributes: true, attributeFilter: ['style', 'hidden'] }));
    follow();
  }
  function start() {
    init();
    if (window.ugreenPreview) window.ugreenRefreshLive?.();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
  window.UgreenPreviewModel = { model, caption, FIELD_SCENARIOS, BASE };
})();
(() => {
  // Settings added by an update carry data-new-feature. Each is marked the first
  // time LED Settings shows it in this browser: a New badge on the setting name
  // and on its tab. The setting counts as seen once it is on screen; the mark then
  // stays until the page is left or the setting is changed.
  if (typeof window === 'undefined' || typeof document === 'undefined' || window.ugreenNewFeatures) return;
  window.ugreenNewFeatures = true;
  const KEY = 'ugreen-pro-seen-features';
  function read() {
    try { const list = JSON.parse(window.localStorage.getItem(KEY) || '[]'); return Array.isArray(list) ? list : null; } catch (error) { return null; }
  }
  function remember(id) {
    const list = read();
    if (!list || list.includes(id)) return;
    try { window.localStorage.setItem(KEY, JSON.stringify([...list, id].slice(-50))); } catch (error) { /* Storage unavailable: nothing to remember. */ }
  }
  function tabOf(row) {
    const panel = row.closest('[role="tabpanel"]');
    return panel?.id ? document.querySelector(`[role="tab"][aria-controls="${panel.id}"]`) : null;
  }
  function init() {
    const seen = read();
    // Without storage every visit would look like the first one: show nothing.
    if (!seen) return;
    const rows = [...document.querySelectorAll('.nas-front-settings dl.field[data-new-feature]')].filter(row => !seen.includes(row.dataset.newFeature));
    if (!rows.length) return;
    const tabs = new Map();
    rows.forEach(row => {
      const badge = document.createElement('span');
      badge.className = 'nas-new-badge';
      badge.textContent = 'New';
      row.querySelector('dt')?.appendChild(badge);
      const tab = tabOf(row);
      if (tab) { tab.classList.add('nas-tab-new'); tabs.set(row, tab); }
      const clear = () => badge.remove();
      row.addEventListener('change', clear, { once: true });
    });
    const shown = row => {
      remember(row.dataset.newFeature);
      const tab = tabs.get(row);
      tabs.delete(row);
      // A tab keeps its badge while another new setting on it is still unseen.
      if (tab && ![...tabs.values()].includes(tab)) tab.classList.remove('nas-tab-new');
    };
    if (typeof IntersectionObserver !== 'function') { rows.filter(row => row.offsetParent !== null).forEach(shown); return; }
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      observer.unobserve(entry.target);
      shown(entry.target);
    }), { threshold: 0.6 });
    rows.forEach(row => observer.observe(row));
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
