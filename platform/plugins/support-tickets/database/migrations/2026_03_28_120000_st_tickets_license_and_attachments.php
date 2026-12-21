<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('st_tickets', function (Blueprint $table): void {
            $table->unsignedBigInteger('related_license_id')->nullable()->after('member_id');
            $table->string('related_license_snapshot', 512)->nullable()->after('related_license_id');
        });

        Schema::create('st_ticket_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('st_tickets')->cascadeOnDelete();
            $table->unsignedBigInteger('media_file_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('st_ticket_attachments');

        Schema::table('st_tickets', function (Blueprint $table): void {
            $table->dropColumn(['related_license_id', 'related_license_snapshot']);
        });
    }
};
