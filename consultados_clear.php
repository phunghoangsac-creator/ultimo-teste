<?php
require_once __DIR__ . '/app_storage.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_list_write('consultados_log.json', []);
    echo json_encode(['success'=>true]);
} else {
    http_response_code(405);
}
?>
