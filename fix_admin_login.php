<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Botble\ACL\Models\User;
use Illuminate\Support\Facades\Hash;

// Get the admin user
$user = User::where('super_user', 1)->first();

if (!$user) {
    echo "❌ User not found!\n";
    exit(1);
}

echo "Current User Details:\n";
echo "ID: " . $user->id . "\n";
echo "Email: " . $user->email . "\n";
echo "Username: " . $user->username . "\n";
echo "Super User: " . ($user->super_user ? 'Yes' : 'No') . "\n";
echo "Manage Supers: " . ($user->manage_supers ? 'Yes' : 'No') . "\n\n";

// Set new password
$newPassword = 'admin123';
$user->password = Hash::make($newPassword);
$user->email = 'admin@vendorabd.com';
$user->username = 'admin';
$user->super_user = 1;
$user->manage_supers = 1;
$user->save();

echo "✅ Admin user updated!\n\n";
echo "═══════════════════════════════════════\n";
echo "LOGIN CREDENTIALS:\n";
echo "═══════════════════════════════════════\n";
echo "URL: http://127.0.0.1:8001/admin/login\n";
echo "Email: admin@vendorabd.com\n";
echo "Password: admin123\n";
echo "═══════════════════════════════════════\n\n";

// Test the credentials
echo "Testing new credentials...\n";
if (Hash::check($newPassword, $user->password)) {
    echo "✅ Password hash verification: PASS\n";
} else {
    echo "❌ Password hash verification: FAIL\n";
}

if (Auth::attempt(['email' => 'admin@vendorabd.com', 'password' => $newPassword])) {
    echo "✅ Auth::attempt() test: PASS\n";
} else {
    echo "❌ Auth::attempt() test: FAIL\n";
}
