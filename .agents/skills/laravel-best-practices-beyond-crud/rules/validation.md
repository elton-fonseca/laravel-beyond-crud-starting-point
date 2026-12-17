# Validation best practices

Validation lives in data objects built with `spatie/laravel-data`. Don't create form requests for validation.

## Model structured input as a data object

- Every piece of structured data that enters the domain (a request, an integration payload, an action's input) is a data object. It extends `Spatie\LaravelData\Data`, lives in `src/Domain/<Domain>/Data`, and uses the `Data` suffix.
- Data objects only represent data: no calculations, queries, or persistence.
- Never pass associative arrays (`$request->validated()`, `$request->all()`) into the domain.

## Put the validation rules inside the data object

- Add validation attributes to the properties. Use `#[Rule(...)]` for rules without a dedicated attribute, and a static `rules()` method for contextual rules.
- Don't repeat what the types already infer: `string` becomes `required|string`, and `?string` becomes `nullable|string`.
- Rules returned by `rules()` replace the inferred rules for that property. Write the complete rule set, or add `#[MergeValidationRules]` to the class to merge them.
- Dates are cast with the `DATE_ATOM` format by default. For `Y-m-d` input, use `#[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d')]`.
- For nested collections, type the property as `array` and add `#[DataCollectionOf(XData::class)]`. Each item is created and validated automatically.
- Custom rule classes live in `src/Domain/<Domain>/Rules`.

```php
namespace Domain\Invoices\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;

class InvoiceData extends Data
{
    public function __construct(
        #[Rule('exists:customers,id')]
        public int $customer_id,

        #[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d')]
        public CarbonImmutable $expires_at,

        /** @var array<int, InvoiceLineData> */
        #[DataCollectionOf(InvoiceLineData::class), Min(1)]
        public array $lines,
    ) {}
}
```

```php
namespace Domain\Invoices\Data;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Data;

class InvoiceLineData extends Data
{
    public function __construct(
        #[Max(255)]
        public string $description,

        #[Min(1)]
        public int $item_amount,

        public int $item_price, // in cents; negative for credit lines

        #[Rule('between:0,100')]
        public float $vat_percentage,

        public bool $vat_included,
    ) {}
}
```

Contextual rule with the complete rule set for the property:

```php
use Illuminate\Validation\Rule;

public static function rules(): array
{
    return [
        'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('archived_at')],
    ];
}
```

## Inject the data object into the controller

- Injecting the data object into a controller method validates the request and creates the object. A failure throws a `ValidationException`, which becomes a 422 response or a redirect with errors.
- Validation only runs automatically on injection and on `::from($request)`. Elsewhere, use `::validateAndCreate($array)` for untrusted data and `::from($array)` for trusted data, such as values in tests or internal code.
- Authorization is not the data object's job. Use the `can` middleware on the route or `Gate::authorize()` in the controller ([security.md](security.md)).

```php
public function store(InvoiceData $data, CreateInvoiceAction $createInvoice): RedirectResponse
{
    $invoice = $createInvoice->execute($data);

    return redirect()->route('admin.invoices.show', $invoice);
}
```

Incorrect:

```php
class InvoicesController
{
    // A form request plus a loose array reaching the domain
    public function store(StoreInvoiceRequest $request)
    {
        $validated = $request->validated();
        $invoice = Invoice::create(['customer_id' => $validated['customer_id']]);
    }

    // A data object built by hand, through a factory class, or with a manual fromRequest()
    public function update(Request $request)
    {
        $data = new InvoiceData($request->customer_id, Carbon::make($request->expires_at), $request->lines);
        $data = InvoiceDataFactory::fromRequest($request);
    }
}

// Logic inside the data object belongs in an action
class InvoiceData extends Data
{
    public function total(): int { /* sums lines and applies VAT */ }
}
```
