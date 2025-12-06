<?php

namespace Botble\Rfq;

use Botble\PluginManagement\Abstracts\PluginOperationAbstract;
use Illuminate\Support\Facades\Schema;

class Plugin extends PluginOperationAbstract
{
    public static function activated(): void
    {
        // Run migrations when plugin is activated
    }

    public static function deactivated(): void
    {
        // Cleanup when plugin is deactivated
    }

    public static function removed(): void
    {
        Schema::table('rfqs', function ($table) {
            $table->dropForeign(['awarded_quote_id']);
        });
        Schema::dropIfExists('rfq_invitations');
        Schema::dropIfExists('rfq_messages');
        Schema::dropIfExists('rfq_quotes');
        Schema::dropIfExists('rfqs');
    }
}
