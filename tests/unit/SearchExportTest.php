<?php

namespace urgesta\activitylog\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\activitylog\services\Csv;
use urgesta\activitylog\services\Log;

class SearchExportTest extends TestCase
{
    use TestSupport;

    protected function setUp(): void
    {
        $this->setUpLog();
        foreach ([['2026-11-01', 'Spring sale', ['title']], ['2026-11-15', 'About us', ['body', 'seoDescription']], ['2026-11-29', '100% done_ok', []]] as $i => [$d, $label, $fields]) {
            $this->log->now = "$d 10:00:00";
            $this->log->add(['action' => 'updated', 'type' => 'entry', 'elementId' => $i + 1, 'label' => $label, 'fields' => $fields]);
        }
    }

    public function testSearchMatchesTitleOrFieldNameCaseInsensitively(): void
    {
        $this->assertSame(1, $this->log->count(['search' => 'spring']));
        $this->assertSame(1, $this->log->count(['search' => 'seoDescription']));
        $this->assertSame(3, $this->log->count(['search' => '']));
        $this->assertSame(0, $this->log->count(['search' => 'nothing like this']));
    }

    public function testSearchTakesPercentAndUnderscoreLiterally(): void
    {
        $this->assertSame(1, $this->log->count(['search' => '100%']));
        $this->assertSame(1, $this->log->count(['search' => 'done_ok']));
        $this->assertSame(1, $this->log->count(['search' => '%']), 'a lone % matches only the title that has one');
        $this->assertSame(0, $this->log->count(['search' => 'done_ko']));
    }

    public function testDateRangeIncludesBothEndDays(): void
    {
        $this->assertSame(2, $this->log->count(['from' => '2026-11-15']));
        $this->assertSame(2, $this->log->count(['to' => '2026-11-15']));
        $this->assertSame(1, $this->log->count(['from' => '2026-11-15', 'to' => '2026-11-15']));
        $this->assertSame(3, $this->log->count(['from' => 'not a date', 'to' => '2026-02-31']), 'a bad day is ignored');
    }

    public function testValidDay(): void
    {
        $this->assertTrue(Log::validDay('2026-02-28'));
        $this->assertFalse(Log::validDay('2026-02-30'));
        $this->assertFalse(Log::validDay('26-02-28'));
        $this->assertFalse(Log::validDay(['2026-02-28']));
        $this->assertFalse(Log::validDay(null));
    }

    public function testFilterFromParamsKeepsOnlyKnownValues(): void
    {
        $f = Log::filterFromParams(['what' => 'drop table', 'type' => 'entry', 'userId' => '-4', 'search' => str_repeat('x', 300), 'from' => '2026-11-01', 'to' => ['a'], 'extra' => 1]);
        $this->assertSame('', $f['action']);
        $this->assertSame('moved', Log::filterFromParams(['what' => 'moved'])['action']);
        $this->assertSame('', Log::filterFromParams(['action' => 'moved'])['action'], 'Craft owns the key called action');
        $this->assertSame('entry', $f['type']);
        $this->assertSame(0, $f['userId']);
        $this->assertSame(100, mb_strlen($f['search']));
        $this->assertSame('2026-11-01', $f['from']);
        $this->assertSame('', $f['to']);
        $this->assertArrayNotHasKey('extra', $f);
        $this->assertSame('', Log::filterFromParams(['search' => ['x']])['search'], 'an array in the search box is dropped');
    }

    public function testEachReturnsEveryMatchingRowNewestFirstAndHonoursFilters(): void
    {
        for ($i = 0; $i < 1200; $i++) {
            $this->log->add(['action' => 'created', 'type' => 'asset', 'elementId' => 1000 + $i]);
        }
        $all = iterator_to_array($this->log->each([]), false);
        $this->assertCount(1203, $all, 'more than one batch of 500');
        $assets = iterator_to_array($this->log->each(['type' => 'asset']), false);
        $this->assertCount(1200, $assets);
        $this->assertCount(5, iterator_to_array($this->log->each([], 5), false), 'the cap stops the export');
        $this->assertSame('2026-11-29 10:00:00', $all[0]['dateCreated']);
    }

    public function testCsvHeaderAndRowsAgreeInAllFourWidths(): void
    {
        $row = ['dateCreated' => '2026-11-29 10:00:00', 'action' => 'updated', 'type' => 'entry', 'elementId' => 2, 'siteId' => 1, 'label' => 'About, "us"', 'userId' => 4, 'fields' => ['body', 'title'], 'vals' => ['title' => 'New'], 'ip' => '10.0.0.1'];
        foreach ([[false, false, 8], [true, false, 9], [false, true, 9], [true, true, 10]] as [$v, $ip, $width]) {
            $lines = array_map(fn($l) => str_getcsv(rtrim($l, "\r\n"), ',', '"', ''), iterator_to_array(Csv::build([$row], $v, $ip), false));
            $this->assertCount($width, $lines[0], "header $v $ip");
            $this->assertCount($width, $lines[1], "row $v $ip");
            $this->assertSame('About, "us"', $lines[1][5]);
            $this->assertSame('body; title', $lines[1][7]);
        }
        $full = iterator_to_array(Csv::build([$row], true, true), false);
        $this->assertStringContainsString('title=New', $full[1]);
        $this->assertStringContainsString('10.0.0.1', $full[1]);
        $plain = implode('', iterator_to_array(Csv::build([$row], false, false), false));
        $this->assertStringNotContainsString('New', $plain, 'values stay out when they are switched off');
        $this->assertStringNotContainsString('10.0.0.1', $plain, 'the IP stays out when it is switched off');
    }

    public function testCsvStopsSpreadsheetFormulas(): void
    {
        foreach (['=SUM(A1)', '+1', '-1', '@x', "\tx"] as $bad) {
            $this->assertSame("'" . $bad, Csv::cell($bad));
        }
        $this->assertSame('Hello', Csv::cell('Hello'));
        $this->assertSame('', Csv::cell(''));
        $this->assertSame('7', Csv::cell(7));
    }
}
