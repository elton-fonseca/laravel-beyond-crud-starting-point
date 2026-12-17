# Collection best practices

## Use higher-order messages for simple operations

Explicit closure:

```php
$activeUsers = $users->filter(function (User $user) {
    return $user->isActive();
});
```

Concise equivalent:

```php
$activeUsers = $users->filter->isActive();
```

Higher-order messages work with supported collection methods such as `each`, `map`, `filter`, and `sum`. Use an explicit closure when arguments or nontrivial logic would be clearer.

## Choose between `cursor()` and `lazy()`

`cursor()` executes one query and hydrates one model at a time, but it cannot eager load relationships. The database driver's result buffering can still use a lot of memory for very large results. Use it for low-memory, attribute-only iteration when one long-running query is acceptable.

`lazy()` executes multiple chunked queries and returns a flat `LazyCollection`. It supports eager loading relationships for each chunk and avoids holding one database cursor open for the entire iteration.

With relationships:

```php
User::with('roles')->lazy()->each(function (User $user) {
    // The roles for this chunk have been eager loaded.
});
```

Without relationships:

```php
User::cursor()->each(function (User $user) {
    // Process model attributes.
});
```

## Use `lazyById()` when updating records while iterating

`lazy()` uses offset pagination, so updating a column that affects the query can shift rows and make the iteration skip records or process them twice. `lazyById()` paginates by a monotonic key and is safer when you update other columns during iteration. Do not change the pagination key itself while iterating.

## Use `toQuery()` for bulk operations on collections

Use `toQuery()` to build a query from the models in an Eloquent collection instead of manually constructing a `whereIn` clause.

Manual query:

```php
User::whereIn('id', $users->modelKeys())->update(['active' => false]);
```

Collection query:

```php
$users->toQuery()->update(['active' => false]);
```

`toQuery()` requires a non-empty Eloquent collection whose models are of the same type. Like other bulk Eloquent updates, it does not dispatch per-model update events, so use it only when you don't need those events.

## Move collection logic into dedicated collection classes

- Long chains of collection methods don't belong in models or application code. Put them in a dedicated collection class in `src/Domain/<Domain>/Collections` that extends `Illuminate\Database\Eloquent\Collection`, and combine several methods into one well-named method.
- Register the class with the `#[CollectedBy]` attribute, which replaces overriding `newCollection()`. Every relationship that returns the model then returns the dedicated collection.
- Test each collection method ([testing.md](testing.md)).

```php
namespace Domain\Invoices\Collections;

use Domain\Invoices\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Collection;

/** @extends Collection<int, InvoiceLine> */
class InvoiceLineCollection extends Collection
{
    public function creditLines(): self
    {
        return $this->filter(fn (InvoiceLine $invoiceLine) => $invoiceLine->isCreditLine());
    }
}
```

```php
namespace Domain\Invoices\Models;

use Database\Factories\InvoiceLineFactory;
use Domain\Invoices\Collections\InvoiceLineCollection;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[CollectedBy(InvoiceLineCollection::class)]
#[UseFactory(InvoiceLineFactory::class)]
class InvoiceLine extends Model
{
    use HasFactory;

    public function isCreditLine(): bool
    {
        return $this->item_price < 0;
    }
}
```

```php
// Usage
$invoice->invoiceLines
    ->creditLines()
    ->map(function (InvoiceLine $invoiceLine) {
        // ...
    });
```
