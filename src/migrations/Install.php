<?php

namespace urgesta\activitylog\migrations;

use craft\db\Migration;
use urgesta\activitylog\services\Log;

class Install extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Log::TABLE)) {
            $this->createTable(Log::TABLE, [
                'id' => $this->primaryKey(),
                'dateCreated' => $this->dateTime()->notNull(),
                'action' => $this->string(32)->notNull(),
                'type' => $this->string(32)->notNull(),
                'elementId' => $this->integer(),
                'siteId' => $this->integer(),
                'label' => $this->string(255)->notNull()->defaultValue(''),
                'userId' => $this->integer(),
                'fields' => $this->text(),
                'vals' => $this->text(),
                'ip' => $this->string(64),
            ]);
            $this->createIndex(null, Log::TABLE, ['dateCreated']);
            $this->createIndex(null, Log::TABLE, ['type', 'elementId']);
            $this->createIndex(null, Log::TABLE, ['userId']);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Log::TABLE);

        return true;
    }
}
