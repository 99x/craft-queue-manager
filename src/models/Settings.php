<?php

namespace seeds\craftqueuemanager\models;

use Craft;
use craft\base\Model;

/**
 * Craft queue manager settings
 */
class Settings extends Model
{
    public $logRetention = 30;
    public array $enabledQueues = [];

    public function defineRules(): array
    {
        return [
            [['logRetention'], 'required'],
            ['enabledQueues', 'each', 'rule' => ['string']],
        ];
    }

    public function getAvailableQueues(bool $withChannels = false): array
    {
        $allQueueComponents = [];

        foreach (Craft::$app->getComponents() as $name => $component) {
            if (is_array($component) && $component['class'] === 'craft\queue\Queue') {
                if ($withChannels) {
                    $allQueueComponents[$name] = $component['channel'] ?? null;
                } else {
                    $allQueueComponents[] = $name;
                }
            }
        }

        return $allQueueComponents;
    }
}
