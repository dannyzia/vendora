<?php

// AliExpress Importer Helper Functions

if (! function_exists('aliexpress_importer_enabled')) {
    function aliexpress_importer_enabled(): bool
    {
        return is_plugin_active('ali-express-importer');
    }
}
