# Architecture best practices

## Separate domain, application, and support code

- `src/Domain` (`Domain\`): business logic grouped by business concept, such as data objects, actions, models, query builders, collections, events, and states.
- `src/App` (`App\`): the applications that expose the domain, such as HTTP applications (admin, API, customer portal), the console, and integrations. Application code takes input, turns it into a data object, calls actions, and returns output.
- `src/Support` (`Support\`): generic code that could be part of the framework or a standalone package.

Dependencies between layers:

- `Domain\` never imports `App\` (requests, controllers, resources, view models).
- `App\` may use several domains at once.
- `Support\` imports neither `App\` nor `Domain\`.

New projects are scaffolded with [project-setup.md](project-setup.md).

## Place each class by its role

| What | Where | Example |
| --- | --- | --- |
| Data object | `src/Domain/<Domain>/Data` | `Domain\Invoices\Data\InvoiceData` |
| Action | `src/Domain/<Domain>/Actions` | `Domain\Invoices\Actions\CreateInvoiceAction` |
| Model | `src/Domain/<Domain>/Models` | `Domain\Invoices\Models\Invoice` |
| Eloquent query builder | `src/Domain/<Domain>/QueryBuilders` | `InvoiceQueryBuilder` |
| Eloquent collection | `src/Domain/<Domain>/Collections` | `InvoiceLineCollection` |
| Event, including model events | `src/Domain/<Domain>/Events` | `InvoiceDeletingEvent` |
| Listener or subscriber | `src/Domain/<Domain>/Listeners` | `InvoiceSubscriber` |
| State, transition | `src/Domain/<Domain>/States` | `PaidInvoiceState`, `Transitions/PendingToPaidTransition` |
| Enum | `src/Domain/<Domain>/Enums` | `PaymentMethod` |
| Custom validation rule | `src/Domain/<Domain>/Rules` | `ValidVatNumberRule` |
| Exception | `src/Domain/<Domain>/Exceptions` | `InvalidInvoiceException` |
| Mailable, notification, policy | `src/Domain/<Domain>/{Mails,Notifications,Policies}` | `InvoiceMail` |
| Controller, resource, middleware, view model, HTTP query, filter | `src/App/<Application>/<Module>/<Layer>` | `App\Admin\Invoices\Controllers\InvoicesController` |
| Dedicated job (rare) | `src/App/<Application>/<Module>/Jobs` | `SyncInvoiceToErpJob` |
| Artisan command | `src/App/Console/Commands` | `SendOverdueRemindersCommand` |
| Generic code (global middleware, generic filters, calculators, helpers) | `src/Support` | `Support\QueryBuilder\FuzzyFilter` |
| Factory | `database/factories` | `Database\Factories\InvoiceFactory` |
| Test | `tests/`, mirroring `src/` | `tests/Domain/Invoices/Actions/CreateInvoiceActionTest.php` |

Artisan generators (`make:*`) only work for `App\`: pass the fully qualified class name, for example `php artisan make:controller "App\Admin\Invoices\Controllers\InvoicesController"`. Create `Domain\` and `Support\` files manually.

## Identify domains by business concept

- A domain groups business concepts the way the client talks about them: invoicing, customers, bookings. Nobody asks you to "work on the controllers".
- Describe the product in one sentence. Its high-level business concepts are the domain candidates.
  - Flare (an exception tracker): account → **project** → **errors** → **notifications** → **subscription** gives `Error`, `Notification`, `Project`, `Subscription`, `Team`, and `Shared`.
  - Mailcoach gives `Audience`, `Automation`, `Campaign`, `TransactionalMail`, and `Shared`.
- Before you create a domain, check whether the concept belongs to an existing one.
- Domains change. Split one when it grows too large for the team to understand, for example `Invoices` into invoicing and payments. Moving namespaces is cheap because domain code has few dependencies.
- A new project can start with few domains and refactor once directories grow.
- `Shared` holds only code that several domains use and no domain clearly owns, such as an audit log model. A large `Shared` domain is a signal to restructure. Code that could be a package belongs in `Support`.

## Structure each domain like a small Laravel application

Create only the directories a domain needs.

```text
src/Domain/Invoices/
├── Actions/          # user stories: CreateInvoiceAction
├── Collections/      # dedicated Eloquent collections
├── Data/             # data objects (laravel-data) with their validation
├── Enums/            # native enums
├── Events/           # events, including model events (InvoiceDeletingEvent)
├── Exceptions/
├── Listeners/        # listeners and subscribers that delegate to actions
├── Models/
├── QueryBuilders/    # dedicated Eloquent query builders
├── Rules/            # custom validation rules
├── States/           # states and Transitions/
├── Mails/            # optional
├── Notifications/    # optional
└── Policies/         # optional
```

Avoid:

- A domain per technical type: `Domain/Services`, `Domain/Controllers`, `Domain/Helpers`.
- `Shared` (or `Common`, `Utils`) as a dumping ground.
- Controllers, requests, middleware, or jobs inside `src/Domain`.

## Structure applications as application, module, layer

- One project has several applications: HTTP applications (admin, API, customer portal), the console, and third-party integrations. Each exposes the domain for its own use case.
- Application code is structural: it turns input into a data object, calls actions, and returns a view, resource, or redirect. It contains no business logic.
- Use `src/App/<Application>/<Module>/<Layer>`. A module usually mirrors a domain, but it doesn't have to: a `Settings` module can use several domains.
- An HTTP module has these layers: `Controllers`, `Filters`, `Middleware`, `Queries`, `Resources`, `ViewModels`, and `Jobs` when a dedicated job exists.
- Don't create a `Requests/` directory for validation. Validation lives in data objects ([validation.md](validation.md)).
- General-purpose classes such as global middleware, generic filters, and helpers go in `Support`.

Grouped by business concept:

```text
src/App/Admin/
├── Invoices/
│   ├── Controllers/
│   │   ├── InvoicesController.php
│   │   ├── InvoiceStatusController.php
│   │   └── PaidInvoicesController.php
│   ├── Filters/
│   │   └── InvoiceYearFilter.php
│   ├── Middleware/
│   │   └── EnsureValidInvoiceDraftSettingsMiddleware.php
│   ├── Queries/
│   │   └── InvoiceIndexQuery.php
│   ├── Resources/
│   │   └── InvoiceResource.php
│   └── ViewModels/
│       └── InvoiceFormViewModel.php
├── Customers/
└── Settings/
```

Grouped by technical type (hundreds of files per directory, one concept spread over seven directories):

```text
src/App/Admin/
├── Controllers/
├── Filters/
├── Middleware/
├── Queries/
├── Requests/
├── Resources/
└── ViewModels/
```

## Put business logic in actions

An action is a domain class that represents one user story ("an admin creates an invoice"). It takes input, does the work, and returns output. Together with data objects and models, actions are the core of the project.

| Item | Convention |
| --- | --- |
| Location | `src/Domain/<Domain>/Actions` |
| Name | verb + concept + `Action` (`CreateInvoiceAction`). Long names are fine (`CreateOrUpdateHabitantContractUnitPackageAction`) |
| Public method | `execute()` only |
| Constructor | container dependencies: other actions and services |
| `execute()` arguments | context: data objects and models |
| Shape | plain class, no interface or base class. Don't declare it `final`: tests extend and mock actions ([testing.md](testing.md)) |

- Don't use `__invoke()`: composed actions would have to call `($this->action)($input)`. Don't use `handle()`: Laravel injects dependencies into `handle()`, and actions receive dependencies only through the constructor.
- Don't resolve dependencies inside the method (`app(VatCalculator::class)`). Inject them.
- Size actions so they can be reused (for example, generating a PDF for both "create" and "preview"), but keep them large enough that the project doesn't drown in classes.
- Prefer a little duplication over a premature abstraction. Abstract by functionality, not by technical similarity: for example, a generic `GeneratePdfAction` that accepts an interface, once several concepts must become PDFs.
- Compose actions by injecting other actions. Avoid deep dependency chains.
- Controllers, jobs, listeners, and commands are infrastructure: they call actions.
- Don't add a command bus (command + handler) or an event-driven flow to orchestrate business rules. Both cost more code and indirection than this architecture needs.

Composed action:

```php
namespace Domain\Invoices\Actions;

use Domain\Invoices\Data\InvoiceData;
use Domain\Invoices\Models\Invoice;

class CreateInvoiceAction
{
    public function __construct(
        private GenerateInvoiceNumberAction $generateInvoiceNumberAction,
        private CreateInvoiceLineAction $createInvoiceLineAction,
        private CalculateTotalPriceAction $calculateTotalPriceAction,
        private GenerateInvoicePdfAction $generateInvoicePdfAction,
        private SendInvoiceMailAction $sendInvoiceMailAction,
    ) {}

    public function execute(InvoiceData $invoiceData): Invoice
    {
        $invoice = Invoice::create([
            'number' => $this->generateInvoiceNumberAction->execute(),
            'customer_id' => $invoiceData->customer_id,
            'expires_at' => $invoiceData->expires_at,
        ]);

        foreach ($invoiceData->lines as $lineData) {
            $invoice->invoiceLines()->save(
                $this->createInvoiceLineAction->execute($lineData),
            );
        }

        $invoice->update([
            'total_price' => $this->calculateTotalPriceAction->execute($invoice),
        ]);

        $this->generateInvoicePdfAction->execute($invoice);
        $this->sendInvoiceMailAction->execute($invoice);

        return $invoice;
    }
}
```

```php
namespace Domain\Invoices\Actions;

use Domain\Invoices\Data\InvoiceLineData;
use Domain\Invoices\Models\InvoiceLine;
use Support\VatCalculator;

class CreateInvoiceLineAction
{
    public function __construct(
        private VatCalculator $vatCalculator,
    ) {}

    public function execute(InvoiceLineData $data): InvoiceLine
    {
        [$priceIncludingVat, $priceExcludingVat] = $data->vat_included
            ? $this->vatCalculator->vatIncluded($data->item_price, $data->vat_percentage)
            : $this->vatCalculator->vatExcluded($data->item_price, $data->vat_percentage);

        return new InvoiceLine([
            'description' => $data->description,
            'item_amount' => $data->item_amount,
            'item_price' => $data->item_price,
            'total_price' => $data->item_amount * $priceIncludingVat,
            'total_price_excluding_vat' => $data->item_amount * $priceExcludingVat,
        ]);
    }
}
```

Incorrect:

```php
// The user story is spread over the controller (or a model, job, or listener)
class InvoicesController
{
    public function store(StoreInvoiceRequest $request)
    {
        $invoice = Invoice::create($request->validated());

        foreach ($request->input('lines') as $line) {
            // VAT calculation here
        }

        $invoice->total_price = $invoice->invoiceLines->sum('total_price');
        $invoice->save();

        Mail::to($invoice->customer)->send(new InvoiceMail($invoice));
    }
}

// __invoke() forces ($this->createInvoiceLineAction)($lineData)
// handle(VatCalculator $calculator, InvoiceLineData $data) injects dependencies into the method
// interface CreatesInvoices / abstract class BaseAction add abstraction without a need
// CreateInvoiceCommand + CreateInvoiceHandler is a command bus
```

## Depend on contracts at boundaries

Depend on contracts at system boundaries, such as payment gateways, notification channels, and external services, when testability or interchangeable implementations justify the abstraction. The action itself stays a plain class and receives the contract through its constructor. Keep the contract and its implementations in the domain that uses them.

Concrete boundary dependency:

```php
class ChargeOrderAction
{
    public function __construct(private StripeGateway $gateway) {}
}
```

Contract boundary dependency:

```php
namespace Domain\Payments\Gateways;

interface PaymentGateway
{
    public function charge(int $amount, string $customerId): PaymentResult;
}
```

```php
namespace Domain\Payments\Actions;

use Domain\Payments\Gateways\PaymentGateway;

class ChargeOrderAction
{
    public function __construct(private PaymentGateway $gateway) {}
}
```

Bind in a service provider:

```php
$this->app->bind(PaymentGateway::class, StripeGateway::class);
```

## Specify a deterministic sort order

Without an explicit `ORDER BY`, row order is undefined. Choose an order that matches the feature, and add a unique tie-breaker when stable pagination matters. HTTP query classes declare it with `defaultSort()` ([routing.md](routing.md)).

Unspecified order:

```php
$posts = Post::paginate();
```

Newest first with a stable tie-breaker:

```php
$posts = Post::query()
    ->orderByDesc('created_at')
    ->orderByDesc('id')
    ->paginate();
```

## Use atomic locks for race conditions

Use a lock when concurrent processes must run one at a time. `Cache::lock()` provides an atomic lock when the configured cache store supports locks. `lockForUpdate()` locks selected database rows and must run inside a database transaction. These mechanisms solve different coordination problems. Set the lease (`10` below) longer than the callback can ever run. Once the lease expires, another process can acquire the lock while the first process is still working. The locked work is an action call.

```php
Cache::lock('order-processing-'.$order->id, 10)->block(5, function () use ($order, $processOrder) {
    $processOrder->execute($order);
});

// Or at query level, inside a transaction
DB::transaction(function () use ($id) {
    $product = Product::where('id', $id)->lockForUpdate()->first();

    // Read and update the product while the database lock is held.
});
```

## Prefer Laravel's Str helpers when available

They handle multibyte strings correctly.

```php
Str::length('José');       // 4
Str::lower('MÜNCHEN');     // 'münchen'
```

## Use `defer()` for post-response work

For lightweight work that does not need retries or crash durability, consider `defer()` instead of queueing. During an HTTP request, the callback normally runs after Laravel sends the response, but it still runs in the same PHP process. In both cases, the work is an action.

Queued and durable:

```php
$recordPageView->onQueue()->execute($page, auth()->user());
```

Deferred in the current process:

```php
defer(fn () => $recordPageView->execute($page, auth()->user()));
```

Queue the action when the work needs retries, queue controls, or durability across process failures ([queue-jobs.md](queue-jobs.md)).

## Use `Context` for request-scoped data

The `Context` facade makes contextual data available across the current execution lifecycle without manually passing arguments through every layer.

```php
// In middleware
Context::add('tenant_id', $request->header('X-Tenant-ID'));

// Later in the same execution lifecycle
$tenantId = Context::get('tenant_id');
```

Laravel adds visible context to log context. It also captures both visible and hidden context and restores them for queued jobs. Use `Context::addHidden()` for data that should propagate to queued jobs without appearing in logs. Do not place secrets in context unless you intend that propagation.
