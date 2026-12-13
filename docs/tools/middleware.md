# `RequireUsernameChange`

Holds an account whose rename has been forced at the form that satisfies it, the way a forced password
change is held at the password form.

```php
use Simtabi\Laranail\UsernameHistory\Http\Middleware\RequireUsernameChange;

Route::middleware(['auth', RequireUsernameChange::class])->group(function (): void {
    Route::get('/dashboard', ...);
    Route::get('/account/username', ...)->name('account.username');
    Route::post('/account/username', ...)->name('account.username.update');
});
```

```php
// config/laranail-username-history.php
'change_required' => ['redirect_route' => 'account.username'],
```

| Request | Account flagged | Result |
|---|---|---|
| any | no, or a guest | passes |
| browser | yes | redirected to the route; the route and `<route>.*` pass |
| JSON | yes | `428 Precondition Required` with the reason |
| any | yes, no route configured | `428` |

The route is let through together with its `.*` children so the form and its submission are both
reachable; name the update route `account.username.update`. A guest passes, because whether to be
signed in is another middleware's question.

---

[← Docs index](../../README.md#documentation)
