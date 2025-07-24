<?php

namespace seeds\craftqueuemanager\migrations;

use Craft;
use craft\db\Migration;

class Install extends Migration
{
    // Database logs
    public $db = 'logDb';

    public function safeUp(): bool
    {
        if (!$this->db->tableExists('{{%module_logs}}')) {
            $this->createTable('{{%module_logs}}', [
                'id' => $this->primaryKey()->unsigned(),
                'category' => $this->string(100)->notNull()->defaultValue('general'),
                'message' => $this->text()->notNull(),
                'level' => $this->string(20)->notNull()->defaultValue('info'),
                'reference_id' => $this->string()->null(),
                'reference_type' => $this->string(50)->null(),
                'site_id' => $this->integer()->unsigned(),
                'created_at' => $this->dateTime()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
                'read_at' => $this->dateTime()->null(),
                'read_by' => $this->integer()->unsigned(),
            ]);

            $this->createIndex('idx_module_logs_category', '{{%module_logs}}', 'category');
            $this->createIndex('idx_module_logs_level', '{{%module_logs}}', 'level');
            $this->createIndex('idx_module_logs_reference', '{{%module_logs}}', ['reference_id', 'reference_type']);
            $this->createIndex('idx_module_logs_site_id', '{{%module_logs}}', 'site_id');
            $this->createIndex('idx_module_logs_created_at', '{{%module_logs}}', 'created_at');
            $this->createIndex('idx_module_logs_read_at', '{{%module_logs}}', 'read_at');
        }

        return true;
    }

    public function safeDown(): bool
    {
        // $this->dropTableIfExists('{{%module_logs}}');

        if ($this->db->tableExists('{{%module_logs}}')) {
            $this->db->createCommand()->dropTable('{{%module_logs}}')->execute();
        }

        return true;
    }
}
