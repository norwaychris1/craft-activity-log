<?php

namespace urgesta\activitylog\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\activitylog\services\Log;

class LogTest extends TestCase
{
    use TestSupport;

    protected function setUp(): void
    {
        $this->setUpLog();
    }

    public function testAddStoresOneRowWithFieldNamesAsJson(): void
    {
        $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => 7, 'siteId' => 1, 'label' => 'Hello', 'userId' => 3, 'fields' => ['title', 'body', 'title']]);
        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('updated', $rows[0]['action']);
        $this->assertSame(['title', 'body'], $rows[0]['fields'], 'a name is kept once');
        $this->assertSame([], $rows[0]['vals']);
        $this->assertNull($rows[0]['ip']);
        $this->assertSame('2026-11-29 12:00:00', $rows[0]['dateCreated']);
    }

    public function testNewestFirstAndPaging(): void
    {
        foreach (['09', '10', '11'] as $h) {
            $this->log->now = "2026-11-29 $h:00:00";
            $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => (int)$h]);
        }
        $this->assertSame([11, 10, 9], array_map(fn($r) => (int)$r['elementId'], $this->log->latest(10)));
        $this->assertSame([10], array_map(fn($r) => (int)$r['elementId'], $this->log->latest(1, 1)));
        $this->assertSame(3, $this->log->count());
    }

    public function testFilters(): void
    {
        $this->log->add(['action' => 'created', 'type' => 'entry', 'elementId' => 1, 'userId' => 5]);
        $this->log->add(['action' => 'deleted', 'type' => 'entry', 'elementId' => 2, 'userId' => 6]);
        $this->log->add(['action' => 'created', 'type' => 'asset', 'elementId' => 3, 'userId' => 5]);
        $this->assertSame(2, $this->log->count(['action' => 'created']));
        $this->assertSame(2, $this->log->count(['type' => 'entry']));
        $this->assertSame(2, $this->log->count(['userId' => 5]));
        $this->assertSame(1, $this->log->count(['userId' => 5, 'type' => 'asset']));
        $this->assertSame(1, $this->log->count(['elementId' => 2]));
        $this->assertSame(3, $this->log->count(['action' => '', 'userId' => 0]));
    }

    public function testPruneDeletesOnlyOlderRows(): void
    {
        $this->log->now = '2026-01-01 00:00:00';
        $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => 1]);
        $this->log->now = '2026-11-01 00:00:00';
        $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => 2]);
        $this->log->now = '2026-11-29 12:00:00';
        $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => 3]);
        $this->assertSame(1, $this->log->prune(100));
        $this->assertSame([3, 2], array_map(fn($r) => (int)$r['elementId'], $this->log->latest(10)));
        $this->assertSame(0, $this->log->prune(30), 'the 1 Nov row is 28 days old, so it stays');
        $this->assertSame(1, $this->log->prune(20), 'but not at 20 days');
    }

    public function testPruneKeepsARowExactlyOnTheLine(): void
    {
        $this->log->now = '2026-10-30 12:00:00'; // exactly 30 days before the clock below
        $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => 1]);
        $this->log->now = '2026-11-29 12:00:00';
        $this->assertSame(0, $this->log->prune(30));
        $this->log->now = '2026-11-29 12:00:01';
        $this->assertSame(1, $this->log->prune(30));
    }

    public function testZeroDaysKeepsEverything(): void
    {
        $this->log->now = '2000-01-01 00:00:00';
        $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => 1]);
        $this->log->now = '2026-11-29 12:00:00';
        $this->assertSame(0, $this->log->prune(0));
        $this->assertSame(0, $this->log->prune(-5));
        $this->assertSame(1, $this->log->count());
    }

    public function testPruneIsDueOncePerDayAndNeverWhenOff(): void
    {
        $this->assertTrue(Log::pruneDue(365, null, '2026-11-29'));
        $this->assertTrue(Log::pruneDue(365, '2026-11-28', '2026-11-29'));
        $this->assertFalse(Log::pruneDue(365, '2026-11-29', '2026-11-29'));
        $this->assertFalse(Log::pruneDue(0, null, '2026-11-29'));
    }

    public function testLongTextIsCut(): void
    {
        $this->log->add(['action' => str_repeat('a', 80), 'type' => 'entry', 'label' => str_repeat('é', 400)]);
        $r = $this->rows()[0];
        $this->assertSame(32, mb_strlen($r['action']));
        $this->assertSame(255, mb_strlen($r['label']));
    }
}
