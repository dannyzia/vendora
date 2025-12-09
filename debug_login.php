<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Botble\ACL\Models\User;
use Illuminate\Support\Facades\Log;

echo "Creating test login attempt...\n\n";

// Get the admin user
$user = User::where('email', 'admin@vendorabd.com')->first();

if (!$user) {
    echo "❌ User not found!\n";
    exit(1);
}

echo "User found:\n";
echo "- ID: " . $user->id . "\n";
echo "- Email: " . $user->email . "\n";
echo "- Username: " . $user->username . "\n";
echo "- Super User: " . ($user->super_user ? 'Yes' : 'No') . "\n\n";

// Check if activated attribute exists
echo "Checking for 'activated' attribute:\n";
try {
    $activated = $user->activated ?? 'DOES NOT EXIST';
    echo "- activated value: " . ($activated === 'DOES NOT EXIST' ? 'DOES NOT EXIST' : ($activated ? 'true' : 'false')) . "\n\n";
} catch (\Exception $e) {
    echo "- Error accessing activated: " . $e->getMessage() . "\n\n";
}

echo "Attempting Auth::attempt()...\n";
$credentials = [
    'email' => 'admin@vendorabd.com',
    'password' => 'admin123'
];

try {
    if (Auth::attempt($credentials)) {
        echo "✅ Login successful!\n";
        echo "Authenticated user: " . Auth::user()->email . "\n";
    } else {
        echo "❌ Login failed!\n";
        echo "Credentials do not match.\n";
    }
} catch (\Exception $e) {
    echo "❌ Exception during login: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}
