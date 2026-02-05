<?php

// test-db.php
echo '<h2>TiDB Connection Test</h2>';

// Test 1: Check if SSL certificate exists
echo '<h3>1. SSL Certificate Check:</h3>';
$certPath = '/home/sites/34b/8/800abb2537/vendorabd.com/storage/tidb-ca.pem';
if (file_exists($certPath)) {
    echo '✅ Certificate exists<br>';
    echo 'Readable: '.(is_readable($certPath) ? 'Yes' : 'No').'<br>';
} else {
    echo '❌ Certificate NOT found<br>';
}

// Test 2: Check PDO MySQL extension
echo '<h3>2. PDO MySQL Extension:</h3>';
if (extension_loaded('pdo_mysql')) {
    echo '✅ PDO MySQL is loaded<br>';
} else {
    echo '❌ PDO MySQL is NOT loaded<br>';
}

// Test 3: Try connection WITHOUT SSL first
echo '<h3>3. Connection Test (No SSL):</h3>';
try {
    $pdo = new PDO(
        'mysql:host=gateway01.eu-central-1.prod.aws.tidbcloud.com;port=4000;dbname=vendora_bd',
        '4HxjUM1axnNaKBX.root',
        'zwQz2ZusjOCbOr5E'
    );
    echo '✅ Connection WITHOUT SSL: SUCCESS<br>';
} catch (PDOException $e) {
    echo '❌ Connection WITHOUT SSL FAILED: '.$e->getMessage().'<br>';
}

// Test 4: Try connection WITH SSL
echo '<h3>4. Connection Test (With SSL):</h3>';
try {
    $pdo = new PDO(
        'mysql:host=gateway01.eu-central-1.prod.aws.tidbcloud.com;port=4000;dbname=vendora_bd',
        '4HxjUM1axnNaKBX.root',
        'zwQz2ZusjOCbOr5E',
        [
            PDO::MYSQL_ATTR_SSL_CA => $certPath,
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
        ]
    );
    echo '✅ Connection WITH SSL: SUCCESS<br>';
} catch (PDOException $e) {
    echo '❌ Connection WITH SSL FAILED: '.$e->getMessage().'<br>';
}

// Test 5: Check Laravel config
echo '<h3>5. Laravel Configuration:</h3>';
echo 'DB_HOST from .env: '.(getenv('DB_HOST') ?: 'Not set').'<br>';
echo 'DB_PORT from .env: '.(getenv('DB_PORT') ?: 'Not set').'<br>';
echo 'DB_DATABASE from .env: '.(getenv('DB_DATABASE') ?: 'Not set').'<br>';
