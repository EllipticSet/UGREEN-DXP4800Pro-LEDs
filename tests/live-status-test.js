// Live state refresh sets text labels on every tab from one request and keeps old text on errors.
const assert = require('node:assert/strict'), fs = require('node:fs'), vm = require('node:vm');
const fields = ['monitor', 'lan', 'bay1'].map(live => ({ dataset: { live }, textContent: 'old' }));
let tick, response = { ok: true, json: async () => ({ version: 2, time: 1765130000, state: { running: false }, labels: { monitor: 'LED monitor running', lan: '<b>Internet</b>', bay1: 'sda · standby' } }) };
const requests = [];
const context = {
  window: {},
  setInterval: (fn, ms) => { assert.equal(ms, 2000); tick = fn; },
  fetch: async (url, options) => { requests.push([url, options.cache]); return response; },
  document: { hidden: false, addEventListener: () => {}, querySelectorAll: selector => selector === '[data-live]' ? fields : [], querySelector: () => null },
};
vm.runInNewContext(fs.readFileSync('src/web/settings.js', 'utf8'), context);
(async () => {
  await tick();
  assert.deepEqual(requests, [['/plugins/UGREEN-DXP4800Pro-LEDs/status.php', 'no-store']]);
  assert.deepEqual(fields.map(field => field.textContent), ['LED monitor running', '<b>Internet</b>', 'sda · standby']);
  response = { ok: true, json: async () => { throw new SyntaxError('login page'); } };
  await tick();
  assert.equal(fields[0].textContent, 'LED monitor running');
  // Unchanged text is not written again, so live regions stay silent.
  let writes = 0;
  const bay = fields[2];
  let text = bay.textContent;
  Object.defineProperty(bay, 'textContent', { get: () => text, set: value => { writes += 1; text = value; } });
  let bayLabel = 'sda · standby';
  response = { ok: true, json: async () => ({ version: 2, time: 1765130002, state: { running: false }, labels: { bay1: bayLabel } }) };
  await tick();
  assert.equal(writes, 0);
  bayLabel = 'monitor stopped';
  await tick();
  assert.deepEqual([writes, text], [1, 'monitor stopped']);
  // While the monitor runs, the state summary owns the monitor and LAN texts.
  response = { ok: true, json: async () => ({ version: 2, time: 1765130004, state: { running: true, network: { mode: 'online' } }, labels: { monitor: 'long', lan: 'long' } }) };
  await tick();
  assert.deepEqual(fields.slice(0, 2).map(field => field.textContent), ['LED monitor running', '<b>Internet</b>']);
  requests.length = 2;
  context.document.hidden = true;
  await tick();
  assert.equal(requests.length, 2);
  // Check now posts URL-encoded data with a timeout; multipart requests were never answered behind a reverse proxy.
  const source = fs.readFileSync('src/web/settings.js', 'utf8');
  assert.match(source, /new URLSearchParams\(\{ csrf_token:/);
  // Check now waits for the check that answered its own request.
  assert.match(source, /if \(pendingCheck && network\.request === pendingCheck\.request\)/);
  assert.match(fs.readFileSync('src/web/check.php', 'utf8'), /'request' => \$request\]/);
  // A refused check names its reason instead of waiting for a result.
  assert.match(source, /\}\[reply\?\.reason\] \|\| 'Check not started: the LED monitor is not running\.'/);
  assert.match(fs.readFileSync('src/web/check.php', 'utf8'), /'reason' => \[0 => '', 3 => 'off', 4 => 'down', 5 => 'starting'\]\[\$status\] \?\? 'stopped'/);
  assert.doesNotMatch(source, /new FormData\(/);
  assert.match(source, /controller\?\.abort\(\), 10000/);
  // Phone-sized screens use the LED strip, which mirrors the six image markers.
  assert.match(source, /const strip = make\('div', 'nas-led-strip'\)/);
  assert.match(source, /twin\.className = marker\.className/);
  assert.match(fs.readFileSync('src/web/settings.css', 'utf8'), /@media \(max-width: 550px\) \{\n  \.nas-front-settings \.nas-front-figure\[data-saved\] \{ width: 100%; position: sticky;/);
  // Hotspot sizes must outrank the hotspot reset, which outranks Unraid sidebar themes.
  const css = fs.readFileSync('src/web/settings.css', 'utf8');
  assert.match(css, /button\.nas-hot\[type=button\]\.nas-hot-bay[^{]*\{ top: 9\.12%; height: 66\.53%; width: 18\.9%; border-radius: 10% \/ 2\.9%; \}/);
  assert.match(css, /button\.nas-hot\[type=button\]\.nas-hot-led[^{]*\{ top: 85\.6%; height: 6%; \}/);
  assert.match(css, /button\.nas-hot\[type=button\]\.nas-hot-power[^{]*\{ top: 86\.42%; height: 4\.05%; border-radius: 11% \/ 24%; \}/);
  assert.match(css, /\.nas-led-outline-power \{ left: 14\.93%; top: 88\.44%; width: 9\.45%; height: 4\.87%;/);
  assert.match(css, /\.nas-bay-badge \{ position: absolute; z-index: 2; bottom: 42\.4%;/);
  assert.match(css, /body\.nas-apply-pending \.nas-front-settings \.actions button\[value=save\] \{ display: none; \}/);
  assert.match(source, /classList\.toggle\('nas-apply-pending', !!dirty\.length\)/);
  assert.match(source, /classList\.remove\('nas-apply-pending'\)/);
  // A hidden field with an invalid value would block Apply without any message.
  assert.match(source, /if \(!visible && field && field\.validity && !field\.validity\.valid\) visible = true;/);
  assert.match(css, /\.field input\[type=number\] \{ max-width: 160px; \}/);
  assert.match(css, /\.nas-front-figure\[data-saved\] \.nas-front-image \{ max-width: max\(200px, calc\(100vh - var\(--nas-sticky-top, 16px\) - 240px\)\);/);
  assert.match(css, /\.nas-front-figure\[hidden\] \{ display: none !important; \}/);
  assert.match(source, /const shown = panel\.dataset\.ledTab !== 'advanced';[\s\S]*figure\.hidden = !shown;/);
  // Only the power button, the LAN LED and the four bays are hotspots; the drive LEDs are not.
  assert.doesNotMatch(source, /Drive bay \$\{index \+ 1\} LED`, 'nas-hot-led'/);
  assert.match(source, /\[8\.01, 29\.66, 51\.3, 72\.95\]\.map\(\(left, index\) => \['drives', `Bay \$\{index \+ 1\}`, 'nas-hot-bay'/);
  // Sidebar themes force an !important hover background on buttons.
  assert.match(css, /button\.nas-swatch\[type=button\]:hover \{ background-color: var\(--swatch\) !important; \}/);
  assert.match(css, /button\.nas-hot\[type=button\]:hover \{ background-color: #ff8c2824 !important; \}/);
  // Check now is hidden without a connectivity check, and its message clears after a while.
  assert.match(source, /actions\.hidden = actions\.dataset\.connectivity === 'none'/);
  assert.match(source, /clearTimer = setTimeout\(\(\) => \{ result\.textContent = ''; \}, 10000\)/);
  // The sticky strip covers the outline of a selected bay card scrolled beneath it.
  assert.match(css, /box-shadow: 0 0 0 4px var\(--nas-page-bg, #1c1b1b\)/);
  console.log('Live state refreshes text labels on all tabs, ignores unexpected responses and pauses while hidden.');
})();
