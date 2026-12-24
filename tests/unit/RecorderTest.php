<?php

namespace urgesta\activitylog\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\activitylog\models\Subject;
use urgesta\activitylog\services\Recorder;

class RecorderTest extends TestCase
{
    use TestSupport;

    private Recorder $rec;

    protected function setUp(): void
    {
        $this->setUpLog();
        $this->rec = new Recorder();
        $this->rec->log = $this->log;
        $this->rec->actorId = 42;
        $this->rec->ip = '203.0.113.9';
    }

    private function entry(array $over = []): Subject
    {
        $s = new Subject('entry', 10, 1, 'About us', changed: ['title', 'body'], values: ['title' => 'About us', 'body' => 'Secret text']);
        foreach ($over as $k => $v) {
            $s->$k = $v;
        }

        return $s;
    }

    public function testASaveOfAnExistingEntryLogsUpdatedWithFieldNamesOnly(): void
    {
        $this->assertTrue($this->rec->saved($this->entry(), false));
        $r = $this->rows()[0];
        $this->assertSame('updated', $r['action']);
        $this->assertSame('entry', $r['type']);
        $this->assertSame(10, (int)$r['elementId']);
        $this->assertSame(42, (int)$r['userId']);
        $this->assertSame('About us', $r['label']);
        $this->assertSame(['title', 'body'], $r['fields']);
        $this->assertSame([], $r['vals'], 'values are off by default');
        $this->assertNull($r['ip'], 'no IP address by default');
        $this->assertStringNotContainsString('Secret text', json_encode($this->db->createCommand('SELECT * FROM urgesta_activitylog_entries')->queryAll()));
    }

    public function testANewElementLogsCreatedWithNoFieldList(): void
    {
        $this->rec->saved($this->entry(), true);
        $r = $this->rows()[0];
        $this->assertSame('created', $r['action']);
        $this->assertSame([], $r['fields']);
    }

    public function testValuesAreKeptOnlyWhenSwitchedOnAndAreCut(): void
    {
        $this->rec->logValues = true;
        $this->rec->saved($this->entry(['values' => ['title' => 'T', 'body' => str_repeat('x', 900), 'tags' => ['a', 'b'], 'flag' => true]]), false);
        $v = $this->rows()[0]['vals'];
        $this->assertSame('T', $v['title']);
        $this->assertSame(300, strlen($v['body']));
        $this->assertSame('["a","b"]', $v['tags']);
        $this->assertSame('1', $v['flag']);
    }

    public function testTheIpAddressIsKeptOnlyWhenSwitchedOn(): void
    {
        $this->rec->logIp = true;
        $this->rec->saved($this->entry(), false);
        $this->rec->signedIn(42);
        foreach ($this->rows() as $r) {
            $this->assertSame('203.0.113.9', $r['ip']);
        }
    }

    public function testDraftsRevisionsAndNonCanonicalCopiesAreNotLogged(): void
    {
        $this->assertFalse($this->rec->saved($this->entry(['isDraft' => true]), false));
        $this->assertFalse($this->rec->saved($this->entry(['isRevision' => true]), false));
        $this->assertFalse($this->rec->saved($this->entry(['isCanonical' => false]), false));
        $this->assertFalse($this->rec->deleted($this->entry(['isDraft' => true]), false));
        $this->assertSame(0, $this->log->count());
    }

    public function testBulkWorkIsNotLogged(): void
    {
        $this->assertFalse($this->rec->saved($this->entry(['isBulk' => true]), false));
        $this->assertFalse($this->rec->deleted($this->entry(['isBulk' => true]), false));
        $this->assertFalse($this->rec->restored($this->entry(['isBulk' => true])));
        $this->assertFalse($this->rec->moved($this->entry(['isBulk' => true])));
        $this->assertSame(0, $this->log->count());
    }

    public function testDeleteSaysWhetherItWasForGood(): void
    {
        $this->rec->deleted($this->entry(), false);
        $this->rec->deleted($this->entry(['id' => 11]), true);
        $a = array_column($this->rows(), 'action', 'elementId');
        $this->assertSame('deleted', $a[10]);
        $this->assertSame('deleted-for-good', $a[11]);
        $this->assertSame([], $this->rows()[0]['fields']);
    }

    public function testRestoreAndMove(): void
    {
        $this->rec->restored($this->entry());
        $this->rec->moved($this->entry(['id' => 12]));
        $a = array_column($this->rows(), 'action', 'elementId');
        $this->assertSame('restored', $a[10]);
        $this->assertSame('moved', $a[12]);
    }

    public function testEachKindOfContentIsLogged(): void
    {
        foreach (['entry', 'asset', 'category', 'user', 'globalSet'] as $i => $t) {
            $this->assertTrue($this->rec->saved(new Subject($t, 100 + $i, 1, 'L'), false), $t);
        }
        $this->assertSame(5, $this->log->count());
        $this->assertFalse($this->rec->saved(new Subject('product', 1), false), 'a kind that is not covered');
    }

    public function testOnlyTheChosenKindsAreLogged(): void
    {
        $this->rec->types = ['asset'];
        $this->assertFalse($this->rec->saved($this->entry(), false));
        $this->assertTrue($this->rec->saved(new Subject('asset', 5, 1, 'a.jpg'), false));
        $this->assertSame(1, $this->log->count());
        $this->rec->types = [];
        $this->assertFalse($this->rec->saved(new Subject('asset', 6), false));
    }

    public function testAUserIsLoggedByIdWithNoNameOrEmail(): void
    {
        $this->rec->saved(new Subject('user', 77, 1, 'ada@example.test', changed: ['email', 'fullName']), false);
        $r = $this->rows()[0];
        $this->assertSame('', $r['label']);
        $this->assertSame(77, (int)$r['elementId']);
        $this->assertStringNotContainsString('ada@example.test', json_encode($this->db->createCommand('SELECT * FROM urgesta_activitylog_entries')->queryAll()));
    }

    public function testSignInsAndSignOuts(): void
    {
        $this->assertTrue($this->rec->signedIn(42));
        $this->assertTrue($this->rec->signedOut(42));
        $a = array_column($this->rows(), 'action');
        $this->assertEqualsCanonicalizing(['signed-in', 'signed-out'], $a);
        $r = $this->rows()[0];
        $this->assertSame('user', $r['type']);
        $this->assertSame(42, (int)$r['userId']);
        $this->assertSame('', $r['label']);
    }

    public function testSignInsCanBeSwitchedOffAndAnEmptyUserIsIgnored(): void
    {
        $this->assertFalse($this->rec->signedIn(0));
        $this->rec->logSignIns = false;
        $this->assertFalse($this->rec->signedIn(42));
        $this->assertFalse($this->rec->signedOut(42));
        $this->assertSame(0, $this->log->count());
    }

    public function testAnActionWithNoSignedInPersonHasNoUserId(): void
    {
        $this->rec->actorId = null;
        $this->rec->saved($this->entry(), false);
        $this->assertNull($this->rows()[0]['userId']);
    }
}
