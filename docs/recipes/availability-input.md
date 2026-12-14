# An availability input

A Blade component, a debounced input that asks the [REST API](../tools/api.md) and shows the answer and alternatives.

```blade
<x-laranail-username::availability name="username" label="Username" :debounce="300" />
```

It needs the API enabled (`LARANAIL_USERNAME_API`) and publishes with `php artisan vendor:publish --tag=laranail::username-views`. Pass `url="/your/endpoint"` to use another endpoint, or `url=""` for a plain input with no script. The status text is translatable (`laranail/username::messages.available`, `not_available`, `try`).

## Livewire and Filament

There is no Livewire or Filament component: both are a few lines over `UsernameManager::check()`.

```php
// Livewire: a property with a real-time rule
#[Validate] public string $username = '';
public function updatedUsername(): void
{
    $this->resetErrorBag();
    foreach (app(UsernameManager::class)->check($this->username, auth()->user(), suggest: 3)->violations as $v) {
        $this->addError('username', __('laranail/username::policy.' . $v->code));
    }
}
```

In Filament, use `TextInput::make('username')->live(onBlur: true)->rule(new UsernameMatchesProfile(auth()->user()))`.

---

[← Docs index](../../README.md#documentation)
