<?php

namespace Tests\Feature\Harness;

use PHPUnit\Framework\AssertionFailedError;
use RuntimeException;
use Tests\Support\BotbleTestCase;
use Tests\Support\ThemeRenderHelper;

class HarnessGuardTest extends BotbleTestCase
{
    public function test_safety_guard_rejects_live_tunnel_port_3307(): void
    {
        $originalDefault = config('database.default');
        $originalConnections = config('database.connections');

        try {
            $this->configureDatabase('mysql', '127.0.0.1', 3307, 'shugomall_test');

            $this->assertSafetyGuardThrows();
        } finally {
            config([
                'database.default' => $originalDefault,
                'database.connections' => $originalConnections,
            ]);
        }
    }

    public function test_safety_guard_rejects_non_local_mysql_host(): void
    {
        $originalDefault = config('database.default');
        $originalConnections = config('database.connections');

        try {
            $this->configureDatabase('mysql', '116.202.88.6', 3306, 'shugomall_test');

            $this->assertSafetyGuardThrows();
        } finally {
            config([
                'database.default' => $originalDefault,
                'database.connections' => $originalConnections,
            ]);
        }
    }

    public function test_safety_guard_rejects_mysql_database_without_test_suffix(): void
    {
        $originalDefault = config('database.default');
        $originalConnections = config('database.connections');

        try {
            $this->configureDatabase('mysql', '127.0.0.1', 3306, 'shugomall');

            $this->assertSafetyGuardThrows();
        } finally {
            config([
                'database.default' => $originalDefault,
                'database.connections' => $originalConnections,
            ]);
        }
    }

    public function test_safety_guard_rejects_file_based_sqlite_database(): void
    {
        $originalDefault = config('database.default');
        $originalConnections = config('database.connections');

        try {
            $this->configureDatabase('sqlite', '', 0, 'database.sqlite');

            $this->assertSafetyGuardThrows();
        } finally {
            config([
                'database.default' => $originalDefault,
                'database.connections' => $originalConnections,
            ]);
        }
    }

    public function test_safety_guard_accepts_local_mysql_test_database(): void
    {
        $originalDefault = config('database.default');
        $originalConnections = config('database.connections');

        try {
            $this->configureDatabase('mysql', '127.0.0.1', 3306, 'shugomall_test');

            $this->assertSafeTestDatabase();

            $this->addToAssertionCount(1);
        } finally {
            config([
                'database.default' => $originalDefault,
                'database.connections' => $originalConnections,
            ]);
        }
    }

    public function test_theme_render_helper_rejects_raw_shortcodes_and_martfury_markers(): void
    {
        $shortcodeThrown = false;

        try {
            ThemeRenderHelper::assertNoRawShortcodes('<p>[faq]</p>', ['faq']);
        } catch (AssertionFailedError) {
            $shortcodeThrown = true;
        }

        $this->assertTrue($shortcodeThrown, 'Expected a raw shortcode assertion failure.');

        $markerThrown = false;

        try {
            ThemeRenderHelper::assertNoLegacyMartfuryMarkers('<div class="ps-product"></div>');
        } catch (AssertionFailedError) {
            $markerThrown = true;
        }

        $this->assertTrue($markerThrown, 'Expected a legacy Martfury marker assertion failure.');

        $cleanHtml = '<div class="sg-card">Clean</div>';

        ThemeRenderHelper::assertNoRawShortcodes($cleanHtml, ['faq']);
        ThemeRenderHelper::assertNoLegacyMartfuryMarkers($cleanHtml);
    }

    /**
     * Point the test config at the given database connection values.
     */
    private function configureDatabase(string $connection, string $host, int $port, string $database): void
    {
        $existing = (array) config('database.connections.'.$connection, []);

        config([
            'database.default' => $connection,
            'database.connections.'.$connection => array_merge($existing, [
                'host' => $host,
                'port' => $port,
                'database' => $database,
            ]),
        ]);
    }

    /**
     * Fail when the safety guard does not throw a RuntimeException.
     */
    private function assertSafetyGuardThrows(): void
    {
        $thrown = false;

        try {
            $this->assertSafeTestDatabase();
        } catch (RuntimeException) {
            $thrown = true;
        }

        $this->assertTrue($thrown, 'Expected assertSafeTestDatabase() to throw RuntimeException.');
    }
}
