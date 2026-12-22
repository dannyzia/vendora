<?php

namespace Tests\Support;

use Botble\Setting\Supports\SettingStore;
use Botble\Theme\Facades\Theme;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Assert;

class ThemeRenderHelper
{
    /**
     * Persist the active theme setting and register its view namespace when present.
     */
    public static function activateTheme(string $theme): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'theme'],
            [
                'value' => $theme,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        app(SettingStore::class)->load(true);

        Theme::setThemeName($theme);

        $themePath = platform_path('themes/'.$theme);

        if (is_dir($themePath)) {
            View::addNamespace('theme.'.$theme, $themePath);
        }
    }

    /**
     * Fail when the HTML contains a literal unparsed shortcode tag.
     *
     * @param  array<int, string>  $tags
     */
    public static function assertNoRawShortcodes(string $html, array $tags): void
    {
        foreach ($tags as $tag) {
            $tag = ltrim((string) $tag, '[');

            Assert::assertStringNotContainsString(
                '['.$tag,
                $html,
                'Raw shortcode ['.$tag.'] was rendered.'
            );
        }
    }

    /**
     * Fail when the HTML contains a legacy Martfury marker.
     */
    public static function assertNoLegacyMartfuryMarkers(string $html): void
    {
        foreach (['ps-product', 'ps-header', 'ps-footer', 'martfury', 'linearicons'] as $marker) {
            Assert::assertStringNotContainsString(
                $marker,
                $html,
                'Legacy Martfury marker "'.$marker.'" was rendered.'
            );
        }
    }
}
