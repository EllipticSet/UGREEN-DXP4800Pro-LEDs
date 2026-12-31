<?php
require_once __DIR__ . '/../src/web/settings-controller.php';
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function array_sort_copy(array $values): array { sort($values); return $values; }
$current = ugreen_pro_defaults();
$current['DISK_ATA_PORTS'] = '4 3 2 1';
$current['POWER_COLOR'] = '#123456';
$current['NETWORK_INTERFACE'] = 'eth1';
foreach (ugreen_pro_groups() as $group => $fields) {
    $posted = ugreen_pro_defaults();
    $posted['DISK_ATA_PORTS'] = '1 2 3 4';
    $posted['POWER_COLOR'] = '#abcdef';
    $posted['NETWORK_INTERFACE'] = 'br0';
    $keys = array_column($fields, 0);
    foreach ([false, true] as $reset) {
        $candidate = ugreen_pro_tab_candidate($current, $posted, $group, $reset);
        foreach ($current as $key => $value) {
            if (!in_array($key, $keys, true)) check($candidate[$key] === $value, "Other tab changed: $group / $key");
        }
        [, $errors] = ugreen_pro_validate($candidate);
        check(!$errors, 'Valid tab candidate rejected.');
    }
    [, $errors] = ugreen_pro_validate(ugreen_pro_tab_candidate($current, [], $group, false));
    check((bool)$errors, 'Missing tab fields accepted.');
}
$bad = false;
try { ugreen_pro_tab_candidate($current, [], 'Unknown', false); } catch (InvalidArgumentException $e) { $bad = true; }
check($bad, 'Unknown tab accepted.');
ob_start();
$var = ['csrf_token' => 'preview-token'];
foreach (array_keys(ugreen_pro_groups()) as $ugreenTab) require __DIR__ . '/../src/web/settings.php';
$html = ob_get_clean();
check(!str_contains($html, 'nas-led-test') && !str_contains($html, 'PREVIEW (5s)'), 'Preview scenarios replace the 5-second test buttons.');
check(substr_count($html, 'class="nas-front-figure"') === 3, 'Power, LAN and Drives must render a static preview without JavaScript.');
preg_match('/data-saved="([^"]*)"/', $html, $saved);
$saved = json_decode(html_entity_decode($saved[1] ?? '', ENT_QUOTES), true);
check(is_array($saved) && ($saved['DISK_COLOR'] ?? '') !== '' && !isset($saved['CONNECTIVITY_URL']), 'The preview must carry only saved LED values.');
preg_match('/data-live-state="([^"]*)"/', $html, $liveState);
check(is_array(json_decode(html_entity_decode($liveState[1] ?? '', ENT_QUOTES), true)), 'The preview must carry the initial live state.');
check(substr_count($html, 'class="nas-bay" data-bay=') === 4, 'Bay rows must be addressable from the preview.');
check(substr_count($html, '<form ') === 6, 'Native tab rendering failed.');
check(substr_count($html, 'class="nas-live-section nas-identify"') === 1 && substr_count($html, 'name="ugreen_pro_bay"') === 4, 'Drives tab must offer four identify buttons.');
check(substr_count($html, 'class="nas-live-section nas-state"') === 2 && substr_count($html, 'data-live="monitor"') === 1 && substr_count($html, 'data-live="lan"') === 1, 'Power and LAN tabs must show their current state.');
$powerHtml = explode('<div class="nas-front-settings" data-led-tab="lan">', explode('<div class="nas-front-settings" data-led-tab="power">', $html)[1])[0];
check(strpos($powerHtml, 'id="nas-power-state-title"') < strpos($powerHtml, 'class="nas-front-form"'), 'Power LED current state must precede the settings.');
check(substr_count($html, 'class="nas-check-now"') === 1 && str_contains($html, 'data-csrf="preview-token"'), 'LAN LED must offer Check now with the page token.');
check(substr_count($html, 'data-show-when="CONNECTIVITY_METHOD=https"') === 2 && substr_count($html, 'data-show-when="CONNECTIVITY_METHOD=https,gateway"') === 1, 'Connectivity fields must declare when they apply.');
check(substr_count($html, 'data-night-summary') === 1, 'Advanced Settings must show the night summary.');
check(substr_count($html, 'data-bay-pill') === 4 && substr_count($html, 'data-bay-role') === 4, 'Bay cards must show state and role.');
check(substr_count($html, 'data-live="bay') === 4, 'Drives tab must show the state of four bays.');
check(!str_contains(explode('<div class="nas-front-settings" data-led-tab="advanced">', $html)[1], 'data-live='), 'Advanced Settings must not show live state.');
check(substr_count($html, 'data-color-key=') === 18, 'Each front panel must preview all six LEDs.');
check(substr_count($html, 'class="nas-led-outline nas-led-outline-') === 3, 'Each illustrated tab must have one group outline.');
check(substr_count($html, 'nas-led-outline-drives') === 1, 'Drive LEDs must share one outline.');
check(!str_contains($html, 'is-highlighted'), 'Separate per-drive highlights remain.');
check(substr_count($html, 'name="csrf_token"') === 6, 'Missing form tokens.');
preg_match_all('/id="([^"]+)"/', $html, $matches);
check(count($matches[1]) === count(array_unique($matches[1])), 'Duplicate input IDs.');
check(substr_count($html, '<figure ') === 3, 'Advanced Settings must not render a NAS image.');
check(!str_contains($html, 'First-time setup'), 'Obsolete first-time guide remains.');
check(in_array('DISK_ATA_PORTS', array_column(ugreen_pro_groups()['Advanced Settings'], 0), true), 'Mapping is not in Advanced Settings.');
check(!in_array('DISK_ATA_PORTS', array_column(ugreen_pro_groups()['Drives LEDs'], 0), true), 'Mapping remains in Drives LEDs.');
echo "Per-tab save/reset preserves other tabs and bay mapping; missing fields/unknown tabs rejected; all tabs render once with unique inputs and CSRF tokens.\n";

$advanced = array_column(ugreen_pro_groups()['Advanced Settings'], 0);
$lan = array_column(ugreen_pro_groups()['LAN LED'], 0);
foreach (['CONNECTIVITY_METHOD', 'CONNECTIVITY_URL', 'CONNECTIVITY_FALLBACK_URL', 'CONNECTIVITY_INTERVAL'] as $key) {
    check(in_array($key, $advanced, true) && !in_array($key, $lan, true), 'Connectivity ownership incorrect.');
}
// The four bay colours sit in the bay cards, labelled by their card.
check(substr_count($html, 'class="nas-help-toggle"') === count(ugreen_pro_defaults()) - 4, 'Each field must have click help.');
check(!str_contains($html, '<label for='), 'Setting labels must not activate colour inputs.');
check(!str_contains($html, '<span>UGREEN DXP4800 Pro</span>'), 'Old image caption remains.');

$advancedHtml = explode('<div class="nas-front-settings" data-led-tab="advanced">', $html)[1];
check(substr_count($advancedHtml, 'class="nas-settings-category"') === 7, 'Advanced settings categories are missing.');
check(substr_count($html, '>Colours</h2>') === 2 && substr_count($html, '>Interface</h2>') === 1 && substr_count($html, '>Behaviour</h2>') === 1, 'LAN and Drives sections are missing.');
$order = array_map(fn($text) => strpos($advancedHtml, $text), ['>Preview</h2>', 'name="PREVIEW_LIVE_DEFAULT"', '>Brightness</h2>', '>Night mode</h2>', 'name="NIGHT_MODE"', 'data-night-summary', '>Connectivity</h2>',
    '>Optional drive-bay mapping (advanced users)</h2>', 'name="DISK_ATA_PORTS"', '>Monitoring</h2>', 'name="DISK_STATUS_INTERVAL"',
    '>Troubleshooting</h2>', 'value="restart">Restart monitor</button>', 'formaction="/plugins/UGREEN-DXP4800Pro-LEDs/diagnostics.php">Download diagnostics</button>']);
check(!in_array(false, $order, true) && $order === array_values(array_unique($order)) && $order == array_values(array_sort_copy($order)), 'Advanced Settings sections are out of order.');
check(strpos($advancedHtml, 'class="nas-mapping-guide"') > strpos($advancedHtml, '>Optional drive-bay mapping (advanced users)</h2>') &&
    strpos($advancedHtml, 'class="nas-mapping-guide"') < strpos($advancedHtml, 'name="DISK_ATA_PORTS"'), 'Mapping guide must sit inside the collapsed mapping section.');
check(preg_match('/<button type="button" class="nas-collapsible-toggle" aria-controls="nas-mapping-content" aria-expanded="false">Show<\/button>/', $advancedHtml) === 1, 'Mapping section must start closed.');
check(preg_match('/<button type="button" class="nas-collapsible-toggle" aria-controls="nas-troubleshooting-content" aria-expanded="false">Show<\/button>/', $advancedHtml) === 1, 'Troubleshooting must start closed.');
preg_match('/id="nas-troubleshooting-content" style="display:none">(.*?)<\/section>/s', $advancedHtml, $troubleshooting);
check(isset($troubleshooting[1]) && substr_count($troubleshooting[1], '<form ') === 1 && substr_count($troubleshooting[1], '<button type="submit"') === 2, 'Troubleshooting buttons must share one collapsed form.');
preg_match('/class="nas-collapsible-content" id="nas-mapping-content" style="display:none">(.*?)<\/section>/s', $advancedHtml, $mappingSection);
check(isset($mappingSection[1]) && str_contains($mappingSection[1], 'name="DISK_ATA_PORTS"') && str_contains($mappingSection[1], 'id="ugreen-help-DISK_ATA_PORTS"'), 'Mapping field and help must be inside the collapsed content.');
check(substr_count($advancedHtml, 'data-night-field hidden') === 4, 'Night settings must be hidden while night mode is disabled.');

check(!preg_match('/class="inline_help nas-inline-help"[^>]* hidden/', $html), 'Native animated help must not be blocked by hidden.');
$cardFields = 4;
check(substr_count($html, 'style="display:none"') === count(ugreen_pro_defaults()) - $cardFields + 2, 'Each native help panel must start collapsed.');

check(preg_match_all('/<dl class="field"[ >]/', $html) === count(ugreen_pro_defaults()) - $cardFields, 'Each setting must use the native definition-list structure.');
preg_match_all('/<\/dl>\s*<blockquote class="inline_help nas-inline-help"/', $html, $nativePairs);
check(count($nativePairs[0]) === count(ugreen_pro_defaults()) - $cardFields, 'Native help must immediately follow its definition list.');

// Resource URLs must follow content changes, even when a release version is reused.
foreach (['settings.css', 'settings.js', 'images/nas-front.png'] as $asset) {
    $fingerprint = substr(hash_file('sha256', __DIR__ . '/../src/web/' . $asset), 0, 12);
    check(str_contains($html, $asset . '?v=' . $fingerprint), 'Stale cache key for ' . $asset);
}

check(str_contains($html, 'id="nas-mapping-content" style="display:none"') && str_contains($html, 'id="nas-troubleshooting-content" style="display:none"'), 'Mapping guide must start collapsed before JavaScript runs.');
$version = trim(file_get_contents(__DIR__ . '/../src/web/version.txt'));
check(str_contains($html, 'href="https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/releases/tag/v' . $version . '"'), 'Version must link to its exact release.');

$net = sys_get_temp_dir() . '/ugreen-net-' . getmypid();
foreach (['br0/bridge', 'bond0/bonding', 'eth0/device', 'eth1/device', 'eth10/device', 'br0.10', 'docker0/bridge', 'virbr0/bridge', 'vethabc/device', 'shim-br0', 'lo', 'wg0'] as $entry) mkdir("$net/$entry", 0777, true);
file_put_contents("$net/br0/carrier", "1\n");
file_put_contents("$net/eth1/carrier", "0\n");
try {
    $options = ugreen_pro_network_interface_options('auto', $net, fn() => 'br0');
    check(array_keys($options) === ['auto', 'bond0', 'br0', 'br0.10', 'eth0', 'eth1', 'eth10'], 'Unexpected network interface list.');
    check($options['auto'] === 'Auto (br0)' && $options['br0'] === 'br0 (link up)' && $options['eth1'] === 'eth1 (no link)', 'Interface labels incorrect.');
    check(ugreen_pro_network_interface_options('auto', $net, fn() => '')['auto'] === 'Auto (no default route)', 'Missing default route label incorrect.');
    check(ugreen_pro_network_interface_options('eth5', $net, fn() => 'br0')['eth5'] === 'eth5 (not detected)', 'Saved interface must remain selectable.');
    check(!isset(ugreen_pro_network_interface_options('a;b', $net, fn() => 'x;y')['a;b']), 'Invalid interface names must not be listed.');
} finally {
    exec('rm -rf ' . escapeshellarg($net));
}
check(preg_match('/<select id="ugreen-NETWORK_INTERFACE"[^>]*>\s*<option value="auto" selected>Auto \(/', $html) === 1, 'Network interface must render as a select with Auto first.');
echo "Network interface menu lists Auto first, detected uplinks and retained saved values.\n";

$run = sys_get_temp_dir() . '/ugreen-run-' . getmypid();
mkdir("$run/status", 0777, true);
try {
    $stopped = ugreen_pro_live_labels(ugreen_pro_live_status("$run/status", $run));
    check(str_starts_with($stopped['monitor'], 'LED monitor stopped.') && $stopped['bay2'] === 'monitor stopped', 'Stopped monitor must be reported.');
    file_put_contents("$run/ugreen-pro-leds.pid", getmypid() . "\n");
    file_put_contents("$run/ugreen-pro-leds.ready", 'ready');
    file_put_contents("$run/status/controller", "i2c-0\n");
    file_put_contents("$run/status/network", "mode=offline\ninterface=eth5\nproblem=Network interface eth5 not found; the LAN LED shows Internet unavailable.\n");
    file_put_contents("$run/status/bays", "bay=1 port=1 device=sda mode=active\nbay=2 port=2 device=sdb mode=standby\nbay=3 port=3 device= mode=empty\nbay=4 port=0 device= mode=disabled\nbay=9 port=1 device=<x> mode=active\n");
    $live = ugreen_pro_live_labels(ugreen_pro_live_status("$run/status", $run));
    file_put_contents("$run/status/bays", "bay=1 port=4 device=sdd mode=standby\n");
    check(ugreen_pro_live_labels(ugreen_pro_live_status("$run/status", $run))['bay1'] === 'ATA 4 · sdd · standby', 'Custom mapping must show the mapped ATA port.');
    check(ugreen_pro_live_labels(ugreen_pro_live_status("$run/status", $run))['bay2'] === 'starting', 'Missing bay state must show starting.');
    check($live === [
        'monitor' => 'LED monitor running, controller i2c-0',
        'lan' => 'Internet unavailable on eth5. Network interface eth5 not found; the LAN LED shows Internet unavailable',
        'bay1' => 'ATA 1 · sda · active', 'bay2' => 'ATA 2 · sdb · standby', 'bay3' => 'ATA 3 · empty', 'bay4' => 'disabled',
    ], 'Unexpected live labels: ' . json_encode($live));
    file_put_contents("$run/status/night", "1\n");
    file_put_contents("$run/status/bays", "bay=1 port=1 device=sda mode=off\n");
    $night = ugreen_pro_live_labels(ugreen_pro_live_status("$run/status", $run));
    check($night['monitor'] === 'LED monitor running, controller i2c-0, night mode active', 'Night mode must be shown with the monitor state.');
    check(str_ends_with($night['lan'], '. Night mode active') && $night['bay1'] === 'ATA 1 · sda · off (night mode)', 'Night mode labels incorrect: ' . json_encode($night));
    file_put_contents("$run/status/night", "0\n");
    file_put_contents("$run/status/network", "mode=online\ninterface=br0.10\nproblem=\nchecked=1765130000\nrequest=1765130000123456\n");
    file_put_contents("$run/status/bays", "bay=1 port=1 device=sda mode=active\nbay=2 port=2 device=sdb mode=standby\nbay=3 port=3 device=sdc mode=failed\n");
    file_put_contents("$run/disks.ini", "[\"parity\"]\nname=\"parity\"\ndevice=\"sda\"\nid=\"SERIAL-A\"\n[\"disk1\"]\nname=\"disk1\"\ndevice=\"sdb\"\n" .
        "[\"disk2\"]\nname=\"disk2\"\ndevice=\"\"\n[\"cache2\"]\nname=\"cache2\"\ndevice=\"sdc\"\n[\"bad\"]\nname=\"x;y\"\ndevice=\"sdd\"\n");
    check(ugreen_pro_disk_roles("$run/disks.ini") === ['sda' => 'Parity', 'sdb' => 'Disk 1', 'sdc' => 'Cache 2'], 'Unexpected disk roles.');
    check(ugreen_pro_disk_roles("$run/absent.ini") === [], 'A missing disks.ini must give no roles.');
    $net = "$run/net";
    foreach (['br0.10' => ['1', ''], 'br0' => ['1', '-1'], 'eth0' => ['1', '2500'], 'eth1' => ['0', '10000'], 'eth2' => ['1', '1000']] as $name => [$carrier, $speed]) {
        mkdir("$net/$name", 0777, true);
        file_put_contents("$net/$name/carrier", "$carrier\n");
        if ($speed !== '') file_put_contents("$net/$name/speed", "$speed\n");
    }
    symlink("$net/br0", "$net/br0.10/lower_br0");
    foreach (['eth0', 'eth1', 'eth2'] as $name) symlink("$net/$name", "$net/br0/lower_$name");
    check(ugreen_pro_link_info('br0.10', $net) === ['carrier' => true, 'speed' => 2500], 'A VLAN on a bridge must report the fastest linked port.');
    check(ugreen_pro_link_info('eth1', $net) === ['carrier' => false, 'speed' => 10000], 'A physical port must report its own speed.');
    check(ugreen_pro_link_info('eth9', $net) === ['carrier' => null, 'speed' => null], 'A missing interface has no link data.');
    $state = ugreen_pro_live_state(ugreen_pro_live_status("$run/status", $run), "$run/disks.ini", $net);
    check($state === ['running' => true, 'control_off' => false, 'missing_driver' => '', 'controller' => 'i2c-0', 'night' => false,
        'network' => ['mode' => 'online', 'interface' => 'br0.10', 'problem' => '', 'checked' => 1765130000, 'request' => '1765130000123456', 'carrier' => true, 'speed' => 2500],
        'bays' => ['1' => ['port' => 1, 'device' => 'sda', 'mode' => 'active', 'role' => 'Parity'],
            '2' => ['port' => 2, 'device' => 'sdb', 'mode' => 'standby', 'role' => 'Disk 1'],
            '3' => ['port' => 3, 'device' => 'sdc', 'mode' => 'failed', 'role' => 'Cache 2'],
            '4' => ['port' => null, 'device' => '', 'mode' => 'starting', 'role' => null]]], 'Unexpected live state: ' . json_encode($state));
    check(!str_contains(json_encode($state), 'SERIAL'), 'The live state must not contain serial numbers.');
    unlink("$run/ugreen-pro-leds.ready");
    touch("$run/ugreen-pro-leds.control-off");
    $off = ugreen_pro_live_status("$run/status", $run, '6.18.61-Unraid');
    check(ugreen_pro_live_state($off)['control_off'] === true && array_unique(array_values(ugreen_pro_live_labels($off))) === ['LED control is off'],
        'LED control off must be reported instead of a stopped monitor or missing driver.');
    unlink("$run/ugreen-pro-leds.control-off");
    $stoppedState = ugreen_pro_live_state(ugreen_pro_live_status("$run/status", $run, ''), "$run/disks.ini", $net);
    check($stoppedState['running'] === false && $stoppedState['network'] === null && $stoppedState['bays'] === [], 'A stopped monitor has no network or bay state.');
} finally {
    exec('rm -rf ' . escapeshellarg($run));
}
$modules = sys_get_temp_dir() . '/ugreen-modules-' . getmypid();
mkdir("$modules/6.18.60-Unraid", 0777, true);
try {
    touch("$modules/6.18.60-Unraid/led-ugreen.ko");
    check(ugreen_pro_missing_driver_kernel($modules, '6.18.60-Unraid') === '', 'Packaged driver must not be reported missing.');
    check(ugreen_pro_missing_driver_kernel($modules, '6.18.61-Unraid') === '6.18.61-Unraid', 'Missing driver must name the running kernel.');
    check(ugreen_pro_missing_driver_kernel("$modules/absent", '6.18.61-Unraid') === '', 'Without installed modules no driver state is reported.');
    $missing = ugreen_pro_live_labels(ugreen_pro_live_status("$modules/status", $modules, '6.18.61-Unraid'));
    check($missing['monitor'] === 'LED monitor not started: no LED driver for kernel 6.18.61-Unraid and direct LED access failed. Update the plugin on the Plugins page.' &&
        $missing['lan'] === 'LED driver missing' && $missing['bay4'] === 'LED driver missing', 'Missing driver labels incorrect: ' . json_encode($missing));
    // The monitor runs with direct LED access.
    file_put_contents("$modules/ugreen-pro-leds.pid", getmypid() . "\n");
    touch("$modules/ugreen-pro-leds.ready");
    mkdir("$modules/status");
    file_put_contents("$modules/status/controller", "i2c-0\n");
    $direct = ugreen_pro_live_labels(ugreen_pro_live_status("$modules/status", $modules, '6.18.61-Unraid'));
    check($direct['monitor'] === 'LED monitor running, controller i2c-0, direct LED access' && $direct['lan'] === 'Starting',
        'Direct LED access labels incorrect: ' . json_encode($direct));
} finally {
    exec('rm -rf ' . escapeshellarg($modules));
}
echo "A missing LED driver for the running kernel is reported in the live state.\n";
$commands = [];
check(ugreen_pro_identify_bay(3, function ($cmd) use (&$commands) { $commands[] = $cmd; return 0; }), 'Identify must succeed.');
check($commands === ['/usr/local/sbin/ugreen-pro-leds identify 3'], 'Unexpected identify command.');
check(!ugreen_pro_identify_bay(5, fn() => 0) && !ugreen_pro_identify_bay(2, fn() => 1), 'Invalid bay or failed command must fail.');
echo "Live status reports monitor, LAN and bay states; identify runs only for bays 1-4.\n";
echo "Live state adds Unraid disk roles, link speed and the last connectivity check without serial numbers.\n";
// One Apply saves the submitted tab and the other tabs with unsaved edits, in page order.
check(ugreen_pro_requested_groups('LAN LED', '') === ['LAN LED'], 'Single tab save changed.');
check(ugreen_pro_requested_groups('Advanced Settings', 'LAN LED,Power LED') === ['Power LED', 'LAN LED', 'Advanced Settings'], 'Multi-tab save must keep page order.');
check(ugreen_pro_requested_groups('LAN LED', 'LAN LED') === ['LAN LED'], 'Duplicate tab must be saved once.');
check(ugreen_pro_requested_groups('LAN LED', 'Power LED,Unknown') === [] && ugreen_pro_requested_groups('Unknown', '') === [] &&
    ugreen_pro_requested_groups('LAN LED', ['Power LED']) === [] && ugreen_pro_requested_groups(['LAN LED'], '') === [], 'Unknown or malformed tabs must be rejected.');
$multi = $current;
$posted = ugreen_pro_defaults();
$posted['POWER_COLOR'] = '#ff0000';
$posted['NIGHT_MODE'] = '1';
$posted['DISK_COLOR'] = '#00ff00';
foreach (ugreen_pro_requested_groups('Advanced Settings', 'Power LED') as $group) $multi = ugreen_pro_tab_candidate($multi, $posted, $group, false);
check($multi['POWER_COLOR'] === '#ff0000' && $multi['NIGHT_MODE'] === '1' && $multi['DISK_COLOR'] === $current['DISK_COLOR'] &&
    $multi['DISK_ATA_PORTS'] === '1 2 3 4', 'Multi-tab candidate must take only the requested tabs.');
check(ugreen_pro_error_groups(['NETWORK_INTERFACE' => 'x', 'NIGHT_START' => 'y']) === ['LAN LED', 'Advanced Settings'], 'Error tabs must follow page order.');
$html = '';
ob_start();
foreach (array_keys(ugreen_pro_groups()) as $ugreenTab) require __DIR__ . '/../src/web/settings.php';
$html = ob_get_clean();
check(substr_count($html, 'name="ugreen_pro_groups" value=""') === 4 && preg_match_all('/class="nas-front-form" id="ugreen-form-[a-z]+" data-group="/', $html) === 4, 'Each tab form must carry its group for the shared Apply.');
check(str_contains(file_get_contents(__DIR__ . '/../src/web/settings.php'), 'data-action="<?='), 'Notices must name their action for the Apply bar.');
check(!str_contains($html, 'data-saved-value='), 'Saved values must not be repeated when the form shows them.');
// A rejected Apply shows the submitted values; fields that differ from the saved
// settings carry the saved value so settings.js keeps those tabs marked unsaved.
$posted = ugreen_pro_defaults();
$posted['POWER_COLOR'] = '#FF0000';
$posted['CONNECTIVITY_INTERVAL'] = '5';
$posted += ['ugreen_pro_action' => 'save', 'ugreen_pro_group' => 'Power LED', 'ugreen_pro_groups' => 'Advanced Settings'];
$probe = 'function csrf_terminate() {} $_SERVER["REQUEST_METHOD"] = "POST"; $_POST = json_decode($argv[1], true); $var = ["csrf_token" => "t"]; $ugreenTab = "Power LED"; require $argv[2];';
$process = proc_open([PHP_BINARY, '-r', $probe, json_encode($posted), __DIR__ . '/../src/web/settings.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$rejected = stream_get_contents($pipes[1]);
stream_get_contents($pipes[2]);
proc_close($process);
check(str_contains($rejected, 'Please correct the highlighted settings in Advanced Settings.'), 'Invalid carried tab must reject the Apply.');
check(preg_match('/name="POWER_COLOR"[^>]*value="#ff0000" data-saved-value="#ffffff"/s', $rejected) === 1 &&
    substr_count($rejected, 'data-saved-value=') === 1, 'Rejected values must carry the saved value for the unsaved-changes check.');
$source = file_get_contents(__DIR__ . '/../src/web/settings.js');
check(str_contains($source, 'field.dataset.savedValue ?? field.value'), 'The unsaved-changes check must start from the saved values.');
check(str_contains($source, 'others.find(other => !other.checkValidity())'), 'Apply must check the other edited tabs before sending them.');
check(str_contains($source, "invalid.querySelector(':invalid')?.scrollIntoView?.({ block: 'center' })"), 'The invalid field must not stay under the Apply bar.');
// Live state by default: saved in Advanced Settings, read by the preview, no monitor restart when saved alone.
check(ugreen_pro_defaults()['PREVIEW_LIVE_DEFAULT'] === '1' && ugreen_pro_page_only_keys() === ['PREVIEW_LIVE_DEFAULT'], 'Live state must be the default view and need no monitor restart.');
$preview = ugreen_pro_defaults(); $preview['PREVIEW_LIVE_DEFAULT'] = '2';
check(isset(ugreen_pro_validate($preview)[1]['PREVIEW_LIVE_DEFAULT']), 'Invalid default view accepted.');
check(substr_count($html, 'data-start-mode="live"') === 3, 'The preview must open with the configured view.');
check(str_contains($source, "[['live', 'Live state'], ['preview', 'Settings preview']]") && !str_contains($source, 'ugreen-pro-preview-mode'), 'Live state comes first and the setting replaces the remembered view.');
check(str_contains($source, "event.target.name !== 'PREVIEW_LIVE_DEFAULT'") && str_contains($source, "if (edit && view.mode === 'live') { view.mode = 'preview'; autoPreview = true; }"), 'An edit must switch to Settings preview.');
check(str_contains($source, "!window.UgreenApply.dirtyForms().length) { view.mode = 'live'; autoPreview = false; }"), 'Live state must return once the edits are undone or discarded.');
check(str_contains(file_get_contents(__DIR__ . '/../src/web/settings-controller.php'), '!array_diff($changed, ugreen_pro_page_only_keys())'), 'Saving only page settings must skip the monitor restart.');
echo "One Apply saves several tabs in page order and rejects unknown tabs.\n";

// LED control: an Advanced setting; the other tabs mention it only while it is off.
check(in_array('LED_CONTROL', $advanced, true) && ugreen_pro_defaults()['LED_CONTROL'] === '1', 'LED control must be an Advanced setting, enabled by default.');
check(strpos($advancedHtml, '>Monitoring</h2>') < strpos($advancedHtml, 'name="LED_CONTROL"') && !str_contains($html, 'nas-control-note'), 'LED control must sit under Monitoring without a note on other tabs.');
$control = ugreen_pro_defaults(); $control['LED_CONTROL'] = '0';
[$control, $errors] = ugreen_pro_validate($control);
check(!$errors && str_contains(ugreen_pro_render_settings($control), "LED_CONTROL=0\n"), 'Disabled LED control must persist.');
$control['LED_CONTROL'] = 'maybe';
check(isset(ugreen_pro_validate($control)[1]['LED_CONTROL']), 'Invalid LED control value accepted.');
check(!str_contains(ugreen_pro_recovery_notice(['settings_restored' => true, 'monitor_running' => true], true), 'monitor restarted'), 'The notice must not report a monitor while LED control is off.');
check(ugreen_pro_restart_monitor(fn($cmd) => str_ends_with($cmd, ' status') ? 3 : 0, function () {}), 'With LED control off, Apply must succeed without a running monitor.');
// The page with LED control off: actions are disabled and no driver warning is shown.
$probe = 'require $argv[1]; $var = ["csrf_token" => "t"]; $off = ["LED_CONTROL" => "0"] + ugreen_pro_defaults();' .
    ' $code = str_replace(["__DIR__", "ugreen_pro_read_settings(UGREEN_PRO_SETTINGS_FILE)"], [var_export(dirname($argv[1]), true), "\$off"], file_get_contents(dirname($argv[1]) . "/settings.php"));' .
    ' foreach (array_keys(ugreen_pro_groups()) as $ugreenTab) eval("?>" . $code);';
$process = proc_open([PHP_BINARY, '-r', $probe, realpath(__DIR__ . '/../src/web/settings-controller.php')], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$offHtml = stream_get_contents($pipes[1]);
$offErrors = stream_get_contents($pipes[2]);
proc_close($process);
check(substr_count($offHtml, 'class="nas-control-note"') === 3, 'The other tabs must say where to enable LED control: ' . $offErrors);
check(preg_match_all('/aria-label="Identify bay \d" disabled/', $offHtml) === 4 && str_contains($offHtml, 'value="restart" disabled') &&
    preg_match('/class="nas-check-now"[^>]* disabled/', $offHtml) === 1 && !str_contains($offHtml, 'nas-driver-missing'), 'LED control off must disable the monitor actions.');
// Saving LED control through the page, with and without a reachable LED controller.
$box = sys_get_temp_dir() . '/ugreen-save-' . getmypid();
foreach (['web', 'boot/config/plugins/UGREEN-DXP4800Pro-LEDs', 'sbin', 'run', 'lib/ugreen-pro-leds/' . php_uname('r')] as $dir) mkdir("$box/$dir", 0777, true);
try {
    foreach (['settings-lib.php', 'settings-controller.php', 'settings-recovery.php'] as $name) {
        file_put_contents("$box/web/$name", strtr(file_get_contents(__DIR__ . "/../src/web/$name"),
            ['/boot/config' => "$box/boot/config", '/usr/local/sbin' => "$box/sbin", '/usr/local/lib' => "$box/lib", '/run/ugreen' => "$box/run/ugreen", "'/run'" => "'$box/run'"]));
    }
    // Every start fails, as with a controller that does not answer.
    file_put_contents("$box/sbin/ugreen-pro-leds", "#!/bin/bash\n[[ \$1 == stop ]]\n");
    chmod("$box/sbin/ugreen-pro-leds", 0755);
    $settings = "$box/boot/config/plugins/UGREEN-DXP4800Pro-LEDs/settings.cfg";
    $probe = 'function csrf_terminate() {} $_SERVER["REQUEST_METHOD"] = "POST"; $_POST = json_decode($argv[1], true); require $argv[2]; echo ugreen_pro_settings_state()["ugreenNotice"];';
    $save = static function (string $from, string $to) use ($box, $settings, $probe): array {
        file_put_contents($settings, ugreen_pro_render_settings(['LED_CONTROL' => $from] + ugreen_pro_defaults()));
        $posted = ['LED_CONTROL' => $to, 'POLL_INTERVAL' => '1', 'ugreen_pro_action' => 'save', 'ugreen_pro_group' => 'Advanced Settings'] + ugreen_pro_defaults();
        $process = proc_open([PHP_BINARY, '-r', $probe, json_encode($posted), "$box/web/settings-controller.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $notice = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        proc_close($process);
        $saved = ugreen_pro_read_settings($settings);
        return [$saved['LED_CONTROL'], $saved['POLL_INTERVAL'], $notice];
    };
    // With a packaged driver a failed change restores the previous settings.
    touch("$box/lib/ugreen-pro-leds/" . php_uname('r') . '/led-ugreen.ko');
    [$control, $poll, $notice] = $save('1', '0');
    check($control === '1' && $poll === '0.5' && str_contains($notice, 'could not be applied'), "A failed change must restore the settings: $notice");
    // Without a driver and without direct LED access the choice is kept.
    unlink("$box/lib/ugreen-pro-leds/" . php_uname('r') . '/led-ugreen.ko');
    foreach ([['1', '0', 'LEDs could not be changed'], ['0', '0', 'LEDs could not be changed'], ['0', '1', 'take effect after a plugin update'], ['1', '1', 'take effect after a plugin update']] as [$from, $to, $text]) {
        [$control, $poll, $notice] = $save($from, $to);
        check($control === $to && $poll === '1' && str_contains($notice, $text), "Settings must be kept without a reachable controller ($from to $to): $notice");
    }
} finally {
    exec('rm -rf ' . escapeshellarg($box));
}
echo "LED control is an Advanced setting; while it is off, monitor actions are disabled.\n";
