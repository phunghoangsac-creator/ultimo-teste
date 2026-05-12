<?php
require_once __DIR__ . '/app_storage.php';
$stats = app_stats_increment('index_clicks2');
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['status'=>'ok','index_clicks2'=>$stats['index_clicks2']]);
