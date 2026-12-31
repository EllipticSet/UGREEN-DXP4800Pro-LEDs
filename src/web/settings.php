<?php
// SPDX-License-Identifier: MIT
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/settings-controller.php';
extract(ugreen_pro_settings_state());
$ugreenTab = $ugreenTab ?? 'Power LED';
$fields = ugreen_pro_groups()[$ugreenTab];
$submittedTab = $_POST['ugreen_pro_group'] ?? 'Power LED';
if (!is_string($submittedTab) || !isset(ugreen_pro_groups()[$submittedTab])) $submittedTab = 'Power LED';
$tabKeys = ['Power LED' => 'power', 'LAN LED' => 'lan', 'Drives LEDs' => 'drives', 'Advanced Settings' => 'advanced'];
$tabKey = $tabKeys[$ugreenTab];
$ugreenMissingDriver = ugreen_pro_missing_driver_kernel();
$ugreenMonitorStatus = ugreen_pro_live_status(missingDriver: $ugreenMissingDriver);
// Without a driver the monitor uses direct LED access; when that fails too, no control works.
$ugreenDirect = $ugreenMissingDriver !== '' && $ugreenMonitorStatus['running'];
$ugreenNoControl = $ugreenMissingDriver !== '' && !$ugreenDirect;
// LED control switched off: the monitor does not run and its actions are unavailable.
$ugreenSaved = ugreen_pro_read_settings(UGREEN_PRO_SETTINGS_FILE);
$ugreenControlOff = $ugreenSaved['LED_CONTROL'] === '0';
$ugreenNoActions = $ugreenNoControl || $ugreenControlOff;
$ugreenLiveStatus = $tabKey === 'advanced' ? null : $ugreenMonitorStatus;
$ugreenLive = $ugreenLiveStatus === null ? [] : ugreen_pro_live_labels($ugreenLiveStatus);
// Saved values for the Live state preview; form fields supply the Settings preview.
$ugreenPreviewKeys = ['POWER_COLOR', 'POWER_BRIGHTNESS', 'NETWORK_COLOR_ONLINE', 'NETWORK_COLOR_OFFLINE', 'NETWORK_BRIGHTNESS',
    'DISK_COLOR', 'DISK_COLOR_PER_BAY', 'DISK_COLOR_BAY1', 'DISK_COLOR_BAY2', 'DISK_COLOR_BAY3', 'DISK_COLOR_BAY4', 'DISK_COLOR_FAILED', 'DISK_BRIGHTNESS', 'DISK_STANDBY_BREATHING', 'DISK_ACTIVITY_STYLE', 'DISK_PULSE_MS',
    'BRIGHTNESS_MODE', 'NIGHT_MODE', 'NIGHT_START', 'NIGHT_END', 'NIGHT_BRIGHTNESS', 'NIGHT_KEEP_WARNINGS', 'CONNECTIVITY_METHOD'];
$ugreenPreviewSaved = array_intersect_key($ugreenSaved, array_flip($ugreenPreviewKeys));
$ugreenState = $ugreenLiveStatus === null ? null : ugreen_pro_live_state($ugreenLiveStatus);
// Short bay states for the bay cards; settings.js keeps them current.
$ugreenBayPills = ['active' => ['Active', 'ok'], 'standby' => ['Standby', 'muted'], 'failed' => ['Warning', 'bad'], 'off' => ['Off', 'muted'],
    'empty' => ['Empty', 'muted'], 'disabled' => ['Disabled', 'muted'], 'identify' => ['Identifying', 'warn'], 'starting' => ['Starting', 'muted']];
$ugreenCsrf = (string)($var['csrf_token'] ?? '');
$categoryStarts = [
    'PREVIEW_LIVE_DEFAULT' => 'Preview',
    'BRIGHTNESS_MODE' => 'Brightness',
    'NIGHT_MODE' => 'Night mode',
    'CONNECTIVITY_METHOD' => 'Connectivity',
    'LED_CONTROL' => 'Monitoring',
    'NETWORK_COLOR_ONLINE' => 'Colours',
    'NETWORK_INTERFACE' => 'Interface',
    'DISK_COLOR_PER_BAY' => 'Colours',
    'DISK_STANDBY_BREATHING' => 'Behaviour',
];
$ugreenMappingOpen = isset($ugreenErrors['DISK_ATA_PORTS']);
$ugreenNightFields = ['NIGHT_START', 'NIGHT_END', 'NIGHT_BRIGHTNESS', 'NIGHT_KEEP_WARNINGS'];
// Fields that apply only to some connectivity methods; settings.js hides the others.
$ugreenShowWhen = ['CONNECTIVITY_URL' => 'CONNECTIVITY_METHOD=https', 'CONNECTIVITY_FALLBACK_URL' => 'CONNECTIVITY_METHOD=https',
    'CONNECTIVITY_INTERVAL' => 'CONNECTIVITY_METHOD=https,gateway', 'DISK_COLOR' => 'DISK_COLOR_PER_BAY=0'];
// Settings added by a release; settings.js marks them as new the first time they are shown.
$ugreenNewFeatures = ['DISK_COLOR_PER_BAY' => '2.1.0-per-bay-colours', 'LED_CONTROL' => '2.2.2-led-control'];
$tabDescriptions = [
    'power' => 'Power indication while running and during shutdown.',
    'lan' => 'Network activity and connectivity status.',
    'drives' => 'Activity, standby and health indications for the four drive bays.',
];
?>
<?php if (empty($ugreenStylesLoaded)): $ugreenStylesLoaded = true; ?>
<link rel="stylesheet" href="/plugins/UGREEN-DXP4800Pro-LEDs/settings.css?v=<?= substr(hash_file('sha256', __DIR__ . '/settings.css'), 0, 12) ?>">
<?php $ugreenVersion = trim((string)file_get_contents(__DIR__ . '/version.txt')); ?>
<a class="nas-plugin-version" id="nas-plugin-version" href="https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/releases/tag/v<?= ugreen_pro_escape(rawurlencode($ugreenVersion)) ?>" title="View release notes on GitHub" target="_blank" rel="noopener noreferrer">v<?= ugreen_pro_escape($ugreenVersion) ?></a>
<script>
(() => {
  const badge = document.getElementById('nas-plugin-version');
  const bar = document.querySelector('#displaybox > .tabs > .tabs-container');
  if (badge && bar) {
    bar.classList.add('nas-plugin-tabs');
    bar.appendChild(badge);
  }
})();
</script>
<?php endif; ?>
<div class="nas-front-settings" data-led-tab="<?= $tabKey ?>">
  <?php if ($ugreenControlOff && $tabKey !== 'advanced'): ?>
  <p class="nas-control-note" role="status">LED control is off. It can be enabled in Advanced Settings, under Monitoring.</p>
  <?php endif; ?>
  <?php if ($ugreenMissingDriver !== '' && !$ugreenControlOff): ?>
  <div class="nas-feedback <?= $ugreenDirect ? 'warning' : 'error' ?> nas-driver-missing" role="<?= $ugreenDirect ? 'status' : 'alert' ?>">
    <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
    <span><strong>LED driver missing for kernel <?= ugreen_pro_escape($ugreenMissingDriver) ?>.</strong> <?php if ($ugreenDirect): ?>The LEDs use direct access with simplified activity flashing. Unraid shows a notification when a plugin update with the driver for this kernel is available on the <a href="/Plugins">Plugins page</a>.<?php else: ?>Front-panel LED control is unavailable. Update UGREEN DXP4800 Pro LEDs on the <a href="/Plugins">Plugins page</a>. Settings can still be saved and take effect after the update.<?php endif; ?></span>
  </div>
  <?php endif; ?>
  <div class="nas-front-layout <?= $tabKey === 'advanced' ? 'nas-front-layout-advanced' : '' ?>">
    <?php if ($tabKey !== 'advanced'): ?>
    <figure class="nas-front-figure" aria-label="Front-panel preview" data-start-mode="<?= $ugreenSaved['PREVIEW_LIVE_DEFAULT'] === '0' ? 'preview' : 'live' ?>" data-saved="<?= ugreen_pro_escape(json_encode($ugreenPreviewSaved, JSON_UNESCAPED_SLASHES)) ?>" data-live-state="<?= ugreen_pro_escape(json_encode($ugreenState, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
      <div class="nas-front-image">
        <img src="/plugins/UGREEN-DXP4800Pro-LEDs/images/nas-front.png?v=<?= substr(hash_file('sha256', __DIR__ . '/images/nas-front.png'), 0, 12) ?>" alt="UGREEN DXP4800 Pro front panel with Power, LAN and four drive LEDs" width="730" height="729">
        <?php foreach (['power', 'lan', 'disk1', 'disk2', 'disk3', 'disk4'] as $led):
          $colorKey = $led === 'power' ? 'POWER_COLOR' : ($led === 'lan' ? 'NETWORK_COLOR_ONLINE' :
              ($ugreenValues['DISK_COLOR_PER_BAY'] === '1' ? 'DISK_COLOR_BAY' . substr($led, 4) : 'DISK_COLOR'));
          $brightnessKey = $led === 'power' ? 'POWER_BRIGHTNESS' : ($led === 'lan' ? 'NETWORK_BRIGHTNESS' : 'DISK_BRIGHTNESS');
          $color = preg_match('/^#[0-9a-fA-F]{6}$/', $ugreenValues[$colorKey]) ? $ugreenValues[$colorKey] : '#ffffff';
          $brightness = max(0, min(255, (int)$ugreenValues[$brightnessKey]));
        ?>
          <span class="nas-led-marker nas-led-<?= $led ?>" data-color-key="<?= $colorKey ?>" data-brightness-key="<?= $brightnessKey ?>" data-brightness="<?= $brightness ?>" style="--led-color: <?= ugreen_pro_escape($color) ?>; --led-brightness: <?= $brightness > 0 ? 1 : 0 ?>" aria-hidden="true"></span>
        <?php endforeach; ?>
        <span class="nas-led-outline nas-led-outline-<?= $tabKey ?>" aria-hidden="true"></span>
      </div>
      <figcaption><strong><?= ugreen_pro_escape($ugreenTab === 'Advanced Settings' ? 'Front-panel LEDs' : $ugreenTab) ?></strong><span><?= ugreen_pro_escape($tabDescriptions[$tabKey]) ?></span><span>Colour preview of settings; not live LED status.</span></figcaption>
    </figure>
    <?php endif; ?>
    <div class="nas-front-controls">
      <?php if ($ugreenNotice !== '' && $submittedTab === $ugreenTab): ?>
        <div class="nas-feedback <?= ugreen_pro_escape($ugreenNoticeClass) ?>" data-action="<?= ugreen_pro_escape(is_string($_POST['ugreen_pro_action'] ?? null) ? $_POST['ugreen_pro_action'] : '') ?>" role="<?= $ugreenNoticeClass === 'error' ? 'alert' : 'status' ?>">
          <i class="fa <?= $ugreenNoticeClass === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle' ?>" aria-hidden="true"></i>
          <span><?= ugreen_pro_escape($ugreenNotice) ?></span>
          <button type="button" class="nas-feedback-close" aria-label="Dismiss message">&times;</button>
        </div>
      <?php endif; ?>
      <?php if ($tabKey === 'power'): ?>
      <section class="nas-live-section nas-state" aria-live="polite" aria-labelledby="nas-power-state-title">
        <h2 class="nas-settings-category" id="nas-power-state-title">Current state</h2>
        <div class="nas-state-grid">
          <div><span class="nas-state-key">LED monitor</span><span class="nas-state-value" data-live="monitor"><?= ugreen_pro_escape($ugreenLive['monitor']) ?></span></div>
          <div><span class="nas-state-key">Night mode</span><span class="nas-state-value" data-state="night"><?= $ugreenSaved['NIGHT_MODE'] === '1' ? (($ugreenState['night'] ?? false) ? 'Active' : 'Inactive') : 'Disabled' ?></span></div>
          <div><span class="nas-state-key">LED driver</span><span class="nas-state-value"><?= ugreen_pro_escape($ugreenControlOff ? 'Not in use' : ($ugreenMissingDriver !== '' ? ($ugreenDirect ? 'Direct access, no driver for ' : 'Missing for kernel ') . $ugreenMissingDriver : 'led-ugreen, kernel ' . php_uname('r'))) ?></span></div>
        </div>
      </section>
      <?php elseif ($tabKey === 'lan'): ?>
      <section class="nas-live-section nas-state" aria-live="polite" aria-labelledby="nas-lan-state-title">
        <h2 class="nas-settings-category" id="nas-lan-state-title">Current state</h2>
        <div class="nas-state-grid">
          <div><span class="nas-state-key">Link</span><span class="nas-state-value" data-state="link"></span></div>
          <div><span class="nas-state-key">Interface</span><span class="nas-state-value" data-state="interface"></span></div>
          <div><span class="nas-state-key">Internet</span><span class="nas-state-value" data-live="lan"><?= ugreen_pro_escape($ugreenLive['lan']) ?></span></div>
          <div><span class="nas-state-key">Last check</span><span class="nas-state-value" data-state="checked" aria-live="off"></span></div>
        </div>
        <p class="nas-state-problem" data-state="problem" hidden></p>
        <div class="nas-state-actions" data-connectivity="<?= ugreen_pro_escape($ugreenSaved['CONNECTIVITY_METHOD']) ?>" hidden>
          <button type="button" class="nas-check-now" data-csrf="<?= ugreen_pro_escape($ugreenCsrf) ?>"<?= $ugreenNoActions ? ' disabled' : '' ?>>Check now</button>
          <span class="nas-check-result" role="status"></span>
        </div>
      </section>
      <?php elseif ($tabKey === 'drives'): ?>
      <form method="post" class="nas-live-section nas-identify" aria-labelledby="nas-bays-title">
        <input type="hidden" name="csrf_token" value="<?= ugreen_pro_escape($ugreenCsrf) ?>">
        <input type="hidden" name="ugreen_pro_group" value="Drives LEDs">
        <input type="hidden" name="ugreen_pro_action" value="identify">
        <h2 class="nas-settings-category" id="nas-bays-title">Drive bays</h2>
        <div class="nas-bays" aria-live="polite">
          <?php for ($bay = 1; $bay <= 4; ++$bay):
            $ugreenBay = $ugreenState['bays'][(string)$bay] ?? ['mode' => 'starting', 'role' => null, 'device' => '', 'port' => null];
            [$ugreenPillText, $ugreenPillClass] = $ugreenBayPills[$ugreenBay['mode']] ?? [$ugreenBay['mode'], 'muted'];
            if (!($ugreenState['running'] ?? false)) [$ugreenPillText, $ugreenPillClass] = [($ugreenState['control_off'] ?? false) ? 'Off' : ($ugreenMissingDriver !== '' ? 'No driver' : 'Stopped'), 'muted'];
          ?>
            <div class="nas-bay" data-bay="<?= $bay ?>">
              <div class="nas-bay-top"><span class="nas-bay-name">Bay <?= $bay ?></span><span class="nas-pill <?= $ugreenPillClass ?>" data-bay-pill><?= ugreen_pro_escape($ugreenPillText) ?></span></div>
              <span class="nas-bay-role" data-bay-role><?= ugreen_pro_escape(($ugreenState['control_off'] ?? false) ? '—' : ($ugreenBay['role'] ?? ($ugreenBay['device'] !== '' ? 'Not in the array' : 'No drive'))) ?></span>
              <span class="nas-bay-state" data-live="bay<?= $bay ?>"><?= ugreen_pro_escape($ugreenLive["bay$bay"]) ?></span>
              <?php
                // Bay colours belong to the Drives LEDs settings form (form attribute) but sit in their bay card.
                $bayKey = "DISK_COLOR_BAY$bay";
                $bayValue = strtolower((string)$ugreenValues[$bayKey]);
                $baySaved = strtolower((string)($ugreenSaved[$bayKey] ?? ''));
                $bayHidden = $ugreenValues['DISK_COLOR_PER_BAY'] !== '1' && !isset($ugreenErrors[$bayKey]);
              ?>
              <div class="nas-bay-colour" data-show-when="DISK_COLOR_PER_BAY=1"<?= $bayHidden ? ' hidden' : '' ?>>
                <span class="nas-bay-colour-label" aria-hidden="true">Colour</span>
                <input id="ugreen-<?= $bayKey ?>" name="<?= $bayKey ?>" type="color" form="ugreen-form-drives" value="<?= ugreen_pro_escape($bayValue) ?>" aria-label="Bay <?= $bay ?> colour"<?= $baySaved !== $bayValue ? ' data-saved-value="' . ugreen_pro_escape($baySaved) . '"' : '' ?> required>
                <span class="nas-color-feedback" role="status" hidden>Black and transparency are unsupported. Previous colour restored.</span>
                <?php if (isset($ugreenErrors[$bayKey])): ?><span class="field-error"><?= ugreen_pro_escape($ugreenErrors[$bayKey]) ?></span><?php endif; ?>
              </div>
              <button type="submit" name="ugreen_pro_bay" value="<?= $bay ?>" aria-label="Identify bay <?= $bay ?>"<?= $ugreenNoActions ? ' disabled' : '' ?>>Identify</button>
            </div>
          <?php endfor; ?>
        </div>
        <p>Identify flashes the bay LED quickly for 30 seconds to locate its drive. Normal indication resumes afterwards. Select a bay to show it in the preview.</p>
      </form>
      <?php endif; ?>
      <form method="post" class="nas-front-form" id="ugreen-form-<?= $tabKey ?>" data-group="<?= ugreen_pro_escape($ugreenTab) ?>">
        <input type="hidden" name="csrf_token" value="<?= ugreen_pro_escape((string)($var['csrf_token'] ?? '')) ?>">
        <input type="hidden" name="ugreen_pro_group" value="<?= ugreen_pro_escape($ugreenTab) ?>">
        <input type="hidden" name="ugreen_pro_groups" value="">
        <?php foreach ($fields as $field):
            [$key, $label, $type, $help] = $field;
            // Rendered in the bay cards above.
            if (preg_match('/^DISK_COLOR_BAY[1-4]$/', $key)) continue;
            $value = (string)($ugreenValues[$key] ?? '');
            if (str_ends_with($key, '_BRIGHTNESS') && $ugreenValues['BRIGHTNESS_MODE'] === 'percent') {
                $type = 'select';
                $value = ugreen_pro_round_brightness($value);
                $field[4] = ugreen_pro_brightness_options();
            }
            if ($key === 'NETWORK_INTERFACE') $field[4] = ugreen_pro_network_interface_options($value);
            // After a rejected Apply the form shows the submitted values; settings.js
            // compares edits with the saved value, so unsaved tabs stay marked.
            $savedValue = (string)($ugreenSaved[$key] ?? '');
            if ($type === 'select' && str_ends_with($key, '_BRIGHTNESS')) $savedValue = ugreen_pro_round_brightness($savedValue);
            if ($type === 'color') [$savedValue, $value] = [strtolower($savedValue), strtolower($value)];
            $savedAttribute = $savedValue !== $value ? ' data-saved-value="' . ugreen_pro_escape($savedValue) . '"' : '';
            // Rows for another choice start hidden, as settings.js keeps them; a rejected value stays visible.
            $hiddenRow = false;
            if (isset($ugreenShowWhen[$key])) {
                [$showKey, $showValues] = explode('=', $ugreenShowWhen[$key], 2);
                $hiddenRow = !in_array((string)($ugreenValues[$showKey] ?? ''), explode(',', $showValues), true) && !isset($ugreenErrors[$key]);
            }
        ?>
          <?php if ($tabKey === 'advanced' && $key === 'DISK_ATA_PORTS'): ?>
            <section class="nas-collapsible" aria-labelledby="nas-mapping-title">
            <div class="nas-collapsible-header">
              <h2 class="nas-settings-category" id="nas-mapping-title">Optional drive-bay mapping (advanced users)</h2>
              <button type="button" class="nas-collapsible-toggle" aria-controls="nas-mapping-content" aria-expanded="<?= $ugreenMappingOpen ? 'true' : 'false' ?>"><?= $ugreenMappingOpen ? 'Hide' : 'Show' ?></button>
            </div>
            <div class="nas-collapsible-content" id="nas-mapping-content"<?= $ugreenMappingOpen ? '' : ' style="display:none"' ?>>
              <div class="nas-mapping-guide">
                <p>The plugin monitors ATA ports 1 2 3 4, which match the four bays of the DXP4800 Pro. Empty bays remain off; added drives are detected within approximately 15 seconds. Change the mapping only for troubleshooting or to disable a bay.</p>
                <p>To check the mapping, open the Unraid terminal and run:</p>
                <pre><code>/usr/local/sbin/ugreen-pro-leds detect</code></pre>
                <p>Confirm which ATA port belongs to each physical bay, then enter the ports in bay order below and select Apply. Detection alone does not confirm physical bay order. Enter 0 for any bay to leave disabled.</p>
                <a href="https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs#drive-bay-mapping" target="_blank" rel="noopener noreferrer">Read the drive-bay mapping guide <i class="fa fa-external-link" aria-hidden="true"></i></a>
              </div>
          <?php elseif (isset($categoryStarts[$key])): ?>
            <h2 class="nas-settings-category"><?= ugreen_pro_escape($categoryStarts[$key]) ?></h2>
          <?php endif; ?>
          <dl class="field"<?php if (in_array($key, $ugreenNightFields, true)): ?> data-night-field<?= $ugreenValues['NIGHT_MODE'] === '1' ? '' : ' hidden' ?><?php endif; ?><?php if (isset($ugreenShowWhen[$key])): ?> data-show-when="<?= ugreen_pro_escape($ugreenShowWhen[$key]) ?>"<?= $hiddenRow ? ' hidden' : '' ?><?php endif; ?><?php if (isset($ugreenNewFeatures[$key])): ?> data-new-feature="<?= ugreen_pro_escape($ugreenNewFeatures[$key]) ?>"<?php endif; ?>>
            <dt><button type="button" class="nas-help-toggle" id="ugreen-label-<?= ugreen_pro_escape($key) ?>" aria-controls="ugreen-help-<?= ugreen_pro_escape($key) ?>" aria-expanded="false"><?= ugreen_pro_escape($label) ?></button></dt>
            <dd>
            <?php if ($type === 'select'): ?>
              <select id="ugreen-<?= ugreen_pro_escape($key) ?>" name="<?= ugreen_pro_escape($key) ?>" aria-labelledby="ugreen-label-<?= ugreen_pro_escape($key) ?>" aria-describedby="ugreen-help-<?= ugreen_pro_escape($key) ?>"<?= $savedAttribute ?>>
                <?php foreach ($field[4] as $optionValue => $optionLabel): ?>
                  <option value="<?= ugreen_pro_escape((string)$optionValue) ?>" <?= $value === (string)$optionValue ? 'selected' : '' ?>><?= ugreen_pro_escape($optionLabel) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input id="ugreen-<?= ugreen_pro_escape($key) ?>" name="<?= ugreen_pro_escape($key) ?>" aria-labelledby="ugreen-label-<?= ugreen_pro_escape($key) ?>" aria-describedby="ugreen-help-<?= ugreen_pro_escape($key) ?>"
                     type="<?= ugreen_pro_escape($type) ?>" value="<?= ugreen_pro_escape($value) ?>"<?= $savedAttribute ?>
                     <?php if ($type === 'number'): ?>min="<?= ugreen_pro_escape((string)$field[4]) ?>" max="<?= ugreen_pro_escape((string)$field[5]) ?>" step="<?= ugreen_pro_escape((string)($field[6] ?? 1)) ?>"<?php endif; ?> required>
            <?php endif; ?>
            <?php if ($type === 'color'): ?>
              <span class="nas-color-feedback" role="status" hidden>Black and transparency are unsupported. Previous colour restored; use brightness 0 to turn the LED off.</span>
            <?php endif; ?>
            <?php if (isset($ugreenErrors[$key])): ?><span class="field-error"><?= ugreen_pro_escape($ugreenErrors[$key]) ?></span><?php endif; ?>
            </dd>
          </dl>
          <blockquote class="inline_help nas-inline-help" id="ugreen-help-<?= ugreen_pro_escape($key) ?>" style="display:none"><?= ugreen_pro_escape($help) ?></blockquote>
          <?php if ($key === 'NIGHT_MODE'): ?>
            <div class="nas-night-summary" data-night-summary hidden>
              <p data-night-text></p>
              <div class="nas-night-timeline" aria-hidden="true"><span class="nas-night-segment"></span><span class="nas-night-segment"></span><span class="nas-night-now"></span></div>
              <div class="nas-night-ticks" aria-hidden="true"><span>00</span><span>06</span><span>12</span><span>18</span><span>24</span></div>
            </div>
          <?php endif; ?>
          <?php if ($tabKey === 'advanced' && $key === 'DISK_ATA_PORTS'): ?>
            </div>
            </section>
          <?php endif; ?>
        <?php endforeach; ?>

        <div class="actions">
          <button type="submit" name="ugreen_pro_action" value="save">Apply</button>
          <button type="button" class="nas-front-done" onclick="location.href='/Settings'">Done</button>
          <button type="submit" name="ugreen_pro_action" value="reset" formnovalidate onclick="return confirm('Restore defaults for this tab? Unsaved changes in other tabs are discarded.')">Restore tab defaults</button>
        </div>
      </form>
      <?php if ($tabKey === 'advanced'): ?>
      <section class="nas-collapsible nas-troubleshooting" aria-labelledby="nas-troubleshooting-title">
        <div class="nas-collapsible-header">
          <h2 class="nas-settings-category" id="nas-troubleshooting-title">Troubleshooting</h2>
          <button type="button" class="nas-collapsible-toggle" aria-controls="nas-troubleshooting-content" aria-expanded="false">Show</button>
        </div>
        <div class="nas-collapsible-content" id="nas-troubleshooting-content" style="display:none">
        <form method="post" class="nas-troubleshooting-actions">
          <input type="hidden" name="csrf_token" value="<?= ugreen_pro_escape((string)($var['csrf_token'] ?? '')) ?>">
          <input type="hidden" name="ugreen_pro_group" value="Advanced Settings">
          <button type="submit" name="ugreen_pro_action" value="restart"<?= $ugreenControlOff ? ' disabled' : '' ?>>Restart monitor</button>
          <button type="submit" formaction="/plugins/UGREEN-DXP4800Pro-LEDs/diagnostics.php">Download diagnostics</button>
        </form>
        <p>Restart monitor stops and starts the LED monitor with the saved settings. Download diagnostics saves a text report for support requests: plugin, Unraid and kernel versions, drive detection, current state, settings and the last 200 log lines. The report contains no drive serial numbers or MAC addresses.</p>
        </div>
      </section>
      <?php endif; ?>
    </div>
  </div>
</div>

<script src="/plugins/UGREEN-DXP4800Pro-LEDs/settings.js?v=<?= substr(hash_file('sha256', __DIR__ . '/settings.js'), 0, 12) ?>"></script>
