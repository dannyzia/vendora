<?php

// routes/web.php

use Illuminate\Support\Facades\Route;

// Vendor Endpoints
Route::get('/api/vendors/{id}/revenue', [VendorController::class, 'getRevenue']);
Route::post('/api/vendors/{id}/withdrawal-request', [VendorController::class, 'requestWithdrawal']);
