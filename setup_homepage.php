<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Botble\Page\Models\Page;
use Botble\Theme\Facades\Theme;

echo "Looking for homepage...\n";

$homepage = Page::where('name', 'LIKE', '%home%')
    ->orWhere('template', 'homepage')
    ->first();

if ($homepage) {
    echo "✅ Found homepage: {$homepage->name} (ID: {$homepage->id})\n";
    echo "Template: {$homepage->template}\n";
    echo "Status: {$homepage->status}\n\n";
    
    // Set as homepage
    echo "Setting as homepage in theme options...\n";
    
    \Botble\Setting\Models\Setting::query()->updateOrCreate(
        ['key' => 'theme-vendora-homepage_id'],
        ['value' => $homepage->id]
    );
    
    echo "✅ Homepage configured!\n";
} else {
    echo "❌ No homepage found\n";
    echo "\nAvailable pages:\n";
    $pages = Page::all();
    foreach ($pages as $page) {
        echo "- {$page->name} (ID: {$page->id}, Template: {$page->template})\n";
    }
}
