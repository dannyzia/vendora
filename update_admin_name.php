<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Botble\ACL\Models\User;

// Get the admin user
$user = User::where('super_user', 1)->first();

if (!$user) {
    echo "❌ User not found!\n";
    exit(1);
}

echo "Current User:\n";
echo "- Email: " . $user->email . "\n";
echo "- First Name: " . $user->first_name . "\n";
echo "- Last Name: " . $user->last_name . "\n\n";

// Update name
$user->first_name = 'Muhammad Ziaur';
$user->last_name = 'Rahman';
$user->save();

echo "✅ Admin name updated!\n\n";
echo "New Name: Muhammad Ziaur Rahman\n";
echo "Email: " . $user->email . "\n";
