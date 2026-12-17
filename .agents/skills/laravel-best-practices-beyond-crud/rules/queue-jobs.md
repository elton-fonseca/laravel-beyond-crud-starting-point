# Queue and job best practices

## Keep jobs in the application layer and business logic in actions

- A job manages the queue pipeline: which queue, attempts, backoff, delay, chaining, and middleware. It never contains business logic. It calls actions.
- Sending mail and generating PDFs are business logic, so they live in domain actions.
- Job classes belong to the application layer (`src/App/<Application>/<Module>/Jobs`), never to `src/Domain`.

## Queue actions instead of writing one-line jobs

By default, don't write a job class. Add the `QueueableAction` trait (`spatie/laravel-queueable-action`) to the action and call `->onQueue()->execute(...)`. The package wraps the action in an `ActionJob` and dispatches it, and your IDE still autocompletes `execute()`.

The package documents these settings on the action: the queue name (`onQueue('mails')`), `$backoff` or `backoff()`, `middleware()`, and `tags()`. Before you rely on any other job setting on an action, such as `$tries`, `$timeout`, `retryUntil()`, or `failed()`, check the installed `ActionJob` in `vendor/spatie/laravel-queueable-action`. If it isn't supported, write a dedicated job.

```php
namespace Domain\Invoices\Actions;

use Domain\Invoices\Mails\InvoiceMail;
use Domain\Invoices\Models\Invoice;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Mail;
use Spatie\QueueableAction\QueueableAction;

class SendInvoiceMailAction
{
    use QueueableAction;

    public function execute(Invoice $invoice): void
    {
        Mail::to($invoice->customer->email)->send(new InvoiceMail($invoice));
        // ...record who received it, add attachments by customer type, and so on
    }

    public function backoff(): array
    {
        return [1, 5, 10];
    }

    public function middleware(): array
    {
        return [new RateLimited('mails')];
    }
}
```

```php
$this->sendInvoiceMailAction->execute($invoice);                    // synchronous
$this->sendInvoiceMailAction->onQueue()->execute($invoice);         // default queue
$this->sendInvoiceMailAction->onQueue('mails')->execute($invoice);  // named queue
```

Chain queued actions with `ActionJob`:

```php
use Spatie\QueueableAction\ActionJob;

$this->generateInvoicePdfAction
    ->onQueue()
    ->execute($invoice)
    ->chain([
        new ActionJob(SendInvoiceMailAction::class, [$invoice]),
    ]);
```

Assert that an action was queued:

```php
use Illuminate\Support\Facades\Queue;
use Spatie\QueueableAction\Testing\QueueableActionFake;

it('queues the invoice mail', function () {
    Queue::fake();

    app(CreateInvoiceAction::class)->execute(InvoiceData::from([/* ... */]));

    QueueableActionFake::assertPushed(SendInvoiceMailAction::class);
});

// Also available: assertPushedTimes, assertNotPushed, assertPushedWithChain, assertPushedWithoutChain
```

## Write a dedicated job only when the action can't express the queue behavior

Write a job class only for a queue feature that the queueable action doesn't support in the installed version, such as uniqueness (`ShouldBeUnique`) or batches. The job lives in `src/App/<Application>/<Module>/Jobs`, uses the `Job` suffix, and delegates to the action.

```php
namespace App\Admin\Invoices\Jobs;

use Domain\Invoices\Actions\SyncInvoiceToErpAction;
use Domain\Invoices\Models\Invoice;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncInvoiceToErpJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public $tries = 5;

    public $uniqueFor = 3600;

    public function __construct(
        public Invoice $invoice,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->invoice->id;
    }

    public function handle(SyncInvoiceToErpAction $syncInvoiceToErp): void
    {
        $syncInvoiceToErp->execute($this->invoice); // delegates only
    }
}
```

Incorrect:

```php
// Business logic inside the job
class SendInvoiceMailJob implements ShouldQueue
{
    public function handle(): void
    {
        $pdf = Pdf::loadView('invoices.pdf', ['invoice' => $this->invoice]);
        Mail::to($this->invoice->customer)->send(new InvoiceMail($this->invoice, $pdf));
        $this->invoice->update(['mailed_at' => now()]);
    }
}

// A one-line job written only to queue an action: use $sendInvoiceMailAction->onQueue()->execute($invoice)
class SendInvoiceMailJob implements ShouldQueue
{
    public function handle(SendInvoiceMailAction $action): void
    {
        $action->execute($this->invoice);
    }
}

dispatch(new SendInvoiceMailJob($invoice));

// Jobs in src/Domain/*/Jobs
```

## Keep reservation time longer than execution time

For queue drivers that use Laravel's `retry_after` setting, configure it to exceed the longest worker or job timeout by a safety margin. When a reservation expires, another worker can reserve the same job while the first process is still running. Keep the worker's `--timeout` several seconds shorter than `retry_after`.

```php
// Job
public $timeout = 120;

// config/queue.php for the connection
'retry_after' => 150,
```

Amazon Simple Queue Service uses its visibility timeout instead of Laravel's `retry_after`. Configure that timeout at the queue level. Because workers can also stop after side effects but before acknowledging a job, make important actions idempotent even with correct timeout settings.

## Back off transient failures

Use progressively longer delays when a dependency needs time to recover. Do not retry permanent validation or business-rule failures. On a queueable action, define `backoff()` (shown above). On a dedicated job, use the properties:

```php
class SyncWithStripeJob implements ShouldQueue
{
    public $tries = 4;

    public $backoff = [1, 5, 10];
}
```

Rate-limiting and exception-throttling middleware can release jobs back to the queue. Released attempts may still count toward the maximum attempt limit, so configure `$tries` or `retryUntil()` to allow the intended retry window.

## Use unique jobs for dispatch deduplication

Implement `ShouldBeUnique` on a dedicated job (see `SyncInvoiceToErpJob` above) when only one queued instance of a logical job should exist. Uniqueness uses a cache lock. It does not replace idempotent processing or a database constraint.

All dispatching processes must use a shared cache that supports locks. Unique-job constraints do not apply to jobs within batches.

Use `ShouldBeUniqueUntilProcessing` only when the lock should release immediately before processing begins. Another instance can then be dispatched while the first is running:

```php
class UpdateSearchIndexJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    // ...
}
```

## Handle terminal failure when needed

Implement `failed()` when the application must update state, alert an operator, or record domain-specific context after all attempts are exhausted. Changing state is business logic, so delegate it to an action or a state transition. Logging every failure in each job may duplicate the queue system's failure reporting.

Laravel invokes `failed()` on a new job instance, so changes made to the job during `handle()` are not available in `failed()`.

```php
public function failed(?Throwable $exception): void
{
    app(MarkPodcastAsFailedAction::class)->execute($this->podcast);

    Log::error('Podcast processing failed', [
        'podcast_id' => $this->podcast->id,
        'exception' => $exception,
    ]);
}
```

## Rate limit external calls

Use queue middleware such as `RateLimited` when jobs share a third-party API quota. Return it from `middleware()` on the queueable action or the dedicated job. Define the named limiter and choose release delays and attempt limits together.

```php
public function middleware(): array
{
    return [new RateLimited('external-api')];
}
```

## Batch jobs for group coordination

Use `Bus::batch()` to monitor a group of jobs and run callbacks when the batch completes or encounters failures. Each batched job is a dedicated job that delegates to an action. A batch is not a database transaction. Laravel does not roll back completed jobs when another job fails. By default, one failed job cancels the batch. Call `allowFailures()` only when partial failure is acceptable.

```php
Bus::batch([
    new ImportCsvChunkJob($chunk1),
    new ImportCsvChunkJob($chunk2),
])
    ->then(fn (Batch $batch) => Notification::send($user, new ImportComplete))
    ->catch(fn (Batch $batch, Throwable $exception) => Log::error('Import batch failed', [
        'exception' => $exception,
    ]))
    ->dispatch();
```

## Configure time-based retry limits deliberately

Use `retryUntil()` as the time-based alternative to a maximum attempt count. Laravel may attempt the job any number of times until this deadline, subject to other failure conditions such as maximum exceptions. `retryUntil()` takes precedence over attempt-based limits, so you do not need to set `$tries = 0`.

```php
public function retryUntil(): DateTimeInterface
{
    return now()->addHours(4);
}
```

## Use Horizon for Redis queue operations

Laravel Horizon provides monitoring, balancing, metrics, and supervisor configuration for Redis queues. It does not support non-Redis queue drivers.
