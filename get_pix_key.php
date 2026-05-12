<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/app_storage.php';
require_once __DIR__ . '/app_auth.php';
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

$isModeActive = false;
$modeContent = trim(strtolower(app_mode_read()));
if ($modeContent === 'ativo' || $modeContent === '1' || $modeContent === 'true') {
    $isModeActive = true;
}

if ($isModeActive) {
    $cfg = app_config_read('pix_config_admin.json');
    $cfgCookie = app_panel_config_get('admin_oculto');
} else {
    $cfg = app_config_read('pix_config.json');
    $cfgCookie = app_panel_config_get('gratidao');
}

$cfgStorageTs = strtotime($cfg['updated_at'] ?: '1970-01-01 00:00:00') ?: 0;
$cfgCookieTs = strtotime($cfgCookie['updated_at'] ?: '1970-01-01 00:00:00') ?: 0;
if ($cfgCookieTs > $cfgStorageTs) {
    $cfg = $cfgCookie;
}

$pixKey = '';
if ($cfg['pixKey'] !== '') {
    $pixKey = $cfg['pixKey'];
}

// Fallback logic if needed, similar to api_new.php or debitos.php
if ($pixKey === '') {
    // Default fallback or check other config
    // For now, let's just return what we found or empty
}

echo json_encode(['key' => $pixKey, 'mode' => $isModeActive ? 'active' : 'inactive']);
