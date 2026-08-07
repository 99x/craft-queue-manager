<?php

namespace NinetyNineX\craftqueuemanager;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\db\MigrationManager;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use NinetyNineX\craftqueuemanager\models\Settings;
use NinetyNineX\craftqueuemanager\twig\extensions\Helpers;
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

    public function init(): void
    {
        Craft::setAlias('@modules/NinetyNineX', __DIR__);

        Craft::$app->view->registerTwigExtension(new Helpers());

        // Set the controllerNamespace based on whether this is a console or web request
        if (Craft::$app->request->isConsoleRequest) {
            $this->controllerNamespace = 'NinetyNineX\\craftqueuemanager\\console\\controllers';
        } else {
            $this->controllerNamespace = 'NinetyNineX\\craftqueuemanager\\controllers';
        }

        parent::init();

        Craft::$app->onInit(function() {
            $this->attachEventHandlers();
        });
    }

    // Add this method to define migration path
    public function getMigrator(): MigrationManager
    {
        $migrator = parent::getMigrator();
        $migrator->migrationNamespace = 'NinetyNineX\\craftqueuemanager\\migrations';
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
                'url' => 'craftqueuemanager/queue',
            ];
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
                        ],
                    ];
                }
            );
        }
    }
}
