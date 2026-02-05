<?php
/**
 * Fix .env file duplicate DB_HOST line
 *
 * This script fixes duplicate DB_HOST entries in the .env file
 * which can cause configuration issues in Laravel/Botble CMS.
 *
 * Usage: php fix_env.php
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
    echo str_repeat("=", 60) . PHP_EOL;
}

/**
 * Main function
 */
function main() {
    $env_file = __DIR__ . '/.env';
    $backup_file = __DIR__ . '/.env.backup.' . date('Ymd-His');

    print_step("Fixing .env Duplicate DB_HOST Line");

    // Check if .env exists
    if (!file_exists($env_file)) {
        print_error(".env file not found: " . $env_file);
        exit(1);
    }

    // Read current .env content
    $content = file_get_contents($env_file);
    if ($content === false) {
        print_error("Failed to read .env file");
        exit(1);
    }

    $original_lines = explode(PHP_EOL, $content);
    $total_lines = count($original_lines);

    print_info("Read .env file with {$total_lines} lines");

    // Find DB_HOST lines
    $db_host_lines = [];
    $line_numbers = [];

    foreach ($original_lines as $index => $line) {
        if (preg_match('/^\s*DB_HOST\s*=/', $line)) {
            $db_host_lines[] = [
                'line_number' => $index + 1,
                'content' => $line,
                'value' => preg_replace('/^\s*DB_HOST\s*=\s*/', '', $line)
            ];
            $line_numbers[] = $index + 1;
        }
    }

    $db_host_count = count($db_host_lines);

    if ($db_host_count <= 1) {
        print_success("No duplicate DB_HOST lines found");
        print_info("Found {$db_host_count} DB_HOST line(s) at lines: " . implode(', ', $line_numbers));
        exit(0);
    }

    print_warning("Found {$db_host_count} DB_HOST lines at lines: " . implode(', ', $line_numbers));

    // Show the duplicate lines
    foreach ($db_host_lines as $db_host) {
        print_info("Line {$db_host['line_number']}: {$db_host['content']}");
    }

    // Determine which line to keep (prefer the one in database credentials section)
    // Look for DB_HOST after DB_CONNECTION line
    $keep_line_number = null;
    $found_db_connection = false;

    foreach ($original_lines as $index => $line) {
        if (preg_match('/^\s*DB_CONNECTION\s*=/', $line)) {
            $found_db_connection = true;
        }

        if ($found_db_connection && preg_match('/^\s*DB_HOST\s*=/', $line)) {
            $keep_line_number = $index + 1;
            break;
        }
    }

    // If we didn't find DB_HOST after DB_CONNECTION, keep the last one
    if ($keep_line_number === null && !empty($db_host_lines)) {
        $last = end($db_host_lines);
        $keep_line_number = $last['line_number'];
    }

    print_info("Will keep DB_HOST at line {$keep_line_number}");

    // Create backup
    if (copy($env_file, $backup_file)) {
        print_success("Backup created: " . basename($backup_file));
    } else {
        print_error("Failed to create backup");
        exit(1);
    }

    // Process lines to remove duplicates
    $new_lines = [];
    $db_host_kept = false;

    foreach ($original_lines as $index => $line) {
        $current_line_number = $index + 1;

        if (preg_match('/^\s*DB_HOST\s*=/', $line)) {
            if ($current_line_number == $keep_line_number && !$db_host_kept) {
                // Keep this DB_HOST line
                $new_lines[] = $line;
                $db_host_kept = true;
                print_info("Keeping: Line {$current_line_number}: {$line}");
            } else {
                // Remove duplicate DB_HOST line
                print_warning("Removing duplicate: Line {$current_line_number}: {$line}");
                // Don't add to new_lines
            }
        } else {
            // Keep all other lines
            $new_lines[] = $line;
        }
    }

    // Write new content
    $new_content = implode(PHP_EOL, $new_lines);

    if (file_put_contents($env_file, $new_content) !== false) {
        print_success(".env file updated successfully");

        // Verify the fix
        $new_db_host_count = 0;
        $new_lines_check = explode(PHP_EOL, $new_content);
        foreach ($new_lines_check as $line) {
            if (preg_match('/^\s*DB_HOST\s*=/', $line)) {
                $new_db_host_count++;
            }
        }

        if ($new_db_host_count === 1) {
            print_success("Fix verified: Now has {$new_db_host_count} DB_HOST line");
        } else {
            print_warning("Unexpected: Still has {$new_db_host_count} DB_HOST lines");
        }

    } else {
        print_error("Failed to write .env file");

        // Try to restore from backup
        print_info("Attempting to restore from backup...");
        if (copy($backup_file, $env_file)) {
            print_success("Restored from backup");
        } else {
            print_error("Failed to restore from backup!");
            print_warning("Manual restoration needed: copy " . basename($backup_file) . " .env");
        }

        exit(1);
    }

    // Check for other potential duplicates
    print_step("Checking for Other Potential Issues");

    $other_duplicates = [];
    $seen = [];

    foreach ($new_lines as $line) {
        $line = trim($line);

        // Skip comments and empty lines
        if (empty($line) || strpos($line, '#') === 0) {
            continue;
        }

        // Extract key from line (key=value)
        if (preg_match('/^([A-Z_]+)\s*=/', $line, $matches)) {
            $key = $matches[1];

            if (isset($seen[$key]) && in_array($key, ['DB_HOST', 'REDIS_CLIENT', 'APP_KEY', 'APP_URL'])) {
                // Common keys that should not be duplicated
                if (!isset($other_duplicates[$key])) {
                    $other_duplicates[$key] = 1;
                }
                $other_duplicates[$key]++;
            }

            $seen[$key] = true;
        }
    }

    if (!empty($other_duplicates)) {
        print_warning("Other duplicate keys found:");
        foreach ($other_duplicates as $key => $count) {
            echo "  • {$key}: {$count} occurrences" . PHP_EOL;
        }
        print_info("Consider running this script again with enhanced checks");
    } else {
        print_success("No other duplicate configuration keys found");
    }

    // Final instructions
    print_step("Next Steps");

    print_info("1. Test database connection:");
    echo "   php test_db.php" . PHP_EOL . PHP_EOL;

    print_info("2. Clear Laravel caches:");
    echo "   php artisan optimize:clear" . PHP_EOL . PHP_EOL;

    print_info("3. Test the application:");
    echo "   php artisan serve" . PHP_EOL;
    echo "   or" . PHP_EOL;
    echo "   php -S localhost:8000 -t public" . PHP_EOL . PHP_EOL;

    print_info("4. If you need to restore original .env:");
    echo "   copy " . basename($backup_file) . " .env" . PHP_EOL;

    echo PHP_EOL;
    print_success("Duplicate DB_HOST fix completed successfully!");
}

// Run the script
try {
    main();
} catch (Exception $e) {
    print_error("Unhandled error: " . $e->getMessage());
    exit(1);
}
