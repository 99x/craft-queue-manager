<?php

namespace NinetyNineX\craftqueuemanager\controllers;

use Craft;
use craft\db\Query;
use craft\helpers\UrlHelper;
use craft\queue\Queue;
use craft\web\Controller;
use NinetyNineX\craftqueuemanager\Plugin;
use yii\helpers\ArrayHelper;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

class ModuleController extends Controller
{
    protected array|bool|int $allowAnonymous = false;

    private ?array $availableQueues = null;
    private ?array $queueTypes = null;

    public function actionQueue(): Response
    {
        if (!Craft::$app->user->checkPermission('access-queues')) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        $renderHtml = Craft::$app->request->getParam('html', true);
        $renderHtml = filter_var($renderHtml, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $page = (int) Craft::$app->request->getParam('page', 1);
        $perPage = 25;

        $selectedQueue = $this->getSelectedQueue();
        $queueTypes = $this->getQueueTypes();
        $queueChannel = $queueTypes[$selectedQueue]['channel'] ?? null;
        $queueComponent = $queueTypes[$selectedQueue]['component'] ?? null;

        $queueData = $this->getQueueJobs($queueComponent, $queueChannel, $page, $perPage);

        $data = [
            'queueTypes' => $queueTypes,
            'selectedQueue' => $selectedQueue,
            'queueData' => $queueData['jobs'],
            'totalJobs' => $queueData['total'],
            'currentPage' => $page,
            'totalPages' => ceil($queueData['total'] / $perPage),
            'perPage' => $perPage,
        ];

        return $renderHtml ? $this->renderTemplate('craft-queue-manager/_admin/queue', $data) : $this->asJson($data);
    }

    /**
     * Retries jobs from selected queue.
     *
     * Parameters:
     * - jobId (string|null): The ID of the job to process. Optional, when ommited, all jobs will be retried.
     */
    public function actionRetryJob(): ?Response
    {
        $this->requirePostRequest();

        $jobId = Craft::$app->request->getParam('jobId', null);
        $selectedQueue = $this->getSelectedQueue();

        try {
            if (!$jobId) {
                Craft::$app->$selectedQueue->retryAll();
            } else {
                Craft::$app->$selectedQueue->retry($jobId);
            }
        } catch (\Exception $e) {
            return $this->asJson(['failed' => "Failed to retry job {$jobId}: {$e->getMessage()}"]);
        }

        if (!$jobId) {
            return $this->redirect(UrlHelper::cpUrl('craftqueuemanager/queue', ['type' => $selectedQueue]));
        }

        $db = Craft::$app->getDb();
        $job = $db->createCommand(
            'SELECT * FROM {{%queue}} WHERE id = :id',
            [
                ':id' => $jobId,
            ]
        )->queryOne();

        if (!$job) {
            return $this->asJson(['failed' => "Job {$jobId} not found."]);
        }

        return $this->asJson([
            'description' => $job['description'],
            'timePushed' => $job['timePushed'],
            'dateFailed' => $job['dateFailed'],
            'attempt' => $job['attempt'],
            'error' => $job['error'],
        ]);
    }

    /**
     * Releases jobs from selected queue.
     *
     * Parameters:
     * - jobId (string|null): The ID of the job to process. Optional, when ommited, all failed jobs will be released.
     */
    public function actionReleaseJob(): Response
    {
        $this->requirePostRequest();

        $jobId = Craft::$app->request->getParam('jobId', null);
        $selectedQueue = $this->getSelectedQueue();

        try {
            if (!$jobId) {
                $queueTypes = $this->getQueueTypes();
                $queueChannel = $queueTypes[$selectedQueue]['channel'];
                Craft::$app->getDb()->createCommand()
                    ->delete('{{%queue}}', ['channel' => $queueChannel, 'fail' => true])
                    ->execute();
            } else {
                Craft::$app->$selectedQueue->release($jobId);
            }
        } catch (\Exception $e) {
            return $this->asJson(['failed' => "Failed to release job {$jobId}: {$e->getMessage()}"]);
        }

        if (!$jobId) {
            return $this->redirect(UrlHelper::cpUrl('craftqueuemanager/queue', ['type' => $selectedQueue]));
        }

        return $this->asJson(['success' => true]);
    }

    public function actionJobError(): Response
    {
        if (!Craft::$app->user->checkPermission('access-queues')) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        $jobId = Craft::$app->request->getParam('jobId');
        
        $db = Craft::$app->getDb();
        $job = $db->createCommand('SELECT * FROM {{%queue}} WHERE id = :id',
            [':id' => $jobId]
        )->queryOne();

        $response = $this->asCpScreen()
            ->title(Craft::t('app', 'Job Error Details'))
            ->action(null)
            ->contentTemplate('craft-queue-manager/_admin/job-error', [
                'job' => $job,
            ]);
        return $response;
    }

    /**
     * Returns selected queues in the plugin settings.
     *
     * E.g.:
     * [
     *     "queue" => "channel",
     * ]
     *
     * @return array<string, string> Queue => channel
     */
    private function getAvailableQueues()
    {
        if (!is_null($this->availableQueues)) {
            return $this->availableQueues;
        }

        $this->availableQueues = [];

        $settings = Plugin::getInstance()->getSettings();
        $withChannels = true;
        $availableQueues = $settings->getAvailableQueues($withChannels);

        $index = 0;
        foreach ($availableQueues as $queue => $channel) {
            if (in_array($index, $settings->enabledQueues)) {
                $this->availableQueues[$queue] = $channel;
            }
            $index++;
        }

        return $this->availableQueues;
    }

    /**
     * Returns the currently selected queue.
     *
     * Parameters:
     * - type (string|null): The queue name. Optional, when ommited, first queue will be selected.
     */
    private function getSelectedQueue(): ?string
    {
        $selectedQueue = Craft::$app->request->getParam('type', null);
        $queueTypes = $this->getQueueTypes();
        if (!$selectedQueue && $queueTypes) {
            $selectedQueue = array_key_first($queueTypes);
        }

        return $selectedQueue;
    }

    private function getQueueTypes(): array
    {
        if (!is_null($this->queueTypes)) {
            return $this->queueTypes;
        }

        $availableQueues = $this->getAvailableQueues();
        $queueTotals = $this->getQueueTotals();

        $queueTypes = [];
        foreach ($availableQueues as $queue => $channel) {
            $queueTypes[$queue] = [
                'label' => $queue,
                'component' => $queue,
                'channel' => $channel,
                'total' => $queueTotals[$channel],
            ];
        }

        $this->queueTypes = $queueTypes;

        return $this->queueTypes;
    }

    /**
     * Return jobs from selected queue.
     */
    private function getQueueJobs(?string $queueComponent, ?string $queueChannel, int $page, int $perPage): array
    {
        $queueComponent = Craft::$app->get($queueComponent, false);
        if (!$queueComponent instanceof Queue) {
            return [
                'jobs' => [],
                'total' => 0,
            ];
        }

        $db = Craft::$app->getDb();
        $offset = ($page - 1) * $perPage;

        $total = (int)$db->createCommand(
            'SELECT COUNT(*) FROM {{%queue}} WHERE channel = :channel',
            [
                ':channel' => $queueChannel,
            ]
        )->queryScalar();

        $jobs = $db->createCommand(
            'SELECT * FROM {{%queue}} WHERE channel = :channel ORDER BY dateFailed IS NOT NULL, timePushed ASC, attempt DESC LIMIT :limit OFFSET :offset',
            [
                ':channel' => $queueChannel,
                ':limit' => $perPage,
                ':offset' => $offset,
            ]
        )->queryAll();

        return [
            'jobs' => $jobs,
            'total' => $total,
        ];
    }

    /**
     * Returns the total jobs per channel.
     *
     * E.g.:
     * [
     *     "queue1" => 10,
     *     "queue2" => 0,
     * ]
     *
     * @return array<string, int> Channel name => count
     */
    private function getQueueTotals(): array
    {
        $channels = $this->getAvailableQueues();

        $query = (new Query())
            ->select(['channel', 'total' => 'COUNT(*)'])
            ->from('{{%queue}}')
            ->where(['channel' => $channels])
            ->groupBy('channel')
            ->all();

        $totals = ArrayHelper::map($query, 'channel', 'total');

        // Fill missing channels with default 0 total.
        foreach ($channels as $channel) {
            if (!isset($totals[$channel])) {
                $totals[$channel] = 0;
            }
        }

        return $totals;
    }
}
