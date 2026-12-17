# Project setup best practices

Use this file when you create a Laravel application or align an existing one with the domain-oriented structure. Day-to-day placement rules live in [architecture.md](architecture.md).

## Meet the requirements

| Item | Version |
| --- | --- |
| PHP | 8.4 or later (required by `spatie/laravel-query-builder` 7 and `spatie/laravel-model-states` 2.14) |
| Laravel | 13.x |
| Composer | 2.x |
| Tests | Pest with `pestphp/pest-plugin-laravel` |

## Install the packages

| Package | Purpose | Rules |
| --- | --- | --- |
| `spatie/laravel-data` | Data objects and validation | [validation.md](validation.md) |
| `spatie/laravel-model-states` | State pattern and transitions | [eloquent.md](eloquent.md) |
| `spatie/laravel-query-builder` | Filtering and sorting from the query string | [routing.md](routing.md) |
| `spatie/laravel-queueable-action` | Queued actions without job boilerplate | [queue-jobs.md](queue-jobs.md) |
| `spatie/laravel-view-models` | View models (`Arrayable` and `Responsable`) | [blade-views.md](blade-views.md) |
| `pestphp/pest`, `pestphp/pest-plugin-laravel` | Tests | [testing.md](testing.md) |
| `larastan/larastan` | Static analysis | — |

Don't install `spatie/data-transfer-object` (replaced by laravel-data), `spatie/enum`, or `spatie/laravel-enum` (use native PHP enums).

```bash
composer create-project laravel/laravel my-app && cd my-app

composer require spatie/laravel-data spatie/laravel-model-states \
  spatie/laravel-query-builder spatie/laravel-queueable-action spatie/laravel-view-models

composer remove phpunit/phpunit
composer require --dev pestphp/pest pestphp/pest-plugin-laravel larastan/larastan --with-all-dependencies
./vendor/bin/pest --init
```

## Create the directory structure

```text
my-app/
├── bootstrap/
│   ├── app.php                     # uses App\Application, so app_path() is src/App
│   └── providers.php
├── config/
├── database/
│   ├── factories/                  # Laravel's standard factories (Database\Factories)
│   ├── migrations/
│   └── seeders/
├── resources/views/
├── routes/
├── src/
│   ├── App/                        # APPLICATION LAYER, namespace App\
│   │   ├── Admin/                  # HTTP application (back office)
│   │   │   ├── Invoices/           # module
│   │   │   │   ├── Controllers/
│   │   │   │   ├── Filters/
│   │   │   │   ├── Jobs/           # only for dedicated jobs (queue-jobs.md)
│   │   │   │   ├── Middleware/
│   │   │   │   ├── Queries/
│   │   │   │   ├── Resources/
│   │   │   │   └── ViewModels/
│   │   │   ├── Customers/
│   │   │   └── Settings/           # module that uses several domains
│   │   ├── Api/                    # another HTTP application, same structure
│   │   ├── Console/                # console application
│   │   │   └── Commands/
│   │   ├── Http/Controllers/Controller.php   # empty base class used by the make:controller stubs
│   │   ├── Providers/
│   │   │   └── AppServiceProvider.php
│   │   └── Application.php
│   ├── Domain/                     # DOMAIN LAYER, namespace Domain\
│   │   ├── Customers/
│   │   ├── Invoices/
│   │   │   ├── Actions/
│   │   │   ├── Collections/
│   │   │   ├── Data/
│   │   │   ├── Enums/
│   │   │   ├── Events/
│   │   │   ├── Exceptions/
│   │   │   ├── Listeners/
│   │   │   ├── Models/
│   │   │   ├── QueryBuilders/
│   │   │   ├── Rules/
│   │   │   └── States/
│   │   ├── Users/
│   │   └── Shared/                 # minimal; restructure if it grows
│   └── Support/                    # generic code that could be a package, namespace Support\
│       ├── QueryBuilder/FuzzyFilter.php
│       └── VatCalculator.php
└── tests/
    ├── App/                        # mirrors src/App
    ├── Domain/                     # mirrors src/Domain
    │   └── Invoices/
    │       ├── Actions/CreateInvoiceActionTest.php
    │       ├── Collections/InvoiceLineCollectionTest.php
    │       └── QueryBuilders/InvoiceQueryBuilderTest.php
    ├── Mocks/Actions/              # action mocks (testing.md)
    ├── Pest.php
    └── TestCase.php
```

## Follow the setup steps

### 1. Move `app/` and create the root directories

```bash
mkdir -p src && mv app src/App && mkdir -p src/Domain src/Support
```

### 2. Register three root namespaces in `composer.json`

```json
"autoload": {
    "psr-4": {
        "App\\": "src/App/",
        "Domain\\": "src/Domain/",
        "Support\\": "src/Support/",
        "Database\\Factories\\": "database/factories/",
        "Database\\Seeders\\": "database/seeders/"
    }
}
```

### 3. Point `app_path()` to `src/App`

```php
<?php

namespace App;

use Illuminate\Foundation\Application as BaseApplication;

class Application extends BaseApplication
{
    protected $namespace = 'App\\';

    public function __construct($basePath = null)
    {
        parent::__construct($basePath);

        // Set in the constructor so it applies before bootstrapping (commands, events, make:*).
        $this->useAppPath($this->basePath('src/App'));
    }
}
```

### 4. Use the custom application in `bootstrap/app.php` and discover domain listeners

```php
use App\Application; // was: use Illuminate\Foundation\Application;

return Application::configure(basePath: dirname(__DIR__))
    // ->withRouting(...), ->withMiddleware(...) and ->withExceptions(...) stay as generated
    ->withEvents(discover: [
        __DIR__.'/../src/Domain/*/Listeners',
    ])
    ->create();
```

### 5. Move `User` into the domain

- Move `src/App/Models/User.php` to `src/Domain/Users/Models/User.php` (namespace `Domain\Users\Models`) and add `#[UseFactory(UserFactory::class)]`.
- In `database/factories/UserFactory.php`, set `protected $model = \Domain\Users\Models\User::class;`.
- In `config/auth.php`, set `'model' => env('AUTH_MODEL', Domain\Users\Models\User::class),`.
- Delete `src/App/Models`. In `src/App/Http`, keep only the empty base `Controller` (the `make:controller` stubs reference it). Everything else HTTP-related goes into application modules ([architecture.md](architecture.md)).

### 6. Tell laravel-data where data objects live

```bash
php artisan vendor:publish --provider="Spatie\LaravelData\LaravelDataServiceProvider" --tag="data-config"
```

```php
// config/data.php
return [
    // ...
    'structure_caching' => [
        'directories' => [base_path('src/Domain')], // the default is app_path('Data')
        // ...
    ],
];
```

### 7. Configure tests and static analysis

```xml
<!-- phpunit.xml -->
<testsuites>
    <testsuite name="Domain"><directory>tests/Domain</directory></testsuite>
    <testsuite name="App"><directory>tests/App</directory></testsuite>
</testsuites>
<source>
    <include><directory>src</directory></include>
</source>
```

```php
// tests/Pest.php
pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Domain', 'App');
```

```neon
# phpstan.neon
includes:
    - vendor/larastan/larastan/extension.neon
parameters:
    paths:
        - src/
    level: 6
```

### 8. Verify

```bash
composer dump-autoload
php artisan tinker --execute="echo app_path();"   # must end in /src/App
php artisan event:list                            # domain listeners and subscribers are listed
php artisan test
```
