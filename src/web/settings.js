// SPDX-License-Identifier: MIT
(() => {
  document.querySelectorAll('.nas-front-settings').forEach(panel => {
    if (panel.dataset.initialized) return;
    panel.dataset.initialized = 'true';
    const validColour = color => /^#[0-9a-f]{6}$/i.test(color || '') && color.toLowerCase() !== '#000000';
    panel.querySelectorAll('input[type="color"]').forEach(input => {
      let previous = input.value;
      function acceptColour() {
        const notice = input.parentElement.querySelector('.nas-color-feedback');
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
  // Night mode settings are shown only while night mode is enabled.
  const mode = document.querySelector('select[name="NIGHT_MODE"]');
  if (!mode || mode.dataset.initialized) return;
  mode.dataset.initialized = 'true';
  const fields = [...document.querySelectorAll('[data-night-field]')];
  function update() {
    const enabled = mode.value === '1';
    fields.forEach(field => {
      field.hidden = !enabled;
      const help = field.nextElementSibling;
      if (help && help.matches('blockquote.inline_help')) help.hidden = !enabled;
    });
  }
  mode.addEventListener('change', update);
  update();
})();
(() => {
  // One request refreshes the live labels on all tabs and the front-panel preview.
  if (typeof window === 'undefined' || typeof fetch !== 'function' || window.ugreenLiveStatus) return;
  window.ugreenLiveStatus = true;
  async function refresh() {
    const fields = document.querySelectorAll('[data-live]');
    const preview = window.ugreenPreview;
    if (document.hidden || (!fields.length && !preview)) return;
    try {
      const response = await fetch('/plugins/UGREEN-DXP4800Pro-LEDs/status.php', { cache: 'no-store', credentials: 'same-origin' });
      if (!response.ok) return;
      const data = await response.json();
      const labels = data?.labels || {};
      fields.forEach(field => {
        const label = labels[field.dataset.live];
        if (typeof label === 'string') field.textContent = label;
      });
      if (preview && data?.state && typeof data.state === 'object') preview.setLive(data.state);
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
  const SCENARIOS = {
    power: [['normal', 'Running'], ['shutdown', 'Shutdown'], ['night', 'Night']],
    lan: [['normal', 'Internet available'], ['traffic', 'Traffic'], ['offline', 'Internet unavailable'], ['night', 'Night']],
    drives: [['activity', 'Activity'], ['standby', 'Standby'], ['failure', 'SMART failure'], ['identify', 'Identify'], ['night', 'Night']],
    advanced: [['normal', 'Day'], ['night', 'Night']],
  };
  const KEYS = ['POWER_COLOR', 'POWER_BRIGHTNESS', 'NETWORK_COLOR_ONLINE', 'NETWORK_COLOR_OFFLINE', 'NETWORK_BRIGHTNESS',
    'DISK_COLOR', 'DISK_COLOR_FAILED', 'DISK_BRIGHTNESS', 'DISK_STANDBY_BREATHING', 'DISK_ACTIVITY_STYLE', 'DISK_PULSE_MS',
    'BRIGHTNESS_MODE', 'NIGHT_BRIGHTNESS', 'NIGHT_KEEP_WARNINGS'];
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
      ['power', 'lan', 'disk1', 'disk2', 'disk3', 'disk4'].forEach(key => { leds[key] = { color: settings.DISK_COLOR, level: 0, anim: '', state: 'off' }; });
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
      const led = { color: settings.DISK_COLOR, level: level(settings, settings.DISK_BRIGHTNESS, night), anim: '', state };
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
      return [source, view.live.missing_driver ? `LED driver missing for kernel ${view.live.missing_driver}; all LEDs are off.` : 'LED monitor stopped; the LEDs keep their last state or are off.'];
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
    if (view.reducedMotion) body += ' Animations are paused (reduced motion).';
    return [source + (result.night ? ', night brightness' : ''), body];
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
    let storedMode = 'preview';
    try { storedMode = window.localStorage?.getItem('ugreen-pro-preview-mode') === 'live' ? 'live' : 'preview'; } catch (error) { /* Private mode */ }
    const view = { tab: fixedTab || figure.closest('.nas-front-settings')?.dataset.ledTab || 'power', mode: storedMode, scenario: '', bay: 1, live };
    view.scenario = SCENARIOS[view.tab][0][0];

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
    const modeButtons = [['preview', 'Settings preview'], ['live', 'Live state']].map(([value, label]) => {
      const button = make('button', '', label);
      button.type = 'button';
      button.dataset.mode = value;
      button.addEventListener('click', () => { view.mode = value; try { window.localStorage?.setItem('ugreen-pro-preview-mode', value); } catch (error) { /* Private mode */ } render(); });
      modes.appendChild(button);
      return button;
    });
    figure.insertBefore(modes, image);
    const hotspots = [
      ['power', 'Power LED settings', 'nas-hot-led', 'left:11%;width:8.4%'],
      ['lan', 'LAN LED settings', 'nas-hot-led', 'left:23.9%;width:3.8%'],
      ...[27.7, 31.3, 34.9, 38.5].map((left, index) => ['drives', `Drive bay ${index + 1} LED`, 'nas-hot-led', `left:${left}%;width:3.6%`, index + 1]),
      ...[7.6, 29.3, 51, 72.6].map((left, index) => ['drives', `Bay ${index + 1}`, 'nas-hot-bay', `left:${left}%`, index + 1]),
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
    const badges = [16.3, 38, 59.7, 81.3].map(left => {
      const badge = make('span', 'nas-bay-badge');
      badge.setAttribute('style', `left:${left}%`);
      badge.setAttribute('aria-hidden', 'true');
      image.appendChild(badge);
      return badge;
    });
    const scenarios = make('div', 'nas-preview-scenarios');
    scenarios.setAttribute('role', 'group');
    scenarios.setAttribute('aria-label', 'Preview scenario');
    const captionBox = make('p', 'nas-preview-caption');
    captionBox.setAttribute('aria-live', 'polite');
    const staticCaption = figure.querySelector('figcaption');
    figure.insertBefore(scenarios, staticCaption);
    figure.insertBefore(captionBox, staticCaption);

    function settings() {
      const values = {};
      KEYS.forEach(key => {
        const field = view.mode === 'preview' ? document.querySelector(`.nas-front-settings [name="${key}"]`) : null;
        values[key] = field ? String(field.value) : String(saved[key] ?? '');
      });
      return values;
    }
    function buildScenarios() {
      scenarios.replaceChildren();
      if (view.mode === 'live') {
        scenarios.appendChild(make('span', 'nas-preview-hint', 'Scenarios are available in Settings preview.'));
        return;
      }
      SCENARIOS[view.tab].forEach(([value, label]) => {
        const button = make('button', 'nas-chip', label);
        button.type = 'button';
        button.setAttribute('aria-pressed', String(view.scenario === value));
        button.addEventListener('click', () => { view.scenario = value; render(); });
        scenarios.appendChild(button);
      });
    }
    // Activity and traffic pulses: random short pulses of the configured length.
    let pulseTimer = null;
    function pulses() {
      const animated = [...markers.values()].filter(marker => /is-(activity-dark|activity-solid|traffic)/.test(marker.className));
      if (motion.matches || !animated.length || document.hidden) return;
      animated.forEach(marker => {
        if (marker.classList.contains('is-pulse') || Math.random() > 0.25) return;
        marker.classList.add('is-pulse');
        const length = marker.classList.contains('is-traffic') ? 70 : parseInt(marker.style.getPropertyValue('--pulse-ms'), 10) || 80;
        setTimeout(() => marker.classList.remove('is-pulse'), length);
      });
    }
    function render() {
      view.reducedMotion = motion.matches;
      if (!SCENARIOS[view.tab].some(([value]) => value === view.scenario)) view.scenario = SCENARIOS[view.tab][0][0];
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
      });
      if (outline) {
        outline.className = `nas-led-outline nas-led-outline-${view.tab}`;
        outline.hidden = view.tab === 'advanced';
      }
      figure.classList.toggle('is-compact', view.tab === 'advanced');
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
      buildScenarios();
      const [title, body] = caption(values, view, result);
      captionBox.replaceChildren(make('strong', '', title), make('span', '', body));
      if (staticCaption) staticCaption.hidden = true;
    }
    const preview = {
      figure,
      view,
      render,
      setTab(tab) { if (!GROUPS[tab]) return; if (tab !== view.tab) { view.tab = tab; view.scenario = SCENARIOS[tab][0][0]; } render(); },
      setLive(state) { view.live = state; render(); },
      selectTab: null,
    };
    document.addEventListener('input', event => { if (event.target.closest?.('.nas-front-settings')) render(); });
    document.addEventListener('change', event => { if (event.target.closest?.('.nas-front-settings')) render(); });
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
      const layout = panel.querySelector('.nas-front-layout');
      if (layout && figure.parentElement !== layout) layout.insertBefore(figure, layout.firstChild);
      panels.forEach(item => item.querySelector('.nas-front-layout')?.classList.toggle('has-shared-figure', item === panel));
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
  window.UgreenPreviewModel = { model, caption };
})();
