// Front-panel preview model: scenarios, live state, night mode and the monitor's blink timings.
const assert = require('node:assert/strict'), fs = require('node:fs'), vm = require('node:vm');
const context = { window: {}, document: { readyState: 'complete', querySelector: () => null, querySelectorAll: () => [] } };
vm.runInNewContext(fs.readFileSync('src/web/settings.js', 'utf8'), context);
const { model, caption } = context.window.UgreenPreviewModel;
const settings = {
  POWER_COLOR: '#65e879', POWER_BRIGHTNESS: '179', NETWORK_COLOR_ONLINE: '#59b8ff', NETWORK_COLOR_OFFLINE: '#ffa500', NETWORK_BRIGHTNESS: '179',
  DISK_COLOR: '#ffffff', DISK_COLOR_FAILED: '#ff6a30', DISK_BRIGHTNESS: '179', DISK_STANDBY_BREATHING: '1', DISK_ACTIVITY_STYLE: 'dark',
  DISK_PULSE_MS: '80', BRIGHTNESS_MODE: 'percent', NIGHT_BRIGHTNESS: '51', NIGHT_KEEP_WARNINGS: '1',
};
const bays = modes => Object.fromEntries(modes.map((mode, index) => [index + 1, { port: index + 1, device: mode === 'empty' ? '' : `sd${'abcd'[index]}`, mode, role: index === 0 ? 'Parity' : null }]));
const live = { running: true, missing_driver: '', controller: 'i2c-0', night: false, network: { mode: 'online', interface: 'br0' }, bays: bays(['active', 'standby', 'empty', 'failed']) };
const view = (extra = {}) => ({ tab: 'drives', mode: 'preview', scenario: 'activity', bay: 1, live, ...extra });
const disks = result => [1, 2, 3, 4].map(bay => result.leds[`disk${bay}`]);

let result = model(settings, view());
assert.equal(result.leds.power.color, '#65e879');
assert.equal(result.leds.lan.color, '#59b8ff');
assert.deepEqual(disks(result).map(led => led.anim), ['activity', 'activity', '', 'activity'], 'Empty bays stay off; occupied bays show activity.');
assert.equal(disks(result)[2].level, 0);

result = model(settings, view({ scenario: 'failure', bay: 2 }));
assert.equal(disks(result)[1].color, '#ff6a30');
assert.equal(disks(result)[1].anim, 'blink');
assert.equal(disks(result)[0].anim, '', 'Other bays stay idle while one bay shows a failure.');

result = model(settings, view({ scenario: 'identify', bay: 4 }));
assert.deepEqual([disks(result)[3].anim, disks(result)[3].level, disks(result)[3].color], ['identify', 255, '#ffffff']);

result = model(settings, view({ scenario: 'standby' }));
assert.equal(disks(result)[0].anim, 'breathe');
result = model({ ...settings, DISK_STANDBY_BREATHING: '0' }, view({ scenario: 'standby' }));
assert.deepEqual([disks(result)[0].anim, disks(result)[0].idle], ['', 'off'], 'Without breathing, standby follows the activity style.');

result = model(settings, view({ tab: 'power', scenario: 'shutdown' }));
assert.equal(result.leds.power.anim, 'blink');
result = model(settings, view({ tab: 'lan', scenario: 'offline' }));
assert.deepEqual([result.leds.lan.color, result.leds.lan.level], ['#ffa500', 179]);
result = model(settings, view({ tab: 'lan', scenario: 'traffic' }));
assert.equal(result.leds.lan.anim, 'traffic');

// Night caps the level; warnings keep their brightness unless configured otherwise.
result = model(settings, view({ scenario: 'night' }));
assert.equal(result.night, true);
assert.equal(result.leds.power.level, 51);
result = model(settings, view({ mode: 'live' }));
assert.equal(disks(result)[3].level, 179);
result = model(settings, view({ mode: 'live', live: { ...live, night: true } }));
assert.deepEqual([result.leds.power.level, disks(result)[3].level], [51, 179]);
result = model({ ...settings, NIGHT_KEEP_WARNINGS: '0' }, view({ mode: 'live', live: { ...live, night: true } }));
assert.equal(disks(result)[3].level, 51);

// Live state uses the monitor modes and never invents activity.
result = model(settings, view({ mode: 'live' }));
assert.deepEqual(disks(result).map(led => led.anim), ['', 'breathe', '', 'blink']);
assert.equal(disks(result)[0].idle, 'off');
result = model(settings, view({ mode: 'live', live: { ...live, network: { mode: 'down', interface: 'br0' } } }));
assert.deepEqual([result.leds.lan.color, result.leds.lan.anim], ['#ffa500', '']);
result = model({ ...settings, NETWORK_BRIGHTNESS: '0' }, view({ mode: 'live' }));
assert.equal(result.leds.lan.level, 0);
result = model(settings, view({ mode: 'live', live: { ...live, running: false } }));
assert.ok(Object.values(result.leds).every(led => led.level === 0), 'A stopped monitor shows every LED off.');
result = model(settings, view({ mode: 'live', live: null }));
assert.ok(Object.values(result.leds).every(led => led.level === 0));

const [title, body] = caption(settings, view({ mode: 'live' }), model(settings, view({ mode: 'live' })));
assert.equal(title, 'Live state');
assert.match(body, /^Bay 1 \(Parity\): active \(dark when idle\); Bay 2: standby \(breathing\); Bay 3: empty; Bay 4: warning\./);
assert.match(body, /Activity pulses are not shown live\./);
assert.match(caption(settings, view({ mode: 'live', live: { running: false, missing_driver: '6.18.61-Unraid' } }), result)[1], /LED driver missing for kernel 6\.18\.61-Unraid/);
assert.match(caption(settings, view({ tab: 'power', scenario: 'night', reducedMotion: true }), model(settings, view({ tab: 'power', scenario: 'night' })))[0], /night brightness/);
assert.match(caption(settings, view({ tab: 'lan', scenario: 'night' }), model(settings, view({ tab: 'lan', scenario: 'night' })))[1], /Night mode is disabled in Advanced Settings\./);
assert.doesNotMatch(caption({ ...settings, NIGHT_MODE: '1' }, view({ tab: 'lan', scenario: 'night' }), model(settings, view({ tab: 'lan', scenario: 'night' })))[1], /Night mode is disabled/);
assert.match(caption(settings, view({ tab: 'power', scenario: 'shutdown', reducedMotion: true }), model(settings, view({ tab: 'power', scenario: 'shutdown' })))[1], /Animations are paused/);

// Editing a setting shows the indication it controls; the other settings keep the tab's normal indication.
const { FIELD_SCENARIOS, BASE } = context.window.UgreenPreviewModel;
assert.deepEqual(JSON.parse(JSON.stringify(BASE)), { power: 'normal', lan: 'normal', drives: 'activity', advanced: 'normal' });
assert.equal(FIELD_SCENARIOS.DISK_COLOR_FAILED, 'failure');
assert.equal(FIELD_SCENARIOS.NETWORK_COLOR_OFFLINE, 'offline');
assert.equal(FIELD_SCENARIOS.DISK_STANDBY_BREATHING, 'standby');
assert.equal(FIELD_SCENARIOS.NIGHT_BRIGHTNESS, 'night');
assert.equal(FIELD_SCENARIOS.POWER_COLOR, undefined);
assert.match(caption(settings, view({ scenario: 'failure' }), model(settings, view({ scenario: 'failure' })))[0], /^Settings preview: SMART failure$/);
assert.equal(caption(settings, view(), model(settings, view()))[0], 'Settings preview');
const source = fs.readFileSync('src/web/settings.js', 'utf8');
assert.doesNotMatch(source, /nas-chip|nas-preview-scenarios/, 'Scenario buttons are replaced by previews while editing.');
assert.match(source, /const SCENARIO_MS = 5000;/);
const css = fs.readFileSync('src/web/settings.css', 'utf8');
assert.match(css, /is-blink::before \{ animation: nas-led-blink 1s steps\(1, end\) infinite/);
assert.match(css, /is-identify::before \{ animation: nas-led-blink \.4s steps\(1, end\) infinite/);
assert.match(css, /is-breathe::before \{ animation: nas-led-breathe 2s/);
assert.match(css, /prefers-reduced-motion: reduce/);
const monitor = fs.readFileSync('src/ugreen-pro-leds', 'utf8');
['blink 500 500', 'blink 200 200', 'breath 1000 1000'].forEach(timing => assert.ok(monitor.includes(timing), timing));
// Colour per bay: healthy colours per bay in preview and live state; the failure colour stays shared.
const perBay = { ...settings, DISK_COLOR_PER_BAY: '1', DISK_COLOR_BAY1: '#3ba8ff', DISK_COLOR_BAY2: '#22c55e', DISK_COLOR_BAY3: '#a855f7', DISK_COLOR_BAY4: '#ff0000' };
result = model(perBay, view({ scenario: 'failure', bay: 4 }));
assert.deepEqual(disks(result).map(led => led.color), ['#3ba8ff', '#22c55e', '#a855f7', '#ff6a30']);
result = model(perBay, view({ mode: 'live' }));
assert.deepEqual([disks(result)[0].color, disks(result)[1].color, disks(result)[3].color], ['#3ba8ff', '#22c55e', '#ff6a30']);
result = model({ ...perBay, DISK_COLOR_PER_BAY: '0' }, view());
assert.ok(disks(result).every(led => led.color === '#ffffff'), 'Disabled Colour per bay uses the healthy colour.');
// iOS keeps a tapped strip button hovered and focused: the selected outline must outweigh that reset.
assert.match(css, /button\.nas-strip-item\[type=button\]\.is-current:focus \{ box-shadow: inset 0 0 0 2px #ff8c28; \}/);
// LED control off keeps only Power on, without night brightness; a stopped monitor shows all LEDs off.
const offView = view({ mode: 'live', live: { running: false, control_off: true, missing_driver: '', bays: {} } });
result = model({ ...settings, NIGHT_MODE: '1' }, offView);
assert.deepEqual([result.leds.power.level, result.leds.power.color, result.leds.lan.level, ...disks(result).map(led => led.level)], [179, '#65e879', 0, 0, 0, 0, 0]);
assert.match(caption(settings, offView, result)[1], /^LED control is off/);
assert.equal(model(settings, view({ mode: 'live', live: { running: false } })).leds.power.level, 0);
console.log('Preview scenarios, live state, night levels and LED timings match the monitor.');
