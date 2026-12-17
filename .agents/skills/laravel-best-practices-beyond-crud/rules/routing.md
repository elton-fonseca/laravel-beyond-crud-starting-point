# Routing and controller best practices

## Place controllers in application modules

- Controllers live in `src/App/<Application>/<Module>/Controllers` ([architecture.md](architecture.md)).
- Name a controller after its plural resource: `InvoicesController`, `PaidInvoicesController`.
- A controller receives a data object, calls actions, and returns a view, resource, or redirect. It holds no business logic, no validation rules, and no hand-built queries.

```php
namespace App\Admin\Invoices\Controllers;

class InvoicesController
{
    public function index(InvoiceIndexQuery $query): View
    {
        return view('admin.invoices.index', [
            'invoices' => $query->paginate()->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('admin.invoices.form', new InvoiceFormViewModel(auth()->user()));
    }

    public function store(InvoiceData $data, CreateInvoiceAction $createInvoice): RedirectResponse
    {
        $invoice = $createInvoice->execute($data);

        return redirect()->route('admin.invoices.show', $invoice);
    }
}
```

Incorrect:

```php
// Validation, a hand-built query, and business logic in the controller
public function store(Request $request)
{
    $request->validate([/* ... */]);
    $invoice = Invoice::create($request->all());
    // VAT calculation, PDF, mail...
}
```

## Keep controllers focused on HTTP concerns

Controllers coordinate HTTP input, authorization, the action, and the response. Put business logic in an action even when only one controller uses it ([architecture.md](architecture.md)).

```php
public function store(PostData $data, CreatePostAction $createPost): RedirectResponse
{
    $post = $createPost->execute($data);

    return redirect()->route('posts.show', $post);
}
```

The data object validates the request before the controller method runs ([validation.md](validation.md)). Authorize with the `can` middleware on the route or with `Gate::authorize()` ([security.md](security.md)). Don't use form requests.

## Use implicit route model binding

Let Laravel resolve models from route parameters when the default lookup and missing-model behavior fit the endpoint.

Instead of manual lookup:

```php
public function show(int $id): View
{
    $post = Post::findOrFail($id);

    return view('posts.show', ['post' => $post]);
}
```

Use route model binding:

```php
public function show(Post $post): View
{
    return view('posts.show', ['post' => $post]);
}
```

## Scope nested bindings

Use scoped bindings when a nested resource must belong to its parent. Scoped bindings constrain model resolution. They do not replace authorization.

```php
Route::get('/users/{user}/posts/{post}', function (User $user, Post $post) {
    // The resolved post belongs to the resolved user.
})->scopeBindings();
```

## Use resource routes for resourceful actions

Use `Route::resource()` or `Route::apiResource()` when the endpoint follows Laravel's resource-controller actions. Define explicit routes when the behavior does not fit that vocabulary.

```php
Route::resource('posts', \App\Admin\Posts\Controllers\PostsController::class);

// Alternatively, for an API-only resource:
Route::apiResource('posts', \App\Api\Posts\Controllers\PostsController::class);
```

`apiResource()` omits the HTML-oriented `create` and `edit` routes. It does not add an `/api` prefix. That prefix comes from the application's API route configuration.

## Organize controllers around resources

By default, organize each controller around one resource and use Laravel's standard resource actions: `index`, `show`, `create`, `store`, `edit`, `update`, and `destroy`. This convention keeps routes predictable and prevents controllers from accumulating unrelated behavior.

When a controller needs a custom action such as `publish`, `approve`, or `archive`, first consider whether that behavior represents a separate resource. A focused resource controller gives the behavior its own authorization, validation, and middleware boundary.

Custom action on the primary controller:

```php
Route::post('/podcasts/{podcast}/publish', [PodcastsController::class, 'publish']);
```

The published podcast modeled as a resource:

```php
Route::post('/published-podcasts/{podcast}', [PublishedPodcastsController::class, 'store'])
    ->name('published-podcasts.store');

Route::delete('/published-podcasts/{podcast}', [PublishedPodcastsController::class, 'destroy'])
    ->name('published-podcasts.destroy');
```

```php
class PublishedPodcastsController
{
    public function store(Podcast $podcast, PublishPodcastAction $publishPodcast): RedirectResponse
    {
        $publishPodcast->execute($podcast);

        return back();
    }

    public function destroy(Podcast $podcast, UnpublishPodcastAction $unpublishPodcast): RedirectResponse
    {
        $unpublishPodcast->execute($podcast);

        return back();
    }
}
```

Treat a custom verb as a design signal, not proof that another controller is required. Use query parameters for simple filtering, and keep an explicit action route when modeling the operation as a resource would obscure the domain or conflict with established project conventions.

## Map query-string filters and sorts with HTTP query classes

An HTTP query (application layer, `Queries/`) maps URL parameters (`filter`, `sort`, `include`) to a query with `spatie/laravel-query-builder`. Don't confuse it with the Eloquent query builder (domain layer, `QueryBuilders/`, [eloquent.md](eloquent.md)).

- Only explicitly allowed filters, sorts, and includes are accepted. An unallowed parameter throws an exception.
- In version 7, the `allowed*()` methods are variadic: `allowedFilters('a', 'b')`. For a dynamic list, use `allowedFilters(...$filters)`.
- Configure the query inline in the controller only for simple cases used in one place.
- A complex or reused query gets a dedicated class in `src/App/<Application>/<Module>/Queries` with the `Query` suffix, extending `Spatie\QueryBuilder\QueryBuilder`. Check the constructor signature in the installed version (`vendor/spatie/laravel-query-builder/src/QueryBuilder.php`) before extending it.
- The class receives the `Request` in its constructor (autowired) and can change the base query (eager loading, joins, selects) before calling `parent::__construct()`.
- Inject the class into the controller method, or into a view model.
- Apply controller-specific changes on the injected instance.
- A custom filter used by one module goes in that module's `Filters/`. A generic one goes in `Support\QueryBuilder`.

Basic, inline use:

```php
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

// GET /admin/invoices?filter[number]=2026&filter[customer_id]=12&sort=-expires_at
$invoices = QueryBuilder::for(Invoice::class)
    ->allowedFilters('number', AllowedFilter::exact('customer_id'))
    ->allowedSorts('number', 'expires_at')
    ->paginate()
    ->withQueryString();
```

Dedicated class with a modified base query:

```php
namespace App\Admin\Invoices\Queries;

use Domain\Invoices\Models\Invoice;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;
use Support\QueryBuilder\FuzzyFilter;

class InvoiceIndexQuery extends QueryBuilder
{
    public function __construct(Request $request)
    {
        $query = Invoice::query()
            ->with(['customer', 'invoiceLines'])
            ->join('customers', 'customers.id', '=', 'invoices.customer_id')
            ->select('invoices.*'); // joined columns must not overwrite the invoice's columns

        parent::__construct($query, $request);

        $this
            ->allowedFilters(
                AllowedFilter::partial('number', 'invoices.number'),
                AllowedFilter::exact('state', 'invoices.state'),
                AllowedFilter::custom('search', new FuzzyFilter('invoices.number', 'customers.name')),
            )
            ->allowedSorts(
                AllowedSort::field('number', 'invoices.number'),
                AllowedSort::field('expires_at', 'invoices.expires_at'),
            )
            ->defaultSort('-expires_at');
    }
}
```

```php
namespace Support\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\Filters\Filter;

class FuzzyFilter implements Filter
{
    /** @var array<int, string> */
    private array $columns;

    public function __construct(string ...$columns)
    {
        $this->columns = $columns;
    }

    public function __invoke(Builder $query, $value, string $property)
    {
        $query->where(function (Builder $query) use ($value) {
            foreach ($this->columns as $column) {
                $query->orWhere($column, 'like', "%{$value}%");
            }
        });
    }
}
```

```php
class InvoicesController
{
    public function index(InvoiceIndexQuery $query): View
    {
        return view('admin.invoices.index', [
            'invoices' => $query->paginate()->withQueryString(),
        ]);
    }
}

class PaidInvoicesController
{
    public function index(InvoiceIndexQuery $query): View
    {
        // Same filters, sorts, and eager loads, plus a change specific to this controller
        $invoices = $query->wherePaid()->paginate()->withQueryString();

        return view('admin.invoices.paid', compact('invoices'));
    }
}
```

Incorrect:

```php
// Reading the query string by hand to build where and orderBy clauses
$query = Invoice::query();

if ($request->filled('filter.number')) {
    $query->where('number', 'like', '%'.$request->input('filter.number').'%');
}

if ($request->input('sort') === '-expires_at') {
    $query->orderByDesc('expires_at');
}

// Repeating allowedFilters(), allowedSorts(), and with() in several controllers: use a dedicated Query class
// Sorting or filtering by any column name received in the URL
```
