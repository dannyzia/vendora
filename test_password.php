<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Botble\ACL\Models\User;
use Illuminate\Support\Facades\Hash;

// Get the admin user
$user = User::where('super_user', 1)->first();

if (!$user) {
    echo "User not found!\n";
    exit(1);
}

echo "User Details:\n";
echo "Email: " . $user->email . "\n";
echo "Username: " . $user->username . "\n";
echo "Activated: " . ($user->activated ? 'Yes' : 'No') . "\n";
echo "Stored Hash: " . substr($user->password, 0, 60) . "...\n\n";

// Test password
$testPassword = '@DELL123d3ll#';
echo "Testing password: " . $testPassword . "\n";

if (Hash::check($testPassword, $user->password)) {
    echo "✓ Password matches!\n";
} else {
    echo "✗ Password does NOT match!\n";
    echo "\nGenerating new hash for comparison:\n";
    $newHash = Hash::make($testPassword);
    echo "New Hash: " . substr($newHash, 0, 60) . "...\n";
}

echo "\nAttempting credentials check:\n";
$credentials = [
    'email' => 'admin@vendorabd.com',
    'password' => $testPassword
];

if (Auth::attempt($credentials)) {
    echo "✓ Auth::attempt() successful!\n";
} else {
    echo "✗ Auth::attempt() failed!\n";
}
