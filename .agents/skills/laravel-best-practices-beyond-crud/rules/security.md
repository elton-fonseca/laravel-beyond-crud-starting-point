# Security best practices

## Control mass assignment

Define `$fillable` when a model is populated from attribute arrays, or deliberately guard attributes by another consistent model convention. Laravel models guard all attributes by default. `$guarded = []` opts out of that protection.

```php
class User extends Model
{
    protected $fillable = [
        'name',
        'email',
        'password',
    ];
}
```

Never pass request arrays (`$request->all()`, `$request->validated()`) to a model. Actions build the attribute array explicitly from a data object. Mass-assignment protection controls which attributes `create()`, `fill()`, and `update()` may set. It does not validate values or authorize the operation.

## Authorize protected actions

Use policies and gates for actions that depend on the current user's permissions. Authentication alone does not establish permission, and validation is not authorization. Policies live in `src/Domain/<Domain>/Policies`. Don't authorize in form requests or data objects.

Prefer the route's `can` middleware: it runs before the data object validates the request.

```php
Route::put('/posts/{post}', [PostsController::class, 'update'])->can('update', 'post');
```

Or authorize in the controller:

```php
public function update(PostData $data, Post $post, UpdatePostAction $updatePost): RedirectResponse
{
    Gate::authorize('update', $post);

    $updatePost->execute($post, $data);

    return redirect()->route('posts.show', $post);
}
```

Public actions intentionally available to everyone do not need a redundant authorization check.

## Bind query parameters

Use Eloquent, the query builder, or explicit bindings instead of interpolating untrusted values into Structured Query Language (SQL). Bindings protect values, not identifiers such as column names or sort directions. Map user-selected identifiers to an allow-list; HTTP query classes do this for filters and sorts ([routing.md](routing.md)).

Incorrect:

```php
DB::select("SELECT * FROM users WHERE name = '{$request->name}'");
```

Correct:

```php
User::where('name', $request->name)->get();
User::whereRaw('LOWER(name) = ?', [$request->string('name')->lower()->toString()])->get();
```

## Escape output in its context

Blade's `{{ }}` syntax HTML-escapes output. Use `{!! !!}` only for content sanitized for the exact HTML context where it renders. Escaping rules differ for HTML, URLs, JavaScript, and Cascading Style Sheets.

Incorrect for untrusted content:

```blade
{!! $user->bio !!}
```

Correct:

```blade
{{ $user->bio }}
```

## Apply cross-site request forgery protection

Include `@csrf` in state-changing Blade forms handled by Laravel's `web` middleware. Routes intentionally excluded from cross-site request forgery (CSRF) verification, such as validated third-party webhooks, need their own authenticity check.

```blade
<form method="POST" action="/posts">
    @csrf
    <input type="text" name="title">
</form>
```

Inertia applications commonly use Axios, which returns the encrypted `XSRF-TOKEN` cookie in the `X-XSRF-TOKEN` header. When you use another HTTP client, confirm equivalent configuration. Do not disable CSRF protection only to fix a token mismatch.

## Rate limit sensitive endpoints

Apply suitable rate limits to login attempts, password recovery, verification messages, and expensive or abuse-prone application programming interface (API) routes. Choose the limiter key deliberately. An Internet Protocol (IP) address alone can unfairly group users behind a shared network. An account identifier alone can enable targeted denial of service.

```php
RateLimiter::for('login', function (Request $request) {
    return Limit::perMinute(5)->by(Str::transliterate(
        Str::lower($request->string('email')).'|'.$request->ip()
    ));
});

Route::post('/login', LoginController::class)->middleware('throttle:login');
```

Rate limiting reduces abuse. It does not replace authentication, authorization, or upstream denial-of-service protection.

## Validate and store uploads safely

Validate the expected content type, the size, and the dimensions where relevant, inside the data object ([validation.md](validation.md)). Laravel's `mimes` rule reads the file contents and guesses a Multipurpose Internet Mail Extensions (MIME) type corresponding to the listed extensions. It does not validate the user-assigned filename extension. The `extensions` rule checks that extension. Do not use it by itself.

```php
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Data;

class AvatarData extends Data
{
    public function __construct(
        public UploadedFile $avatar,
    ) {}

    public static function rules(): array
    {
        return [
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
```

Use Laravel's storage methods to generate a filename, and store untrusted files outside a publicly executable location. Public files can require additional controls, such as image re-encoding, content-disposition headers, and explicit blocking of active formats.

```php
$path = $avatarData->avatar->store('avatars');
```

## Keep secrets out of application code

Do not commit populated environment files or hard-code credentials. Read environment variables in configuration files, then use `config()` in application code so configuration caching works. See the configuration rules for encrypted environment files and external secret stores.

## Audit dependencies

Run `composer audit` regularly and in continuous integration. Review findings for exploitability and update or mitigate affected packages promptly.

```bash
composer audit
```

## Encrypt sensitive attributes when appropriate

Use an `encrypted` cast for sensitive values that must be recoverable, and use `$hidden` to omit them from array and JavaScript Object Notation (JSON) serialization. Hidden attributes remain accessible in PHP, and encryption does not replace access control. You cannot meaningfully query encrypted values. Store them in a `TEXT` or larger column because ciphertext length varies.

```php
class Integration extends Model
{
    protected $hidden = ['api_key', 'api_secret'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
        ];
    }
}
```
