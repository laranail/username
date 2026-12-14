# Signing in by username

`LoginByUsername` is a callback for Laravel Fortify's `authenticateUsing`: it matches the account's **current** username (or, optionally, its email), and never a released handle.

```php
use Laravel\Fortify\Fortify;
use Simtabi\Laranail\Username\Auth\LoginByUsername;

Fortify::authenticateUsing(app(LoginByUsername::class)->for(User::class, field: 'login'));
```

`for(model, field, password, allowEmail)` reads the request fields (`username` and `password` by default); `allowEmail: false` turns the email path off. A password check runs against a decoy hash when the account does not exist, so a missing account and a wrong password take the same time. Without Fortify, call `attempt($model, $identifier, $password)` yourself; it returns the account or `null`.

---

[← Docs index](../../README.md#documentation)
