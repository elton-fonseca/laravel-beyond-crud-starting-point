# Eloquent best practices

## Keep models focused on data

| Stays in the model | Moves out of the model |
| --- | --- |
| Attributes (`$fillable`) and `casts()` | Calculations, such as summing lines → an action that persists the result in a column |
| Relationships | Methods with side effects (`send()`, `toPdf()`) → an action |
| Simple accessors for data you can't calculate beforehand | Query scopes → a dedicated query builder |
| Configuration: builder, collection, factory, `$dispatchesEvents`, states | Chains of collection methods → a dedicated collection ([collections.md](collections.md)) |
| Delegation to the state (`$this->state->mustBePaid()`) | Observers and event closures in `booted()` → a dedicated event class and subscriber ([events-notifications.md](events-notifications.md)) |
| | `app(...)` service location → constructor injection in an action |

- A calculated value that is persisted is computed once, can be queried, and has no side effects when read.
- Models grow to hundreds of lines one or two lines at a time. Don't add business logic, however small.
- Don't create repositories. Use Eloquent's extension points: query builders and collections.
- Thin models are intentional: process and data stay separate. Don't add business rules to a model to avoid a so-called anemic model.

Correct:

```php
namespace Domain\Invoices\Models;

use Database\Factories\InvoiceFactory;
use Domain\Customers\Models\Customer;
use Domain\Invoices\Events\InvoiceDeletingEvent;
use Domain\Invoices\QueryBuilders\InvoiceQueryBuilder;
use Domain\Invoices\States\InvoiceState;
use Domain\Invoices\States\InvoiceType;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\ModelStates\HasStates;

/**
 * @property InvoiceState $state
 * @property InvoiceType $type
 * @method static InvoiceQueryBuilder query()
 */
#[UseEloquentBuilder(InvoiceQueryBuilder::class)]
#[UseFactory(InvoiceFactory::class)]
class Invoice extends Model
{
    use HasFactory;
    use HasStates;

    protected $fillable = ['number', 'customer_id', 'state', 'type', 'total_price', 'expires_at', 'paid_at'];

    protected $dispatchesEvents = [
        'deleting' => InvoiceDeletingEvent::class,
    ];

    protected function casts(): array
    {
        return [
            'state' => InvoiceState::class,
            'type' => InvoiceType::class,
            'expires_at' => 'immutable_date',
            'paid_at' => 'immutable_datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function mustBePaid(): bool
    {
        return $this->state->mustBePaid();
    }
}
```

Incorrect:

```php
class Invoice extends Model
{
    // An accessor that calculates: runs on every read and can't be queried
    public function getTotalPriceAttribute(): int
    {
        return $this->invoiceLines->reduce(fn (int $total, InvoiceLine $line) => $total + $line->total_price, 0);
    }

    // A local scope instead of a query builder method
    public function scopePaid(Builder $query): Builder { /* ... */ }

    // Business logic and side effects instead of actions
    public function send(): void { /* ... */ }
    public function toPdf(): string { /* ... */ }
}

class InvoiceLine extends Model
{
    public function getTotalPriceAttribute(): int
    {
        $vatCalculator = app(VatCalculator::class); // service location in a model
        // ...
    }
}

// A repository instead of a query builder method
class InvoiceRepository
{
    public function findPaid(): Collection { /* ... */ }
}
```

## Move query logic to a dedicated query builder

Give a model its own query builder class instead of local scopes. Register it with `#[UseEloquentBuilder]` (Laravel 12.19 and later), which replaces overriding `newEloquentBuilder()`. Add a `@method static XQueryBuilder query()` annotation so static analysis and IDEs know the builder type.

```php
namespace Domain\Invoices\QueryBuilders;

use Domain\Invoices\States\PaidInvoiceState;
use Illuminate\Database\Eloquent\Builder;

class InvoiceQueryBuilder extends Builder
{
    public function wherePaid(): self
    {
        return $this->whereState('state', PaidInvoiceState::class);
    }

    public function whereExpired(): self
    {
        return $this->where('expires_at', '<', now());
    }
}

// Usage
Invoice::query()->wherePaid()->whereExpired()->get();
```

## Apply global scopes sparingly

A global scope silently modifies every query on the model, so queries become hard to debug. Prefer explicit query builder methods, and reserve global scopes for universal constraints such as soft deletes or multi-tenancy.

Global scope tradeoff:

```php
class PublishedScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where('published', true);
    }
}

// Admin panels, reports, and jobs now omit drafts unless the scope is removed.
```

Explicit query builder method:

```php
class PostQueryBuilder extends Builder
{
    public function wherePublished(): self
    {
        return $this->where('published', true);
    }
}

Post::query()->wherePublished()->paginate(); // Explicit
Post::query()->paginate(); // Admin sees all
```

## Define precise relationship types

Define the relationship that matches the database association, and declare its concrete return type.

```php
public function comments(): HasMany
{
    return $this->hasMany(Comment::class);
}

public function author(): BelongsTo
{
    return $this->belongsTo(User::class, 'user_id');
}
```

## Define attribute casts

Use the `casts()` method for automatic type conversion. If the project convention is the `$casts` property, follow that convention. State fields are casts too (see the state pattern below).

```php
protected function casts(): array
{
    return [
        'is_active' => 'boolean',
        'metadata' => 'array',
        'total' => 'decimal:2',
    ];
}
```

## Cast date and time attributes

Cast a date or timestamp attribute when application code should treat it as a Carbon instance. Eloquent already casts the conventional `created_at` and `updated_at` timestamps.

Manual parsing in the template:

```blade
{{ Carbon::parse($order->ordered_at)->toDateString() }}
```

Model cast:

```php
protected function casts(): array
{
    return [
        'ordered_at' => 'datetime',
    ];
}
```

```blade
{{ $order->ordered_at->toDateString() }}
{{ $order->ordered_at->format('m-d') }}
```

## Use `whereBelongsTo()` for relationship queries

`whereBelongsTo()` expresses the relationship constraint without naming its foreign key.

Foreign key constraint:

```php
Post::where('user_id', $user->id)->get();
```

Relationship-aware constraint:

```php
Post::whereBelongsTo($user)->get();
Post::whereBelongsTo($user, 'author')->get();
```

## Keep application queries model-aware

Prefer Eloquent models and relationships for model-backed application queries. They preserve casts, query builder methods, and model table configuration. The query builder and raw SQL require table names. Use them when you intend their lower-level behavior.

Lower-level alternatives:

```php
DB::table('users')->where('active', true)->get();

$query->join('companies', 'companies.id', '=', 'users.company_id');

DB::select('SELECT * FROM orders WHERE status = ?', ['pending']);
```

Model-aware queries:

```php
User::where('active', true)->get();
Order::where('status', 'pending')->get();
```

When a query builder operation should follow a model's configured table name, use `(new User)->getTable()`. For complex joins or raw SQL, explicit table names may be clearer. When the schema can change, cover those table references with tests.

In migrations, use explicit table names rather than application models. Migrations are historical snapshots, but models and their query logic can change after you deploy a migration.

## Model state-dependent behavior with the state pattern

```text
src/Domain/Invoices/States/
├── InvoiceState.php            # abstract: declares the behavior and config()
├── PendingInvoiceState.php     # one class per state
├── PaidInvoiceState.php
├── InvoiceType.php             # a state without transitions (a fixed type with behavior)
├── DebitInvoiceType.php
├── CreditInvoiceType.php
└── Transitions/
    └── PendingToPaidTransition.php
```

- One state field means one abstract class that declares, as abstract methods, every behavior that varies by state.
- Write one concrete class per state. Polymorphism replaces `if`/`else`/`match` on the state value.
- The model delegates: `$invoice->state->color()`, `$this->state->mustBePaid()`.
- States only read and provide data. They never save, send mail, or cause other side effects.
- State changes go through a transition. Acceptable side effects, such as a log entry or a notification, live in the transition class, and its guard lives in `canTransition()`.
- Use `spatie/laravel-model-states` for persistence and transitions. Give each state a `public static $name` so the database stores the name, not the class name, and refactoring namespaces doesn't break data.
- Keep the abstract class and its concrete states in the same directory: the package discovers them there.
- `if ($invoice->type === InvoiceType::Debit)` is an `if` in disguise. A fixed type with behavior also uses the state pattern, without transitions.
- Call transitions from actions, not from controllers.

```php
namespace Domain\Invoices\States;

use Domain\Invoices\States\Transitions\PendingToPaidTransition;
use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

abstract class InvoiceState extends State
{
    abstract public function color(): string;

    abstract public function mustBePaid(): bool;

    public static function config(): StateConfig
    {
        return parent::config()
            ->default(PendingInvoiceState::class)
            ->allowTransition(PendingInvoiceState::class, PaidInvoiceState::class, PendingToPaidTransition::class);
    }
}
```

```php
namespace Domain\Invoices\States;

use Domain\Invoices\Models\Invoice;

class PendingInvoiceState extends InvoiceState
{
    public static $name = 'pending';

    public function color(): string
    {
        return 'orange';
    }

    public function mustBePaid(): bool
    {
        /** @var Invoice $invoice */
        $invoice = $this->getModel();

        if ($invoice->total_price <= 0) {
            return false;
        }

        return $invoice->type->mustBePaid(); // no if on the type: polymorphism
    }
}

// (each class in its own file)
class PaidInvoiceState extends InvoiceState
{
    public static $name = 'paid';

    public function color(): string
    {
        return 'green';
    }

    public function mustBePaid(): bool
    {
        return false;
    }
}
```

```php
namespace Domain\Invoices\States;

use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

// A state that never changes: the state pattern without transitions
abstract class InvoiceType extends State
{
    abstract public function mustBePaid(): bool;

    public static function config(): StateConfig
    {
        return parent::config()->default(DebitInvoiceType::class); // no allowTransition()
    }
}

// (each class in its own file)
class DebitInvoiceType extends InvoiceType
{
    public static $name = 'debit';

    public function mustBePaid(): bool
    {
        return true;
    }
}

class CreditInvoiceType extends InvoiceType
{
    public static $name = 'credit';

    public function mustBePaid(): bool
    {
        return false;
    }
}
```

```php
namespace Domain\Invoices\States\Transitions;

use Domain\Invoices\Models\Invoice;
use Domain\Invoices\States\PaidInvoiceState;
use Illuminate\Support\Facades\Log;
use Spatie\ModelStates\Transition;

class PendingToPaidTransition extends Transition
{
    public function __construct(
        private Invoice $invoice,
    ) {}

    public function canTransition(): bool
    {
        return $this->invoice->mustBePaid();
    }

    public function handle(): Invoice
    {
        $this->invoice->state = new PaidInvoiceState($this->invoice);
        $this->invoice->paid_at = now();
        $this->invoice->save();

        Log::info("Invoice {$this->invoice->number} moved from pending to paid"); // acceptable side effect

        return $this->invoice;
    }
}
```

```php
// Usage, from an action
$invoice->state->transitionTo(PaidInvoiceState::class); // throws TransitionNotAllowed when canTransition() is false
$invoice->state->color();                               // 'green'
Invoice::query()->whereState('state', PaidInvoiceState::class)->get();
```

Incorrect:

```php
// match/if on the state value in the model (fat model) or spread through the code
class Invoice extends Model
{
    public function getStateColor(): string
    {
        return match ($this->status) {
            InvoiceStatus::Pending => 'orange',
            InvoiceStatus::Paid => 'green',
            default => 'gray',
        };
    }

    public function mustBePaid(): bool
    {
        return $this->type === InvoiceType::Debit
            && $this->status === InvoiceStatus::Pending
            && $this->total_price > 0;
    }
}

// A state change without a transition skips the rules and scatters side effects
$invoice->update(['state' => PaidInvoiceState::class]);
Mail::to($invoice->customer)->send(new InvoicePaidMail($invoice));

// A side effect inside a state
class PaidInvoiceState extends InvoiceState
{
    public function color(): string
    {
        $this->getModel()->update(['seen_at' => now()]); // never
        return 'green';
    }
}
```

## Choose between enums and states

| Situation | Use |
| --- | --- |
| A set of related values; little or no application flow depends on them | A native backed enum |
| The enum keeps gaining value-specific methods (`match ($this)`), or `if ($value === Enum::Case)` checks spread through the code | The state pattern |
| The value changes during the model's life, with rules about which changes are allowed | The state pattern with transitions |
| A fixed type that never changes but has behavior | The state pattern without transitions |

The state pattern has a cost: a class per state, transitions, and maintenance. Don't apply it everywhere; decide case by case.

```php
// A simple enum: values only, no flow depends on them
namespace Domain\Invoices\Enums;

enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case CreditCard = 'credit_card';
}
```
