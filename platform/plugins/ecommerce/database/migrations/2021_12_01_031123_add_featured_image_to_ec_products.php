<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('ec_products', 'image')) {
            Schema::table('ec_products', function (Blueprint $table): void {
                $table->string('image')->nullable();
            });

            $products = DB::table('ec_products')->where('is_variation', 0)->get();
            foreach ($products as $product) {
                $images = json_decode($product->images, true);
                $image = is_array($images) ? Arr::first($images) : null;
                DB::table('ec_products')->where('id', $product->id)->update(['image' => $image]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ec_products', 'image')) {
            Schema::table('ec_products', function (Blueprint $table): void {
                $table->dropColumn('image');
            });
        }
    }
};
