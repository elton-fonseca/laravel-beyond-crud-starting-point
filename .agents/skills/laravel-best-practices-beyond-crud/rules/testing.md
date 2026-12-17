# Testing best practices

- Use Pest with Laravel's model factories (`Model::factory()`).
- Domain tests are integration tests: they use the database (`RefreshDatabase`) and test business rules rather than isolated fragments of a class.
- Follow the same shape every time: setup → execute → assert.
- Data objects: don't test what the types guarantee. Test only mapping and validation.
- Actions: test what the action produces and that it used its sub-actions, through their visible effects. Don't test the inside of a sub-action: it has its own test.
- Slow I/O (PDFs, mail, external APIs): mock the action or use Laravel's fakes (`Mail::fake()`, `Queue::fake()`, `Http::fake()`).
- Test files mirror `src/`, for example `tests/Domain/Invoices/Actions/CreateInvoiceActionTest.php`.

## Build test data with model factories

- For models outside `App\Models`, add `#[UseFactory(XFactory::class)]` to the model and set the model on the factory (`protected $model = X::class;`, or `#[UseModel(X::class)]` on Laravel 13), so that both `X::factory()` and `XFactory::new()` resolve.
- Put reusable setups in factory state methods (`paid()`, `expiresAt()`). When a test needs to configure a related model, let the state method accept that model's factory.
- Laravel's factories are immutable: every state method returns a new factory, so you can safely reuse a base factory.
- Create data objects in tests with `XData::from([...])`. Don't write factories for data objects.

```php
namespace Database\Factories;

use Domain\Customers\Models\Customer;
use Domain\Invoices\Models\Invoice;
use Domain\Invoices\Models\Payment;
use Domain\Invoices\States\DebitInvoiceType;
use Domain\Invoices\States\PaidInvoiceState;
use Domain\Invoices\States\PendingInvoiceState;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Invoice> */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numerify('I-#####'),
            'customer_id' => Customer::factory(),
            'state' => PendingInvoiceState::class,
            'type' => DebitInvoiceType::class,
            'total_price' => 0,
            'expires_at' => now()->addMonth(),
        ];
    }

    public function paid(?PaymentFactory $payment = null): static
    {
        return $this
            ->state(['state' => PaidInvoiceState::class, 'paid_at' => now()])
            ->has($payment ?? Payment::factory());
    }

    public function expiresAt(string $date): static
    {
        return $this->state(['expires_at' => $date]);
    }
}
```

```php
// A factory configured inside a factory
$invoice = Invoice::factory()
    ->expiresAt('2026-01-01')
    ->paid(Payment::factory()->state(['paid_at' => '2026-02-15'])) // paid after it expired
    ->create();

// Reuse a base factory without side effects
$base = Invoice::factory()->expiresAt('2026-01-01');
$paid = $base->paid()->create();
$pending = $base->create(); // still pending
```

## Test data objects

```php
use Domain\Customers\Models\Customer;
use Domain\Invoices\Data\InvoiceData;
use Illuminate\Validation\ValidationException;

it('creates invoice data from a valid payload', function () {
    $data = InvoiceData::validateAndCreate([
        'customer_id' => Customer::factory()->create()->id,
        'expires_at' => '2026-12-31',
        'lines' => [
            ['description' => 'Line A', 'item_amount' => 1, 'item_price' => 10_00, 'vat_percentage' => 21, 'vat_included' => true],
        ],
    ]);

    expect($data)->toBeInstanceOf(InvoiceData::class); // the types guarantee the rest
});

it('rejects an invoice without lines', function () {
    InvoiceData::validateAndCreate([
        'customer_id' => Customer::factory()->create()->id,
        'expires_at' => '2026-12-31',
        'lines' => [],
    ]);
})->throws(ValidationException::class);
```

## Test actions

Resolve the action from the container, so its dependencies (and any mocks) are injected.

```php
use Domain\Customers\Models\Customer;
use Domain\Invoices\Actions\CreateInvoiceAction;
use Domain\Invoices\Data\InvoiceData;
use Illuminate\Support\Facades\Mail;
use Tests\Mocks\Actions\MockGenerateInvoicePdfAction;

beforeEach(function () {
    MockGenerateInvoicePdfAction::setUp();
    Mail::fake();
});

it('creates an invoice with its lines and total price', function () {
    // setup
    $invoiceData = InvoiceData::from([
        'customer_id' => Customer::factory()->create()->id,
        'expires_at' => '2026-12-31',
        'lines' => [
            ['description' => 'Line A', 'item_amount' => 1, 'item_price' => 10_00, 'vat_percentage' => 21, 'vat_included' => true],
            ['description' => 'Line B', 'item_amount' => 3, 'item_price' => 33_00, 'vat_percentage' => 21, 'vat_included' => true],
        ],
    ]);

    // execute
    $invoice = app(CreateInvoiceAction::class)->execute($invoiceData);

    // assert
    $this->assertDatabaseHas($invoice->getTable(), ['id' => $invoice->id]);
    expect($invoice->number)->not->toBeNull()
        ->and($invoice->total_price)->toEqual(1 * 10_00 + 3 * 33_00)
        ->and($invoice->invoiceLines)->toHaveCount(2); // CreateInvoiceLineAction was used
});
```

You can split these expectations into separate tests that share the setup in `beforeEach()`.

## Mock actions

Replace a slow action in the container. This is why actions are not `final`.

```php
namespace Tests\Mocks\Actions;

use Domain\Invoices\Actions\GenerateInvoicePdfAction;
use Domain\Invoices\Models\Invoice;

class MockGenerateInvoicePdfAction extends GenerateInvoicePdfAction
{
    public function __construct() {} // skips the real action's dependencies

    public static function setUp(): void
    {
        app()->singleton(GenerateInvoicePdfAction::class, fn () => new self());
    }

    public function execute(Invoice $invoice): void
    {
        // Don't generate the PDF.
    }
}

// In a test file: beforeEach(fn () => MockGenerateInvoicePdfAction::setUp());
```

When the test must verify the call, use Laravel's container mock:

```php
use Mockery\MockInterface;

$this->mock(GenerateInvoicePdfAction::class, function (MockInterface $mock) {
    $mock->shouldReceive('execute')->once();
});
```

## Test collections

```php
use Domain\Invoices\Collections\InvoiceLineCollection;
use Domain\Invoices\Models\InvoiceLine;

it('returns only credit lines', function () {
    $creditLine = InvoiceLine::factory()->make(['item_price' => -1_00]);
    $debitLine = InvoiceLine::factory()->make(['item_price' => 1_00]);

    $lines = new InvoiceLineCollection([$creditLine, $debitLine]);

    expect($lines->creditLines())->toHaveCount(1)
        ->and($lines->creditLines()->first())->toBe($creditLine);
});
```

## Test query builders

```php
use Domain\Invoices\Models\Invoice;

it('filters paid invoices', function () {
    $paid = Invoice::factory()->paid()->create();
    $pending = Invoice::factory()->create();

    $ids = Invoice::query()->wherePaid()->pluck('id')->all();

    expect($ids)->toContain($paid->id)
        ->not->toContain($pending->id);
});
```

## Test subscribers

Test both that the subscriber listens to the right event and that its method does what it should. Call the method directly with an event you create in the test.

```php
use Domain\Invoices\Actions\DeleteInvoicePdfAction;
use Domain\Invoices\Events\InvoiceDeletingEvent;
use Domain\Invoices\Listeners\InvoiceSubscriber;
use Domain\Invoices\Models\Invoice;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;

it('listens to the invoice deleting event', function () {
    Event::fake();

    Event::assertListening(InvoiceDeletingEvent::class, [InvoiceSubscriber::class, 'deleting']);
});

it('deletes the PDF of a deleted invoice', function () {
    $invoice = Invoice::factory()->create();

    $this->mock(DeleteInvoicePdfAction::class, function (MockInterface $mock) use ($invoice) {
        $mock->shouldReceive('execute')->once()->with($invoice);
    });

    app(InvoiceSubscriber::class)->deleting(new InvoiceDeletingEvent($invoice));
});
```

## Test states

```php
use Domain\Invoices\Models\Invoice;
use Domain\Invoices\States\PendingInvoiceState;

it('shows pending invoices in orange', function () {
    expect((new PendingInvoiceState(new Invoice()))->color())->toBe('orange');
});

it('does not require payment of a paid invoice', function () {
    expect(Invoice::factory()->paid()->create()->mustBePaid())->toBeFalse();
});
```
