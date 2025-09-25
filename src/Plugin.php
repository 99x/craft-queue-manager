<?php

namespace seeds\craftqueuemanager;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\UserPermissions;
use craft\web\Application;
use craft\web\UrlManager;
use seeds\craftqueuemanager\models\Settings;
use seeds\craftqueuemanager\services\LoggerService;
use seeds\craftqueuemanager\twig\extensions\Helpers;
use yii\base\Event;

/**
 * Craft queue manager plugin
 * @property array $cpNavItem the control panel navigation menu
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = true;

    public static function config(): array
    {
        return [
            'components' => [
                'LoggerService' => ['class' => LoggerService::class],
            ],
        ];
    }

    public function init(): void
    {
        Craft::setAlias('@modules/seeds', __DIR__);

        Craft::$app->view->registerTwigExtension(new Helpers());

        // Set the controllerNamespace based on whether this is a console or web request
        if (Craft::$app->request->isConsoleRequest) {
            $this->controllerNamespace = 'seeds\\craftqueuemanager\\console\\controllers';
        } else {
            $this->controllerNamespace = 'seeds\\craftqueuemanager\\controllers';
        }

        parent::init();

        Craft::$app->onInit(function() {
            $this->attachEventHandlers();
        });
    }

    // Add this method to define migration path
    public function getMigrator(): craft\db\MigrationManager
    {
        $migrator = parent::getMigrator();
        $migrator->migrationNamespace = 'seeds\\craftqueuemanager\\migrations';
        $migrator->migrationPath = __DIR__ . '/migrations';
        return $migrator;
    }

     /**
     * @inheritdoc
     */
    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = 'Craft Queue Manager';
        $item['url'] = 'craftqueuemanager';
        $item['icon'] = 'play';

        $currentUser = Craft::$app->getUser();
        $item['subnav'] = [];

        if ($currentUser->checkPermission('access-queues')) {
            $item['subnav']['queue'] = [
                'label' => Craft::t('app', 'Queues'),
                'url' => 'craftqueuemanager/queue'
            ];
        }

        if ($currentUser->checkPermission('access-logs')) {
            $item['subnav']['logs'] = [
                'label' => Craft::t('app', 'Logs'),
                'url' => 'craftqueuemanager/logs'
            ];
        }

        $unreadErrors = $this->get('LoggerService')->getUnreadErrorCount();
        if ($unreadErrors > 0 && $currentUser->checkPermission('access-logs')) {
            $item['badgeCount'] = $unreadErrors;
            $item['subnav']['logs']['badgeCount'] = $unreadErrors;
        }

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return Craft::createObject(Settings::class);
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->view->renderTemplate('craft-queue-manager/_settings.twig', [
            'plugin' => $this,
            'settings' => $this->getSettings(),
        ]);
    }

    private function attachEventHandlers(): void
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsCpRequest()) {
            Event::on(
                UrlManager::class,
                UrlManager::EVENT_REGISTER_CP_URL_RULES,
                function(RegisterUrlRulesEvent $event) {
                    $event->rules = array_merge($event->rules, [
                        'GET craftqueuemanager' => 'craft-queue-manager/module/queue',
                        'GET craftqueuemanager/logs' => 'craft-queue-manager/module/logs',
                        'GET craftqueuemanager/queue' => 'craft-queue-manager/module/queue',
                    ]);
                }
            );

            // Register permissions
            Event::on(
                UserPermissions::class,
                UserPermissions::EVENT_REGISTER_PERMISSIONS,
                function(RegisterUserPermissionsEvent $event) {
                    $event->permissions['craft-queue-manager'] = [
                        'heading' => 'Craft Queue Manager',
                        'permissions' => [
                            'access-queues' => [
                                'label' => 'Access Queues',
                            ],
                            'access-logs' => [
                                'label' => 'Access Logs',
                            ],
                        ],
                    ];
                }
            );

            Event::on(
                Application::class,
                Application::EVENT_BEFORE_REQUEST,
                function () {
                    $cacheKey = 'craft-queue-manager-log-rotate';
                    $duration = 3600 * 24;
                    $rotate = Craft::$app->cache->get($cacheKey);

                    if ($rotate === false) {
                        $this->get('LoggerService')->rotateLogs();
                        Craft::$app->cache->set($cacheKey, true, $duration);
                    }
                }
            );
        }
    }

    public static function saveLog(string $category, string $message, ?string $level, ?array $data = []): void 
    {
        /** @var LoggerService  $logger **/
        $logger = Plugin::getInstance()->LoggerService;
        $logger->log($category, $message, $level, $data);
    }
}
