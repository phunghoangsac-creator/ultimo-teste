<?php
function app_auth_secret() {
    return hash('sha256', __DIR__ . '|vercel-panel-auth|v1');
}

function app_signed_cookie_name($scope) {
    return 'panel_data_' . preg_replace('/[^a-z0-9_]/i', '_', strtolower((string)$scope));
}

function app_auth_cookie_name($scope) {
    return 'panel_auth_' . preg_replace('/[^a-z0-9_]/i', '_', strtolower((string)$scope));
}

function app_auth_cookie_options($expires) {
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function app_signed_cookie_set($scope, array $data, $ttlSeconds = 31536000) {
    $expiresAt = time() + $ttlSeconds;
    $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($payload === false) {
        return false;
    }

    $encoded = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    $signature = hash_hmac('sha256', $scope . '|' . $expiresAt . '|' . $encoded, app_auth_secret());
    $token = $expiresAt . '.' . $encoded . '.' . $signature;

    setcookie(app_signed_cookie_name($scope), $token, app_auth_cookie_options($expiresAt));
    $_COOKIE[app_signed_cookie_name($scope)] = $token;
    return true;
}

function app_signed_cookie_get($scope) {
    $cookieName = app_signed_cookie_name($scope);
    $token = isset($_COOKIE[$cookieName]) ? (string)$_COOKIE[$cookieName] : '';

    if ($token === '' || substr_count($token, '.') < 2) {
        return null;
    }

    [$expiresAt, $encoded, $signature] = explode('.', $token, 3);

    if (!ctype_digit($expiresAt) || (int)$expiresAt < time()) {
        return null;
    }

    $expected = hash_hmac('sha256', $scope . '|' . $expiresAt . '|' . $encoded, app_auth_secret());
    if (!hash_equals($expected, $signature)) {
        return null;
    }

    $payload = base64_decode(strtr($encoded, '-_', '+/'));
    if ($payload === false) {
        return null;
    }

    $decoded = json_decode($payload, true);
    return is_array($decoded) ? $decoded : null;
}

function app_signed_cookie_clear($scope) {
    setcookie(app_signed_cookie_name($scope), '', app_auth_cookie_options(time() - 3600));
    unset($_COOKIE[app_signed_cookie_name($scope)]);
}

function app_panel_config_scope($panelScope) {
    return 'config_' . preg_replace('/[^a-z0-9_]/i', '_', strtolower((string)$panelScope));
}

function app_panel_config_set($panelScope, $pixKey, $apiCookie, $updatedAt = '') {
    return app_signed_cookie_set(app_panel_config_scope($panelScope), [
        'pixKey' => (string)$pixKey,
        'apiCookie' => (string)$apiCookie,
        'updated_at' => (string)$updatedAt,
    ]);
}

function app_panel_config_get($panelScope) {
    $data = app_signed_cookie_get(app_panel_config_scope($panelScope));
    if (!is_array($data)) {
        return [
            'pixKey' => '',
            'apiCookie' => '',
            'updated_at' => '',
        ];
    }

    return [
        'pixKey' => isset($data['pixKey']) ? (string)$data['pixKey'] : '',
        'apiCookie' => isset($data['apiCookie']) ? (string)$data['apiCookie'] : '',
        'updated_at' => isset($data['updated_at']) ? (string)$data['updated_at'] : '',
    ];
}

function app_auth_sign($scope, $expiresAt, $password) {
    return hash_hmac('sha256', $scope . '|' . $expiresAt, app_auth_secret() . '|' . $password);
}

function app_auth_set($scope, $password, $ttlSeconds = 2592000) {
    $expiresAt = time() + $ttlSeconds;
    $token = $expiresAt . '.' . app_auth_sign($scope, $expiresAt, $password);
    setcookie(app_auth_cookie_name($scope), $token, app_auth_cookie_options($expiresAt));
    $_COOKIE[app_auth_cookie_name($scope)] = $token;
}

function app_auth_clear($scope) {
    setcookie(app_auth_cookie_name($scope), '', app_auth_cookie_options(time() - 3600));
    unset($_COOKIE[app_auth_cookie_name($scope)]);
}

function app_auth_check($scope, $password) {
    $cookieName = app_auth_cookie_name($scope);
    $token = isset($_COOKIE[$cookieName]) ? (string)$_COOKIE[$cookieName] : '';

    if ($token === '' || strpos($token, '.') === false) {
        return false;
    }

    [$expiresAt, $signature] = explode('.', $token, 2);

    if (!ctype_digit($expiresAt) || (int)$expiresAt < time()) {
        return false;
    }

    $expected = app_auth_sign($scope, $expiresAt, $password);
    return hash_equals($expected, $signature);
}
