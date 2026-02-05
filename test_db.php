<?php
/**
 * Database Connection Test Script for VendoraBangladesh
 *
 * This script tests the connection to the remote MySQL database
 * to diagnose connection issues causing slow page loads.
 *
 * Usage: php test_db.php [--password=PASSWORD]
 *
 * If password is not provided as argument, it will be read from .env file.
 */

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Colors for CLI output (Windows compatible)
if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    define('COLOR_RESET', '');
    define('COLOR_GREEN', '');
    define('COLOR_RED', '');
    define('COLOR_YELLOW', '');
    define('COLOR_CYAN', '');
    define('COLOR_BLUE', '');
} else {
    define('COLOR_RESET', "\033[0m");
    define('COLOR_GREEN', "\033[32m");
    define('COLOR_RED', "\033[31m");
    define('COLOR_YELLOW', "\033[33m");
    define('COLOR_CYAN', "\033[36m");
    define('COLOR_BLUE', "\033[34m");
}

// Helper functions
function print_success($message) {
    echo COLOR_GREEN . "✓ " . $message . COLOR_RESET . PHP_EOL;
}

function print_error($message) {
    echo COLOR_RED . "✗ " . $message . COLOR_RESET . PHP_EOL;
}

function print_warning($message) {
    echo COLOR_YELLOW . "! " . $message . COLOR_RESET . PHP_EOL;
}

function print_info($message) {
    echo COLOR_CYAN . "➜ " . $message . COLOR_RESET . PHP_EOL;
}

function print_step($message) {
    echo PHP_EOL . COLOR_BLUE . "==> " . $message . COLOR_RESET . PHP_EOL;
    echo str_repeat("=", 60) . PHP_EOL;
}

/**
 * Read database configuration from .env file
 */
function read_db_config_from_env() {
    $env_file = __DIR__ . '/.env';
    if (!file_exists($env_file)) {
        return false;
    }

    $env_content = file_get_contents($env_file);

    // Parse database configuration
    $config = [
        'host' => 'mysql-vendorabd.alwaysdata.net',
        'database' => 'vendorabd_main',
        'username' => 'vendorabd',
        'password' => '',
        'port' => '3306'
    ];

    // Extract values from .env file
    $patterns = [
        'host' => '/DB_HOST=(.*)/',
        'database' => '/DB_DATABASE=(.*)/',
        'username' => '/DB_USERNAME=(.*)/',
        'password' => '/DB_PASSWORD=(.*)/',
        'port' => '/DB_PORT=(.*)/'
    ];

    foreach ($patterns as $key => $pattern) {
        if (preg_match($pattern, $env_content, $matches)) {
            $config[$key] = trim($matches[1]);
        }
    }

    return $config;
}

/**
 * Test MySQL connection
 */
function test_mysql_connection($host, $username, $password, $database, $port = 3306) {
    print_step("Testing MySQL Connection");

    echo "Host: " . $host . PHP_EOL;
    echo "Port: " . $port . PHP_EOL;
    echo "Username: " . $username . PHP_EOL;
    echo "Database: " . $database . PHP_EOL;
    echo "Password: " . (empty($password) ? "(empty)" : "***" . str_repeat("*", min(3, strlen($password)))) . PHP_EOL;
    echo PHP_EOL;

    $start_time = microtime(true);

    try {
        // Test basic connection without database
        print_info("Testing connection to MySQL server...");
        $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 10, // 10 second timeout
        ]);

        $connection_time = round((microtime(true) - $start_time) * 1000, 2);
        print_success("Connected to MySQL server in {$connection_time}ms");

        // Get MySQL version
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();
        print_info("MySQL Version: " . $version);

        // Test database access
        print_info("Testing access to database '{$database}'...");
        $pdo->exec("USE `{$database}`");
        print_success("Database '{$database}' is accessible");

        // Get table count
        $stmt = $pdo->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $table_count = count($tables);

        print_info("Found {$table_count} tables in database");

        if ($table_count > 0) {
            echo "First 5 tables: " . implode(', ', array_slice($tables, 0, 5));
            if ($table_count > 5) {
                echo " ... and " . ($table_count - 5) . " more";
            }
            echo PHP_EOL;
        }

        // Test a simple query
        print_info("Testing a simple query...");
        $test_query_start = microtime(true);
        $result = $pdo->query("SELECT 1 as test_value")->fetch(PDO::FETCH_ASSOC);
        $query_time = round((microtime(true) - $test_query_start) * 1000, 2);

        if ($result && $result['test_value'] == 1) {
            print_success("Simple query executed successfully in {$query_time}ms");
        }

        // Check for Botble CMS tables
        $botble_tables = ['users', 'pages', 'posts', 'menus', 'settings'];
        $found_botble_tables = [];

        foreach ($botble_tables as $table) {
            try {
                $pdo->query("SELECT 1 FROM `{$table}` LIMIT 1");
                $found_botble_tables[] = $table;
            } catch (Exception $e) {
                // Table doesn't exist or not accessible
            }
        }

        if (!empty($found_botble_tables)) {
            print_success("Found Botble CMS tables: " . implode(', ', $found_botble_tables));
        } else {
            print_warning("No Botble CMS tables found. Database might be empty.");
        }

        return [
            'success' => true,
            'connection_time' => $connection_time,
            'tables' => $tables,
            'version' => $version,
            'pdo' => $pdo
        ];

    } catch (PDOException $e) {
        $error_time = round((microtime(true) - $start_time) * 1000, 2);
        $error_code = $e->getCode();
        $error_message = $e->getMessage();

        print_error("Connection failed after {$error_time}ms");
        echo "Error Code: " . $error_code . PHP_EOL;
        echo "Error Message: " . $error_message . PHP_EOL;

        // Provide troubleshooting tips based on error
        print_step("Troubleshooting Tips");

        if (strpos($error_message, 'Access denied') !== false) {
            print_warning("Authentication failed. Check:");
            echo "  • Username: '{$username}'" . PHP_EOL;
            echo "  • Password: " . (empty($password) ? "(empty - might need password)" : "set but might be incorrect") . PHP_EOL;
            echo "  • Host permissions for user '{$username}' from your IP" . PHP_EOL;
        } elseif (strpos($error_message, 'Unknown database') !== false) {
            print_warning("Database '{$database}' doesn't exist.");
            echo "  • Check if database name is correct" . PHP_EOL;
            echo "  • Create database if it doesn't exist" . PHP_EOL;
        } elseif (strpos($error_message, 'Connection refused') !== false ||
                  strpos($error_message, 'No route to host') !== false ||
                  strpos($error_message, 'getaddrinfo') !== false) {
            print_warning("Cannot connect to MySQL server.");
            echo "  • Check if host '{$host}' is correct" . PHP_EOL;
            echo "  • Verify MySQL server is running on port {$port}" . PHP_EOL;
            echo "  • Check firewall/network connectivity" . PHP_EOL;
            echo "  • For remote hosts, ensure remote connections are allowed" . PHP_EOL;
        } elseif (strpos($error_message, 'timed out') !== false) {
            print_warning("Connection timeout.");
            echo "  • Network might be slow or blocked" . PHP_EOL;
            echo "  • MySQL server might be overloaded" . PHP_EOL;
            echo "  • Check your internet connection" . PHP_EOL;
        }

        return [
            'success' => false,
            'error' => $error_message,
            'code' => $error_code,
            'connection_time' => $error_time
        ];
    }
}

/**
 * Check PHP extensions
 */
function check_php_extensions() {
    print_step("Checking PHP Extensions");

    $required = [
        'pdo' => 'PDO (PHP Data Objects)',
        'pdo_mysql' => 'PDO MySQL Driver',
        'mbstring' => 'Multibyte String',
    ];

    $optional = [
        'curl' => 'cURL (for HTTP requests)',
        'gd' => 'GD Image Library',
        'zip' => 'ZIP Archive',
    ];

    $all_required_ok = true;

    foreach ($required as $ext => $desc) {
        if (extension_loaded($ext)) {
            print_success("✓ {$desc}");
        } else {
            print_error("✗ {$desc} - REQUIRED AND MISSING");
            $all_required_ok = false;
        }
    }

    foreach ($optional as $ext => $desc) {
        if (extension_loaded($ext)) {
            print_info("✓ {$desc}");
        } else {
            print_warning("! {$desc} - Optional");
        }
    }

    return $all_required_ok;
}

/**
 * Parse command line arguments
 */
function parse_arguments() {
    global $argv;

    $password = '';

    foreach ($argv as $arg) {
        if (strpos($arg, '--password=') === 0) {
            $password = substr($arg, 11);
        } elseif ($arg === '--help' || $arg === '-h') {
            echo "Database Connection Test Script" . PHP_EOL;
            echo "Usage: php test_db.php [--password=YOUR_PASSWORD]" . PHP_EOL;
            echo PHP_EOL;
            echo "Options:" . PHP_EOL;
            echo "  --password=PASSWORD   Set database password (otherwise read from .env)" . PHP_EOL;
            echo "  --help, -h            Show this help message" . PHP_EOL;
            exit(0);
        }
    }

    return ['password' => $password];
}

/**
 * Main function
 */
function main() {
    global $argv;

    echo COLOR_BLUE . str_repeat("=", 60) . COLOR_RESET . PHP_EOL;
    echo COLOR_BLUE . "VendoraBangladesh Database Connection Test" . COLOR_RESET . PHP_EOL;
    echo COLOR_BLUE . str_repeat("=", 60) . COLOR_RESET . PHP_EOL;
    echo PHP_EOL;

    // Check PHP extensions first
    $extensions_ok = check_php_extensions();
    if (!$extensions_ok) {
        print_error("Missing required PHP extensions. Cannot proceed.");
        echo PHP_EOL;
        echo "To fix on Windows (XAMPP/WAMP):" . PHP_EOL;
        echo "  1. Open php.ini" . PHP_EOL;
        echo "  2. Uncomment: extension=pdo_mysql" . PHP_EOL;
        echo "  3. Restart web server" . PHP_EOL;
        exit(1);
    }

    // Parse command line arguments
    $args = parse_arguments();

    // Read configuration
    print_step("Reading Configuration");

    $config = read_db_config_from_env();
    if (!$config) {
        print_error("Could not read .env file");
        $config = [
            'host' => 'mysql-vendorabd.alwaysdata.net',
            'database' => 'vendorabd_main',
            'username' => 'vendorabd',
            'password' => '',
            'port' => '3306'
        ];
        print_warning("Using default configuration");
    }

    // Override password if provided via command line
    if (!empty($args['password'])) {
        $config['password'] = $args['password'];
        print_info("Using password from command line argument");
    }

    // Test connection
    $result = test_mysql_connection(
        $config['host'],
        $config['username'],
        $config['password'],
        $config['database'],
        $config['port']
    );

    // Summary
    print_step("Test Summary");

    if ($result['success']) {
        print_success("DATABASE CONNECTION SUCCESSFUL!");
        echo PHP_EOL;
        echo "Connection Details:" . PHP_EOL;
        echo "  • Server: {$config['host']}:{$config['port']}" . PHP_EOL;
        echo "  • Database: {$config['database']}" . PHP_EOL;
        echo "  • User: {$config['username']}" . PHP_EOL;
        echo "  • Connection Time: {$result['connection_time']}ms" . PHP_EOL;
        echo "  • MySQL Version: {$result['version']}" . PHP_EOL;
        echo "  • Tables Found: " . count($result['tables']) . PHP_EOL;
        echo PHP_EOL;

        if (count($result['tables']) === 0) {
            print_warning("Database is empty. You may need to run migrations:");
            echo "  php artisan migrate" . PHP_EOL;
        } else {
            print_success("Database is ready for use!");
        }

        echo PHP_EOL;
        print_info("Your application should now connect properly.");
        print_info("If pages still load slowly, check application caching:");
        echo "  php artisan optimize:clear" . PHP_EOL;

    } else {
        print_error("DATABASE CONNECTION FAILED!");
        echo PHP_EOL;
        echo "This is likely causing the slow page loads (30+ second timeouts)." . PHP_EOL;
        echo PHP_EOL;
        print_warning("Immediate Actions:");
        echo "  1. Verify database credentials with your hosting provider" . PHP_EOL;
        echo "  2. Check if remote MySQL connections are allowed" . PHP_EOL;
        echo "  3. Test with a different MySQL client (like phpMyAdmin)" . PHP_EOL;
        echo "  4. For local development, use local MySQL or SQLite" . PHP_EOL;
        echo PHP_EOL;

        print_info("To switch to local MySQL (XAMPP/WAMP/MAMP):");
        echo "  Update .env with:" . PHP_EOL;
        echo "  DB_HOST=127.0.0.1" . PHP_EOL;
        echo "  DB_DATABASE=vendora_local" . PHP_EOL;
        echo "  DB_USERNAME=root" . PHP_EOL;
        echo "  DB_PASSWORD=" . PHP_EOL;
    }

    echo PHP_EOL;
    echo COLOR_BLUE . str_repeat("=", 60) . COLOR_RESET . PHP_EOL;
    echo "Test completed at: " . date('Y-m-d H:i:s') . PHP_EOL;
}

// Run the script
try {
    main();
} catch (Exception $e) {
    print_error("Unhandled error: " . $e->getMessage());
    exit(1);
}
