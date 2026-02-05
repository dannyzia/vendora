<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Botble\ACL\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

try {
    DB::connection()->getPdo();
    echo "DB Connection: OK\n";
} catch (\Exception $e) {
    echo 'DB Connection: FAILED - '.$e->getMessage()."\n";
    exit(1);
}

// Get the admin user
$user = User::where('super_user', 1)->first();

if (! $user) {
    echo "User not found!\n";
    exit(1);
}

echo 'User Email: '.$user->email."\n";

$passwordsToCheck = ['admin123', '@DELL123d3ll#', '12345678'];

foreach ($passwordsToCheck as $pass) {
    if (Hash::check($pass, $user->password)) {
        echo 'MATCH FOUND: '.$pass."\n";
        exit(0);
    }
}

echo "NO MATCH found among common passwords.\n";
