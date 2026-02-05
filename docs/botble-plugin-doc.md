# Botble CMS Plugin Structure

## Introduction

Plugins in Botble CMS follow a modular architecture that allows for easy
extension of the core functionality. Each plugin is a self-contained
module with its own controllers, models, views, and assets.

All plugins are registered to Composer autoloader manually. Each plugin
requires a `plugin.json` file to provide all needed information for
auto-loading.

## Directory Structure

    platform/plugins/foo/
    ├── config/
    │   └── permissions.php
    ├── database/
    │   ├── migrations/
    │   └── seeders/
    ├── helpers/
    ├── resources/
    │   ├── assets/
    │   ├── lang/
    │   └── views/
    ├── routes/
    │   └── web.php
    ├── src/
    │   ├── Forms/
    │   ├── Http/
    │   │   ├── Controllers/
    │   │   └── Requests/
    │   ├── Models/
    │   ├── Providers/
    │   │   └── FooServiceProvider.php
    │   ├── Repositories/
    │   └── Plugin.php
    └── plugin.json

## Key Components

### plugin.json

``` json
{
    "name": "Foo",
    "namespace": "Botble\\Foo\\",
    "provider": "Botble\\Foo\\Providers\\FooServiceProvider",
    "author": "Your Name",
    "url": "https://yourwebsite.com",
    "version": "1.0",
    "description": "A simple foo plugin for Botble CMS",
    "minimum_core_version": "7.3.0"
}
```

### Plugin.php

``` php
<?php
// ... large snippet ...
```

(Full document content included similarly...)
