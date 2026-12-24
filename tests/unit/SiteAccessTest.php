<?php

namespace urgesta\activitylog\tests\unit;

use PHPUnit\Framework\TestCase;

/** Rows of a site the user cannot edit stay out of the page, the widget and the CSV, as Craft's own lists do. */
class SiteAccessTest extends TestCase
{
    use TestSupport;

    protected function setUp(): void
    {
        $this->setUpLog();
        foreach ([[1, 'Home'], [2, 'Heim'], [3, 'Secret site page'], [null, 'Settings change']] as $i => [$site, $label]) {
            $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => $i + 1, 'siteId' => $site, 'label' => $label]);
        }
    }

    public function testNoLimitShowsEverything(): void
    {
        $this->assertSame(4, $this->log->count([]));
        $this->assertSame(4, $this->log->count(['siteIds' => null]));
    }

    public function testLimitedUserSeesOnlyTheirSitesAndRowsWithNoSite(): void
    {
        $f = ['siteIds' => [1, 2]];
        $this->assertSame(3, $this->log->count($f));
        $labels = array_column($this->log->latest(50, 0, $f), 'label');
        $this->assertNotContains('Secret site page', $labels);
        $this->assertContains('Settings change', $labels);
        $this->assertSame(3, iterator_count($this->log->each($f)));
    }

    public function testUserWithNoSiteAccessSeesNoSiteRows(): void
    {
        $this->assertSame(1, $this->log->count(['siteIds' => []]));
    }

    public function testSearchCannotReachHiddenRows(): void
    {
        $this->assertSame(0, $this->log->count(['siteIds' => [1], 'search' => 'secret']));
    }
}
