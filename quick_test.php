<?php
/**
 * Quick Server Test for VendoraBangladesh
 *
 * This script tests the local development server to diagnose
 * loading speed and formatting issues.
 *
 * Usage: php quick_test.php
 */

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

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
    echo str_repeat("=", 50) . PHP_EOL;
}

/**
 * Check if port 8000 is already in use
 */
function is_port_in_use($port = 8000) {
    $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1);
    if ($connection) {
        fclose($connection);
        return true;
    }
    return false;
}

/**
 * Start PHP built-in server if not running
 */
function start_php_server() {
    if (is_port_in_use(8000)) {
        print_success("Server is already running on port 8000");
        return true;
    }

    print_info("Starting PHP built-in server on port 8000...");

    // Start server in background (Windows compatible)
    $command = 'php -S localhost:8000 -t public';

    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows: start in background
        pclose(popen('start /B ' . $command, 'r'));
    } else {
        // Linux/Mac: start in background
        exec($command . ' > /dev/null 2>&1 &');
    }

    // Wait for server to start
    print_info("Waiting for server to start...");
    $max_attempts = 10;
    for ($i = 1; $i <= $max_attempts; $i++) {
        sleep(1);
        if (is_port_in_use(8000)) {
            print_success("Server started successfully on http://localhost:8000");
            return true;
        }
        echo "Attempt $i/$max_attempts..." . PHP_EOL;
    }

    print_error("Failed to start server after $max_attempts attempts");
    return false;
}

/**
 * Test server response
 */
function test_server_response() {
    $url = 'http://localhost:8000';
    $timeout = 15; // Increased timeout for database connections

    print_step("Testing Server Response");
    print_info("URL: " . $url);
    print_info("Timeout: " . $timeout . " seconds");

    $start_time = microtime(true);

    // Use file_get_contents with stream context
    $context = stream_context_create([
        'http' => [
            'timeout' => $timeout,
            'user_agent' => 'VendoraBangladesh Test Script',
        ]
    ]);

    $response = @file_get_contents($url, false, $context);
    $response_time = microtime(true) - $start_time;

    if ($response === false) {
        $error = error_get_last()['message'] ?? 'Unknown error';
        print_error("Failed to get response from server");
        echo "Error: " . $error . PHP_EOL;
        echo "Response time: " . round($response_time, 2) . " seconds" . PHP_EOL;
        return false;
    }

    // Analyze response
    $response_ms = round($response_time * 1000, 2);
    $content_length = strlen($response);

    echo "Response time: " . $response_ms . " ms" . PHP_EOL;
    echo "Content length: " . $content_length . " bytes" . PHP_EOL;

    // Check response time
    if ($response_time > 5) {
        print_warning("Response is SLOW (>5 seconds)");
        echo "This was the original issue - page taking too long to load" . PHP_EOL;
    } elseif ($response_time > 2) {
        print_warning("Response is moderate (2-5 seconds)");
    } else {
        print_success("Response is FAST (<2 seconds)");
    }

    // Check for common errors
    $issues = [];

    // Database errors
    if (stripos($response, 'SQLSTATE') !== false ||
        stripos($response, 'PDOException') !== false ||
        stripos($response, 'could not find driver') !== false ||
        stripos($response, 'Connection refused') !== false) {
        $issues[] = "Database connection error";
    }

    // MySQL specific errors
    if (stripos($response, 'No connection could be made') !== false) {
        $issues[] = "MySQL server not running (check XAMPP/WAMP/MAMP)";
    }

    // Class/Service errors
    if (stripos($response, 'Class not found') !== false ||
        stripos($response, 'Target class') !== false) {
        $issues[] = "PHP class loading issue (clear cache with: php artisan optimize:clear)";
    }

    // Asset/Formatting errors
    if (stripos($response, 'Vite manifest') !== false ||
        (stripos($response, 'CSS') === false &&
         stripos($response, 'stylesheet') === false &&
         stripos($response, '<style') === false)) {
        $issues[] = "CSS/Assets not loading (check APP_URL in .env)";
    }

    // Check if it's valid HTML
    if (stripos($response, '<html') === false &&
        stripos($response, '<!DOCTYPE') === false) {
        $issues[] = "Response doesn't appear to be valid HTML";
    }

    // Display issues
    if (!empty($issues)) {
        print_warning("Issues detected:");
        foreach ($issues as $issue) {
            echo "  • " . $issue . PHP_EOL;
        }
    } else {
        print_success("No major issues detected in response");
    }

    // Show response preview
    print_step("Response Preview (first 500 characters)");
    $preview = substr($response, 0, 500);
    echo htmlspecialchars($preview);
    if (strlen($response) > 500) {
        echo PHP_EOL . "... (truncated)" . PHP_EOL;
    }

    return true;
}

/**
 * Check .env configuration
 */
function check_env_config() {
    print_step("Checking .env Configuration");

    if (!file_exists('.env')) {
        print_error(".env file not found");
        return false;
    }

    $env_content = file_get_contents('.env');

    // Check critical settings
    $checks = [
        'APP_URL=http://localhost:8000' => 'Local development URL',
        'APP_DEBUG=true' => 'Debug mode enabled',
        'APP_ENV=local' => 'Local environment',
        'DB_CONNECTION=mysql' => 'MySQL database',
        'DB_HOST=127.0.0.1' => 'Local MySQL host',
        'DB_PORT=3306' => 'MySQL port 3306',
    ];

    $all_ok = true;
    foreach ($checks as $check => $description) {
        if (strpos($env_content, $check) !== false) {
            print_success($description . " ✓");
        } else {
            print_warning($description . " - NOT FOUND");
            $all_ok = false;
        }
    }

    return $all_ok;
}

/**
 * Check PHP extensions
 */
function check_php_extensions() {
    print_step("Checking PHP Extensions");

    $required = [
        'pdo' => 'PDO (Database)',
        'pdo_mysql' => 'PDO MySQL',
        'mbstring' => 'Multibyte String',
        'curl' => 'cURL',
    ];

    $all_ok = true;
    foreach ($required as $ext => $desc) {
        if (extension_loaded($ext)) {
            print_success($desc . " ✓");
        } else {
            print_error($desc . " - MISSING");
            $all_ok = false;
        }
    }

    return $all_ok;
}

/**
 * Main function
 */
function main() {
    echo COLOR_BLUE . str_repeat("=", 60) . COLOR_RESET . PHP_EOL;
    echo COLOR_BLUE . "VendoraBangladesh Quick Server Test" . COLOR_RESET . PHP_EOL;
    echo COLOR_BLUE . str_repeat("=", 60) . COLOR_RESET . PHP_EOL;
    echo PHP_EOL;

    print_info("This script will test your local development server.");
    print_info("It will check configuration, start the server if needed,");
    print_info("and test the response time and formatting.");
    echo PHP_EOL;

    // Run checks
    $ext_ok = check_php_extensions();
    $env_ok = check_env_config();

    if (!$ext_ok) {
        print_warning("Missing PHP extensions may cause issues.");
    }

    if (!$env_ok) {
        print_warning(".env configuration may need adjustment.");
    }

    // Start server
    if (!start_php_server()) {
        print_error("Cannot proceed without server running.");
        exit(1);
    }

    // Give server a moment to initialize
    sleep(2);

    // Test response
    $test_ok = test_server_response();

    // Summary
    print_step("Test Summary");

    if ($test_ok) {
        print_success("Server test completed!");
        echo PHP_EOL;
        print_info("Your site should be accessible at: http://localhost:8000");
        print_info("Admin panel: http://localhost:8000/admin");
    } else {
        print_error("Server test failed!");
        echo PHP_EOL;
        print_warning("Common solutions:");
        echo "  1. Start MySQL server (XAMPP/WAMP/MAMP)" . PHP_EOL;
        echo "  2. Run: php artisan optimize:clear" . PHP_EOL;
        echo "  3. Check .env file configuration" . PHP_EOL;
        echo "  4. Run: php artisan migrate" . PHP_EOL;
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
