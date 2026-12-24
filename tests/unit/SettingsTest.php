<?php

namespace urgesta\activitylog\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\activitylog\models\Settings;

class SettingsTest extends TestCase
{
    public function testTheDefaultsAreTheCautiousOnes(): void
    {
        $s = new Settings();
        $this->assertFalse($s->logValues);
        $this->assertFalse($s->logIp);
        $this->assertSame(365, $s->pruneAfterDays);
        $this->assertTrue($s->logSignIns);
        $this->assertSame(['entry', 'asset', 'category', 'user', 'globalSet'], $s->types);
        $this->assertTrue($s->validate());
    }

    public function testPruneDaysMustBeSensible(): void
    {
        $s = new Settings();
        $s->pruneAfterDays = -1;
        $this->assertFalse($s->validate());
        $s->pruneAfterDays = 5000;
        $this->assertFalse($s->validate());
        $s->pruneAfterDays = 0;
        $this->assertTrue($s->validate());
    }

    public function testKindsMustBeKnown(): void
    {
        $s = new Settings();
        $s->types = ['entry', 'nope'];
        $this->assertFalse($s->validate());
        $s->types = ['entry'];
        $this->assertTrue($s->validate());
    }

    public function testAFormWithNoBoxTickedMeansNoKinds(): void
    {
        $s = new Settings();
        $s->setAttributes(['types' => ''], false);
        $this->assertSame([], $s->types);
        $this->assertTrue($s->validate());
    }
}
