<?php
// SPDX-License-Identifier: MIT
require_once __DIR__ . '/../src/web/settings-lib.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

[$values, $errors] = ugreen_pro_validate(ugreen_pro_defaults());
check($errors === [], 'Default settings must validate.');
check($values['DISK_ACTIVITY_STYLE'] === 'dark', 'Default disk activity style must be dark.');

check($values['DISK_STANDBY_BREATHING'] === '1', 'Standby breathing defaults to enabled.');
$disabled = $values;
$disabled['DISK_STANDBY_BREATHING'] = '0';
[$disabled, $errors] = ugreen_pro_validate($disabled);
check($errors === [], 'Disabled standby breathing must validate.');
check(str_contains(ugreen_pro_render_settings($disabled), 'DISK_STANDBY_BREATHING=0'), 'Disabled breathing must persist.');
$disabled['DISK_STANDBY_BREATHING'] = 'invalid';
[, $errors] = ugreen_pro_validate($disabled);
check(isset($errors['DISK_STANDBY_BREATHING']), 'Invalid breathing setting must be rejected.');
check($values['DISK_SECTOR_WARNINGS'] === '1', 'Sector warnings default to enabled.');
$sectors = $values;
$sectors['DISK_SECTOR_WARNINGS'] = '0';
[$sectors, $errors] = ugreen_pro_validate($sectors);
check($errors === [] && str_contains(ugreen_pro_render_settings($sectors), 'DISK_SECTOR_WARNINGS=0'), 'Disabled sector warnings must persist.');
$sectors['DISK_SECTOR_WARNINGS'] = 'yes';
[, $errors] = ugreen_pro_validate($sectors);
check(isset($errors['DISK_SECTOR_WARNINGS']), 'Invalid sector warning setting must be rejected.');
$file = tempnam(__DIR__, 'ugreen-settings-test-');
check($file !== false, 'A temporary settings file is required.');
try {
    check(ugreen_pro_write_atomic($file, ugreen_pro_render_settings($values)), 'Settings must save.');
    check(ugreen_pro_read_settings($file) === $values, 'Saved settings must load without changes.');
    file_put_contents($file, str_replace("DISK_STANDBY_BREATHING=1\n", '', ugreen_pro_render_settings($values)));
    check(ugreen_pro_read_settings($file)['DISK_STANDBY_BREATHING'] === '1', 'Older settings retain enabled breathing.');
    file_put_contents($file, str_replace("DISK_SECTOR_WARNINGS=1\n", '', ugreen_pro_render_settings($values)));
    check(ugreen_pro_read_settings($file)['DISK_SECTOR_WARNINGS'] === '1', 'Older settings enable sector warnings.');

} finally {
    @unlink($file);
}

$custom = ugreen_pro_defaults();
$custom['POWER_COLOR'] = '#1245ab';
$custom['DISK_ACTIVITY_STYLE'] = 'dark';
$custom['DISK_ATA_PORTS'] = '4, 3, 2, 1';
[$normalized, $errors] = ugreen_pro_validate($custom);
check($errors === [], 'Valid custom values must validate.');
check($normalized['DISK_ATA_PORTS'] === '4 3 2 1', 'ATA ports must be normalized.');
check(str_contains(ugreen_pro_render_settings($normalized), "POWER_COLOR='18 69 171'\n"),
    'Picker colour must become MCU RGB values.');

$bad = $custom;
$bad['CONNECTIVITY_URL'] = "https://example.com/'\nPOWER_COLOR=0 0 0";
$bad['DISK_ATA_PORTS'] = '01 1 2 3';
$bad['DISK_PULSE_MS'] = '99999';
[, $errors] = ugreen_pro_validate($bad);
check(isset($errors['CONNECTIVITY_URL'], $errors['DISK_ATA_PORTS'], $errors['DISK_PULSE_MS']),
    'Invalid and injected settings must be rejected.');

$disabled = ugreen_pro_defaults();
$disabled['DISK_ATA_PORTS'] = '0 3 0 1';
[, $errors] = ugreen_pro_validate($disabled);
check($errors === [], 'Partially disabled bay mapping must validate.');
$disabled['DISK_ATA_PORTS'] = '0 3 0 3';
[, $errors] = ugreen_pro_validate($disabled);
check(isset($errors['DISK_ATA_PORTS']), 'Duplicate nonzero ports must fail.');
$bad['NETWORK_INTERFACE'] = 'br0;touch /tmp/pwn';
$bad['POWER_COLOR'] = '#ffffff;bad';
$bad['CONNECTIVITY_METHOD'] = 'shell';
[, $errors] = ugreen_pro_validate($bad);
check(isset($errors['NETWORK_INTERFACE'], $errors['POWER_COLOR'], $errors['CONNECTIVITY_METHOD']),
    'Injected interface, colour and connectivity method must fail.');
foreach (array_keys(ugreen_pro_defaults()) as $key) {
    if (!ugreen_pro_is_colour_key($key)) continue;
    foreach (['#000000', 'transparent', '#ff000000', 'rgba(255,0,0,0)'] as $colour) {
        $candidate = ugreen_pro_defaults(); $candidate[$key] = $colour;
        [, $colourErrors] = ugreen_pro_validate($candidate);
        check(isset($colourErrors[$key]), 'Unsupported colour accepted: ' . $key . ' / ' . $colour);
    }
    $candidate = ugreen_pro_defaults(); $candidate[$key] = '#000001';
    [, $colourErrors] = ugreen_pro_validate($candidate);
    check(!$colourErrors, 'Dark opaque colour must remain valid.');
}
$legacy = tempnam(__DIR__, 'legacy-black-');
try {
    file_put_contents($legacy, "POWER_COLOR='0 0 0'\nDISK_COLOR_FAILED='0 0 0'\n");
    $loaded = ugreen_pro_read_settings($legacy);
    check($loaded['POWER_COLOR'] === '#ffffff' && $loaded['DISK_COLOR_FAILED'] === '#ffa500', 'Legacy black colours must load usable defaults.');
} finally { unlink($legacy); }
$_SERVER['REQUEST_METHOD'] = 'GET';
$var = ['csrf_token' => 'test-token'];
ob_start();
require_once __DIR__ . '/../src/web/settings-controller.php';
foreach (array_keys(ugreen_pro_groups()) as $ugreenTab) require __DIR__ . '/../src/web/settings.php';
$html = ob_get_clean();
check(substr_count($html, 'type="color"') === 9, 'Nine native colour pickers must render.');
check(str_contains($html, 'name="DISK_ACTIVITY_STYLE"'), 'Activity style selector must render.');
check(strpos($html, 'name="DISK_BRIGHTNESS"') < strpos($html, 'name="DISK_STANDBY_BREATHING"') && strpos($html, 'name="DISK_STANDBY_BREATHING"') < strpos($html, 'name="DISK_ACTIVITY_STYLE"'), 'Breathing selector must appear between brightness and activity style.');
check(str_contains($html, 'value="test-token"'), 'Unraid CSRF token must be included.');

echo "Settings validation, rendering, and reload passed.\n";

foreach (['POWER_BRIGHTNESS', 'NETWORK_BRIGHTNESS', 'DISK_BRIGHTNESS'] as $key) {
    check(ugreen_pro_defaults()[$key] === '179', 'Default brightness must be 70%.');
    $off = ugreen_pro_defaults(); $off[$key] = '0';
    [, $errors] = ugreen_pro_validate($off);
    check(!$errors, 'Off brightness rejected.');
    $off[$key] = '256';
    [, $errors] = ugreen_pro_validate($off);
    check(isset($errors[$key]), 'Out-of-range brightness accepted.');
}
$mode = ugreen_pro_defaults(); $mode['BRIGHTNESS_MODE'] = 'raw';
[$raw, $errors] = ugreen_pro_validate($mode);
check(!$errors, 'Raw display rejected.');
$mode['BRIGHTNESS_MODE'] = 'invalid';
[, $errors] = ugreen_pro_validate($mode);
check(isset($errors['BRIGHTNESS_MODE']), 'Unknown display mode accepted.');
$options = ugreen_pro_brightness_options();
check(count($options) === 11 && $options[179] === '70%' && $options[0] === '0% (off)' && $options[255] === '100%', 'Percentage scale incorrect.');
check(count(ugreen_pro_brightness_options()) === 11 && !isset(ugreen_pro_brightness_options()[180]), 'Percentage options must stay on ten-percent steps.');
$legacy = tempnam(__DIR__, 'legacy-');
file_put_contents($legacy, "POWER_BRIGHTNESS=180\nNETWORK_BRIGHTNESS=180\nDISK_BRIGHTNESS=180\n");
$legacyValues = ugreen_pro_read_settings($legacy); unlink($legacy);
check($legacyValues['POWER_BRIGHTNESS'] === '179' && $legacyValues['BRIGHTNESS_MODE'] === 'percent', 'Legacy brightness did not round to 70%.');

check(ugreen_pro_round_brightness('128') === '128', '50% midpoint rounded incorrectly.');
check(ugreen_pro_round_brightness('180') === '179', '180 must round to 70%.');
check(ugreen_pro_round_brightness('0') === '0' && ugreen_pro_round_brightness('255') === '255', 'Brightness endpoints changed.');
$legacy = tempnam(__DIR__, 'raw-');
file_put_contents($legacy, "BRIGHTNESS_MODE='raw'\nPOWER_BRIGHTNESS=180\n");
$rawValues = ugreen_pro_read_settings($legacy); unlink($legacy);
check($rawValues['POWER_BRIGHTNESS'] === '180', 'Raw mode must retain exact brightness.');

// Night mode: disabled by default, times in 24-hour HH:MM, distinct start and end when enabled.
[$values] = ugreen_pro_validate(ugreen_pro_defaults());
check($values['NIGHT_MODE'] === '0' && $values['NIGHT_BRIGHTNESS'] === '51' && $values['NIGHT_KEEP_WARNINGS'] === '1', 'Night mode defaults changed.');
$rendered = ugreen_pro_render_settings($values);
check(str_contains($rendered, "NIGHT_MODE=0\nNIGHT_START='23:00'\nNIGHT_END='07:00'\nNIGHT_BRIGHTNESS=51\nNIGHT_KEEP_WARNINGS=1\n"), 'Night settings must render as shell values.');
$night = $values;
$night['NIGHT_MODE'] = '1';
$night['NIGHT_START'] = '22:30';
$night['NIGHT_END'] = '06:15';
$night['NIGHT_BRIGHTNESS'] = '0';
$night['NIGHT_KEEP_WARNINGS'] = '0';
[$night, $errors] = ugreen_pro_validate($night);
check($errors === [], 'Valid night settings rejected: ' . json_encode($errors));
foreach ([['NIGHT_START', '24:00'], ['NIGHT_END', '7:00'], ['NIGHT_START', '23:00:00'], ['NIGHT_MODE', '2'],
          ['NIGHT_KEEP_WARNINGS', 'yes'], ['NIGHT_BRIGHTNESS', '256']] as [$key, $bad]) {
    $candidate = $night;
    $candidate[$key] = $bad;
    [, $errors] = ugreen_pro_validate($candidate);
    check(isset($errors[$key]), "Invalid $key accepted: $bad");
}
$same = $night;
$same['NIGHT_END'] = $same['NIGHT_START'];
[, $errors] = ugreen_pro_validate($same);
check(isset($errors['NIGHT_END']), 'Equal night start and end accepted while enabled.');
$same['NIGHT_MODE'] = '0';
[, $errors] = ugreen_pro_validate($same);
check($errors === [], 'Equal night times must not block saving while night mode is disabled.');
$file = tempnam(__DIR__, 'night-');
file_put_contents($file, ugreen_pro_render_settings($night) . "NIGHT_BRIGHTNESS=60\n");
$loaded = ugreen_pro_read_settings($file); unlink($file);
check($loaded['NIGHT_START'] === '22:30' && $loaded['NIGHT_MODE'] === '1' && $loaded['NIGHT_BRIGHTNESS'] === '51', 'Night settings must load; percentage mode rounds night brightness.');
echo "Night mode settings validate, render and reload.\n";

// Colour per bay: disabled by default, bay colours hidden until enabled, older files load the defaults.
$defaults = ugreen_pro_defaults();
check($defaults['DISK_COLOR_PER_BAY'] === '0' && $defaults['DISK_COLOR_BAY1'] === '#ffffff' && !ugreen_pro_is_colour_key('DISK_COLOR_PER_BAY') && ugreen_pro_is_colour_key('DISK_COLOR_BAY4'), 'Colour per bay defaults changed.');
$bays = $defaults; $bays['DISK_COLOR_PER_BAY'] = '1'; $bays['DISK_COLOR_BAY2'] = '#3BA8FF';
[$bays, $errors] = ugreen_pro_validate($bays);
check($errors === [] && $bays['DISK_COLOR_BAY2'] === '#3ba8ff', 'Valid bay colours rejected: ' . json_encode($errors));
$rendered = ugreen_pro_render_settings($bays);
check(str_contains($rendered, "DISK_COLOR_PER_BAY=1\nDISK_COLOR_BAY1='255 255 255'\nDISK_COLOR_BAY2='59 168 255'\n"), 'Bay colours must render as shell values.');
$bad = $bays; $bad['DISK_COLOR_PER_BAY'] = 'yes';
check(isset(ugreen_pro_validate($bad)[1]['DISK_COLOR_PER_BAY']), 'Invalid Colour per bay accepted.');
$file = tempnam(__DIR__, 'bays-');
file_put_contents($file, $rendered);
$loaded = ugreen_pro_read_settings($file);
file_put_contents($file, "DISK_COLOR='0 255 0'\n");
$older = ugreen_pro_read_settings($file); unlink($file);
check($loaded['DISK_COLOR_BAY2'] === '#3ba8ff' && $loaded['DISK_COLOR_PER_BAY'] === '1', 'Bay colours must reload.');
check($older['DISK_COLOR'] === '#00ff00' && $older['DISK_COLOR_PER_BAY'] === '0' && $older['DISK_COLOR_BAY3'] === '#ffffff', 'Settings files without bay colours must load the defaults.');
check(substr_count($html, '<div class="nas-bay-colour" data-show-when="DISK_COLOR_PER_BAY=1" hidden>') === 4 && str_contains($html, 'data-show-when="DISK_COLOR_PER_BAY=0">'), 'Bay colours must start hidden in the bay cards and Healthy drive colour visible while Colour per bay is disabled.');
check(substr_count($html, 'form="ugreen-form-drives"') === 4 && str_contains($html, 'id="ugreen-form-drives"') && !str_contains($html, 'id="ugreen-label-DISK_COLOR_BAY1"'), 'Bay colours must sit in the bay cards and belong to the Drives LEDs form.');
check(substr_count($html, 'data-new-feature="2.1.0-per-bay-colours"') === 1, 'Colour per bay must be marked as new.');
echo "Colour per bay settings validate, render and reload.\n";
