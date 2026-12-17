# Convention and style best practices

## Follow project naming conventions

Prefer these conventions in new code, but preserve an established project convention unless a coordinated rename is worthwhile.

| Element | Convention | Example |
| --- | --- | --- |
| Controller | Plural resource name + `Controller` | `ArticlesController` |
| Model | Singular StudlyCase | `User` |
| Table | Plural snake_case | `article_comments` |
| Pivot table | Singular model names in alphabetical order, in snake_case | `article_user` |
| Column | snake_case | `meta_title` |
| Conventional foreign key | Singular model name plus `_id`, in snake_case | `article_id` |
| Resource URI | Plural resource | `articles/1` |
| Route name | Dotted segments, with snake_case within a segment when needed | `users.show_active` |
| Method | camelCase | `getAll` |
| Variable | camelCase | `$articlesWithAuthor` |
| Collection | Descriptive and plural | `$activeUsers` |
| Object | Descriptive and singular | `$activeUser` |
| View | kebab-case | `show-filtered.blade.php` |
| Configuration file | snake_case | `google_calendar.php` |
| Enumeration | Singular StudlyCase | `UserType` |

Suffix every class with its role, so that hundreds of classes never collide (`CreateInvoice` could be a controller, a command, a job, or a request):

| Class | Convention | Example |
| --- | --- | --- |
| Action | Verb + concept + `Action` | `CreateInvoiceAction` |
| Data object | Concept + `Data` | `InvoiceData` |
| Eloquent query builder | Model + `QueryBuilder` | `InvoiceQueryBuilder` |
| Eloquent collection | Model + `Collection` | `InvoiceLineCollection` |
| Event | Concept + `Event` | `InvoiceDeletingEvent` |
| Subscriber | Model + `Subscriber` | `InvoiceSubscriber` |
| State | State + model + `State` | `PaidInvoiceState` |
| Transition | Source + `To` + target + `Transition` | `PendingToPaidTransition` |
| View model | Concept + `ViewModel` | `PostFormViewModel` |
| HTTP query | Concept + `Query` | `InvoiceIndexQuery` |
| Job | Verb + concept + `Job` | `SyncInvoiceToErpJob` |
| Middleware | Description + `Middleware` | `EnsureValidInvoiceDraftSettingsMiddleware` |

Long names are acceptable when they are the clearest description; IDE autocompletion handles the length.

## Prefer clear, idiomatic syntax

Use Laravel helpers and query methods when they communicate intent more directly. Do not shorten code when the result is ambiguous or loses useful type information.

| More verbose | Idiomatic alternative |
| --- | --- |
| `Session::get('cart')` | `session('cart')` |
| `$request->session()->get('cart')` | `session('cart')` |
| `return Redirect::back()` | `return back()` |
| `Carbon::now()` | `now()` |
| `->where('column', '=', 1)` | `->where('column', 1)` |
| `->orderBy('created_at', 'desc')` | `->latest()` |
| `->orderBy('created_at', 'asc')` | `->oldest()` |
| `->first()?->name` | `->value('name')` when only that value is needed |

Use typed request accessors such as `$request->string()`, `$request->integer()`, and `$request->boolean()` when their coercion matches the operation.

## Use utilities when they clarify intent

Laravel's `Str`, `Arr`, `Number`, and `Uri` utilities provide expressive operations and framework-consistent behavior. Prefer them when they are clearer or safer than an equivalent PHP operation, not as a replacement for every built-in function.

```php
$slug = Str::slug($title);
$short = Str::limit($text, 100);
$class = class_basename(User::class);
$result = Str::of($input)->trim()->replace('_', '-')->lower();
```

Use `Arr` for dot notation and common transformations:

```php
$name = Arr::get($array, 'user.name', 'default');
$public = Arr::only($attributes, ['name', 'email']);
```

Use `Number` for localized display formatting, not for values you store or calculate:

```php
Number::format(1000000);
Number::currency(1500, 'USD');
Number::fileSize(1024 * 1024);
```

Use `Uri` when a structured API helps you build or transform a uniform resource identifier (URI):

```php
$uri = Uri::of('https://example.com/search')
    ->withQuery(['q' => 'laravel', 'page' => 1]);
```

Before using newer utility classes or methods, check the documentation for the project's Laravel version.

## Keep presentation code maintainable

Prefer the project's asset pipeline, components, and existing conventions for substantial JavaScript and Cascading Style Sheets (CSS). Small page-specific scripts or styles can be reasonable in Blade layouts or stacks. Avoid mixing large behavior and style blocks into templates.

Pass server data with an encoding that fits its context. For example, Blade's `Js::from()` safely formats data for JavaScript:

```blade
<script>
    const article = {{ Js::from($article) }};
</script>
```

Data attributes are useful for small scalar values, but serializing a large model into an attribute can expose unnecessary fields and complicate escaping.

## Write comments that explain why

Prefer clear names and small units of code over comments that restate an operation. Add concise comments for non-obvious constraints, tradeoffs, workarounds, regular expressions, or external behavior that the code cannot express by itself. Keep comments accurate when behavior changes.

Unhelpful:

```php
// Check whether the query has joins.
if (count((array) $builder->getQuery()->joins) > 0) {
    // ...
}
```

Clearer:

```php
if ($this->hasJoins()) {
    // ...
}
```

## Don't use Yoda conditions

Incorrect:

```php
if (null === $name) {
    // ...
}
```

Correct:

```php
if ($name === null) {
    // ...
}
```

## Prepare values before the condition

Compute or normalize the value you need before the `if`, instead of inside the condition.

Incorrect:

```php
if (($person->name ?? null) === null) {
    // ...
}
```

Correct:

```php
$name = $person->name ?? null;

if ($name === null) {
    // ...
}
```

## Split compound conditions into small guard clauses

Don't pack many checks into one condition. Write one small `if` per check, each returning early or throwing.

Incorrect:

```php
if (! isset($order->status) || $order->status === 'error' || $order->total_price <= 0) {
    return;
}
```

Correct:

```php
if (! isset($order->status)) {
    return;
}

if ($order->status === 'error') {
    throw new InvalidOrderException($order);
}

if ($order->total_price <= 0) {
    return;
}
```

## Return early instead of using `else` and `elseif`

Always return early, and avoid `else` and `elseif`. When the branches depend on a model's state or type, use the state pattern instead ([eloquent.md](eloquent.md)).

Incorrect:

```php
public function discountFor(Customer $customer): int
{
    if ($customer->isVip()) {
        $discount = 20;
    } elseif ($customer->orders_count > 10) {
        $discount = 10;
    } else {
        $discount = 0;
    }

    return $discount;
}
```

Correct:

```php
public function discountFor(Customer $customer): int
{
    if ($customer->isVip()) {
        return 20;
    }

    if ($customer->orders_count > 10) {
        return 10;
    }

    return 0;
}
```

## Use descriptive names

Name variables and methods after what they hold or do, including units when they matter.

Incorrect:

```php
$v = 100;
$s->p($t);
```

Correct:

```php
$interestAmountInCents = 100;
$stripe->charge($totalAmountInCents);
```
