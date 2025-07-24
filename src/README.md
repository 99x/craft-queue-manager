# Craft Queue Manager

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