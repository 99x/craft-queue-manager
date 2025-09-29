<?php

namespace _99x\craftqueuemanager\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use Psr\Log\LogLevel;
use _99x\craftqueuemanager\Plugin;

class LoggerService extends Component
{
    protected $logDb;
    private const DEFAULT_LEVEL = LogLevel::INFO;

    public function __construct()
    {
        $this->logDb = Craft::$app->get('logDb');
    }

    public function log(string $category, string $message, ?string $level = self::DEFAULT_LEVEL, ?array $data = []): void 
    {
        $referenceId = $data['referenceId'] ?? null;
        $referenceType = $data['referenceType'] ?? null;
        $siteId = $data['siteId'] ?? null;

        $this->logToFile($category, $message, $level, $referenceId, $referenceType, $siteId);
        $this->logToDatabase($category, $message, $level, $referenceId, $referenceType, $siteId);
    }

    private function logToFile(string $category, string $message,string $level,?string $referenceId,?string $referenceType,?string $siteId = null): void 
    {
        $fullMessage = $category;
        if ($message) {
            $fullMessage .= " | " . $message;
        }
        if ($referenceId) {
            $fullMessage .= " | Reference ID: " . $referenceId;
        }
        if ($referenceType) {
            $fullMessage .= " | Reference Type: " . $referenceType;
        }
        if ($siteId) {
            $fullMessage .= " | Site ID: " . $siteId;
        }

        $craftLogCategory = 'craft-queue-manager';
        match ($level) {
            LogLevel::INFO => Craft::info($fullMessage, $craftLogCategory),
            LogLevel::ERROR => Craft::error($fullMessage, $craftLogCategory),
            LogLevel::WARNING => Craft::warning($fullMessage, $craftLogCategory),
            default => Craft::info($fullMessage, $craftLogCategory)
        };
    }


    private function logToDatabase(string $category, string $message, string $level, ?string $referenceId, ?string $referenceType, ?string $siteId = null): void 
    {
        Craft::$app->logDb->createCommand()
            ->insert('{{%module_logs}}', [
                'category' => $category,
                'message' => $message,
                'level' => $level,
                'reference_id' => $referenceId,
                'reference_type' => $referenceType,
                'site_id' => $siteId ?? Craft::$app->sites->currentSite->id,
                'created_at' => date('Y-m-d H:i:s')
            ])
            ->execute();
    }

    public function getFilteredLogs(array $params): array
    {
        $query = (new Query())
            ->select(['*'])
            ->from('{{%module_logs}}')
            ->orderBy(['created_at' => SORT_DESC]);
            
        if (!empty($params['category'])) {
            $query->andWhere(['category' => $params['category']]);
        }
        
        if (!empty($params['level'])) {
            $query->andWhere(['level' => $params['level']]);
        }
        
        if (!empty($params['message'])) {
            $query->andWhere(['like', 'message', $params['message']]);
        }
        
        if (!empty($params['site_id'])) {
            $query->andWhere(['site_id' => $params['site_id']]);
        }
        
        $totalLogs = (int)(clone $query)->select('COUNT(*)')->createCommand($this->logDb)->queryScalar();
        
        return [
            'logs' => $this->getPaginatedResults($query, $params['page'] ?? 1, $params['perPage'] ?? 50),
            'totalLogs' => $totalLogs,
            'categories' => $this->getDistinctValues('category'),
            'levels' => $this->getDistinctValues('level')
        ];
    }

    private function getPaginatedResults(Query $query, int $page, int $perPage): array
    {
        return $query
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->createCommand($this->logDb)
            ->queryAll();
    }

    private function getDistinctValues(string $column): array
    {
        return (new Query())
            ->select($column)
            ->distinct()
            ->from('{{%module_logs}}')
            ->createCommand($this->logDb)
            ->queryColumn();
    }

    public function markAllAsRead(int $userId): void
    {
        $now = date('Y-m-d H:i:s');

        Craft::$app->logDb->createCommand()
            ->update('{{%module_logs}}', [
                'read_at' => $now,
                'read_by' => $userId
            ], [
                'read_at' => null
            ])
            ->execute();
    }

    public function getUnreadErrorCount(): int
    {
        return (new Query())
            ->from('{{%module_logs}}')
            ->where([
                'level' => LogLevel::ERROR,
                'read_at' => null
            ])
            ->count('*', $this->logDb);
    }

    public function rotateLogs(): void
    {
        $settings = Plugin::getInstance()->getSettings();

        Craft::$app->logDb->createCommand()
            ->delete('{{%module_logs}}', [
                '<', 'created_at', new \yii\db\Expression("DATE_SUB(NOW(), INTERVAL {$settings->logRetention} DAY)")
            ])
            ->execute();

        Plugin::saveLog(
            'Craft Queue Manager',
            'Rotate logs',
            'info'
        );
    }
}
