<?php
// SPDX-License-Identifier: MIT
// Check now in LED Settings: ask the monitor for an immediate connectivity check.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}
// Unraid local_prepend.php validates the POST token; fail closed without that guard.
if (!function_exists('csrf_terminate')) {
    http_response_code(403);
    exit;
}
exec('/usr/local/sbin/ugreen-pro-leds check-network 2>&1', $output, $status);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// Exit status 3: LAN LED off (brightness 0); 4: no link; 5: monitor starting; other failures: monitor not running.
$request = '';
foreach ($output as $line) if (preg_match('/^request=(\d{1,20})$/', $line, $parts)) $request = $parts[1];
echo json_encode(['ok' => $status === 0, 'reason' => [0 => '', 3 => 'off', 4 => 'down', 5 => 'starting'][$status] ?? 'stopped', 'request' => $request]);
