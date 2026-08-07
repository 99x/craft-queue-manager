# Craft Queue Manager

CraftCMS queue manager.

![Screenshot](./docs/queue-example.png)
![Screenshot](./docs/settings-example.png)

## Requirements

This plugin requires Craft CMS 5.7.0 or later, and PHP 8.2 or later.

## Installation

You can install this plugin from the Plugin Store or with Composer.

#### From the Plugin Store

Go to the Plugin Store in your project’s Control Panel and search for “Craft Queue Manager”. Then press “Install”.

#### With Composer

Open your terminal and run the following commands:

```bash
# go to the project directory
cd /path/to/my-project.test

# tell Composer to load the plugin
composer require 99x/craft-queue-manager

# tell Craft to install the plugin
./craft plugin/install craft-queue-manager
```

### Logging usage example

```php
use _99x\craftqueuemanager\Plugin as craftqueuemanager;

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