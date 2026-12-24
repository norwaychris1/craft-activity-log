<?php

namespace urgesta\activitylog\tests\unit;

use urgesta\activitylog\services\Log;
use yii\db\Connection;

/** Builds a Log on an in-memory SQLite database with the same columns as the migration. */
trait TestSupport
{
    protected Connection $db;
    protected Log $log;

    protected function setUpLog(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is needed for the in-memory test database.');
        }
        $this->db = new Connection(['dsn' => 'sqlite::memory:', 'tablePrefix' => '']);
        $this->db->open();
        $this->db->createCommand('CREATE TABLE urgesta_activitylog_entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT, dateCreated TEXT NOT NULL, action TEXT NOT NULL, type TEXT NOT NULL,
            elementId INTEGER, siteId INTEGER, label TEXT NOT NULL DEFAULT \'\', userId INTEGER, fields TEXT, vals TEXT, ip TEXT)')->execute();
        $this->log = new Log();
        $this->log->connection = $this->db;
        $this->log->now = '2026-11-29 12:00:00';
    }

    protected function rows(): array
    {
        return $this->log->latest(500);
    }
}
