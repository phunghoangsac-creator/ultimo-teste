<?php
function app_now_iso() {
    return date('c');
}

function app_env_first(array $names, $default = '') {
    foreach ($names as $name) {
        $value = getenv($name);
        if ($value !== false && $value !== '') {
            return (string)$value;
        }
    }

    return $default;
}

function app_storage_seed_map() {
    return [
        'admin_ips.json' => "[]\n",
        'click_stats.json' => "{\n    \"consultar_clicks\": 0,\n    \"enter_clicks\": 0,\n    \"updated_at\": \"\",\n    \"reset_at\": \"\"\n}\n",
        'consultados_log.json' => "[]\n",
        'pix_config.json' => "{\n    \"pixKey\": \"\",\n    \"apiCookie\": \"\",\n    \"updated_at\": \"\"\n}\n",
        'pix_config_admin.json' => "{\n    \"pixKey\": \"\",\n    \"apiCookie\": \"\",\n    \"updated_at\": \"\"\n}\n",
        'pix_last.json' => "[]\n",
        'pix_log.json' => "[]\n",
        'pix_log_oculto.json' => "[]\n",
        'pix_mode.txt' => "desativo\n",
        'search_log.json' => "[]\n",
        'stats.json' => "{\"index_clicks2\":0,\"pix_generated\":0}\n",
    ];
}

function app_storage_namespace() {
    static $namespace = null;

    if ($namespace !== null) {
        return $namespace;
    }

    $custom = getenv('APP_STORAGE_NAMESPACE') ?: '';
    $namespace = $custom !== '' ? preg_replace('/[^a-zA-Z0-9:_-]/', '-', $custom) : sha1(__DIR__);

    return $namespace;
}

function app_storage_backend() {
    if (app_kv_base_url() !== '' && app_kv_write_token() !== '') {
        return 'vercel_kv';
    }

    return 'local';
}

function app_storage_backend_label() {
    return app_storage_backend() === 'vercel_kv' ? 'Vercel KV' : 'Arquivo local';
}

function app_storage_root_dir() {
    static $resolvedDir = null;

    if ($resolvedDir !== null) {
        return $resolvedDir;
    }

    $candidates = array_values(array_filter([
        getenv('TMPDIR') ?: null,
        getenv('TEMP') ?: null,
        getenv('TMP') ?: null,
        sys_get_temp_dir(),
        __DIR__ . DIRECTORY_SEPARATOR . '.data',
    ]));

    foreach ($candidates as $candidate) {
        $baseDir = rtrim($candidate, DIRECTORY_SEPARATOR);
        if ($baseDir === '') {
            continue;
        }

        $storageDir = $baseDir . DIRECTORY_SEPARATOR . 'vercel-php-app' . DIRECTORY_SEPARATOR . app_storage_namespace();

        if ((is_dir($storageDir) || @mkdir($storageDir, 0777, true)) && is_writable($storageDir)) {
            $resolvedDir = $storageDir;
            return $resolvedDir;
        }
    }

    $resolvedDir = __DIR__;
    return $resolvedDir;
}

function app_storage_bootstrap_local() {
    static $bootstrapped = false;

    if ($bootstrapped) {
        return;
    }

    $bootstrapped = true;

    foreach (app_storage_seed_map() as $file => $defaultContent) {
        $path = app_storage_root_dir() . DIRECTORY_SEPARATOR . $file;
        if (!is_file($path)) {
            @file_put_contents($path, $defaultContent, LOCK_EX);
        }
    }
}

function app_storage_path($file) {
    app_storage_bootstrap_local();
    return app_storage_root_dir() . DIRECTORY_SEPARATOR . basename($file);
}

function app_storage_key($name) {
    return 'panel:' . app_storage_namespace() . ':' . $name;
}

function app_kv_base_url() {
    return rtrim(app_env_first([
        'KV_REST_API_URL',
        'UPSTASH_REDIS_REST_URL',
        'UPSTASH_REST_API_URL',
    ], ''), '/');
}

function app_kv_write_token() {
    return app_env_first([
        'KV_REST_API_TOKEN',
        'UPSTASH_REDIS_REST_TOKEN',
        'UPSTASH_REST_API_TOKEN',
    ], '');
}

function app_kv_read_token() {
    return app_env_first([
        'KV_REST_API_READ_ONLY_TOKEN',
        'KV_REST_API_TOKEN',
        'UPSTASH_REDIS_REST_TOKEN',
        'UPSTASH_REST_API_TOKEN',
    ], '');
}

function app_http_request($method, $url, $body = null, $headers = []) {
    $method = strtoupper($method);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        return [
            'ok' => $responseBody !== false && $error === '',
            'status' => $status,
            'body' => $responseBody === false ? '' : $responseBody,
            'error' => $error,
        ];
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body,
            'ignore_errors' => true,
            'timeout' => 20,
        ],
    ]);

    $responseBody = @file_get_contents($url, false, $context);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
        $status = (int)$matches[1];
    }

    return [
        'ok' => $responseBody !== false,
        'status' => $status,
        'body' => $responseBody === false ? '' : $responseBody,
        'error' => $responseBody === false ? 'http_request_failed' : '',
    ];
}

function app_kv_request($method, array $segments, $body = null, array $query = []) {
    $path = implode('/', array_map('rawurlencode', $segments));
    $url = app_kv_base_url() . '/' . $path;

    if (!empty($query)) {
        $url .= '?' . http_build_query($query);
    }

    $token = strtoupper((string)$method) === 'GET' ? app_kv_read_token() : app_kv_write_token();

    $headers = [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    ];

    if ($body !== null) {
        $headers[] = 'Content-Type: text/plain; charset=utf-8';
    }

    return app_http_request($method, $url, $body, $headers);
}

function app_kv_result($response, $default = null) {
    if (!$response['ok']) {
        return $default;
    }

    $decoded = json_decode($response['body'], true);
    if (!is_array($decoded) || !array_key_exists('result', $decoded)) {
        return $default;
    }

    return $decoded['result'];
}

function app_local_read_text($file) {
    $path = app_storage_path($file);
    $raw = @file_get_contents($path);

    if ($raw === false) {
        $seed = app_storage_seed_map();
        return $seed[basename($file)] ?? '';
    }

    return $raw;
}

function app_local_write_text($file, $value) {
    return @file_put_contents(app_storage_path($file), (string)$value, LOCK_EX) !== false;
}

function app_storage_read_text($file) {
    $file = basename($file);

    if (app_storage_backend() !== 'vercel_kv') {
        return app_local_read_text($file);
    }

    if ($file === 'pix_mode.txt') {
        $value = app_kv_result(app_kv_request('GET', ['get', app_storage_key('mode')]), null);
        return is_string($value) && $value !== '' ? $value : "desativo\n";
    }

    return app_storage_render_file($file);
}

function app_storage_write_text($file, $value) {
    $file = basename($file);

    if (app_storage_backend() !== 'vercel_kv') {
        return app_local_write_text($file, $value);
    }

    if ($file === 'pix_mode.txt') {
        return app_kv_result(app_kv_request('POST', ['set', app_storage_key('mode')], (string)$value), '') === 'OK';
    }

    return false;
}

function app_json_read($file, $defaultValue) {
    $raw = app_storage_read_text($file);
    $decoded = json_decode($raw, true);
    return json_last_error() === JSON_ERROR_NONE ? $decoded : $defaultValue;
}

function app_json_write($file, $value) {
    return app_storage_write_text($file, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
}

function app_list_read($file) {
    $file = basename($file);

    if (app_storage_backend() !== 'vercel_kv') {
        $value = app_json_read($file, []);
        return is_array($value) ? array_values($value) : [];
    }

    if ($file === 'admin_ips.json') {
        $result = app_kv_result(app_kv_request('GET', ['smembers', app_storage_key('admin_ips')]), []);
        return is_array($result) ? array_values($result) : [];
    }

    $result = app_kv_result(app_kv_request('GET', ['lrange', app_storage_key($file), '0', '-1']), []);
    if (!is_array($result)) {
        return [];
    }

    $items = [];
    foreach ($result as $entry) {
        $decoded = json_decode((string)$entry, true);
        if (is_array($decoded)) {
            $items[] = $decoded;
        }
    }

    return $items;
}

function app_list_write($file, $entries) {
    $file = basename($file);
    $entries = array_values(is_array($entries) ? $entries : []);

    if (app_storage_backend() !== 'vercel_kv') {
        return app_json_write($file, $entries);
    }

    if ($file === 'admin_ips.json') {
        app_kv_request('GET', ['del', app_storage_key('admin_ips')]);
        foreach ($entries as $entry) {
            app_kv_request('GET', ['sadd', app_storage_key('admin_ips'), (string)$entry]);
        }
        return true;
    }

    app_kv_request('GET', ['del', app_storage_key($file)]);
    foreach ($entries as $entry) {
        $payload = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        app_kv_request('POST', ['rpush', app_storage_key($file)], $payload === false ? '{}' : $payload);
    }

    return true;
}

function app_log_append($file, $entry, $limit = 200) {
    $file = basename($file);

    if (app_storage_backend() !== 'vercel_kv') {
        $items = app_list_read($file);
        array_unshift($items, $entry);
        if ($limit > 0 && count($items) > $limit) {
            $items = array_slice($items, 0, $limit);
        }
        app_list_write($file, $items);
        return $items;
    }

    $payload = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    app_kv_request('POST', ['lpush', app_storage_key($file)], $payload === false ? '{}' : $payload);
    if ($limit > 0) {
        app_kv_request('GET', ['ltrim', app_storage_key($file), '0', (string)($limit - 1)]);
    }

    return app_list_read($file);
}

function app_config_default() {
    return [
        'pixKey' => '',
        'apiCookie' => '',
        'updated_at' => '',
    ];
}

function app_config_read($file) {
    $file = basename($file);

    if (app_storage_backend() !== 'vercel_kv') {
        $config = app_json_read($file, app_config_default());
        return is_array($config) ? array_merge(app_config_default(), $config) : app_config_default();
    }

    $prefix = $file === 'pix_config_admin.json' ? 'pix_config_admin' : 'pix_config';

    return [
        'pixKey' => (string)(app_kv_result(app_kv_request('GET', ['get', app_storage_key($prefix . ':pixKey')]), '') ?: ''),
        'apiCookie' => (string)(app_kv_result(app_kv_request('GET', ['get', app_storage_key($prefix . ':apiCookie')]), '') ?: ''),
        'updated_at' => (string)(app_kv_result(app_kv_request('GET', ['get', app_storage_key($prefix . ':updated_at')]), '') ?: ''),
    ];
}

function app_config_write($file, $pixKey, $apiCookie) {
    $file = basename($file);
    $updatedAt = app_now_iso();

    if (app_storage_backend() !== 'vercel_kv') {
        return app_json_write($file, [
            'pixKey' => (string)$pixKey,
            'apiCookie' => (string)$apiCookie,
            'updated_at' => $updatedAt,
        ]);
    }

    $prefix = $file === 'pix_config_admin.json' ? 'pix_config_admin' : 'pix_config';
    app_kv_request('POST', ['set', app_storage_key($prefix . ':pixKey')], (string)$pixKey);
    app_kv_request('POST', ['set', app_storage_key($prefix . ':apiCookie')], (string)$apiCookie);
    app_kv_request('POST', ['set', app_storage_key($prefix . ':updated_at')], $updatedAt);
    return true;
}

function app_click_stats_default() {
    return [
        'consultar_clicks' => 0,
        'enter_clicks' => 0,
        'updated_at' => '',
        'reset_at' => '',
    ];
}

function app_click_stats_read() {
    if (app_storage_backend() !== 'vercel_kv') {
        $stats = app_json_read('click_stats.json', app_click_stats_default());
        return is_array($stats) ? array_merge(app_click_stats_default(), $stats) : app_click_stats_default();
    }

    return [
        'consultar_clicks' => (int)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('click_stats:consultar_clicks')]), 0) ?: 0),
        'enter_clicks' => (int)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('click_stats:enter_clicks')]), 0) ?: 0),
        'updated_at' => (string)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('click_stats:updated_at')]), '') ?: ''),
        'reset_at' => (string)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('click_stats:reset_at')]), '') ?: ''),
    ];
}

function app_click_stats_write($stats) {
    $stats = is_array($stats) ? array_merge(app_click_stats_default(), $stats) : app_click_stats_default();

    if (app_storage_backend() !== 'vercel_kv') {
        return app_json_write('click_stats.json', $stats);
    }

    app_kv_request('POST', ['set', app_storage_key('click_stats:consultar_clicks')], (string)((int)$stats['consultar_clicks']));
    app_kv_request('POST', ['set', app_storage_key('click_stats:enter_clicks')], (string)((int)$stats['enter_clicks']));
    app_kv_request('POST', ['set', app_storage_key('click_stats:updated_at')], (string)$stats['updated_at']);
    app_kv_request('POST', ['set', app_storage_key('click_stats:reset_at')], (string)$stats['reset_at']);
    return true;
}

function app_click_stats_increment($field) {
    if (app_storage_backend() !== 'vercel_kv') {
        $stats = app_click_stats_read();
        $stats[$field] = (int)($stats[$field] ?? 0) + 1;
        $stats['updated_at'] = app_now_iso();
        app_click_stats_write($stats);
        return $stats;
    }

    $allowed = ['consultar_clicks', 'enter_clicks'];
    if (!in_array($field, $allowed, true)) {
        $field = 'consultar_clicks';
    }

    $result = app_kv_result(app_kv_request('GET', ['incr', app_storage_key('click_stats:' . $field)]), 0);
    $updatedAt = app_now_iso();
    app_kv_request('POST', ['set', app_storage_key('click_stats:updated_at')], $updatedAt);

    return [
        'consultar_clicks' => $field === 'consultar_clicks' ? (int)$result : (int)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('click_stats:consultar_clicks')]), 0) ?: 0),
        'enter_clicks' => $field === 'enter_clicks' ? (int)$result : (int)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('click_stats:enter_clicks')]), 0) ?: 0),
        'updated_at' => $updatedAt,
        'reset_at' => (string)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('click_stats:reset_at')]), '') ?: ''),
    ];
}

function app_click_stats_reset() {
    $resetAt = app_now_iso();
    $stats = [
        'consultar_clicks' => 0,
        'enter_clicks' => 0,
        'updated_at' => $resetAt,
        'reset_at' => $resetAt,
    ];
    app_click_stats_write($stats);
    return $stats;
}

function app_stats_read() {
    $default = ['index_clicks2' => 0, 'pix_generated' => 0];

    if (app_storage_backend() !== 'vercel_kv') {
        $stats = app_json_read('stats.json', $default);
        return is_array($stats) ? array_merge($default, $stats) : $default;
    }

    return [
        'index_clicks2' => (int)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('stats:index_clicks2')]), 0) ?: 0),
        'pix_generated' => (int)(app_kv_result(app_kv_request('GET', ['get', app_storage_key('stats:pix_generated')]), 0) ?: 0),
    ];
}

function app_stats_write($stats) {
    $stats = is_array($stats) ? array_merge(['index_clicks2' => 0, 'pix_generated' => 0], $stats) : ['index_clicks2' => 0, 'pix_generated' => 0];

    if (app_storage_backend() !== 'vercel_kv') {
        return app_json_write('stats.json', $stats);
    }

    app_kv_request('POST', ['set', app_storage_key('stats:index_clicks2')], (string)((int)$stats['index_clicks2']));
    app_kv_request('POST', ['set', app_storage_key('stats:pix_generated')], (string)((int)$stats['pix_generated']));
    return true;
}

function app_stats_increment($field) {
    $allowed = ['index_clicks2', 'pix_generated'];
    if (!in_array($field, $allowed, true)) {
        return app_stats_read();
    }

    if (app_storage_backend() !== 'vercel_kv') {
        $stats = app_stats_read();
        $stats[$field] = (int)($stats[$field] ?? 0) + 1;
        app_stats_write($stats);
        return $stats;
    }

    app_kv_request('GET', ['incr', app_storage_key('stats:' . $field)]);
    return app_stats_read();
}

function app_mode_read() {
    return trim((string)app_storage_read_text('pix_mode.txt'));
}

function app_mode_write($value) {
    return app_storage_write_text('pix_mode.txt', trim((string)$value));
}

function app_admin_ips_read() {
    return app_list_read('admin_ips.json');
}

function app_admin_ip_add($ip) {
    $ip = trim((string)$ip);
    if ($ip === '') {
        return false;
    }

    if (app_storage_backend() !== 'vercel_kv') {
        $ips = app_admin_ips_read();
        if (!in_array($ip, $ips, true)) {
            $ips[] = $ip;
            app_list_write('admin_ips.json', $ips);
        }
        return true;
    }

    app_kv_request('GET', ['sadd', app_storage_key('admin_ips'), $ip]);
    return true;
}

function app_admin_ip_exists($ip) {
    $ip = trim((string)$ip);
    if ($ip === '') {
        return false;
    }

    if (app_storage_backend() !== 'vercel_kv') {
        return in_array($ip, app_admin_ips_read(), true);
    }

    $result = app_kv_result(app_kv_request('GET', ['sismember', app_storage_key('admin_ips'), $ip]), 0);
    return (int)$result === 1;
}

function app_storage_render_file($file) {
    $file = basename($file);

    switch ($file) {
        case 'pix_mode.txt':
            return app_mode_read() . "\n";
        case 'pix_config.json':
        case 'pix_config_admin.json':
            return json_encode(app_config_read($file), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        case 'click_stats.json':
            return json_encode(app_click_stats_read(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        case 'stats.json':
            return json_encode(app_stats_read(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        default:
            return json_encode(app_list_read($file), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}

function app_storage_file_exists($file) {
    $file = basename($file);
    return array_key_exists($file, app_storage_seed_map());
}

function app_storage_file_size($file) {
    return strlen((string)app_storage_render_file($file));
}
