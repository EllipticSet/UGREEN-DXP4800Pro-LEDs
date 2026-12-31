<?php
// SPDX-License-Identifier: MIT

const UGREEN_PRO_SETTINGS_FILE = '/boot/config/plugins/UGREEN-DXP4800Pro-LEDs/settings.cfg';

function ugreen_pro_defaults(): array
{
    return [
        'LED_CONTROL' => '1',
        'PREVIEW_LIVE_DEFAULT' => '1',
        'BRIGHTNESS_MODE' => 'percent',
        'NIGHT_MODE' => '0',
        'NIGHT_START' => '23:00',
        'NIGHT_END' => '07:00',
        'NIGHT_BRIGHTNESS' => '51',
        'NIGHT_KEEP_WARNINGS' => '1',
        'POWER_COLOR' => '#ffffff',
        'POWER_BRIGHTNESS' => '179',
        'NETWORK_INTERFACE' => 'auto',
        'NETWORK_BRIGHTNESS' => '179',
        'NETWORK_COLOR_ONLINE' => '#ffffff',
        'NETWORK_COLOR_OFFLINE' => '#ffa500',
        'CONNECTIVITY_METHOD' => 'https',
        'CONNECTIVITY_URL' => 'https://unraid.net/',
        'CONNECTIVITY_FALLBACK_URL' => 'https://ai.ugreen.com/',
        'CONNECTIVITY_INTERVAL' => '60',
        'DISK_COLOR' => '#ffffff',
        'DISK_COLOR_PER_BAY' => '0',
        'DISK_COLOR_BAY1' => '#ffffff',
        'DISK_COLOR_BAY2' => '#ffffff',
        'DISK_COLOR_BAY3' => '#ffffff',
        'DISK_COLOR_BAY4' => '#ffffff',
        'DISK_COLOR_FAILED' => '#ffa500',
        'DISK_BRIGHTNESS' => '179',
        'DISK_STANDBY_BREATHING' => '1',
        'DISK_SECTOR_WARNINGS' => '1',
        'DISK_ACTIVITY_STYLE' => 'dark',
        'DISK_PULSE_MS' => '80',
        'DISK_ATA_PORTS' => '1 2 3 4',
        'POLL_INTERVAL' => '0.5',
        'REFRESH_INTERVAL' => '15',
        'DISK_STATUS_INTERVAL' => '60',
    ];
}

// Colour settings are the keys whose default is a hex colour.
function ugreen_pro_is_colour_key(string $key): bool
{
    return str_starts_with(ugreen_pro_defaults()[$key] ?? '', '#');
}

function ugreen_pro_color_to_hex(string $value): ?string
{
    if (!preg_match('/^(\d{1,3}) (\d{1,3}) (\d{1,3})$/', $value, $parts)) {
        return null;
    }
    foreach (array_slice($parts, 1) as $part) {
        if ((int)$part > 255) {
            return null;
        }
    }
    return sprintf('#%02x%02x%02x', (int)$parts[1], (int)$parts[2], (int)$parts[3]);
}

function ugreen_pro_color_to_rgb(string $value): string
{
    return hexdec(substr($value, 1, 2)) . ' ' .
        hexdec(substr($value, 3, 2)) . ' ' .
        hexdec(substr($value, 5, 2));
}

function ugreen_pro_read_settings(string $path): array
{
    $values = ugreen_pro_defaults();
    if (!is_file($path)) {
        return $values;
    }
    $contents = file_get_contents($path);
    if ($contents === false) {
        return $values;
    }
    foreach (preg_split('/\r?\n/', $contents) as $line) {
        if (!preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', trim($line), $parts)) {
            continue;
        }
        $key = $parts[1];
        if (!array_key_exists($key, $values)) {
            continue;
        }
        $value = trim($parts[2]);
        if (strlen($value) >= 2 && $value[0] === "'" && substr($value, -1) === "'") {
            $value = substr($value, 1, -1);
        }
        if ($key === 'DISK_ATA_PORTS') {
            $value = trim($value, '()');
        }
        if (ugreen_pro_is_colour_key($key)) {
            $value = ugreen_pro_color_to_hex($value) ?? $values[$key];
            if ($value === '#000000') $value = ugreen_pro_defaults()[$key];
        }
        $values[$key] = $value;
    }
    if ($values['BRIGHTNESS_MODE'] === 'percent') {
        foreach (['POWER_BRIGHTNESS', 'NETWORK_BRIGHTNESS', 'DISK_BRIGHTNESS', 'NIGHT_BRIGHTNESS'] as $key) {
            if (preg_match('/^\d{1,3}$/', $values[$key]) && (int)$values[$key] <= 255) {
                $values[$key] = ugreen_pro_round_brightness($values[$key]);
            }
        }
    }
    return $values;
}

function ugreen_pro_validate(array $input): array
{
    $values = [];
    $errors = [];
    $defaults = ugreen_pro_defaults();
    $integerRanges = [
        'POWER_BRIGHTNESS' => [0, 255],
        'NETWORK_BRIGHTNESS' => [0, 255],
        'CONNECTIVITY_INTERVAL' => [10, 3600],
        'DISK_BRIGHTNESS' => [0, 255],
        'NIGHT_BRIGHTNESS' => [0, 255],
        'DISK_PULSE_MS' => [30, 1000],
        'REFRESH_INTERVAL' => [1, 3600],
        'DISK_STATUS_INTERVAL' => [10, 3600],
    ];
    foreach ($defaults as $key => $default) {
        $raw = $input[$key] ?? null;
        if (!is_string($raw)) {
            $errors[$key] = 'A value is required.';
            $values[$key] = $default;
            continue;
        }
        $value = trim($raw);
        $values[$key] = $value;
        if (ugreen_pro_is_colour_key($key)) {
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                $errors[$key] = 'Choose an opaque six-digit colour; transparency is unsupported.';
            } elseif (strtolower($value) === '#000000') {
                $errors[$key] = 'Black is unsupported. Use brightness 0 to turn the LED off.';
            } else {
                $values[$key] = strtolower($value);
            }
        } elseif (isset($integerRanges[$key])) {
            [$min, $max] = $integerRanges[$key];
            if (!preg_match('/^\d{1,10}$/', $value) || (int)$value < $min || (int)$value > $max) {
                $errors[$key] = "Enter a whole number from $min to $max.";
            } else {
                $values[$key] = (string)(int)$value;
            }
        } elseif ($key === 'BRIGHTNESS_MODE') {
            if (!in_array($value, ['percent', 'raw'], true)) $errors[$key] = 'Choose a brightness display mode.';
        } elseif ($key === 'NETWORK_INTERFACE') {
            if ($value !== 'auto' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,14}$/', $value)) {
                $errors[$key] = 'Use auto or a Linux interface name of at most 15 characters.';
            }
        } elseif ($key === 'CONNECTIVITY_METHOD') {
            if (!in_array($value, ['https', 'gateway', 'none'], true)) {
                $errors[$key] = 'Choose a connectivity method.';
            }
        } elseif ($key === 'LED_CONTROL') {
            if (!in_array($value, ['0', '1'], true)) $errors[$key] = 'Choose whether LED control is enabled.';
        } elseif ($key === 'PREVIEW_LIVE_DEFAULT') {
            if (!in_array($value, ['0', '1'], true)) $errors[$key] = 'Choose whether LED Settings opens with Live state.';
        } elseif ($key === 'DISK_COLOR_PER_BAY') {
            if (!in_array($value, ['0', '1'], true)) $errors[$key] = 'Choose whether each bay has its own colour.';
        } elseif ($key === 'NIGHT_MODE') {
            if (!in_array($value, ['0', '1'], true)) $errors[$key] = 'Choose whether night mode is enabled.';
        } elseif ($key === 'NIGHT_KEEP_WARNINGS') {
            if (!in_array($value, ['0', '1'], true)) $errors[$key] = 'Choose how warnings appear at night.';
        } elseif ($key === 'NIGHT_START' || $key === 'NIGHT_END') {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) $errors[$key] = 'Enter a time from 00:00 to 23:59.';
        } elseif ($key === 'DISK_STANDBY_BREATHING') {
            if (!in_array($value, ['0', '1'], true)) $errors[$key] = 'Choose whether standby breathing is enabled.';
        } elseif ($key === 'DISK_SECTOR_WARNINGS') {
            if (!in_array($value, ['0', '1'], true)) $errors[$key] = 'Choose whether sector warnings are enabled.';
        } elseif ($key === 'DISK_ACTIVITY_STYLE') {
            if (!in_array($value, ['solid', 'dark'], true)) {
                $errors[$key] = 'Choose a disk activity style.';
            }
        } elseif ($key === 'CONNECTIVITY_URL' || $key === 'CONNECTIVITY_FALLBACK_URL') {
            $parts = parse_url($value);
            if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' ||
                empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) ||
                !filter_var($value, FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7f\'\\\\]/', $value) ||
                strlen($value) > 255) {
                $errors[$key] = 'Enter an HTTPS URL without credentials or spaces.';
            }
        } elseif ($key === 'DISK_ATA_PORTS') {
            $ports = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
            if (count($ports) !== 4) {
                $errors[$key] = 'Enter four distinct ATA port numbers.';
            } else {
                foreach ($ports as $port) {
                    if (!preg_match('/^\d{1,3}$/', $port) || (int)$port < 0 || (int)$port > 255) {
                        $errors[$key] = 'Use 0 to disable a bay, or distinct ATA ports from 1 to 255.';
                        break;
                    }
                }
                if (!isset($errors[$key])) {
                    $ports = array_map('intval', $ports);
                    if (count(array_unique(array_filter($ports))) !== count(array_filter($ports))) {
                        $errors[$key] = 'Enter four distinct ATA port numbers.';
                    } else {
                        $values[$key] = implode(' ', $ports);
                    }
                }
            }
        } elseif ($key === 'POLL_INTERVAL') {
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value) || (float)$value < 0.1 || (float)$value > 5) {
                $errors[$key] = 'Enter a number from 0.1 to 5 seconds.';
            }
        }
    }
    if ($values['NIGHT_MODE'] === '1' && !isset($errors['NIGHT_START']) && !isset($errors['NIGHT_END']) &&
        $values['NIGHT_START'] === $values['NIGHT_END']) {
        $errors['NIGHT_END'] = 'The end time must differ from the start time.';
    }
    return [$values, $errors];
}

function ugreen_pro_render_settings(array $values): string
{
    $lines = ['# UGREEN DXP4800 Pro LED settings. Generated by the plugin settings page.'];
    foreach (ugreen_pro_defaults() as $key => $_) {
        $value = $values[$key];
        if (ugreen_pro_is_colour_key($key)) {
            $value = "'" . ugreen_pro_color_to_rgb($value) . "'";
        }
        if ($key === 'DISK_ATA_PORTS') {
            $value = "($value)";
        } elseif ($key === 'NETWORK_INTERFACE' || str_starts_with($key, 'CONNECTIVITY_') ||
                  $key === 'DISK_ACTIVITY_STYLE' || $key === 'BRIGHTNESS_MODE' ||
                  $key === 'NIGHT_START' || $key === 'NIGHT_END') {
            $value = "'$value'";
        }
        $lines[] = "$key=$value";
    }
    return implode("\n", $lines) . "\n";
}

function ugreen_pro_write_atomic(string $path, string $contents): bool
{
    $temp = tempnam(dirname($path), '.settings-');
    if ($temp === false) {
        return false;
    }
    $ok = file_put_contents($temp, $contents, LOCK_EX) === strlen($contents) &&
        rename($temp, $path);
    if (!$ok) {
        @unlink($temp);
    }
    return $ok;
}

// Nearest ten percent, with halfway values rounded upward, then controller units.
function ugreen_pro_round_brightness(string $raw): string
{
    $percent = (int)round((int)$raw * 100 / 255 / 10) * 10;
    return (string)(int)round($percent * 255 / 100);
}
