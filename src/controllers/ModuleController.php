<?php

namespace seeds\craftqueuemanager\controllers;

use Craft;
use craft\web\Controller;
use craft\queue\Queue;
use DateTime;
use seeds\craftqueuemanager\Plugin;
use seeds\craftqueuemanager\twig\extensions\Helpers;
use yii\web\Response;
use yii\web\ForbiddenHttpException;

class ModuleController extends Controller
{
    protected array|bool|int $allowAnonymous = false;

    public function actionLogs(): Response
    {
        if (!Craft::$app->user->checkPermission('access-logs')) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        $request = Craft::$app->getRequest();
        $perPage = 25;

        $params = [
            'page' => $request->getParam('page', 1),
            'perPage' => $perPage,
            'category' => $request->getParam('category'),
            'level' => $request->getParam('level'),
            'message' => $request->getParam('message'),
            'site_id' => $request->getParam('site_id'),
        ];

        /** @var LoggerService $loggerService */
        $loggerService = Plugin::getInstance()->LoggerService;
        $result = $loggerService->getFilteredLogs($params);

        return $this->renderTemplate('craft-queue-manager/_admin/logs', [
            'logs' => $result['logs'],
            'categories' => $result['categories'],
            'levels' => $result['levels'],
            'sites' => Craft::$app->sites->getAllSites(),
            'totalPages' => ceil($result['totalLogs'] / $perPage),
            'currentPage' => $params['page'],
            'category' => $params['category'],
            'level' => $params['level'],
            'message' => $params['message'],
            'site_id' => $params['site_id'],
            'totalLogs' => $result['totalLogs']
        ]);
    }

    public function actionQueue(): Response
    {
        if (!Craft::$app->user->checkPermission('access-queues')) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        $page = Craft::$app->request->getParam('page', 1);
        $perPage = 25;

        $selectedQueue = $this->getSelectedQueue();
        $queueTypes = $this->getQueueTypes();
        $queueChannel = $queueTypes[$selectedQueue]['channel'] ?? null;
        $queueComponent = $queueTypes[$selectedQueue]['component'] ?? null;

        $queueData = $this->getQueueJobs($queueComponent, $queueChannel, $page, $perPage);

        return $this->renderTemplate('craft-queue-manager/_admin/queue', [
            'queueTypes' => $queueTypes,
            'selectedQueue' => $selectedQueue,
            'queueData' => $queueData['jobs'],
            'totalJobs' => $queueData['total'],
            'currentPage' => $page,
            'totalPages' => ceil($queueData['total'] / $perPage),
            'perPage' => $perPage
        ]);
    }

    public function actionMarkAllAsRead(): Response
    {
        $this->requirePostRequest();

        /** @var LoggerService $loggerService */
        $loggerService = Plugin::getInstance()->LoggerService;
        $loggerService->markAllAsRead(Craft::$app->getUser()->getId());

        Craft::$app->getSession()->setNotice(Craft::t('app', 'Logs marked as read.'));

        return $this->redirect('admin/craftqueuemanager/logs');
    }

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
            return $this->redirect("admin/craftqueuemanager/queue?type={$selectedQueue}");
        }

        $db = Craft::$app->getDb();
        $job = $db->createCommand(
            'SELECT * FROM {{%queue}} WHERE id = :id',
            [
                ':id' => $jobId,
            ]
        )->queryAll();
        $job = reset($job);

        $helper = new Helpers();
        $status = $helper->getJobStatus($job);
        $timePushed = new DateTime("@{$job['timePushed']}");
        $timePushed = $timePushed->format('n/j/Y, g:i A');

        return $this->asJson([
            'description' => $job['description'],
            'status' => $status,
            'timePushed' => $timePushed,
            'dateFailed' => $job['dateFailed'],
            'attempt' => $job['attempt'],
            'error' => $job['error'],
        ]);
    }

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
            return $this->redirect("admin/craftqueuemanager/queue?type={$selectedQueue}");
        }

        return $this->asJson(['success']);
    }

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
        $settings = Plugin::getInstance()->getSettings();

        $withChannels = true;
        $availableQueues = $settings->getAvailableQueues($withChannels);

        $index = 0;
        $queueTypes = [];
        foreach ($availableQueues as $queue => $channel) {
            if (in_array($index, $settings->enabledQueues)) {
                $queueTypes[$queue] = [
                    'label' => $queue,
                    'component' => $queue,
                    'channel' => $channel
                ];
            }
            $index++;
        }

        return $queueTypes ?? [];
    }

    private function getQueueJobs(?string $queueComponent, ?string $queueChannel, int $page, int $perPage): array
    {
        $queueComponent = Craft::$app->get($queueComponent, false);
        if (!$queueComponent instanceof Queue) {
            return [
                'jobs' => [],
                'total' => 0
            ];
        }

        $db = Craft::$app->getDb();
        $offset = ($page - 1) * $perPage;

        $total = (int)$db->createCommand(
            'SELECT COUNT(*) FROM {{%queue}} WHERE channel = :channel',
            [
                ':channel' => $queueChannel
            ]
        )->queryScalar();

        $jobs = $db->createCommand(
            'SELECT * FROM {{%queue}} WHERE channel = :channel ORDER BY dateFailed IS NOT NULL, timePushed ASC, attempt DESC LIMIT :limit OFFSET :offset',
            [
                ':channel' => $queueChannel,
                ':limit' => $perPage,
                ':offset' => $offset
            ]
        )->queryAll();

        return [
            'jobs' => $jobs,
            'total' => $total
        ];
    }
}
