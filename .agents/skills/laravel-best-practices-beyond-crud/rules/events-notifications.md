# Events and notifications best practices

## Prefer explicit action calls over event-driven flows

Call actions directly. Orchestrating business flows through events adds indirection that makes them hard to follow and maintain. Use model events only for reactions that must happen on every save or delete of a model, wherever it happens, such as removing a stored PDF when an invoice is deleted. A rule lives either in an explicit action call or in a subscriber, never in both.

## Map model events to dedicated event classes

- Map Eloquent's generic model events to specific event classes with `$dispatchesEvents`, and handle them in a subscriber that delegates to actions.
- Don't use model observers (`#[ObservedBy]`) or event closures in `booted()`.
- Event classes live in `src/Domain/<Domain>/Events`, and subscribers in `src/Domain/<Domain>/Listeners`.
- The same subscriber can also handle your own custom model events.

```php
// In the model (see eloquent.md)
protected $dispatchesEvents = [
    'deleting' => InvoiceDeletingEvent::class,
];
```

```php
namespace Domain\Invoices\Events;

use Domain\Invoices\Models\Invoice;

class InvoiceDeletingEvent
{
    public function __construct(
        public Invoice $invoice,
    ) {}
}
```

```php
namespace Domain\Invoices\Listeners;

use Domain\Invoices\Actions\DeleteInvoicePdfAction;
use Domain\Invoices\Events\InvoiceDeletingEvent;
use Illuminate\Events\Dispatcher;

class InvoiceSubscriber
{
    public function __construct(
        private DeleteInvoicePdfAction $deleteInvoicePdfAction,
    ) {}

    public function deleting(InvoiceDeletingEvent $event): void
    {
        $this->deleteInvoicePdfAction->execute($event->invoice);
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(InvoiceDeletingEvent::class, [self::class, 'deleting']);
    }
}
```

```php
// src/App/Providers/AppServiceProvider.php, in boot()
Event::subscribe(InvoiceSubscriber::class);
```

Incorrect:

```php
#[ObservedBy(InvoiceObserver::class)]
class Invoice extends Model
{
    protected static function booted(): void
    {
        static::deleting(fn (Invoice $invoice) => Storage::delete("invoices/{$invoice->number}.pdf"));
    }
}
```

## Rely on event discovery for listeners

Laravel discovers listeners in the configured listener directories by inspecting type-hinted event arguments on `handle()` or `__invoke()` methods. Domain listeners live in `src/Domain/<Domain>/Listeners`, so add that path to discovery in `bootstrap/app.php` ([project-setup.md](project-setup.md)):

```php
// bootstrap/app.php
return Application::configure(basePath: dirname(__DIR__))
    // ...
    ->withEvents(discover: [
        __DIR__.'/../src/Domain/*/Listeners',
    ])
    ->create();
```

Register subscribers explicitly with `Event::subscribe()`. Don't name subscriber methods `handle...()` or `__invoke()`, or discovery registers them a second time. Register other listeners manually only when discovery is disabled or explicit registration is clearer. Listeners, like subscribers, only delegate to actions.

## Cache event discovery during production deployment

Cache discovered listeners during production deployment with `php artisan optimize` or `php artisan event:cache`. Rebuild the cache whenever listener definitions change.

## Use `ShouldDispatchAfterCommit` inside transactions

When you dispatch an event inside a database transaction, `ShouldDispatchAfterCommit` delays dispatch until all open database transactions commit. If a transaction rolls back, Laravel discards the event. The delay affects synchronous and queued listeners. It is not limited to queue timing.

```php
class OrderShipped implements ShouldDispatchAfterCommit {}
```

## Queue slow notifications

Notifications live in `src/Domain/<Domain>/Notifications`, and actions send them. Queue notifications that call external services, such as email, text messaging, or Slack, when they do not need to complete before the response. Keep a notification synchronous when immediate completion or failure feedback is part of the operation.

```php
class InvoicePaid extends Notification implements ShouldQueue
{
    use Queueable;
}
```

## Dispatch queued notifications after commit

A queued notification sent inside a database transaction can run before the transaction commits. Call `afterCommit()` on the queued notification, or enable the queue connection's `after_commit` option, when its delivery depends on committed data. Neither option has a scheduling effect on a synchronous notification.

```php
$user->notify((new InvoicePaid($invoice))->afterCommit());
```

## Route notification channels to dedicated queues

Different notification channels can have different latency and priority requirements. Implement `viaQueues()` when channels should use separate queues.

## Use on-demand notifications for non-user recipients

Avoid creating dummy models to send notifications to arbitrary addresses.

```php
Notification::route('mail', 'admin@example.com')->notify(new SystemAlert());
```

## Implement `HasLocalePreference` on notifiable models

Implement `HasLocalePreference::preferredLocale()` on a notifiable model when notifications and mailables should use the recipient's locale. Laravel also preserves that locale for queued delivery. An explicit `locale()` call can still override the preference for an individual notification.
