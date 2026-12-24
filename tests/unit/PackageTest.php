<?php

namespace urgesta\activitylog\tests\unit;

use PHPUnit\Framework\TestCase;

/** Checks the files the Craft Plugin Store reads, and that nothing in the plugin reaches outside. */
class PackageTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testComposerJsonFitsThePluginStore(): void
    {
        $c = json_decode(file_get_contents($this->root() . '/composer.json'), true);
        $this->assertSame('craft-plugin', $c['type']);
        $this->assertSame('proprietary', $c['license']);
        $this->assertArrayNotHasKey('version', $c);
        $this->assertArrayHasKey('craftcms/cms', $c['require']);
        $this->assertSame('urgesta-activity-log', $c['extra']['handle'], 'a vendor-prefixed handle, as Craft refused a plain one');
        $this->assertSame('urgesta\\activitylog\\Plugin', $c['extra']['class']);
        $this->assertSame('Site Activity Log', $c['extra']['name'], 'the plain name Activity Log is taken on the store');
        $this->assertArrayHasKey('changelogUrl', $c['extra']);
    }

    public function testLicenseIsTheCraftLicense(): void
    {
        $l = file_get_contents($this->root() . '/LICENSE.md');
        $this->assertStringStartsWith('# The Craft License', $l);
        $this->assertStringContainsString('Copyright © Urgesta AS', $l);
    }

    public function testIconIsASquareSvg(): void
    {
        $svg = file_get_contents($this->root() . '/src/icon.svg');
        $this->assertStringContainsString('<svg', $svg);
        $this->assertMatchesRegularExpression('/viewBox="0 0 (\d+) \1"/', $svg);
        $this->assertStringNotContainsString('Tally', $svg, 'the icon must not be left over from another plugin');
    }

    public function testChangelogHeadingsUseCraftsFormat(): void
    {
        preg_match_all('/^## (.+)$/m', file_get_contents($this->root() . '/CHANGELOG.md'), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $h) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(\.\d+)? - (\d{4}-\d{2}-\d{2}|Unreleased)$/', $h);
        }
    }

    public function testBuyerTextHasNoEmDashOrEmailAddress(): void
    {
        foreach (['README.md', 'CHANGELOG.md'] as $f) {
            $t = file_get_contents($this->root() . '/' . $f);
            $this->assertStringNotContainsString("\u{2014}", $t, $f);
            $this->assertDoesNotMatchRegularExpression('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $t, $f);
        }
    }

    public function testNoOutsideCallAndNoAnalytics(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/src'));
        foreach ($it as $f) {
            if (!$f->isFile() || !preg_match('/\.(php|twig)$/', $f->getFilename())) {
                continue;
            }
            $t = file_get_contents($f->getPathname());
            $this->assertDoesNotMatchRegularExpression('/curl_|file_get_contents\(\s*[\'"]http|createGuzzleClient|GuzzleHttp|fsockopen|<script|https?:\/\/(?!www\.w3\.org)/i', $t, $f->getFilename());
        }
    }

    public function testEveryEventTheLogCoversIsWiredInThePlugin(): void
    {
        $p = file_get_contents($this->root() . '/src/Plugin.php');
        foreach (['EVENT_AFTER_SAVE_ELEMENT', 'EVENT_AFTER_DELETE_ELEMENT', 'EVENT_AFTER_RESTORE_ELEMENT', 'EVENT_AFTER_UPDATE_ELEMENT', 'EVENT_AFTER_MOVE_ELEMENT', 'EVENT_AFTER_LOGIN', 'EVENT_AFTER_LOGOUT'] as $e) {
            $this->assertStringContainsString($e, $p, $e);
        }
    }

    public function testDashboardWidgetPermissionsAndExportAreWired(): void
    {
        $p = file_get_contents($this->root() . '/src/Plugin.php');
        foreach (['EVENT_REGISTER_WIDGET_TYPES', 'EVENT_REGISTER_PERMISSIONS', 'PERMISSION_VIEW', 'PERMISSION_EXPORT', 'RecentActivityWidget'] as $e) {
            $this->assertStringContainsString($e, $p, $e);
        }
        $c = file_get_contents($this->root() . '/src/controllers/ExportController.php');
        $this->assertStringContainsString('requirePermission(Plugin::PERMISSION_EXPORT)', $c, 'the export needs its own permission');
        $this->assertStringContainsString('requireCpRequest', $c);
        $w = file_get_contents($this->root() . '/src/widgets/RecentActivityWidget.php');
        $this->assertStringContainsString('PERMISSION_VIEW', $w, 'the widget checks the view permission');
        $this->assertFileExists($this->root() . '/src/icon-mask.svg');
    }

    public function testSearchIsCaseInsensitiveOnPostgresAndTheFilterKeyIsNotCalledAction(): void
    {
        $l = file_get_contents($this->root() . '/src/services/Log.php');
        $this->assertStringContainsString('LOWER([[label]])', $l, "Craft's PostgreSQL LIKE is case sensitive");
        $t = file_get_contents($this->root() . '/src/templates/utility.twig');
        $this->assertStringNotContainsString('name="action"', $t, 'Craft reads a query key called action as a controller action');
    }
}
