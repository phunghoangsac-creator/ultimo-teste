<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/app_storage.php';

$currentIp = $_SERVER['REMOTE_ADDR'];
$isAdmin = app_admin_ip_exists($currentIp);

echo json_encode(['isAdmin' => $isAdmin]);
exit;
