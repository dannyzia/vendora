<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

echo "Users Table Structure:\n";
echo "═══════════════════════════════════════\n";

$columns = Schema::getColumnListing('users');
foreach ($columns as $column) {
    echo "- " . $column . "\n";
}

echo "\n";
echo "Sample User Data (first user):\n";
echo "═══════════════════════════════════════\n";
$user = DB::table('users')->first();
if ($user) {
    foreach ($user as $key => $value) {
        if ($key === 'password') {
            echo "$key: " . substr($value, 0, 30) . "...\n";
        } else {
            echo "$key: $value\n";
        }
    }
}
