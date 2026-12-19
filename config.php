<?php

$appEnv = getenv('APP_ENV') ?: 'development';
$isProduction = $appEnv === 'production';
$localDefaults = [
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => 'adey_beauty',
    'DB_USER' => 'root',
    'DB_PASS' => '',
];
$dbSettings = [];
$missingSettings = [];

foreach (array_keys($localDefaults) as $name) {
    $value = getenv($name);
    if ($value === false) {
        if ($isProduction) {
            $missingSettings[] = $name;
            continue;
        }
        $value = $localDefaults[$name];
    }
    if ($isProduction && $value === '') {
        $missingSettings[] = $name;
        continue;
    }
    $dbSettings[$name] = $value;
}

$configurationFailure = static function () {
    error_log('Application configuration error.');
    http_response_code(500);
    exit('Application configuration error. Please contact the administrator.');
};

if ($missingSettings) {
    $configurationFailure();
}

$dbPort = filter_var($dbSettings['DB_PORT'], FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
if ($dbPort === false) {
    $configurationFailure();
}

define('DB_HOST', $dbSettings['DB_HOST']);
define('DB_PORT', (string)$dbPort);
define('DB_NAME', $dbSettings['DB_NAME']);
define('DB_USER', $dbSettings['DB_USER']);
define('DB_PASS', $dbSettings['DB_PASS']);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ];

    if ($isProduction || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
        $sslCa = getenv('DB_SSL_CA');
        if ($sslCa === false || $sslCa === '') {
            $locations = function_exists('openssl_get_cert_locations')
                ? openssl_get_cert_locations()
                : [];
            $sslCa = $locations['default_cert_file'] ?? '';
        }
        if (!is_string($sslCa) || $sslCa === '' || !is_readable($sslCa)) {
            $configurationFailure();
        }

        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    $pdo = new PDO(
        "mysql:host=" . DB_HOST .
        ";port=" . DB_PORT .
        ";dbname=" . DB_NAME .
        ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        $options
    );
    // The order-number sequence and payment workflows rely on real row locks.
    // Some TiDB Cloud tiers expose tidb_txn_mode as read-only, so verify the
    // effective mode instead of trying to change it from the application.
    $serverVersion = (string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    if (stripos($serverVersion, 'tidb') !== false) {
        $transactionMode = strtolower((string)$pdo->query('SELECT @@tidb_txn_mode')->fetchColumn());
        if ($transactionMode !== 'pessimistic') {
            error_log('TiDB transaction mode must be pessimistic for safe order and payment row locking.');
            http_response_code(500);
            exit('Database transaction mode is not supported. Please contact the administrator.');
        }
    }

} catch (PDOException $e) {

    error_log('Database connection failed.');

    http_response_code(500);

    exit('Database connection failed. Please try again later.');
}
