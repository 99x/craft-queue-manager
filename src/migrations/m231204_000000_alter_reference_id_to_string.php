<?php

namespace seeds\craftqueuemanager\migrations;

use Craft;
use craft\db\Migration;

class m231204_000000_alter_reference_id_to_string extends Migration
{
    // Database logs
    public $db = 'logDb';

    public function safeUp(): bool
    {
        $this->alterColumn('{{%module_logs}}', 'reference_id', $this->string()->null());
        return true;
    }

    public function safeDown(): bool
    {
        $this->alterColumn('{{%module_logs}}', 'reference_id', $this->integer()->unsigned()->null());
        return true;
    }
}
