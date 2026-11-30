<?php

declare(strict_types=1);

namespace brightdesk\tagconsentbanner\migrations;

use brightdesk\tagconsentbanner\Plugin;
use craft\db\Migration;

final class Install extends Migration
{
    public function safeUp(): bool
    {
        $this->createTable(Plugin::TABLE, [
            'id' => $this->primaryKey(),
            'siteUid' => $this->uid()->notNull(),
            'siteName' => $this->string()->notNull(),
            'decision' => $this->string(16)->notNull(),
            'analytics' => $this->boolean()->notNull(),
            'marketing' => $this->boolean()->notNull(),
            'preferences' => $this->boolean()->notNull(),
            'policyVersion' => $this->string(32)->notNull(),
            'ipHash' => $this->string(64)->notNull(),
            'eventUid' => $this->uid()->notNull(),
            'recordedAt' => $this->dateTime()->notNull(),
        ]);
        $this->createIndex(null, Plugin::TABLE, ['eventUid'], true);
        $this->createIndex(null, Plugin::TABLE, ['recordedAt', 'id']);
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Plugin::TABLE);
        return true;
    }
}
