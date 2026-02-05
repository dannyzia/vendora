<?php

// Script to create a Page named 'Auction' in the Botble `pages` table if it doesn't exist.
$env = file_get_contents(__DIR__.'/../.env');
function env_value($key, $env)
{
    if (preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', $env, $m)) {
        return trim(trim($m[1]), "\"'");
    }

    return null;
}
$db_host = env_value('DB_HOST', $env) ?: '127.0.0.1';
$db_port = env_value('DB_PORT', $env) ?: '3306';
$db_name = env_value('DB_DATABASE', $env) ?: '';
$db_user = env_value('DB_USERNAME', $env) ?: '';
$db_pass = env_value('DB_PASSWORD', $env) ?: '';
$charset = 'utf8mb4';
$dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$charset}";
$pdoOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];
$sslCa = env_value('MYSQL_ATTR_SSL_CA', $env);
if ($sslCa) {
    if (defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
    } else {
        echo "Warning: PDO MySQL SSL CA constant not available; attempting without explicit CA.\n";
    }
}
try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $pdoOptions);
} catch (Exception $e) {
    echo 'Error connecting to DB: '.$e->getMessage().PHP_EOL;
    exit(1);
}
// Check table exists
$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = ? AND table_name = 'pages'");
$stmt->execute([$db_name]);
if (! $stmt->fetchColumn()) {
    echo "Table 'pages' does not exist in database {$db_name}. Aborting.\n";
    exit(1);
}
// Get columns
$stmt = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = ? AND table_name = 'pages'");
$stmt->execute([$db_name]);
$columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
$desired = ['name', 'slug', 'content', 'description', 'author_id', 'status', 'template', 'image', 'created_at', 'updated_at'];
$use = array_values(array_intersect($desired, $columns));
if (empty($use)) {
    echo "No compatible columns found in pages table.\n";
    exit(1);
}
// Determine uniqueness column (prefer slug, alias, name)
$slug = 'auctions';
$uniqueCol = null;
$prefs = ['slug', 'alias', 'key', 'name'];
foreach ($prefs as $p) {
    if (in_array($p, $columns)) {
        $uniqueCol = $p;
        break;
    }
}
if ($uniqueCol) {
    $checkSql = "SELECT COUNT(*) FROM pages WHERE `{$uniqueCol}` = ?";
    try {
        $cstmt = $pdo->prepare($checkSql);
        $cstmt->execute([$uniqueCol === 'name' ? 'Auction' : $slug]);
        if ($cstmt->fetchColumn() > 0) {
            echo "A page with {$uniqueCol} '".($uniqueCol === 'name' ? 'Auction' : $slug)."' already exists. Nothing to do.\n";
            exit(0);
        }
    } catch (Exception $e) {
        echo 'Error checking existing pages: '.$e->getMessage().PHP_EOL;
        exit(1);
    }
} else {
    echo 'No suitable unique column found (slug/alias/name). Columns: '.implode(',', $columns)."\n";
    exit(1);
}
$now = date('Y-m-d H:i:s');
$values = [];
foreach ($use as $col) {
    switch ($col) {
        case 'name': $values[$col] = 'Auction';
            break;
        case 'slug': $values[$col] = $slug;
            break;
        case 'content': $values[$col] = '<p>Auctions listing page. Edit content here via Admin -> Pages.</p>';
            break;
        case 'description': $values[$col] = 'Auction listing page';
            break;
        case 'author_id': $values[$col] = 1;
            break;
        case 'status': $values[$col] = 'published';
            break;
        case 'template': $values[$col] = 'default';
            break;
        case 'image': $values[$col] = null;
            break;
        case 'created_at': $values[$col] = $now;
            break;
        case 'updated_at': $values[$col] = $now;
            break;
        default: $values[$col] = null;
            break;
    }
}
$sql = 'INSERT INTO pages ('.implode(',', array_map(function ($c) {
    return "`$c`";
}, array_keys($values))).') VALUES ('.implode(',', array_fill(0, count($values), '?')).')';
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($values));
    echo "Page 'Auction' created with slug '{$slug}'. You can now edit it in the admin Pages screen.\n";
} catch (Exception $e) {
    echo 'Insert error: '.$e->getMessage().PHP_EOL;
    exit(1);
}
