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
        // ACTIVITYLOG_TEST_DSN (for example mysql:host=127.0.0.1;port=3308;dbname=t, with ACTIVITYLOG_TEST_USER and
        // ACTIVITYLOG_TEST_PASSWORD) runs the same tests on MySQL, MariaDB or PostgreSQL. Use a scratch database: the table is dropped.
        $dsn = getenv('ACTIVITYLOG_TEST_DSN');
        if ($dsn) {
            $this->db = new Connection(['dsn' => $dsn, 'username' => getenv('ACTIVITYLOG_TEST_USER') ?: '', 'password' => getenv('ACTIVITYLOG_TEST_PASSWORD') ?: '', 'tablePrefix' => '',
                // As Craft does: MariaDB's latin1 default would store an emoji as other bytes and the byte tests would prove nothing.
                'charset' => str_starts_with($dsn, 'mysql:') ? 'utf8mb4' : null]);
            $this->db->open();
            $this->db->createCommand('DROP TABLE IF EXISTS urgesta_activitylog_entries')->execute();
            $pg = $this->db->getDriverName() === 'pgsql';
            // The same columns as src/migrations/Install.php.
            $this->db->createCommand('CREATE TABLE urgesta_activitylog_entries (
                [[id]] ' . ($pg ? 'SERIAL' : 'INT AUTO_INCREMENT') . ' PRIMARY KEY, [[dateCreated]] ' . ($pg ? 'TIMESTAMP' : 'DATETIME') . ' NOT NULL,
                [[action]] VARCHAR(32) NOT NULL, [[type]] VARCHAR(32) NOT NULL, [[elementId]] INT, [[siteId]] INT,
                [[label]] VARCHAR(255) NOT NULL DEFAULT \'\', [[userId]] INT, [[fields]] TEXT, [[vals]] TEXT, [[ip]] VARCHAR(64))'
                . ($pg ? '' : ' DEFAULT CHARSET=utf8mb4'))->execute();
        } else {
            if (!extension_loaded('pdo_sqlite')) {
                $this->markTestSkipped('pdo_sqlite is needed for the in-memory test database.');
            }
            $this->db = new Connection(['dsn' => 'sqlite::memory:', 'tablePrefix' => '']);
            $this->db->open();
            $this->db->createCommand('CREATE TABLE urgesta_activitylog_entries (
                id INTEGER PRIMARY KEY AUTOINCREMENT, dateCreated TEXT NOT NULL, action TEXT NOT NULL, type TEXT NOT NULL,
                elementId INTEGER, siteId INTEGER, label TEXT NOT NULL DEFAULT \'\', userId INTEGER, fields TEXT, vals TEXT, ip TEXT)')->execute();
        }
        $this->log = new Log();
        $this->log->connection = $this->db;
        $this->log->now = '2026-11-29 12:00:00';
    }

    protected function rows(): array
    {
        return $this->log->latest(500);
    }
}
