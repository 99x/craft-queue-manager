<?php

namespace NinetyNineX\craftqueuemanager\models;

use Craft;
use craft\base\Model;
use craft\queue\Queue;

/**
 * Craft queue manager settings
 */
class Settings extends Model
{
    public array $enabledQueues = [];
    private string $defaultQueueChannel = 'queue';

    public function defineRules(): array
    {
        return [
            ['enabledQueues', 'each', 'rule' => ['integer']],
        ];
    }

    public function getAvailableQueues(bool $withChannels = false): array
    {
        $allQueueComponents = [];

        foreach (Craft::$app->getComponents() as $name => $component) {
            $isArrayConfig = is_array($component) && ($component['class'] ?? null) === Queue::class;
            $isInstance = $component instanceof Queue;

            if (!$isArrayConfig && !$isInstance) {
                continue;
            }

            if ($withChannels) {
                $channel = $isInstance
                    ? ($component->channel ?? $this->defaultQueueChannel)
                    : ($component['channel'] ?? $this->defaultQueueChannel);
                $allQueueComponents[$name] = $channel;
            } else {
                $allQueueComponents[] = $name;
            }
        }

        return $allQueueComponents;
    }
}
