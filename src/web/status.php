<?php
// SPDX-License-Identifier: MIT
// Read-only live state: text labels and machine-readable state, refreshed by settings.js.
require_once __DIR__ . '/settings-controller.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    exit;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$status = ugreen_pro_live_status();
echo json_encode(['version' => 2, 'time' => time(), 'utc_offset' => (int)date('Z'), 'labels' => ugreen_pro_live_labels($status), 'state' => ugreen_pro_live_state($status)],
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
