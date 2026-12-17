# Blade view best practices

## Prepare view data with view models

Use a view model (`spatie/laravel-view-models`) when:

- the controller must prepare data for the view beyond the main model, such as select options, lists filtered by user, or derived data;
- the same data serves more than one context, such as `create` and `edit`, or the admin and portal versions of a form;
- a form saves over AJAX and needs the refreshed data back as JSON.

How:

- Extend `Spatie\ViewModels\ViewModel`, place the class in `src/App/<Application>/<Module>/ViewModels`, and use the `ViewModel` suffix.
- A view model has one responsibility: give the view the right data. Queries go through the domain's query builders or an HTTP query class, and business rules go through actions.
- Pass every dependency explicitly through the constructor: the user, an optional model, route parameters.
- Public methods and properties are exposed to the view automatically. Hide one with `protected $ignore = ['methodName'];`.
- Pass the view model straight to `view()` (it is `Arrayable`), or return it from the controller to respond with JSON (it is `Responsable`).
- A resource maps one model one-to-one. A view model provides whatever the view needs. You can combine them.

```php
namespace App\Admin\Posts\ViewModels;

use Domain\Blog\Models\Category;
use Domain\Blog\Models\Post;
use Domain\Users\Models\User;
use Illuminate\Support\Collection;
use Spatie\ViewModels\ViewModel;

class PostFormViewModel extends ViewModel
{
    public function __construct(
        private User $user,
        private ?Post $post = null,
    ) {}

    public function post(): Post
    {
        return $this->post ?? new Post();
    }

    public function categories(): Collection
    {
        return Category::query()->allowedForUser($this->user)->get();
    }
}
```

```php
class PostsController
{
    public function create(): View
    {
        return view('blog.form', new PostFormViewModel(auth()->user()));
    }

    public function edit(Post $post): View
    {
        return view('blog.form', new PostFormViewModel(auth()->user(), $post));
    }

    public function update(PostData $data, Post $post, UpdatePostAction $updatePost): PostFormViewModel
    {
        $updatePost->execute($post, $data);

        return new PostFormViewModel(auth()->user(), $post); // JSON for the AJAX form
    }
}
```

```blade
<input name="title" value="{{ $post->title }}">

<select name="category_id">
    @foreach ($categories as $category)
        <option value="{{ $category->id }}">{{ $category->name }}</option>
    @endforeach
</select>
```

Combined with a resource:

```php
public function values(): array
{
    return PostResource::make($this->post ?? new Post())->resolve();
}
```

Incorrect:

```php
// The same preparation duplicated in create and edit (and in every new form)
class PostsController
{
    public function create() { return view('blog.form', ['categories' => Category::allowedForUser(auth()->user())->get()]); }
    public function edit(Post $post) { return view('blog.form', ['post' => $post, 'categories' => Category::allowedForUser(auth()->user())->get()]); }
}

// The model as a data provider for the view
class Post extends Model
{
    public static function allowedCategories(): Collection { /* ... */ }
}
```

## Don't use view composers

View composers bind data through global state: the controller doesn't show which variables the view receives, and in a large codebase nobody can keep those bindings in their head. Pass a view model explicitly instead.

Incorrect:

```php
View::composer('blog.form', fn ($view) => $view->with('categories', Category::all()));
```

## Keep queries out of Blade templates

Templates receive prepared data and never query the database. Prepare it in the controller, a view model, or an HTTP query class ([db-performance.md](db-performance.md)).
