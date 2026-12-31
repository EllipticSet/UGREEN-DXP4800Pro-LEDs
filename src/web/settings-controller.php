<?php
// SPDX-License-Identifier: MIT
require_once __DIR__ . '/settings-lib.php';
require_once __DIR__ . '/settings-recovery.php';
function ugreen_pro_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ugreen_pro_restart_monitor(?callable $command = null, ?callable $pause = null): bool
{
    $command ??= static function (string $cmd): int {
        exec($cmd . ' 2>&1', $output, $status);
        return $status;
    };
    $pause ??= static function (): void { sleep(1); };
    if ($command('/usr/local/sbin/ugreen-pro-leds stop') !== 0) {
        return false;
    }
    if ($command('flock -w 10 /run/ugreen-pro-leds.lock true') !== 0) {
        return false;
    }
    if ($command('/usr/local/sbin/ugreen-pro-leds start') !== 0) {
        return false;
    }
    for ($attempt = 0; $attempt < 3; ++$attempt) {
        $pause();
        // Status 3: LED control is off, so start only set the LEDs and no monitor runs.
        if (in_array($command('/usr/local/sbin/ugreen-pro-leds status'), [0, 3], true)) {
            return true;
        }
    }
    return false;
}

function ugreen_pro_identify_bay(int $bay, ?callable $command = null): bool
{
    $command ??= static function (string $cmd): int {
        exec($cmd . ' 2>&1', $output, $status);
        return $status;
    };
    return $bay >= 1 && $bay <= 4 && $command("/usr/local/sbin/ugreen-pro-leds identify $bay") === 0;
}

// Running kernel when the installed plugin has no LED driver for it, otherwise ''.
// The monitor then uses direct LED access; it stays stopped when that fails too.
function ugreen_pro_missing_driver_kernel(string $moduleRoot = '/usr/local/lib/ugreen-pro-leds', ?string $kernel = null): string
{
    $kernel ??= php_uname('r');
    if (!is_dir($moduleRoot)) return '';
    return is_file("$moduleRoot/$kernel/led-ugreen.ko") ? '' : $kernel;
}

// Read the state the LED monitor publishes in /run; nothing here touches the hardware.
function ugreen_pro_live_status(string $statusDir = '/run/ugreen-pro-leds.status', string $runDir = '/run', ?string $missingDriver = null): array
{
    $pid = trim((string)@file_get_contents("$runDir/ugreen-pro-leds.pid"));
    $running = is_file("$runDir/ugreen-pro-leds.ready") && preg_match('/^\d+$/', $pid) && is_dir("/proc/$pid");
    // Written by the monitor command while LED control is off.
    $status = ['running' => $running, 'control_off' => is_file("$runDir/ugreen-pro-leds.control-off"), 'missing_driver' => $missingDriver ?? ugreen_pro_missing_driver_kernel(),
        'controller' => '', 'night' => false, 'network' => [], 'bays' => []];
    if (!$running) return $status;
    $status['controller'] = trim((string)@file_get_contents("$statusDir/controller"));
    $status['night'] = trim((string)@file_get_contents("$statusDir/night")) === '1';
    foreach (preg_split('/\n/', (string)@file_get_contents("$statusDir/network")) as $line) {
        if (preg_match('/^(mode|interface|problem|checked|request)=(.*)$/', $line, $parts)) $status['network'][$parts[1]] = $parts[2];
    }
    foreach (preg_split('/\n/', (string)@file_get_contents("$statusDir/bays")) as $line) {
        if (preg_match('/^bay=([1-4]) port=(\d+) device=(\S*) mode=([a-z]+)$/', $line, $parts)) {
            $status['bays'][(int)$parts[1]] = ['port' => $parts[2], 'device' => $parts[3], 'mode' => $parts[4]];
        }
    }
    return $status;
}

// Plain-text labels keyed by data-live element; escaped by the page and set as text by settings.js.
function ugreen_pro_live_labels(array $status): array
{
    if (!$status['running'] && ($status['control_off'] ?? false)) {
        $off = ['monitor' => 'LED control is off', 'lan' => 'LED control is off'];
        for ($bay = 1; $bay <= 4; ++$bay) $off["bay$bay"] = 'LED control is off';
        return $off;
    }
    if (!$status['running'] && ($status['missing_driver'] ?? '') !== '') {
        $missing = ['monitor' => "LED monitor not started: no LED driver for kernel {$status['missing_driver']} and direct LED access failed. Update the plugin on the Plugins page.",
            'lan' => 'LED driver missing'];
        for ($bay = 1; $bay <= 4; ++$bay) $missing["bay$bay"] = 'LED driver missing';
        return $missing;
    }
    if (!$status['running']) {
        $stopped = ['monitor' => 'LED monitor stopped. Apply restarts it; see /var/log/ugreen-pro-leds.log for details.',
            'lan' => 'LED monitor stopped'];
        for ($bay = 1; $bay <= 4; ++$bay) $stopped["bay$bay"] = 'monitor stopped';
        return $stopped;
    }
    $night = $status['night'] ?? false;
    $labels = ['monitor' => 'LED monitor running' . ($status['controller'] !== '' ? ", controller {$status['controller']}" : '') .
        (($status['missing_driver'] ?? '') !== '' ? ', direct LED access' : '') .
        ($night ? ', night mode active' : '')];
    $network = $status['network'];
    $interface = ($network['interface'] ?? '') !== '' ? $network['interface'] : 'no interface';
    $labels['lan'] = match ($network['mode'] ?? '') {
        'online' => "Internet available on $interface",
        'offline' => "Internet unavailable on $interface",
        'down' => "No link on $interface",
        'off' => 'Off (brightness 0)',
        default => 'Starting',
    };
    if (($network['problem'] ?? '') !== '') $labels['lan'] .= '. ' . rtrim($network['problem'], '.');
    if ($night && ($network['mode'] ?? '') !== 'off') $labels['lan'] .= '. Night mode active';
    $modes = ['active' => 'active', 'standby' => 'standby', 'failed' => 'warning', 'off' => $night ? 'off (night mode)' : 'off',
        'empty' => 'empty', 'disabled' => 'disabled', 'identify' => 'identifying'];
    for ($bay = 1; $bay <= 4; ++$bay) {
        $info = $status['bays'][$bay] ?? null;
        if ($info === null) {
            $labels["bay$bay"] = 'starting';
            continue;
        }
        $parts = $info['port'] !== '0' ? ["ATA {$info['port']}"] : [];
        if ($info['device'] !== '') $parts[] = $info['device'];
        $parts[] = $modes[$info['mode']] ?? $info['mode'];
        $labels["bay$bay"] = implode(' · ', $parts);
    }
    return $labels;
}

// Unraid device name -> role label ("Parity", "Disk 1", "Cache 2"), from disks.ini.
// Serial numbers and other identifiers in the file are not returned.
function ugreen_pro_disk_roles(string $disksIni = '/var/local/emhttp/disks.ini'): array
{
    $roles = [];
    foreach (@parse_ini_file($disksIni, true, INI_SCANNER_RAW) ?: [] as $disk) {
        if (!is_array($disk)) continue;
        $name = (string)($disk['name'] ?? '');
        $device = (string)($disk['device'] ?? '');
        if (!preg_match('/^sd[a-z]{1,3}$/', $device) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,39}$/', $name)) continue;
        $roles[$device] = preg_match('/^(.*?[A-Za-z_-])(\d+)$/', $name, $parts) ? ucfirst($parts[1]) . ' ' . $parts[2] : ucfirst($name);
    }
    return $roles;
}

// Carrier and speed (Mb/s) of an interface. Bridges, bonds and VLANs without
// their own speed report the fastest linked lower interface.
function ugreen_pro_link_info(string $iface, string $sysNet = '/sys/class/net', int $depth = 0): array
{
    $info = ['carrier' => null, 'speed' => null];
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,14}$/', $iface) || !is_dir("$sysNet/$iface")) return $info;
    $carrier = trim((string)@file_get_contents("$sysNet/$iface/carrier"));
    if ($carrier !== '') $info['carrier'] = $carrier === '1';
    $speed = (int)trim((string)@file_get_contents("$sysNet/$iface/speed"));
    if ($speed > 0 && $speed < 1000000) {
        $info['speed'] = $speed;
    } elseif ($depth < 3) {
        foreach (glob("$sysNet/$iface/lower_*") ?: [] as $lower) {
            $sub = ugreen_pro_link_info(substr(basename($lower), 6), $sysNet, $depth + 1);
            if ($sub['carrier'] === true && $sub['speed'] !== null && $sub['speed'] > (int)$info['speed']) $info['speed'] = $sub['speed'];
        }
    }
    return $info;
}

// Machine-readable live state for the settings page. Values are plain data;
// the page renders them as text.
function ugreen_pro_live_state(array $status, string $disksIni = '/var/local/emhttp/disks.ini', string $sysNet = '/sys/class/net'): array
{
    $state = ['running' => $status['running'], 'control_off' => $status['control_off'] ?? false, 'missing_driver' => $status['missing_driver'] ?? '',
        'controller' => $status['controller'] ?? '', 'night' => $status['night'] ?? false, 'network' => null, 'bays' => []];
    if (!$status['running']) return $state;
    $network = $status['network'] ?? [];
    $interface = (string)($network['interface'] ?? '');
    $checked = (string)($network['checked'] ?? '');
    $state['network'] = ['mode' => (string)($network['mode'] ?? ''), 'interface' => $interface, 'problem' => (string)($network['problem'] ?? ''),
        'checked' => preg_match('/^\d{1,12}$/', $checked) ? (int)$checked : null,
        // ID of the last Check now request that a completed check answered.
        'request' => preg_match('/^\d{1,20}$/', (string)($network['request'] ?? '')) ? (string)$network['request'] : null] + ugreen_pro_link_info($interface, $sysNet);
    $roles = ugreen_pro_disk_roles($disksIni);
    for ($bay = 1; $bay <= 4; ++$bay) {
        $info = $status['bays'][$bay] ?? null;
        $state['bays'][(string)$bay] = $info === null ? ['port' => null, 'device' => '', 'mode' => 'starting', 'role' => null] :
            ['port' => (int)$info['port'], 'device' => $info['device'], 'mode' => $info['mode'], 'role' => $roles[$info['device']] ?? null];
    }
    return $state;
}

function ugreen_pro_settings_state(): array
{
    static $state = null;
    if ($state !== null) return $state;
    $ugreenGroups = ugreen_pro_groups();
    $ugreenSettingsPath = UGREEN_PRO_SETTINGS_FILE;
    $ugreenValues = ugreen_pro_read_settings($ugreenSettingsPath);
    $ugreenErrors = [];
    $ugreenNotice = '';
    $ugreenNoticeClass = '';

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' &&
        isset($_POST['ugreen_pro_action'])) {
        // Unraid local_prepend.php validates POST tokens and then unsets them.
        // A second comparison against $_POST would reject every validated request.
        // Fail closed if the native CSRF guard is not loaded in this environment.
        if (!function_exists('csrf_terminate')) {
            http_response_code(403);
            $ugreenNotice = 'Native Unraid request protection is unavailable.';
            $ugreenNoticeClass = 'error';
            return $state = compact('ugreenValues', 'ugreenErrors', 'ugreenNotice', 'ugreenNoticeClass');
        }
        $action = $_POST['ugreen_pro_action'];
        $submittedGroup = $_POST['ugreen_pro_group'] ?? '';
        $missingDriver = ugreen_pro_missing_driver_kernel();
        // Without a driver, the monitor runs only while direct LED access works.
        $controlOff = $ugreenValues['LED_CONTROL'] === '0';
        $unreachable = $missingDriver !== '' && !ugreen_pro_live_status(missingDriver: $missingDriver)['running'];
        $noControl = !$controlOff && $unreachable;
        if ($controlOff && in_array($action, ['identify', 'restart'], true)) {
            $ugreenNotice = 'LED control is off. Enable it in Advanced Settings to use this function.';
            $ugreenNoticeClass = 'error';
            return $state = compact('ugreenValues', 'ugreenErrors', 'ugreenNotice', 'ugreenNoticeClass');
        }
        if ($noControl && $action === 'identify') {
            $ugreenNotice = "LED control is unavailable: no LED driver for kernel $missingDriver and direct LED access is not running. Update the plugin on the Plugins page.";
            $ugreenNoticeClass = 'error';
            return $state = compact('ugreenValues', 'ugreenErrors', 'ugreenNotice', 'ugreenNoticeClass');
        }
        if ($action === 'identify') {
            $bay = $_POST['ugreen_pro_bay'] ?? '';
            if (is_string($bay) && preg_match('/^[1-4]$/', $bay) && ugreen_pro_identify_bay((int)$bay)) {
                $ugreenNotice = "Drive bay $bay LED flashes for 30 seconds.";
                $ugreenNoticeClass = 'success';
            } else {
                $ugreenNotice = 'Drive bay identification failed. Check that the LED monitor is running.';
                $ugreenNoticeClass = 'error';
            }
            return $state = compact('ugreenValues', 'ugreenErrors', 'ugreenNotice', 'ugreenNoticeClass');
        }
        if ($action === 'restart') {
            if (ugreen_pro_restart_monitor()) {
                $ugreenNotice = 'LED monitor restarted with the saved settings.';
                $ugreenNoticeClass = 'success';
            } else {
                $ugreenNotice = 'LED monitor could not restart; see /var/log/ugreen-pro-leds.log for details.';
                $ugreenNoticeClass = 'error';
            }
            return $state = compact('ugreenValues', 'ugreenErrors', 'ugreenNotice', 'ugreenNoticeClass');
        }
        $saveGroups = in_array($action, ['save', 'reset'], true) ?
            ugreen_pro_requested_groups($submittedGroup, $action === 'save' ? ($_POST['ugreen_pro_groups'] ?? '') : '') : [];
        if (!$saveGroups) {
            http_response_code(400);
            $ugreenNotice = 'Please correct the highlighted settings.';
            $ugreenNoticeClass = 'error';
            return $state = compact('ugreenValues', 'ugreenErrors', 'ugreenNotice', 'ugreenNoticeClass');
        }
        $savedValues = $ugreenValues;
        $candidate = $ugreenValues;
        foreach ($saveGroups as $saveGroup) $candidate = ugreen_pro_tab_candidate($candidate, $_POST, $saveGroup, $action === 'reset');
        [$ugreenValues, $ugreenErrors] = ugreen_pro_validate($candidate);
        $savedText = count($saveGroups) > 1 ?
            'Settings saved for ' . implode(', ', array_slice($saveGroups, 0, -1)) . ' and ' . end($saveGroups) : 'Settings saved';
        if (!$ugreenErrors) {
            $previous = is_file($ugreenSettingsPath) ? file_get_contents($ugreenSettingsPath) : null;
            if ($previous === false) {
                $ugreenNotice = 'Could not read the previous settings; no changes were made.';
                $ugreenNoticeClass = 'error';
            } elseif (!ugreen_pro_write_atomic($ugreenSettingsPath, ugreen_pro_render_settings($ugreenValues))) {
                $ugreenNotice = 'Could not save settings to the Unraid boot device.';
                $ugreenNoticeClass = 'error';
            } elseif ($noControl && $ugreenValues['LED_CONTROL'] !== '0') {
                // Direct LED access does not run either; keep the settings for the plugin update that adds the driver.
                $ugreenNotice = ($action === 'reset' ? 'Defaults restored for this tab.' : "$savedText.") .
                    " They take effect after a plugin update provides the LED driver for kernel $missingDriver.";
                $ugreenNoticeClass = 'success';
            } elseif (($changed = array_keys(array_diff_assoc($ugreenValues, $savedValues))) && !array_diff($changed, ugreen_pro_page_only_keys())) {
                // Only LED Settings itself uses these values; the monitor keeps running.
                $ugreenNotice = $action === 'reset' ? 'Defaults restored for this tab.' : "$savedText.";
                $ugreenNoticeClass = 'success';
            } elseif (ugreen_pro_restart_monitor()) {
                if ($ugreenValues['LED_CONTROL'] === '0') $ugreenNotice = ($action === 'reset' ? 'Defaults restored for this tab.' : "$savedText.") .
                    ($controlOff ? ' LED control is off: only the Power LED uses them now.' : ' LED control is off: Power stays on; the LAN and drive LEDs are off.');
                else $ugreenNotice = $action === 'reset' ? 'Defaults restored for this tab and LED monitor restarted.' :
                    (count($saveGroups) > 1 ? "$savedText. LED monitor restarted." : 'Settings saved and LED monitor restarted.');
                $ugreenNoticeClass = 'success';
            } elseif ($unreachable) {
                // Neither a driver nor direct LED access worked before, so the previous settings
                // could not be applied either: keep the choice for a restart or plugin update.
                $ugreenNotice = ($action === 'reset' ? 'Defaults restored for this tab.' : "$savedText.") .
                    ($ugreenValues['LED_CONTROL'] === '0' ? ' LED control is off, but the LEDs could not be changed; see /var/log/ugreen-pro-leds.log.' :
                    " They take effect after a plugin update provides the LED driver for kernel $missingDriver.");
                $ugreenNoticeClass = 'success';
            } else {
                $recovery = ugreen_pro_recover_settings(
                    $ugreenSettingsPath, $previous, 'ugreen_pro_restart_monitor'
                );
                $ugreenValues = ugreen_pro_read_settings($ugreenSettingsPath);
                $ugreenNotice = ugreen_pro_recovery_notice($recovery, $controlOff || in_array('LED_CONTROL', $changed, true));
                $ugreenNoticeClass = 'error';
            }
        } else {
            $errorTabs = ugreen_pro_error_groups($ugreenErrors);
            $ugreenNotice = $errorTabs === [$submittedGroup] ? 'Please correct the highlighted settings.' :
                'Please correct the highlighted settings in ' . implode(', ', $errorTabs) . '.';
            $ugreenNoticeClass = 'error';
        }
    }


    return $state = compact('ugreenValues', 'ugreenErrors', 'ugreenNotice', 'ugreenNoticeClass');
}

function ugreen_pro_groups(): array
{
    $ugreenGroups = [
        'Power LED' => [
            ['POWER_COLOR', 'Running colour', 'color', 'Running and shutdown colour (500 ms on/off). Default: white. Edits preview immediately; Apply updates the physical LED.'],
            ['POWER_BRIGHTNESS', 'Brightness', 'number', 'Default: 70%. Percentage: 10% steps. Raw (Advanced Settings): 0–255. Zero = off.', 0, 255],
        ],
        'LAN LED' => [
            ['NETWORK_COLOR_ONLINE', 'Internet available colour', 'color', 'Used when linked and the connectivity check succeeds. Default: white; traffic flashes. Gateway checks local reachability only. Edits preview immediately; Apply updates the LED.'],
            ['NETWORK_COLOR_OFFLINE', 'Internet unavailable colour', 'color', 'Used when link/checks fail; HTTPS requires both endpoints to fail. Default: orange. Editing it shows Internet unavailable in the preview for 5 seconds; Apply saves settings.'],
            ['NETWORK_BRIGHTNESS', 'Brightness', 'number', 'Default: 70%. Percentage: 10% steps. Raw (Advanced Settings): 0–255. Zero = off.', 0, 255],
            ['NETWORK_INTERFACE', 'Network interface', 'select', 'Interface for traffic and connectivity checks. Default: Auto follows the first IPv4 default-route interface, usually br0, or the IPv6 one on IPv6-only networks, and shows the interface currently selected. Detected bridges, bonds, VLANs and physical ports are listed with their link state. Apply restarts monitoring.',
                ['auto' => 'Auto']],
        ],
        'Drives LEDs' => [
            ['DISK_COLOR_PER_BAY', 'Colour per bay', 'select', 'Disabled (default): all four bays use Healthy drive colour. Enabled: each bay uses its own healthy colour, chosen in its card under Drive bays, for example to tell parity and data drives apart. The SMART failure colour stays shared. Apply activates changes.',
                ['0' => 'Disabled', '1' => 'Enabled']],
            ['DISK_COLOR', 'Healthy drive colour', 'color', 'Activity and standby colour. Default: white. Activity style controls idle lighting; Standby breathing controls sleeping drives. Initially empty bays stay off. The image previews all four LEDs; Apply updates them.'],
            ['DISK_COLOR_BAY1', 'Bay 1 colour', 'color', 'Activity, standby and Identify colour of bay 1 while Colour per bay is enabled, set in the bay card. Default: white. Editing it selects bay 1 in the preview; Apply updates the LED.'],
            ['DISK_COLOR_BAY2', 'Bay 2 colour', 'color', 'Activity, standby and Identify colour of bay 2 while Colour per bay is enabled, set in the bay card. Default: white. Editing it selects bay 2 in the preview; Apply updates the LED.'],
            ['DISK_COLOR_BAY3', 'Bay 3 colour', 'color', 'Activity, standby and Identify colour of bay 3 while Colour per bay is enabled, set in the bay card. Default: white. Editing it selects bay 3 in the preview; Apply updates the LED.'],
            ['DISK_COLOR_BAY4', 'Bay 4 colour', 'color', 'Activity, standby and Identify colour of bay 4 while Colour per bay is enabled, set in the bay card. Default: white. Editing it selects bay 4 in the preview; Apply updates the LED.'],
            ['DISK_COLOR_FAILED', 'SMART failure colour', 'color', 'Warning for explicit SMART failure, a drive disabled by Unraid (red status), pending or uncorrectable sectors (see Sector warnings) or disappearance of a detected drive, including intentional removal; Apply clears a removal warning. Default: orange; flashes 500 ms on/off. Failed queries alone are not failures. Editing it flashes the selected bay in the preview for 5 seconds; Apply saves settings.'],
            ['DISK_BRIGHTNESS', 'Brightness', 'number', 'Default: 70%. Percentage: 10% steps. Raw (Advanced Settings): 0–255. Zero = off.', 0, 255],
            ['DISK_STANDBY_BREATHING', 'Standby breathing', 'select', 'Enabled (default): sleeping drives breathe in the healthy colour, with 1 s fade in/out. Disabled: follows Activity style, dark or solid when idle, with I/O pulses. Zero brightness turns LEDs off; failure warnings are unchanged. Apply activates changes.',
                ['1' => 'Enabled', '0' => 'Disabled']],
            ['DISK_SECTOR_WARNINGS', 'Sector warnings', 'select', 'Enabled (default): pending or offline-uncorrectable sectors (SMART attributes 197 and 198) show the SMART failure colour. Disabled: only overall SMART failure, a drive disabled by Unraid or drive disappearance warn. Checked with SMART refresh; sleeping drives are not woken. Apply activates changes.',
                ['1' => 'Enabled', '0' => 'Disabled']],
            ['DISK_ACTIVITY_STYLE', 'Activity style', 'select', 'Dark when idle (default) pulses on for I/O; Solid when idle pulses off. Both use the healthy colour and Activity pulse duration. Enabled standby breathing and failure flashing override this style.',
                ['solid' => 'Solid when idle, brief off pulse for I/O', 'dark' => 'Dark when idle, brief on pulse for I/O']],
            ['DISK_PULSE_MS', 'Activity pulse (milliseconds)', 'number', 'I/O pulse: 30–1000 ms; default: 80. Dark style pulses on; Solid pulses off. Longer pulses are more visible. Poll interval controls sampling; standby/failure timing is separate.', 30, 1000],
        ],
        'Advanced Settings' => [
            ['PREVIEW_LIVE_DEFAULT', 'Live state by default', 'select', 'Enabled (default): LED Settings opens with Live state, the LEDs as reported by the running monitor. Disabled: it opens with Settings preview. Either view can be selected above the image, and editing a setting switches to Settings preview. Saving only this setting does not restart the LED monitor.',
                ['1' => 'Enabled', '0' => 'Disabled']],
            ['BRIGHTNESS_MODE', 'Brightness display', 'select', 'Percentage rounds to 10% steps; Raw preserves exact 0–255 values. Zero turns LEDs off.', ['percent' => 'Percentage (0–100%)', 'raw' => 'Raw (0–255)']],
            ['NIGHT_MODE', 'Night mode', 'select', 'Enabled: lowers LED brightness from Night start to Night end, in the Unraid time zone. Default: disabled. Shutdown indication and Identify are unchanged. Apply activates changes.',
                ['0' => 'Disabled', '1' => 'Enabled']],
            ['NIGHT_START', 'Night start', 'time', 'Start of night mode; default: 23:00. The period may cross midnight. The time format follows the browser.'],
            ['NIGHT_END', 'Night end', 'time', 'End of night mode; default: 07:00. Must differ from Night start.'],
            ['NIGHT_BRIGHTNESS', 'Night brightness', 'number', 'Maximum brightness during night mode; default: 20%. LEDs set lower keep their level. Zero turns the LEDs off. Percentage: 10% steps; Raw: 0–255.', 0, 255],
            ['NIGHT_KEEP_WARNINGS', 'Warnings at night', 'select', 'Normal brightness (default): Internet unavailable and drive warnings keep their configured brightness at night. Night brightness: warnings follow Night brightness, so zero hides them until Night end.',
                ['1' => 'Normal brightness', '0' => 'Night brightness']],
            ['CONNECTIVITY_METHOD', 'Connectivity check', 'select', 'HTTPS (default): either endpoint succeeding means available. Gateway ping checks local reachability only, using the IPv4 gateway or, without one, the IPv6 gateway. Always online skips checks. No link means unavailable in every mode. Apply activates changes.',
                ['https' => 'HTTPS', 'gateway' => 'Gateway ping', 'none' => 'Always online when linked']],
            ['CONNECTIVITY_URL', 'Primary check URL', 'url', 'Primary HTTPS endpoint; default: https://unraid.net/. Must accept HEAD requests. Uses selected interface; timeouts: 2 s connection, 5 s total. Failure tries fallback. Other modes ignore it.'],
            ['CONNECTIVITY_FALLBACK_URL', 'Fallback check URL', 'url', 'Backup HTTPS endpoint; default: https://ai.ugreen.com/. Tried only if primary fails. Either succeeding keeps the available colour. Same interface/timeouts; other modes ignore it.'],
            ['CONNECTIVITY_INTERVAL', 'Check interval (seconds)', 'number', 'Check interval: 10–3600 s; default: 60. While the Internet is unavailable, checks repeat every 15 s at most, so recovery shows sooner. Shorter intervals detect changes sooner but send more requests. Link/traffic handling is separate.', 10, 3600],

            ['DISK_ATA_PORTS', 'ATA ports for bays 1–4', 'text', 'ATA ports in left-to-right bay order; default: 1 2 3 4. Zero disables a bay; other ports must be unique. Physical ports, not array disk numbers. See mapping guide; Apply activates changes.'],

            ['LED_CONTROL', 'LED control', 'select', 'Enabled (default): the plugin controls the front-panel LEDs. Disabled: the LED monitor stops and the LED driver is released; Power stays on in its colour, and the LAN and drive LEDs are off, also after updates and restarts. Apply activates changes.',
                ['1' => 'Enabled', '0' => 'Disabled']],
            ['POLL_INTERVAL', 'Poll interval (seconds)', 'number', 'I/O sampling: 0.1–5 s; default: 0.5. Shorter intervals improve responsiveness but increase monitoring work; longer intervals group I/O and delay pulses. Standby/failure timing is unchanged.', 0.1, 5, 0.1],
            ['REFRESH_INTERVAL', 'Drive detection refresh (seconds)', 'number', 'Drive detection: 1–3600 s; default: 15. New drives are monitored automatically; initially empty bays stay off. Disappearance can trigger warnings, including intentional removal.', 1, 3600],
            ['DISK_STATUS_INTERVAL', 'SMART refresh (seconds)', 'number', 'Non-waking standby/SMART rounds: 10–3600 s; default: 60. Standby follows its breathing setting; explicit SMART failure flashes. Failed queries alone are not failures. Individual check durations can delay updates.', 10, 3600],
        ],
    ];
    return $ugreenGroups;
}

// Settings used only by the settings page; saving them alone needs no monitor restart.
function ugreen_pro_page_only_keys(): array
{
    return ['PREVIEW_LIVE_DEFAULT'];
}

// Tabs saved by one Apply: the submitted tab plus, for save, the other tabs
// with unsaved edits listed by settings.js. Unknown names reject the request.
function ugreen_pro_requested_groups($submitted, $extra): array
{
    $groups = ugreen_pro_groups();
    if (!is_string($submitted) || !isset($groups[$submitted]) || !is_string($extra)) return [];
    $requested = [$submitted];
    foreach ($extra === '' ? [] : explode(',', $extra) as $name) {
        if (!isset($groups[$name])) return [];
        $requested[] = $name;
    }
    // Keep the tab order of the page.
    return array_values(array_intersect(array_keys($groups), $requested));
}

function ugreen_pro_error_groups(array $errors): array
{
    $tabs = [];
    foreach (ugreen_pro_groups() as $group => $fields) {
        if (array_intersect(array_column($fields, 0), array_keys($errors))) $tabs[] = $group;
    }
    return $tabs;
}

// Build a complete candidate without accepting fields owned by another tab.
function ugreen_pro_tab_candidate(array $current, array $posted, string $group, bool $reset): array
{
    $fields = ugreen_pro_groups()[$group] ?? null;
    if ($fields === null) throw new InvalidArgumentException('Unknown settings tab.');
    $source = $reset ? ugreen_pro_defaults() : $posted;
    foreach ($fields as $field) $current[$field[0]] = $source[$field[0]] ?? '';
    return $current;
}

// Percentage mode has exactly eleven choices. Legacy values are rounded when
// read in percentage mode; raw mode retains their exact controller values.
function ugreen_pro_brightness_options(): array
{
    $options = [];
    for ($percent = 0; $percent <= 100; $percent += 10) {
        $raw = (string)(int)round($percent * 255 / 100);
        $options[$raw] = $percent === 0 ? '0% (off)' : "$percent%";
    }
    return $options;
}

// Auto first, then detected uplinks in natural order. Container and VM links are omitted.
function ugreen_pro_network_interface_options(string $current, string $sysNet = '/sys/class/net', ?callable $defaultRoute = null): array
{
    $defaultRoute ??= static function (): string {
        exec('PATH=/sbin:/usr/sbin:/bin:/usr/bin ip -o route show default 2>/dev/null', $output);
        // The interface follows "dev"; its position varies with the route type.
        // IPv4 first; an IPv6 default route serves IPv6-only networks.
        if (trim($output[0] ?? '') === '') exec('PATH=/sbin:/usr/sbin:/bin:/usr/bin ip -6 -o route show default 2>/dev/null', $output);
        $words = preg_split('/\s+/', trim($output[0] ?? ''));
        $index = array_search('dev', $words, true);
        return $index === false ? '' : ($words[$index + 1] ?? '');
    };
    $valid = static fn(string $name): bool => (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,14}$/', $name);
    $auto = $defaultRoute();
    $options = ['auto' => $valid($auto) ? "Auto ($auto)" : 'Auto (no default route)'];
    $names = [];
    foreach (glob($sysNet . '/*') ?: [] as $path) {
        $name = basename($path);
        if (!$valid($name) || $name === 'lo' || preg_match('/^(docker|br-|virbr|veth|vnet|vhost|tap|tun|macvtap|shim-)/', $name)) continue;
        if (is_dir("$path/bridge") || is_dir("$path/bonding") || file_exists("$path/device") ||
            file_exists("$path/wireless") || preg_match('/\.\d+$/', $name)) {
            $names[] = $name;
        }
    }
    natsort($names);
    foreach ($names as $name) {
        $carrier = trim((string)@file_get_contents("$sysNet/$name/carrier"));
        $options[$name] = $name . ($carrier === '1' ? ' (link up)' : ' (no link)');
    }
    if ($current !== 'auto' && $valid($current) && !isset($options[$current])) {
        $options[$current] = "$current (not detected)";
    }
    return $options;
}
