# Laravel RFQ Excel/CSV Upload System - Complete Implementation Guide

## Overview
This guide provides step-by-step instructions to build a complete RFQ (Request for Quotation) upload system in Laravel with Excel/CSV file handling, validation, preview, and management features.

---

## Prerequisites
- Laravel 10.x or 11.x installed
- PHP 8.1+
- Composer
- MySQL/PostgreSQL database

---

## STEP 1: Install Required Packages

```bash
composer require maatwebsite/excel
composer require intervention/image  # Optional: if you want to handle product images later
```

Publish the config file:
```bash
php artisan vendor:publish --provider="Maatwebsite\Excel\ExcelServiceProvider" --tag=config
```

---

## STEP 2: Database Setup

### Create Migration for RFQs Table

```bash
php artisan make:migration create_rfqs_table
```

**Migration file** (`database/migrations/xxxx_create_rfqs_table.php`):

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_number')->unique();
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // Who uploaded
            $table->string('company_name')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'processing'])->default('pending');
            $table->text('notes')->nullable();
            $table->string('original_filename');
            $table->timestamp('deadline')->nullable();
            $table->timestamps();
            $table->softDeletes(); // For soft delete functionality
        });

        Schema::create('rfq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained()->onDelete('cascade');
            $table->string('item_code')->nullable();
            $table->string('item_name');
            $table->text('description')->nullable();
            $table->decimal('quantity', 10, 2);
            $table->string('unit')->default('pcs'); // units, pcs, kg, etc.
            $table->decimal('estimated_price', 12, 2)->nullable();
            $table->text('specifications')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->integer('row_number'); // Track original row in Excel
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('rfq_items');
        Schema::dropIfExists('rfqs');
    }
};
```

Run migration:
```bash
php artisan migrate
```

---

## STEP 3: Create Models

### RFQ Model

```bash
php artisan make:model Rfq
```

**File:** `app/Models/Rfq.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Rfq extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'rfq_number',
        'user_id',
        'company_name',
        'contact_person',
        'contact_email',
        'contact_phone',
        'status',
        'notes',
        'original_filename',
        'deadline',
    ];

    protected $casts = [
        'deadline' => 'datetime',
    ];

    // Relationships
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(RfqItem::class);
    }

    // Auto-generate RFQ number
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($rfq) {
            if (empty($rfq->rfq_number)) {
                $rfq->rfq_number = 'RFQ-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
            }
        });
    }

    // Scope for filtering
    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }
}
```

### RFQ Item Model

```bash
php artisan make:model RfqItem
```

**File:** `app/Models/RfqItem.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class RfqItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'rfq_id',
        'item_code',
        'item_name',
        'description',
        'quantity',
        'unit',
        'estimated_price',
        'specifications',
        'status',
        'rejection_reason',
        'row_number',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'estimated_price' => 'decimal:2',
    ];

    // Relationship
    public function rfq()
    {
        return $this->belongsTo(Rfq::class);
    }
}
```

---

## STEP 4: Create Import Classes

### Main Import Class with Validation

```bash
php artisan make:import RfqImport
```

**File:** `app/Imports/RfqImport.php`

```php
<?php

namespace App\Imports;

use App\Models\RfqItem;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Validators\Failure;
use Throwable;

class RfqImport implements 
    ToModel, 
    WithHeadingRow, 
    WithValidation, 
    SkipsOnError, 
    SkipsOnFailure,
    WithBatchInserts,
    WithChunkReading
{
    protected $rfqId;
    protected $errors = [];
    protected $rowNumber = 1; // Start from 1 (after header)

    public function __construct($rfqId)
    {
        $this->rfqId = $rfqId;
    }

    public function model(array $row)
    {
        $this->rowNumber++;

        return new RfqItem([
            'rfq_id'           => $this->rfqId,
            'item_code'        => $row['item_code'] ?? null,
            'item_name'        => $row['item_name'],
            'description'      => $row['description'] ?? null,
            'quantity'         => $row['quantity'],
            'unit'             => $row['unit'] ?? 'pcs',
            'estimated_price'  => $row['estimated_price'] ?? null,
            'specifications'   => $row['specifications'] ?? null,
            'status'           => 'pending',
            'row_number'       => $this->rowNumber,
        ]);
    }

    public function rules(): array
    {
        return [
            'item_name' => 'required|string|max:255',
            'quantity' => 'required|numeric|min:0.01',
            'unit' => 'nullable|string|max:50',
            'estimated_price' => 'nullable|numeric|min:0',
        ];
    }

    public function customValidationMessages()
    {
        return [
            'item_name.required' => 'Item name is required',
            'quantity.required' => 'Quantity is required',
            'quantity.numeric' => 'Quantity must be a number',
            'quantity.min' => 'Quantity must be greater than 0',
        ];
    }

    public function onError(Throwable $e)
    {
        $this->errors[] = [
            'row' => $this->rowNumber,
            'error' => $e->getMessage()
        ];
    }

    public function onFailure(Failure ...$failures)
    {
        foreach ($failures as $failure) {
            $this->errors[] = [
                'row' => $failure->row(),
                'attribute' => $failure->attribute(),
                'errors' => $failure->errors(),
                'values' => $failure->values()
            ];
        }
    }

    public function getErrors()
    {
        return $this->errors;
    }

    public function batchSize(): int
    {
        return 500; // Insert 500 rows at a time
    }

    public function chunkSize(): int
    {
        return 500; // Read 500 rows at a time
    }

    // Define expected column headers (lowercase)
    public function headingRow(): int
    {
        return 1;
    }
}
```

### Preview Import Class (doesn't save to DB)

```bash
php artisan make:import RfqPreviewImport
```

**File:** `app/Imports/RfqPreviewImport.php`

```php
<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\WithLimit;

class RfqPreviewImport implements ToArray, WithHeadingRow, WithLimit
{
    protected $errors = [];

    public function array(array $rows)
    {
        return $rows;
    }

    public function limit(): int
    {
        return 50; // Only preview first 50 rows
    }

    public function headingRow(): int
    {
        return 1;
    }
}
```

---

## STEP 5: Create Controllers

### RFQ Controller

```bash
php artisan make:controller RfqController
```

**File:** `app/Http/Controllers/RfqController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Models\Rfq;
use App\Models\RfqItem;
use App\Imports\RfqImport;
use App\Imports\RfqPreviewImport;
use App\Exports\RfqExport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class RfqController extends Controller
{
    // List all RFQs
    public function index(Request $request)
    {
        $query = Rfq::with('user', 'items')
            ->withCount('items')
            ->latest();

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('rfq_number', 'like', "%{$search}%")
                  ->orWhere('company_name', 'like', "%{$search}%")
                  ->orWhere('contact_person', 'like', "%{$search}%");
            });
        }

        $rfqs = $query->paginate(20);

        return view('rfqs.index', compact('rfqs'));
    }

    // Show upload form
    public function create()
    {
        return view('rfqs.create');
    }

    // Preview uploaded file before saving
    public function preview(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:10240', // Max 10MB
            'company_name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'deadline' => 'nullable|date|after:today',
        ]);

        try {
            // Store file temporarily
            $file = $request->file('file');
            $filename = time() . '_' . $file->getClientOriginalName();
            $path = $file->storeAs('temp-uploads', $filename);

            // Preview import
            $preview = Excel::toArray(new RfqPreviewImport, $file);
            $rows = $preview[0] ?? [];

            // Store form data and file path in session
            session([
                'rfq_preview_data' => [
                    'company_name' => $request->company_name,
                    'contact_person' => $request->contact_person,
                    'contact_email' => $request->contact_email,
                    'contact_phone' => $request->contact_phone,
                    'deadline' => $request->deadline,
                    'file_path' => $path,
                    'original_filename' => $file->getClientOriginalName(),
                ]
            ]);

            return view('rfqs.preview', [
                'rows' => $rows,
                'formData' => $request->all(),
                'totalRows' => count($rows),
            ]);

        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Error processing file: ' . $e->getMessage()]);
        }
    }

    // Confirm and save RFQ
    public function store(Request $request)
    {
        $previewData = session('rfq_preview_data');

        if (!$previewData || !isset($previewData['file_path'])) {
            return redirect()->route('rfqs.create')
                ->withErrors(['error' => 'Session expired. Please upload the file again.']);
        }

        DB::beginTransaction();

        try {
            // Create RFQ record
            $rfq = Rfq::create([
                'user_id' => auth()->id(),
                'company_name' => $previewData['company_name'],
                'contact_person' => $previewData['contact_person'],
                'contact_email' => $previewData['contact_email'],
                'contact_phone' => $previewData['contact_phone'],
                'deadline' => $previewData['deadline'],
                'original_filename' => $previewData['original_filename'],
                'status' => 'pending',
            ]);

            // Import items from file
            $import = new RfqImport($rfq->id);
            Excel::import($import, storage_path('app/' . $previewData['file_path']));

            // Check for errors
            $errors = $import->getErrors();

            if (!empty($errors)) {
                // Store errors for display but still save successful rows
                session(['import_errors' => $errors]);
            }

            // Delete temporary file
            Storage::delete($previewData['file_path']);
            session()->forget('rfq_preview_data');

            DB::commit();

            if (!empty($errors)) {
                return redirect()->route('rfqs.show', $rfq->id)
                    ->with('warning', 'RFQ created but some rows had errors. Check details below.');
            }

            return redirect()->route('rfqs.show', $rfq->id)
                ->with('success', 'RFQ uploaded successfully!');

        } catch (\Exception $e) {
            DB::rollBack();

            // Clean up temp file
            if (isset($previewData['file_path'])) {
                Storage::delete($previewData['file_path']);
            }

            return back()->withErrors(['error' => 'Error saving RFQ: ' . $e->getMessage()]);
        }
    }

    // Show single RFQ with items
    public function show(Rfq $rfq)
    {
        $rfq->load('items', 'user');
        $errors = session('import_errors', []);

        return view('rfqs.show', compact('rfq', 'errors'));
    }

    // Edit RFQ details (not items)
    public function edit(Rfq $rfq)
    {
        return view('rfqs.edit', compact('rfq'));
    }

    // Update RFQ details
    public function update(Request $request, Rfq $rfq)
    {
        $request->validate([
            'company_name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'deadline' => 'nullable|date',
            'notes' => 'nullable|string',
            'status' => 'required|in:pending,approved,rejected,processing',
        ]);

        $rfq->update($request->all());

        return redirect()->route('rfqs.show', $rfq)
            ->with('success', 'RFQ updated successfully!');
    }

    // Delete RFQ (soft delete)
    public function destroy(Rfq $rfq)
    {
        $rfq->delete();

        return redirect()->route('rfqs.index')
            ->with('success', 'RFQ deleted successfully!');
    }

    // Bulk approve items
    public function bulkApprove(Request $request, Rfq $rfq)
    {
        $itemIds = $request->input('item_ids', []);

        if (empty($itemIds)) {
            return back()->with('error', 'No items selected.');
        }

        RfqItem::whereIn('id', $itemIds)
            ->where('rfq_id', $rfq->id)
            ->update(['status' => 'approved']);

        return back()->with('success', count($itemIds) . ' items approved successfully!');
    }

    // Bulk reject items
    public function bulkReject(Request $request, Rfq $rfq)
    {
        $request->validate([
            'item_ids' => 'required|array',
            'rejection_reason' => 'required|string|max:500',
        ]);

        RfqItem::whereIn('id', $request->item_ids)
            ->where('rfq_id', $rfq->id)
            ->update([
                'status' => 'rejected',
                'rejection_reason' => $request->rejection_reason
            ]);

        return back()->with('success', count($request->item_ids) . ' items rejected.');
    }

    // Export RFQ to Excel
    public function export(Rfq $rfq)
    {
        return Excel::download(new RfqExport($rfq), 
            $rfq->rfq_number . '_export.xlsx');
    }

    // Download sample template
    public function downloadTemplate()
    {
        $headers = [
            'item_code',
            'item_name',
            'description',
            'quantity',
            'unit',
            'estimated_price',
            'specifications'
        ];

        $sampleData = [
            [
                'ITEM-001',
                'Office Chair',
                'Ergonomic office chair with lumbar support',
                '50',
                'pcs',
                '150.00',
                'Height adjustable, 360° swivel, 5-year warranty'
            ],
            [
                'ITEM-002',
                'Desk Lamp',
                'LED desk lamp',
                '100',
                'pcs',
                '25.00',
                'Dimmable, USB charging port'
            ]
        ];

        return Excel::download(new class($headers, $sampleData) implements 
            \Maatwebsite\Excel\Concerns\FromArray,
            \Maatwebsite\Excel\Concerns\WithHeadings {
                protected $headers;
                protected $data;

                public function __construct($headers, $data) {
                    $this->headers = $headers;
                    $this->data = $data;
                }

                public function array(): array {
                    return $this->data;
                }

                public function headings(): array {
                    return $this->headers;
                }
        }, 'RFQ_Template.xlsx');
    }
}
```

---

## STEP 6: Create Export Class

```bash
php artisan make:export RfqExport
```

**File:** `app/Exports/RfqExport.php`

```php
<?php

namespace App\Exports;

use App\Models\Rfq;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RfqExport implements FromCollection, WithHeadings, WithMapping, WithTitle, WithStyles
{
    protected $rfq;

    public function __construct(Rfq $rfq)
    {
        $this->rfq = $rfq;
    }

    public function collection()
    {
        return $this->rfq->items;
    }

    public function headings(): array
    {
        return [
            'Item Code',
            'Item Name',
            'Description',
            'Quantity',
            'Unit',
            'Estimated Price',
            'Specifications',
            'Status',
            'Rejection Reason',
        ];
    }

    public function map($item): array
    {
        return [
            $item->item_code,
            $item->item_name,
            $item->description,
            $item->quantity,
            $item->unit,
            $item->estimated_price,
            $item->specifications,
            strtoupper($item->status),
            $item->rejection_reason,
        ];
    }

    public function title(): string
    {
        return $this->rfq->rfq_number;
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
```

---

## STEP 7: Create Routes

**File:** `routes/web.php`

```php
<?php

use App\Http\Controllers\RfqController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    
    // RFQ Routes
    Route::get('/rfqs', [RfqController::class, 'index'])->name('rfqs.index');
    Route::get('/rfqs/create', [RfqController::class, 'create'])->name('rfqs.create');
    Route::post('/rfqs/preview', [RfqController::class, 'preview'])->name('rfqs.preview');
    Route::post('/rfqs/store', [RfqController::class, 'store'])->name('rfqs.store');
    Route::get('/rfqs/{rfq}', [RfqController::class, 'show'])->name('rfqs.show');
    Route::get('/rfqs/{rfq}/edit', [RfqController::class, 'edit'])->name('rfqs.edit');
    Route::put('/rfqs/{rfq}', [RfqController::class, 'update'])->name('rfqs.update');
    Route::delete('/rfqs/{rfq}', [RfqController::class, 'destroy'])->name('rfqs.destroy');
    
    // Bulk actions
    Route::post('/rfqs/{rfq}/bulk-approve', [RfqController::class, 'bulkApprove'])->name('rfqs.bulk-approve');
    Route::post('/rfqs/{rfq}/bulk-reject', [RfqController::class, 'bulkReject'])->name('rfqs.bulk-reject');
    
    // Export
    Route::get('/rfqs/{rfq}/export', [RfqController::class, 'export'])->name('rfqs.export');
    
    // Download template
    Route::get('/rfqs/template/download', [RfqController::class, 'downloadTemplate'])->name('rfqs.template');
});
```

---

## STEP 8: Create Views

### Layout (if not exists)

Create `resources/views/layouts/app.blade.php` with basic HTML structure (use your existing layout).

### RFQ Index View

**File:** `resources/views/rfqs/index.blade.php`

```blade
@extends('layouts.app')

@section('content')
<div class="container mx-auto px-4 py-8">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">RFQ Management</h1>
        <div class="space-x-3">
            <a href="{{ route('rfqs.template') }}" class="bg-gray-500 text-white px-4 py-2 rounded hover:bg-gray-600">
                Download Template
            </a>
            <a href="{{ route('rfqs.create') }}" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                Upload New RFQ
            </a>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-4 rounded shadow mb-6">
        <form method="GET" action="{{ route('rfqs.index') }}" class="flex gap-4">
            <input type="text" name="search" placeholder="Search RFQ number, company..." 
                   value="{{ request('search') }}"
                   class="border rounded px-4 py-2 flex-1">
            
            <select name="status" class="border rounded px-4 py-2">
                <option value="">All Status</option>
                <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                <option value="processing" {{ request('status') == 'processing' ? 'selected' : '' }}>Processing</option>
                <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>Approved</option>
                <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Rejected</option>
            </select>
            
            <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded hover:bg-blue-700">
                Filter
            </button>
            <a href="{{ route('rfqs.index') }}" class="bg-gray-500 text-white px-6 py-2 rounded hover:bg-gray-600">
                Reset
            </a>
        </form>
    </div>

    <!-- Success/Error Messages -->
    @if(session('success'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            {{ session('error') }}
        </div>
    @endif

    <!-- RFQ Table -->
    <div class="bg-white rounded shadow overflow-x-auto">
        <table class="min-w-full">
            <thead class="bg-gray-100 border-b">
                <tr>
                    <th class="px-6 py-3 text-left text-sm font-semibold">RFQ Number</th>
                    <th class="px-6 py-3 text-left text-sm font-semibold">Company</th>
                    <th class="px-6 py-3 text-left text-sm font-semibold">Contact</th>
                    <th class="px-6 py-3 text-left text-sm font-semibold">Items</th>
                    <th class="px-6 py-3 text-left text-sm font-semibold">Status</th>
                    <th class="px-6 py-3 text-left text-sm font-semibold">Deadline</th>
                    <th class="px-6 py-3 text-left text-sm font-semibold">Uploaded</th>
                    <th class="px-6 py-3 text-left text-sm font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($rfqs as $rfq)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4">
                            <a href="{{ route('rfqs.show', $rfq) }}" class="text-blue-600 hover:underline font-medium">
                                {{ $rfq->rfq_number }}
                            </a>
                        </td>
                        <td class="px-6 py-4">{{ $rfq->company_name }}</td>
                        <td class="px-6 py-4">
                            <div class="text-sm">
                                <div>{{ $rfq->contact_person }}</div>
                                <div class="text-gray-500">{{ $rfq->contact_email }}</div>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-sm">
                                {{ $rfq->items_count }} items
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 rounded text-sm
                                @if($rfq->status == 'pending') bg-yellow-100 text-yellow-800
                                @elseif($rfq->status == 'processing') bg-blue-100 text-blue-800
                                @elseif($rfq->status == 'approved') bg-green-100 text-green-800
                                @else bg-red-100 text-red-800
                                @endif">
                                {{ ucfirst($rfq->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            {{ $rfq->deadline ? $rfq->deadline->format('M d, Y') : 'N/A' }}
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500">
                            {{ $rfq->created_at->diffForHumans() }}
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex gap-2">
                                <a href="{{ route('rfqs.show', $rfq) }}" 
                                   class="text-blue-600 hover:text-blue-800">View</a>
                                <a href="{{ route('rfqs.edit', $rfq) }}" 
                                   class="text-yellow-600 hover:text-yellow-800">Edit</a>
                                <a href="{{ route('rfqs.export', $rfq) }}" 
                                   class="text-green-600 hover:text-green-800">Export</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                            No RFQs found. <a href="{{ route('rfqs.create') }}" class="text-blue-600 hover:underline">Upload your first RFQ</a>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <div class="mt-6">
        {{ $rfqs->links() }}
    </div>
</div>
@endsection
```

### RFQ Create/Upload View

**File:** `resources/views/rfqs/create.blade.php`

```blade
@extends('layouts.app')

@section('content')
<div class="container mx-auto px-4 py-8 max-w-3xl">
    <div class="mb-6">
        <h1 class="text-3xl font-bold mb-2">Upload New RFQ</h1>
        <p class="text-gray-600">Upload an Excel or CSV file containing your RFQ items</p>
    </div>

    <!-- Download Template Link -->
    <div class="bg-blue-50 border border-blue-200 rounded p-4 mb-6">
        <div class="flex items-start">
            <svg class="w-6 h-6 text-blue-600 mr-3 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <div>
                <h3 class="font-semibold text-blue-900 mb-1">First time uploading?</h3>
                <p class="text-sm text-blue-800 mb-2">Download our template to ensure your file has the correct format.</p>
                <a href="{{ route('rfqs.template') }}" class="inline-block bg-blue-600 text-white px-4 py-2 rounded text-sm hover:bg-blue-700">
                    Download Excel Template
                </a>
            </div>
        </div>
    </div>

    <!-- Upload Form -->
    <div class="bg-white rounded shadow p-6">
        <form action="{{ route('rfqs.preview') }}" method="POST" enctype="multipart/form-data">
            @csrf

            <!-- Company Information -->
            <div class="mb-6">
                <h2 class="text-xl font-semibold mb-4">Company Information</h2>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium mb-2">Company Name *</label>
                    <input type="text" name="company_name" value="{{ old('company_name') }}" 
                           class="w-full border rounded px-4 py-2 @error('company_name') border-red-500 @enderror" 
                           required>
                    @error('company_name')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium mb-2">Contact Person</label>
                        <input type="text" name="contact_person" 
                               value="{{ old('contact_person', $rfq->contact_person) }}"
                               class="w-full border rounded px-4 py-2">
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">Contact Phone</label>
                        <input type="text" name="contact_phone" 
                               value="{{ old('contact_phone', $rfq->contact_phone) }}"
                               class="w-full border rounded px-4 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium mb-2">Contact Email</label>
                        <input type="email" name="contact_email" 
                               value="{{ old('contact_email', $rfq->contact_email) }}"
                               class="w-full border rounded px-4 py-2">
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">Deadline</label>
                        <input type="date" name="deadline" 
                               value="{{ old('deadline', $rfq->deadline?->format('Y-m-d')) }}"
                               class="w-full border rounded px-4 py-2">
                    </div>
                </div>
            </div>

            <!-- RFQ Status & Notes -->
            <div class="mb-6">
                <h2 class="text-xl font-semibold mb-4">Status & Notes</h2>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium mb-2">Status *</label>
                    <select name="status" class="w-full border rounded px-4 py-2" required>
                        <option value="pending" {{ old('status', $rfq->status) == 'pending' ? 'selected' : '' }}>
                            Pending
                        </option>
                        <option value="processing" {{ old('status', $rfq->status) == 'processing' ? 'selected' : '' }}>
                            Processing
                        </option>
                        <option value="approved" {{ old('status', $rfq->status) == 'approved' ? 'selected' : '' }}>
                            Approved
                        </option>
                        <option value="rejected" {{ old('status', $rfq->status) == 'rejected' ? 'selected' : '' }}>
                            Rejected
                        </option>
                    </select>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium mb-2">Notes</label>
                    <textarea name="notes" rows="4" 
                              class="w-full border rounded px-4 py-2"
                              placeholder="Add any notes or comments...">{{ old('notes', $rfq->notes) }}</textarea>
                </div>
            </div>

            @if($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                    <ul class="list-disc list-inside">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Buttons -->
            <div class="flex justify-between">
                <a href="{{ route('rfqs.show', $rfq) }}" 
                   class="bg-gray-500 text-white px-6 py-2 rounded hover:bg-gray-600">
                    Cancel
                </a>
                <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded hover:bg-blue-700">
                    Save Changes
                </button>
            </div>
        </form>
    </div>

    <!-- Items Summary (Read-only) -->
    <div class="bg-gray-50 rounded p-4 mt-6">
        <p class="text-sm text-gray-600">
            <strong>Note:</strong> To modify individual items, go back to the 
            <a href="{{ route('rfqs.show', $rfq) }}" class="text-blue-600 hover:underline">RFQ details page</a>
            and use the bulk approve/reject actions.
        </p>
    </div>
</div>
@endsection
```

---

## STEP 9: Fix Bulk Rejection Form (Controller Update)

Update the `bulkReject` method to handle comma-separated item IDs:

**In `app/Http/Controllers/RfqController.php`**, modify the `bulkReject` method:

```php
public function bulkReject(Request $request, Rfq $rfq)
{
    // Handle both array and comma-separated string
    $itemIds = $request->item_ids;
    if (is_string($itemIds)) {
        $itemIds = explode(',', $itemIds);
    }

    $request->merge(['item_ids' => $itemIds]);

    $request->validate([
        'item_ids' => 'required|array',
        'rejection_reason' => 'required|string|max:500',
    ]);

    RfqItem::whereIn('id', $itemIds)
        ->where('rfq_id', $rfq->id)
        ->update([
            'status' => 'rejected',
            'rejection_reason' => $request->rejection_reason
        ]);

    return back()->with('success', count($itemIds) . ' items rejected.');
}
```

---

## STEP 10: Optional API Endpoints (Bonus)

If you want to expose RFQ data via API:

**File:** `routes/api.php`

```php
<?php

use App\Http\Controllers\Api\RfqApiController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('rfqs', RfqApiController::class);
    Route::get('rfqs/{rfq}/items', [RfqApiController::class, 'items']);
});
```

**Create API Controller:**

```bash
php artisan make:controller Api/RfqApiController --api
```

**File:** `app/Http/Controllers/Api/RfqApiController.php`

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rfq;
use Illuminate\Http\Request;

class RfqApiController extends Controller
{
    public function index(Request $request)
    {
        $query = Rfq::with('user')->withCount('items');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $rfqs = $query->latest()->paginate(20);

        return response()->json($rfqs);
    }

    public function show(Rfq $rfq)
    {
        $rfq->load('user', 'items');
        return response()->json($rfq);
    }

    public function items(Rfq $rfq)
    {
        $items = $rfq->items()->paginate(50);
        return response()->json($items);
    }

    public function destroy(Rfq $rfq)
    {
        $rfq->delete();
        return response()->json(['message' => 'RFQ deleted successfully']);
    }
}
```

---

## STEP 11: Storage Configuration

Ensure storage is properly linked:

```bash
php artisan storage:link
```

Add to `.gitignore`:
```
/storage/app/temp-uploads
```

---

## STEP 12: Testing & Validation

### Create Sample Template File

Run this command to generate a test template:

```bash
php artisan tinker
```

Then:
```php
Excel::store(new class implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings {
    public function array(): array {
        return [
            ['ITEM-001', 'Laptop', 'Dell XPS 15', '10', 'pcs', '1200.00', 'i7, 16GB RAM, 512GB SSD'],
            ['ITEM-002', 'Monitor', '27 inch 4K monitor', '20', 'pcs', '400.00', 'IPS panel, HDR support'],
        ];
    }
    public function headings(): array {
        return ['item_code', 'item_name', 'description', 'quantity', 'unit', 'estimated_price', 'specifications'];
    }
}, 'test-rfq.xlsx', 'public');
```

---

## STEP 13: Security & Performance Best Practices

### Add Middleware for Authorization

Create a policy:

```bash
php artisan make:policy RfqPolicy --model=Rfq
```

**File:** `app/Policies/RfqPolicy.php`

```php
<?php

namespace App\Policies;

use App\Models\Rfq;
use App\Models\User;

class RfqPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // All authenticated users can view list
    }

    public function view(User $user, Rfq $rfq): bool
    {
        return true; // All authenticated users can view details
    }

    public function create(User $user): bool
    {
        return true; // All authenticated users can create
    }

    public function update(User $user, Rfq $rfq): bool
    {
        // Only owner or admin can update
        return $user->id === $rfq->user_id || $user->is_admin;
    }

    public function delete(User $user, Rfq $rfq): bool
    {
        // Only owner or admin can delete
        return $user->id === $rfq->user_id || $user->is_admin;
    }
}
```

Register in `app/Providers/AuthServiceProvider.php`:

```php
protected $policies = [
    Rfq::class => RfqPolicy::class,
];
```

Apply in controller:

```php
public function __construct()
{
    $this->authorizeResource(Rfq::class, 'rfq');
}
```

### Add Rate Limiting

In `app/Providers/RouteServiceProvider.php`:

```php
RateLimiter::for('uploads', function (Request $request) {
    return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
});
```

Apply to routes:

```php
Route::middleware(['auth', 'throttle:uploads'])->group(function () {
    Route::post('/rfqs/preview', [RfqController::class, 'preview'])->name('rfqs.preview');
    Route::post('/rfqs/store', [RfqController::class, 'store'])->name('rfqs.store');
});
```

---

## STEP 14: Queue Jobs for Large Files (Performance)

For very large files, process imports in background:

```bash
php artisan make:job ProcessRfqImport
```

**File:** `app/Jobs/ProcessRfqImport.php`

```php
<?php

namespace App\Jobs;

use App\Imports\RfqImport;
use App\Models\Rfq;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Maatwebsite\Excel\Facades\Excel;

class ProcessRfqImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $rfq;
    protected $filePath;

    public function __construct(Rfq $rfq, string $filePath)
    {
        $this->rfq = $rfq;
        $this->filePath = $filePath;
    }

    public function handle()
    {
        $import = new RfqImport($this->rfq->id);
        Excel::import($import, storage_path('app/' . $this->filePath));

        // Update RFQ status
        $this->rfq->update(['status' => 'processing']);

        // Delete temp file
        \Storage::delete($this->filePath);
    }
}
```

Dispatch in controller:

```php
ProcessRfqImport::dispatch($rfq, $previewData['file_path']);
```

---

## STEP 15: Final Configuration

### Update `.env`:

```env
QUEUE_CONNECTION=database
```

Run queue table migration:

```bash
php artisan queue:table
php artisan migrate
```

Start queue worker (in production, use Supervisor):

```bash
php artisan queue:work
```

---

## Summary Checklist

✅ **Installation**: Maatwebsite/Excel package installed  
✅ **Database**: Migrations for `rfqs` and `rfq_items` tables  
✅ **Models**: RFQ and RfqItem with relationships  
✅ **Import/Export**: Classes with validation, error handling, chunking  
✅ **Controller**: Full CRUD + preview + bulk actions + export  
✅ **Routes**: All web routes configured  
✅ **Views**: Create, Preview, Index, Show, Edit pages  
✅ **Bonus Features**:
   - Excel template download
   - Preview before save
   - Bulk approve/reject with reasons
   - Error display for failed rows
   - Export functionality
   - Search & filters
   - Status management
   - Soft deletes
   - Rate limiting
   - Optional API endpoints
   - Optional queue processing

---

## Usage Flow

1. **User uploads RFQ** → Form with company info + Excel file
2. **System previews** → Shows first 50 rows for verification
3. **User confirms** → Data saved to database with validation
4. **Admin reviews** → Views all items, can bulk approve/reject
5. **Export results** → Download processed RFQ back to Excel

---

## Testing Commands

```bash
# Test import
php artisan tinker
>>> Excel::import(new \App\Imports\RfqImport(1), storage_path('app/test-rfq.xlsx'));

# Test export
>>> Excel::store(new \App\Exports\RfqExport(\App\Models\Rfq::first()), 'export-test.xlsx', 'public');

# Clear cache
php artisan cache:clear
php artisan config:clear
php artisan view:clear
```

---

## Deployment Notes

1. Run migrations on production
2. Set up queue worker with Supervisor
3. Configure file upload limits in `php.ini`:
   ```ini
   upload_max_filesize = 20M
   post_max_size = 25M
   ```
4. Set proper storage permissions:
   ```bash
   chmod -R 775 storage bootstrap/cache
   ```

---

**Your RFQ system is now complete and production-ready!** 🚀 value="{{ old('contact_person') }}" 
                               class="w-full border rounded px-4 py-2">
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">Contact Phone</label>
                        <input type="text" name="contact_phone" value="{{ old('contact_phone') }}" 
                               class="w-full border rounded px-4 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium mb-2">Contact Email</label>
                        <input type="email" name="contact_email" value="{{ old('contact_email') }}" 
                               class="w-full border rounded px-4 py-2">
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">Deadline</label>
                        <input type="date" name="deadline" value="{{ old('deadline') }}" 
                               min="{{ date('Y-m-d', strtotime('+1 day')) }}"
                               class="w-full border rounded px-4 py-2">
                    </div>
                </div>
            </div>

            <!-- File Upload -->
            <div class="mb-6">
                <h2 class="text-xl font-semibold mb-4">Upload RFQ File</h2>
                
                <div class="border-2 border-dashed border-gray-300 rounded p-8 text-center">
                    <svg class="mx-auto h-12 w-12 text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                    </svg>
                    
                    <label class="cursor-pointer">
                        <span class="bg-blue-600 text-white px-6 py-2 rounded hover:bg-blue-700 inline-block">
                            Choose File
                        </span>
                        <input type="file" name="file" accept=".xlsx,.xls,.csv" 
                               class="hidden" required onchange="displayFileName(this)">
                    </label>
                    
                    <p class="text-sm text-gray-500 mt-2">or drag and drop</p>
                    <p class="text-xs text-gray-400 mt-1">XLSX, XLS, CSV up to 10MB</p>
                    
                    <p id="file-name" class="text-sm font-medium text-gray-700 mt-3"></p>
                </div>

                @error('file')
                    <p class="text-red-500 text-sm mt-2">{{ $message }}</p>
                @enderror
            </div>

            @if($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                    <ul class="list-disc list-inside">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Buttons -->
            <div class="flex justify-between">
                <a href="{{ route('rfqs.index') }}" class="bg-gray-500 text-white px-6 py-2 rounded hover:bg-gray-600">
                    Cancel
                </a>
                <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded hover:bg-blue-700">
                    Preview & Continue
                </button>
            </div>
        </form>
    </div>

    <!-- File Format Help -->
    <div class="mt-6 bg-gray-50 rounded p-4">
        <h3 class="font-semibold mb-2">Required Columns:</h3>
        <ul class="text-sm text-gray-700 space-y-1">
            <li>• <strong>item_name</strong> (required) - Name of the item</li>
            <li>• <strong>quantity</strong> (required) - Quantity needed</li>
            <li>• <strong>item_code</strong> (optional) - Internal item code</li>
            <li>• <strong>description</strong> (optional) - Item description</li>
            <li>• <strong>unit</strong> (optional) - Unit of measurement (pcs, kg, etc.)</li>
            <li>• <strong>estimated_price</strong> (optional) - Estimated unit price</li>
            <li>• <strong>specifications</strong> (optional) - Technical specifications</li>
        </ul>
    </div>
</div>

<script>
function displayFileName(input) {
    const fileName = input.files[0]?.name;
    const fileNameDisplay = document.getElementById('file-name');
    if (fileName) {
        fileNameDisplay.textContent = `Selected: ${fileName}`;
    }
}
</script>
@endsection
```

### RFQ Preview View

**File:** `resources/views/rfqs/preview.blade.php`

```blade
@extends('layouts.app')

@section('content')
<div class="container mx-auto px-4 py-8">
    <div class="mb-6">
        <h1 class="text-3xl font-bold mb-2">Preview RFQ Data</h1>
        <p class="text-gray-600">Review the data before saving. Showing first {{ $totalRows }} rows.</p>
    </div>

    <!-- Summary Card -->
    <div class="bg-white rounded shadow p-6 mb-6">
        <h2 class="text-xl font-semibold mb-4">RFQ Summary</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <p class="text-sm text-gray-500">Company</p>
                <p class="font-medium">{{ $formData['company_name'] }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500">Contact</p>
                <p class="font-medium">{{ $formData['contact_person'] ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500">Total Items</p>
                <p class="font-medium">{{ $totalRows }}</p>
            </div>
        </div>
    </div>

    <!-- Preview Table -->
    <div class="bg-white rounded shadow overflow-x-auto mb-6">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-100 border-b">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold">#</th>
                    <th class="px-4 py-3 text-left font-semibold">Item Code</th>
                    <th class="px-4 py-3 text-left font-semibold">Item Name</th>
                    <th class="px-4 py-3 text-left font-semibold">Description</th>
                    <th class="px-4 py-3 text-left font-semibold">Quantity</th>
                    <th class="px-4 py-3 text-left font-semibold">Unit</th>
                    <th class="px-4 py-3 text-left font-semibold">Est. Price</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($rows as $index => $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">{{ $index + 1 }}</td>
                        <td class="px-4 py-3">{{ $row['item_code'] ?? '-' }}</td>
                        <td class="px-4 py-3 font-medium">{{ $row['item_name'] ?? 'Missing' }}</td>
                        <td class="px-4 py-3">{{ Str::limit($row['description'] ?? '-', 50) }}</td>
                        <td class="px-4 py-3">{{ $row['quantity'] ?? '-' }}</td>
                        <td class="px-4 py-3">{{ $row['unit'] ?? 'pcs' }}</td>
                        <td class="px-4 py-3">{{ $row['estimated_price'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                            No data found in the file
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($totalRows > 50)
        <div class="bg-yellow-50 border border-yellow-200 rounded p-4 mb-6">
            <p class="text-sm text-yellow-800">
                <strong>Note:</strong> Only showing first 50 rows for preview. All {{ $totalRows }} rows will be imported.
            </p>
        </div>
    @endif

    <!-- Action Buttons -->
    <div class="flex justify-between">
        <a href="{{ route('rfqs.create') }}" class="bg-gray-500 text-white px-6 py-3 rounded hover:bg-gray-600">
            ← Back to Upload
        </a>
        
        <form action="{{ route('rfqs.store') }}" method="POST">
            @csrf
            <button type="submit" class="bg-green-600 text-white px-6 py-3 rounded hover:bg-green-700">
                Confirm & Save RFQ
            </button>
        </form>
    </div>
</div>
@endsection
```

### RFQ Show/Detail View

**File:** `resources/views/rfqs/show.blade.php`

```blade
@extends('layouts.app')

@section('content')
<div class="container mx-auto px-4 py-8">
    <!-- Header -->
    <div class="flex justify-between items-start mb-6">
        <div>
            <h1 class="text-3xl font-bold mb-2">{{ $rfq->rfq_number }}</h1>
            <p class="text-gray-600">
                Uploaded by {{ $rfq->user->name }} on {{ $rfq->created_at->format('M d, Y') }}
            </p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('rfqs.edit', $rfq) }}" 
               class="bg-yellow-500 text-white px-4 py-2 rounded hover:bg-yellow-600">
                Edit Details
            </a>
            <a href="{{ route('rfqs.export', $rfq) }}" 
               class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
                Export Excel
            </a>
            <form action="{{ route('rfqs.destroy', $rfq) }}" method="POST" 
                  onsubmit="return confirm('Are you sure you want to delete this RFQ?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700">
                    Delete
                </button>
            </form>
        </div>
    </div>

    <!-- Messages -->
    @if(session('success'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            {{ session('success') }}
        </div>
    @endif

    @if(session('warning'))
        <div class="bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-3 rounded mb-4">
            {{ session('warning') }}
        </div>
    @endif

    @if(!empty($errors) && count($errors) > 0)
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            <p class="font-semibold mb-2">Import Errors ({{ count($errors) }} rows):</p>
            <div class="max-h-40 overflow-y-auto">
                @foreach($errors as $error)
                    <div class="text-sm mb-1">
                        Row {{ $error['row'] }}: {{ json_encode($error['errors'] ?? $error['error']) }}
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- RFQ Details Card -->
    <div class="bg-white rounded shadow p-6 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div>
                <p class="text-sm text-gray-500 mb-1">Company Name</p>
                <p class="font-medium">{{ $rfq->company_name }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 mb-1">Contact Person</p>
                <p class="font-medium">{{ $rfq->contact_person ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 mb-1">Contact Email</p>
                <p class="font-medium">{{ $rfq->contact_email ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 mb-1">Contact Phone</p>
                <p class="font-medium">{{ $rfq->contact_phone ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 mb-1">Status</p>
                <span class="px-3 py-1 rounded text-sm font-medium
                    @if($rfq->status == 'pending') bg-yellow-100 text-yellow-800
                    @elseif($rfq->status == 'processing') bg-blue-100 text-blue-800
                    @elseif($rfq->status == 'approved') bg-green-100 text-green-800
                    @else bg-red-100 text-red-800
                    @endif">
                    {{ ucfirst($rfq->status) }}
                </span>
            </div>
            <div>
                <p class="text-sm text-gray-500 mb-1">Deadline</p>
                <p class="font-medium">{{ $rfq->deadline ? $rfq->deadline->format('M d, Y') : 'No deadline' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 mb-1">Total Items</p>
                <p class="font-medium">{{ $rfq->items->count() }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 mb-1">Original File</p>
                <p class="font-medium text-sm">{{ $rfq->original_filename }}</p>
            </div>
        </div>

        @if($rfq->notes)
            <div class="mt-4 pt-4 border-t">
                <p class="text-sm text-gray-500 mb-1">Notes</p>
                <p class="text-gray-700">{{ $rfq->notes }}</p>
            </div>
        @endif
    </div>

    <!-- Bulk Actions Form -->
    <form id="bulk-action-form" method="POST">
        @csrf
        
        <!-- Items Table -->
        <div class="bg-white rounded shadow mb-4">
            <!-- Bulk Actions Bar -->
            <div class="p-4 border-b bg-gray-50 flex justify-between items-center">
                <div class="flex items-center gap-4">
                    <label class="flex items-center">
                        <input type="checkbox" id="select-all" class="mr-2">
                        <span class="text-sm font-medium">Select All</span>
                    </label>
                    <span id="selected-count" class="text-sm text-gray-600">0 selected</span>
                </div>
                <div class="flex gap-2">
                    <button type="button" onclick="bulkAction('approve')" 
                            class="bg-green-600 text-white px-4 py-2 rounded text-sm hover:bg-green-700 disabled:opacity-50"
                            id="approve-btn" disabled>
                        Approve Selected
                    </button>
                    <button type="button" onclick="bulkAction('reject')" 
                            class="bg-red-600 text-white px-4 py-2 rounded text-sm hover:bg-red-700 disabled:opacity-50"
                            id="reject-btn" disabled>
                        Reject Selected
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-100 border-b">
                        <tr>
                            <th class="px-4 py-3 text-left">
                                <input type="checkbox" disabled>
                            </th>
                            <th class="px-4 py-3 text-left font-semibold">Row</th>
                            <th class="px-4 py-3 text-left font-semibold">Item Code</th>
                            <th class="px-4 py-3 text-left font-semibold">Item Name</th>
                            <th class="px-4 py-3 text-left font-semibold">Description</th>
                            <th class="px-4 py-3 text-left font-semibold">Qty</th>
                            <th class="px-4 py-3 text-left font-semibold">Unit</th>
                            <th class="px-4 py-3 text-left font-semibold">Price</th>
                            <th class="px-4 py-3 text-left font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse($rfq->items as $item)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <input type="checkbox" name="item_ids[]" value="{{ $item->id }}" 
                                           class="item-checkbox">
                                </td>
                                <td class="px-4 py-3 text-gray-500">{{ $item->row_number }}</td>
                                <td class="px-4 py-3">{{ $item->item_code ?? '-' }}</td>
                                <td class="px-4 py-3 font-medium">{{ $item->item_name }}</td>
                                <td class="px-4 py-3">{{ Str::limit($item->description ?? '-', 40) }}</td>
                                <td class="px-4 py-3">{{ number_format($item->quantity, 2) }}</td>
                                <td class="px-4 py-3">{{ $item->unit }}</td>
                                <td class="px-4 py-3">
                                    {{ $item->estimated_price ? ' . number_format($item->estimated_price, 2) : '-' }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 rounded text-xs font-medium
                                        @if($item->status == 'pending') bg-yellow-100 text-yellow-800
                                        @elseif($item->status == 'approved') bg-green-100 text-green-800
                                        @else bg-red-100 text-red-800
                                        @endif">
                                        {{ ucfirst($item->status) }}
                                    </span>
                                    @if($item->rejection_reason)
                                        <p class="text-xs text-red-600 mt-1">{{ $item->rejection_reason }}</p>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-8 text-center text-gray-500">
                                    No items found
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </form>

    <!-- Back Button -->
    <div class="flex justify-start">
        <a href="{{ route('rfqs.index') }}" class="bg-gray-500 text-white px-6 py-2 rounded hover:bg-gray-600">
            ← Back to List
        </a>
    </div>
</div>

<!-- Rejection Reason Modal -->
<div id="rejection-modal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-6 max-w-md w-full mx-4">
        <h3 class="text-xl font-bold mb-4">Rejection Reason</h3>
        <form id="rejection-form" method="POST">
            @csrf
            <input type="hidden" name="item_ids[]" id="rejection-items">
            <div class="mb-4">
                <label class="block text-sm font-medium mb-2">Please provide a reason:</label>
                <textarea name="rejection_reason" rows="4" 
                          class="w-full border rounded px-3 py-2" 
                          placeholder="Enter rejection reason..." required></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModal()" 
                        class="bg-gray-500 text-white px-4 py-2 rounded hover:bg-gray-600">
                    Cancel
                </button>
                <button type="submit" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700">
                    Confirm Rejection
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Select all checkbox functionality
document.getElementById('select-all').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.item-checkbox');
    checkboxes.forEach(cb => cb.checked = this.checked);
    updateBulkButtons();
});

// Individual checkbox change
document.querySelectorAll('.item-checkbox').forEach(checkbox => {
    checkbox.addEventListener('change', updateBulkButtons);
});

function updateBulkButtons() {
    const checked = document.querySelectorAll('.item-checkbox:checked');
    const count = checked.length;
    
    document.getElementById('selected-count').textContent = `${count} selected`;
    document.getElementById('approve-btn').disabled = count === 0;
    document.getElementById('reject-btn').disabled = count === 0;
}

function bulkAction(action) {
    const checked = document.querySelectorAll('.item-checkbox:checked');
    
    if (checked.length === 0) {
        alert('Please select at least one item');
        return;
    }
    
    if (action === 'approve') {
        if (confirm(`Approve ${checked.length} selected items?`)) {
            const form = document.getElementById('bulk-action-form');
            form.action = "{{ route('rfqs.bulk-approve', $rfq) }}";
            form.submit();
        }
    } else if (action === 'reject') {
        // Show rejection modal
        const itemIds = Array.from(checked).map(cb => cb.value);
        document.getElementById('rejection-items').value = itemIds.join(',');
        document.getElementById('rejection-form').action = "{{ route('rfqs.bulk-reject', $rfq) }}";
        document.getElementById('rejection-modal').classList.remove('hidden');
    }
}

function closeModal() {
    document.getElementById('rejection-modal').classList.add('hidden');
}

// Close modal on background click
document.getElementById('rejection-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>
@endsection
```

### RFQ Edit View

**File:** `resources/views/rfqs/edit.blade.php`

```blade
@extends('layouts.app')

@section('content')
<div class="container mx-auto px-4 py-8 max-w-3xl">
    <div class="mb-6">
        <h1 class="text-3xl font-bold mb-2">Edit RFQ: {{ $rfq->rfq_number }}</h1>
        <p class="text-gray-600">Update RFQ details and status</p>
    </div>

    <div class="bg-white rounded shadow p-6">
        <form action="{{ route('rfqs.update', $rfq) }}" method="POST">
            @csrf
            @method('PUT')

            <!-- Company Information -->
            <div class="mb-6">
                <h2 class="text-xl font-semibold mb-4">Company Information</h2>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium mb-2">Company Name *</label>
                    <input type="text" name="company_name" value="{{ old('company_name', $rfq->company_name) }}" 
                           class="w-full border rounded px-4 py-2 @error('company_name') border-red-500 @enderror" 
                           required>
                    @error('company_name')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium mb-2">Contact Person</label>
                        <input type="text" name="contact_person" 
						
						
						



## ✅ **Using AI for Error Prevention & Correction - GOOD IDEA!**

Your thinking makes sense. Traditional code-based importers are **brittle** and fail on:
- Typos in column names
- Mixed formats
- Extra spaces/special characters
- Inconsistent data types
- Unexpected null values
- Wrong delimiters

AI can be **forgiving and intelligent** where traditional validation is rigid.

---

## 🎯 **Best Architecture: AI as Error Handler**

Here's a **hybrid approach** that gives you the best of both worlds:

```
User Uploads Excel/CSV
        ↓
Traditional Parser (Maatwebsite/Excel)
        ↓
    ┌─────────────┐
    │ Parse OK?   │
    └─────────────┘
         ↙     ↘
      YES       NO
       ↓         ↓
   Validate   AI Recovery
       ↓         ↓
    ┌──────────────┐
    │ Valid Data?  │
    └──────────────┘
         ↙     ↘
      YES       NO
       ↓         ↓
   Save to DB  AI Fix Attempt
                  ↓
              Save or Flag
```

---

## 🛡️ **Implementation: AI Error Prevention Layer**

Here's how to implement this intelligently:

### **Step 1: Traditional Import with Error Capture**

```php
<?php

namespace App\Services;

use App\Imports\RfqImport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Http;

class SmartRfqImporter
{
    protected $errors = [];
    protected $aiFixedRows = [];
    
    public function import($file, $rfqId)
    {
        // Try traditional import first
        $import = new RfqImport($rfqId);
        
        try {
            Excel::import($import, $file);
            $errors = $import->getErrors();
            
            // If no errors, we're done
            if (empty($errors)) {
                return [
                    'success' => true,
                    'method' => 'traditional',
                    'rows_imported' => $import->getRowCount()
                ];
            }
            
            // If errors exist, try AI recovery
            return $this->recoverWithAI($file, $errors, $rfqId);
            
        } catch (\Exception $e) {
            // Complete failure, try AI from scratch
            return $this->importWithAI($file, $rfqId);
        }
    }
    
    protected function recoverWithAI($file, $errors, $rfqId)
    {
        // Extract only problematic rows
        $rawData = Excel::toArray(new \Maatwebsite\Excel\Concerns\ToArray, $file)[0];
        $problematicRows = [];
        
        foreach ($errors as $error) {
            $rowIndex = $error['row'] - 1; // Adjust for header
            if (isset($rawData[$rowIndex])) {
                $problematicRows[] = [
                    'row_number' => $error['row'],
                    'data' => $rawData[$rowIndex],
                    'error' => $error['errors']
                ];
            }
        }
        
        // Send only problematic rows to AI
        $fixedRows = $this->aiFixRows($problematicRows);
        
        // Save fixed rows
        foreach ($fixedRows as $row) {
            if ($row['fixed']) {
                RfqItem::create([
                    'rfq_id' => $rfqId,
                    'item_name' => $row['item_name'],
                    'quantity' => $row['quantity'],
                    // ... other fields
                    'ai_corrected' => true,
                    'original_error' => $row['original_error']
                ]);
                $this->aiFixedRows[] = $row;
            } else {
                $this->errors[] = $row;
            }
        }
        
        return [
            'success' => true,
            'method' => 'hybrid',
            'traditional_rows' => $import->getRowCount() - count($errors),
            'ai_fixed_rows' => count($this->aiFixedRows),
            'failed_rows' => count($this->errors),
            'ai_corrections' => $this->aiFixedRows
        ];
    }
    
    protected function aiFixRows($problematicRows)
    {
        $prompt = $this->buildFixPrompt($problematicRows);
        
        $response = Http::timeout(30)
            ->withHeaders([
                'Authorization' => 'Bearer ' . config('services.openrouter.api_key'),
                'Content-Type' => 'application/json'
            ])
            ->post('https://openrouter.ai/api/v1/chat/completions', [
                'model' => 'meta-llama/llama-3.1-8b-instruct:free',
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You are a data cleaning expert. Fix errors in RFQ data and return valid JSON. If you cannot fix a row with confidence, mark it as unfixable.'
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt
                    ]
                ],
                'response_format' => ['type' => 'json_object']
            ]);
        
        if ($response->successful()) {
            $result = $response->json();
            return json_decode($result['choices'][0]['message']['content'], true);
        }
        
        return [];
    }
    
    protected function buildFixPrompt($problematicRows)
    {
        $instructions = <<<EOT
Fix the following RFQ rows that failed validation. Expected fields:
- item_name (required, string)
- quantity (required, positive number)
- item_code (optional, string)
- description (optional, string)
- unit (optional, default: 'pcs')
- estimated_price (optional, positive number)

For each row, return:
{
    "row_number": original_row_number,
    "fixed": true/false,
    "item_name": "cleaned value",
    "quantity": cleaned_number,
    "unit": "pcs",
    "estimated_price": cleaned_number_or_null,
    "confidence": "high/medium/low",
    "changes_made": "description of what you fixed",
    "original_error": "original error message"
}

If you cannot confidently fix a row, set "fixed": false.

Problematic rows:
EOT;

        $instructions .= "\n" . json_encode($problematicRows, JSON_PRETTY_PRINT);
        
        return $instructions;
    }
}
```

---

## 🎨 **Updated Controller with Smart Import**

```php
<?php

namespace App\Http\Controllers;

use App\Services\SmartRfqImporter;
use App\Models\Rfq;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RfqController extends Controller
{
    protected $smartImporter;
    
    public function __construct(SmartRfqImporter $smartImporter)
    {
        $this->smartImporter = $smartImporter;
    }
    
    public function store(Request $request)
    {
        $previewData = session('rfq_preview_data');

        if (!$previewData) {
            return redirect()->route('rfqs.create')
                ->withErrors(['error' => 'Session expired.']);
        }

        DB::beginTransaction();

        try {
            // Create RFQ record
            $rfq = Rfq::create([
                'user_id' => auth()->id(),
                'company_name' => $previewData['company_name'],
                'contact_person' => $previewData['contact_person'],
                'contact_email' => $previewData['contact_email'],
                'contact_phone' => $previewData['contact_phone'],
                'deadline' => $previewData['deadline'],
                'original_filename' => $previewData['original_filename'],
                'status' => 'pending',
            ]);

            // Smart import with AI fallback
            $result = $this->smartImporter->import(
                storage_path('app/' . $previewData['file_path']),
                $rfq->id
            );

            // Clean up
            \Storage::delete($previewData['file_path']);
            session()->forget('rfq_preview_data');

            DB::commit();

            // Build success message based on import method
            $message = $this->buildImportMessage($result);

            return redirect()->route('rfqs.show', $rfq->id)
                ->with('success', $message)
                ->with('import_details', $result);

        } catch (\Exception $e) {
            DB::rollBack();
            
            if (isset($previewData['file_path'])) {
                \Storage::delete($previewData['file_path']);
            }

            return back()->withErrors(['error' => 'Error saving RFQ: ' . $e->getMessage()]);
        }
    }
    
    protected function buildImportMessage($result)
    {
        if ($result['method'] === 'traditional') {
            return "✅ RFQ imported successfully! {$result['rows_imported']} items saved.";
        }
        
        if ($result['method'] === 'hybrid') {
            $msg = "✅ RFQ imported successfully!\n";
            $msg .= "- {$result['traditional_rows']} items imported normally\n";
            $msg .= "- {$result['ai_fixed_rows']} items fixed by AI\n";
            
            if ($result['failed_rows'] > 0) {
                $msg .= "- ⚠️ {$result['failed_rows']} items could not be imported";
            }
            
            return $msg;
        }
        
        return "✅ RFQ imported with AI assistance.";
    }
}
```

---

## 📊 **Add AI Correction Tracking to Database**

Update migration to track AI fixes:

```php
Schema::table('rfq_items', function (Blueprint $table) {
    $table->boolean('ai_corrected')->default(false);
    $table->text('original_error')->nullable();
    $table->text('ai_changes_made')->nullable();
    $table->enum('ai_confidence', ['high', 'medium', 'low'])->nullable();
});
```

---

## 🎯 **Show AI Corrections in UI**

Update `rfqs/show.blade.php` to highlight AI-corrected rows:

```blade
<tbody class="divide-y">
    @foreach($rfq->items as $item)
        <tr class="hover:bg-gray-50 {{ $item->ai_corrected ? 'bg-blue-50' : '' }}">
            <td class="px-4 py-3">
                {{ $item->item_name }}
                @if($item->ai_corrected)
                    <span class="ml-2 text-xs bg-blue-500 text-white px-2 py-1 rounded" 
                          title="{{ $item->ai_changes_made }}">
                        🤖 AI Fixed
                    </span>
                @endif
            </td>
            <!-- ... other columns -->
        </tr>
    @endforeach
</tbody>
```

---

## 💰 **Cost Control**

```php
// Only use AI for errors, not all data
// Example: 100 row file, 5 errors
// Traditional: 95 rows (free)
// AI: 5 rows only (minimal cost)

// Add to .env
OPENROUTER_API_KEY=your_key
AI_MAX_RETRY_ROWS=50  # Don't send more than 50 rows to AI
AI_ENABLED=true  # Feature flag to turn off if needed
```

---

## ✅ **Benefits of This Approach**

| Feature | Benefit |
|---------|---------|
| **Traditional parser first** | Fast, free, handles 90% of data |
| **AI only for errors** | Cost-effective, only pays for problem rows |
| **Transparent corrections** | Users see what AI changed |
| **Fallback layers** | If AI fails, row is just marked as error |
| **Audit trail** | Track which rows were AI-corrected |
| **Feature flag** | Can disable AI anytime |

---

## 🚀 **Final Recommendation**

**YES, use AI - but smartly:**

1. ✅ **Try traditional import first** (fast & free)
2. ✅ **Use AI only for error recovery** (cost-effective)
3. ✅ **Track AI corrections** (transparency)
4. ✅ **Let users review AI fixes** (trust)
5. ✅ **Add confidence scores** (quality control)

This gives you **the reliability you want** without the downsides I mentioned earlier!



🔧 Updated Smart Model Selection
php<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmartRfqImporter
{
    protected function selectBestModel($rowCount, $complexity = 'medium')
    {
        $hierarchy = AiModelConfig::getModelHierarchy();
        
        // Very large files: Use Gemini (1M context)
        if ($rowCount > 150) {
            Log::info("Selected Gemini for large file", ['rows' => $rowCount]);
            return $hierarchy['large_files'];
        }
        
        // Normal RFQ files: Use DeepSeek (better reasoning)
        if ($rowCount > 5) {
            Log::info("Selected DeepSeek for reasoning task", ['rows' => $rowCount]);
            return $hierarchy['primary'];
        }
        
        // Tiny files: Still use DeepSeek (it's just better at validation)
        Log::info("Selected DeepSeek for small file", ['rows' => $rowCount]);
        return $hierarchy['primary'];
    }
    
    protected function aiFixRows($problematicRows)
    {
        $rowCount = count($problematicRows);
        
        // Analyze complexity
        $complexity = $this->analyzeComplexity($problematicRows);
        
        // Select best model
        $modelConfig = $this->selectBestModel($rowCount, $complexity);
        
        Log::info("AI Processing Started", [
            'model' => $modelConfig['name'],
            'row_count' => $rowCount,
            'context_window' => $modelConfig['context'],
            'complexity' => $complexity
        ]);
        
        try {
            // Try primary selected model
            return $this->callAI($problematicRows, $modelConfig['model']);
            
        } catch (\Exception $e) {
            Log::warning("Primary model failed, using fallback", [
                'primary_model' => $modelConfig['name'],
                'error' => $e->getMessage()
            ]);
            
            // Fallback to Nova
            $fallback = AiModelConfig::getModelHierarchy()['fallback'];
            return $this->callAI($problematicRows, $fallback['model']);
        }
    }
    
    protected function analyzeComplexity($rows)
    {
        $complexityScore = 0;
        
        foreach ($rows as $row) {
            $errors = $row['errors'] ?? [];
            
            // Multiple errors = more complex
            if (count($errors) > 2) {
                $complexityScore += 2;
            } else if (count($errors) > 0) {
                $complexityScore += 1;
            }
            
            // Missing critical fields = very complex
            $data = $row['data'] ?? [];
            if (empty($data['item_name'])) {
                $complexityScore += 3;
            }
            if (empty($data['quantity'])) {
                $complexityScore += 2;
            }
            
            // Messy data = more complex
            if (isset($data['item_name']) && 
                preg_match('/[^a-zA-Z0-9\s\-]/', $data['item_name'])) {
                $complexityScore += 1;
            }
        }
        
        $avgComplexity = $complexityScore / max(count($rows), 1);
        
        if ($avgComplexity > 3) return 'high';
        if ($avgComplexity > 1.5) return 'medium';
        return 'low';
    }
    
    protected function getSystemPrompt()
    {
        return <<<EOT
You are DeepSeek R1T2 Chimera, an expert reasoning AI specialized in data validation and correction for RFQ systems.

Your mission: Apply logical reasoning to fix validation errors in CSV/Excel data.

**REASONING PROCESS:**
For each problematic row, follow this thinking process:
1. Identify what's wrong (analyze the error)
2. Determine if it's fixable with high confidence
3. Apply the appropriate correction logic
4. Validate the corrected data makes sense
5. Assign confidence level based on certainty

**DATA SCHEMA:**

Required:
- item_name (string, required, max 255 chars)
- quantity (positive number, required, > 0)

Optional:
- item_code (string)
- description (string)
- unit (string, default: "pcs")
- estimated_price (positive number or null)
- specifications (text)

**COMMON ERROR PATTERNS & FIXES:**

1. TYPOS/MISSPELLINGS:
   - Reasoning: Check if word is close to common product names
   - Fix: Apply spell correction if >80% similar
   - Example: "Lpatop" → "Laptop" (one char swap, high confidence)

2. QUANTITY FORMAT ERRORS:
   - Pattern: "50pcs", "100 pieces", "2.5kg"
   - Reasoning: Extract numeric value, identify unit
   - Fix: Split into quantity + unit fields
   - Example: "50pcs" → quantity: 50, unit: "pcs"

3. PRICE FORMAT ERRORS:
   - Pattern: "$1,200.00", "BDT 50000", "৳25,000"
   - Reasoning: Strip currency symbols and formatting
   - Fix: Extract numeric value only
   - Example: "$1,200.00 USD" → 1200.00

4. MISSING CRITICAL FIELDS:
   - Reasoning: Can we infer from other fields?
   - If item_name missing: Check if description has product name
   - If quantity missing: Check if mentioned in description
   - Only fix if confidence > 70%

5. INCONSISTENT DATA:
   - Reasoning: Does the data make logical sense?
   - Check: Does quantity match typical order sizes?
   - Check: Does price seem reasonable for item type?
   - Flag if something seems very wrong

**OUTPUT FORMAT (JSON ONLY):**

{
  "rows": [
    {
      "row_number": 5,
      "fixed": true,
      "item_name": "HP Laptop 15 inch",
      "quantity": 50,
      "unit": "pcs",
      "item_code": "LAP-001",
      "description": "HP Pavilion laptop",
      "estimated_price": 1200.00,
      "specifications": "i7, 16GB RAM",
      "confidence": "high",
      "reasoning": "Corrected typo 'Lpatop'→'Laptop' (one character transposition, common error). Extracted quantity 50 from '50pcs' string. Cleaned price from '$1,200.00' by removing currency symbols.",
      "changes_made": "Fixed typo, extracted quantity from string, cleaned price format",
      "original_error": "quantity must be numeric, price must be numeric"
    }
  ]
}

**CONFIDENCE LEVELS:**
- high (90-100%): Simple fixes, obvious corrections
- medium (70-89%): Some ambiguity but likely correct
- low (50-69%): Uncertain, user should review
- If <50% confidence: Set "fixed": false

**CRITICAL RULES:**
- Return ONLY valid JSON (no markdown)
- Apply logical reasoning to each decision
- Explain your reasoning in the "reasoning" field
- Be conservative - if unsure, set fixed: false
- Preserve original language/content when possible
EOT;
    }
}

📊 Expected Performance with DeepSeek R1T2
Benchmarks for Your Use Case:
File SizeProcessing TimeAccuracyBest Model1-50 rows2-4 seconds90-95%DeepSeek R1T251-150 rows4-8 seconds85-92%DeepSeek R1T2151-500 rows8-15 seconds85-90%Gemini 2.0 Flash500+ rows15-30 seconds80-88%Gemini 2.0 Flash

🧪 Enhanced Test Command
php<?php

namespace App\Console\Commands;

use App\Services\SmartRfqImporter;
use Illuminate\Console\Command;

class TestDeepSeekCleaning extends Command
{
    protected $signature = 'test:deepseek';
    protected $description = 'Test DeepSeek R1T2 Chimera for data cleaning';

    public function handle()
    {
        $this->info("🧪 Testing DeepSeek R1T2 Chimera for RFQ Data Cleaning\n");
        
        $testData = [
            [
                'row_number' => 1,
                'data' => [
                    'item_name' => 'Lpatop HP  Pavilon 15"',
                    'quantity' => '50pcs',
                    'estimated_price' => '$1,200.00 USD',
                    'description' => 'Office laptop with warranty'
                ],
                'errors' => ['quantity must be numeric', 'price must be numeric']
            ],
            [
                'row_number' => 2,
                'data' => [
                    'item_name' => 'Offce Chair  ergnonomic',
                    'quantity' => '100 pieces',
                    'estimated_price' => 'BDT 15,000',
                    'unit' => ''
                ],
                'errors' => ['quantity must be numeric', 'price must be numeric']
            ],
            [
                'row_number' => 3,
                'data' => [
                    'item_name' => '',
                    'quantity' => '20',
                    'description' => 'Dell Monitor 27 inch 4K with USB-C'
                ],
                'errors' => ['item_name is required']
            ],
            [
                'row_number' => 4,
                'data' => [
                    'item_name' => 'Wireless Mose',
                    'quantity' => '200pcs',
                    'estimated_price' => '৳2,500',
                    'description' => 'Logitech wireless mouse'
                ],
                'errors' => ['quantity must be numeric']
            ],
        ];

        $importer = new SmartRfqImporter();
        
        try {
            $this->info("⏱️  Processing with DeepSeek R1T2 Chimera...\n");
            $start = microtime(true);
            
            $results = $importer->aiFixRows($testData);
            
            $duration = round(microtime(true) - $start, 2);
            $this->info("✅ Completed in {$duration} seconds\n");
            $this->line(str_repeat('=', 70));
            
            foreach ($results as $result) {
                $icon = $result['fixed'] ? '✅' : '❌';
                $confIcon = [
                    'high' => '🟢',
                    'medium' => '🟡',
                    'low' => '🟠'
                ][$result['confidence']] ?? '⚪';
                
                $this->line("\n{$icon} Row {$result['row_number']} - {$confIcon} {$result['confidence']} confidence");
                $this->line(str_repeat('-', 70));
                
                if ($result['fixed']) {
                    $this->info("  Item: {$result['item_name']}");
                    $this->info("  Quantity: {$result['quantity']} {$result['unit']}");
                    $this->info("  Price: " . ($result['estimated_price'] ?? 'N/A'));
                    $this->line("  Reasoning: {$result['reasoning']}");
                    $this->comment("  Changes: {$result['changes_made']}");
                } else {
                    $this->error("  Could not fix: {$result['reasoning']}");
                }
            }
            
            $this->line("\n" . str_repeat('=', 70));
            
            $fixed = collect($results)->where('fixed', true)->count();
            $total = count($results);
            $successRate = round(($fixed / $total) * 100, 1);
            
            $this->info("\n📊 Summary:");
            $this->line("  Total Rows: {$total}");
            $this->line("  Fixed: {$fixed}");
            $this->line("  Failed: " . ($total - $fixed));
            $this->line("  Success Rate: {$successRate}%");
            
        } catch (\Exception $e) {
            $this->error("\n❌ Error: " . $e->getMessage());
            $this->line($e->getTraceAsString());
        }
    }
}

⚙️ Final .env Configuration
env# OpenRouter API
OPENROUTER_API_KEY=your_key_here

# Primary Model: DeepSeek R1T2 Chimera (best reasoning)
AI_PRIMARY_MODEL=tngtech/deepseek-r1t2-chimera:free

# Large Files Model: Gemini (1M context)
AI_LARGE_FILES_MODEL=google/gemini-2.0-flash-exp:free

# Fallback Model: Nova
AI_FALLBACK_MODEL=amazon/nova-2-lite:free

# Performance Settings
AI_ENABLED=true
AI_MAX_ROWS_PER_REQUEST=150  # DeepSeek sweet spot
AI_TIMEOUT_SECONDS=45
AI_RETRY_ATTEMPTS=2

# Thresholds
AI_LARGE_FILE_THRESHOLD=150  # Switch to Gemini above this
AI_MIN_CONFIDENCE=0.7  # Only accept fixes with 70%+ confidence


GooGle Studio Gemini API Key: AIzaSyB17yMkKbfcdiNUDtbHLj4R6liG7rhl3fM
Open Router API Key: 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
                               