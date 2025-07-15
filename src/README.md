# Craft Queue Manager

## Installation
- Install plugin
- Execute migrations
- A new Craft Queue Manager menu will be available
- Configure which queues should be displayed

## Logging usage

```php
use seeds\craftqueuemanager\Plugin as craftqueuemanager;

craftqueuemanager::saveLog(
    'category',
    'message',
    'info',
    [
        'referenceId' => 123,
        'referenceType' => 'entry',
        'siteId' => 1,
    ]
);
```