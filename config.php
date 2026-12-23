<?php
/**
 * Safe configuration loader.
 *
 * Secrets must be supplied through environment variables or an external PHP
 * file identified by DT_CONFIG_FILE. The external file must live outside the
 * web root and return an array using the keys below.
 */
$external = [];
$externalPath = trim((string) getenv('DT_CONFIG_FILE'));
if ($externalPath !== '') {
    if (!is_file($externalPath) || !is_readable($externalPath)) {
        throw new RuntimeException('DT_CONFIG_FILE is not readable.');
    }
    $external = require $externalPath;
    if (!is_array($external)) {
        throw new RuntimeException('DT_CONFIG_FILE must return a configuration array.');
    }
}

$value = static function (string $environmentKey, string $arrayKey, $default = null) use ($external) {
    $environmentValue = getenv($environmentKey);
    if ($environmentValue !== false && $environmentValue !== '') {
        return $environmentValue;
    }
    return array_key_exists($arrayKey, $external) ? $external[$arrayKey] : $default;
};

$config = [
    'host'         => (string) $value('DT_DB_HOST', 'host', '127.0.0.1'),
    'port'         => (int) $value('DT_DB_PORT', 'port', 3306),
    'database'     => (string) $value('DT_DB_DATABASE', 'database', ''),
    'username'     => (string) $value('DT_DB_USERNAME', 'username', ''),
    'password'     => (string) $value('DT_DB_PASSWORD', 'password', ''),
    'setup_token'  => (string) $value('DT_SETUP_TOKEN', 'setup_token', ''),
    'app_env'      => (string) $value('DT_APP_ENV', 'app_env', 'production'),
    'force_https'  => filter_var($value('DT_FORCE_HTTPS', 'force_https', false), FILTER_VALIDATE_BOOLEAN),
    'session_name' => (string) $value('DT_SESSION_NAME', 'session_name', 'dt_workspace'),
    'log_path'     => (string) $value('DT_LOG_PATH', 'log_path', ''),
    'app_key'      => (string) $value('DT_APP_KEY', 'app_key', ''),
    'allow_web_install' => filter_var($value('DT_ALLOW_WEB_INSTALL', 'allow_web_install', false), FILTER_VALIDATE_BOOLEAN),
];

if ($config['database'] === '' || $config['username'] === '') {
    throw new RuntimeException('Database configuration is missing. Set DT_CONFIG_FILE or DT_DB_* environment variables.');
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $config['database'])) {
    throw new RuntimeException('Database name contains unsupported characters.');
}
if ($config['port'] < 1 || $config['port'] > 65535) {
    throw new RuntimeException('Database port is invalid.');
}
if ($config['app_env'] === 'production' && $config['password'] === '') {
    throw new RuntimeException('A blank database password is not allowed in production.');
}

return $config;
