# Forcing a rename

An administrator, or a rule, flags an account whose handle has to change: an impersonation report, a
newly reserved word, a policy.

```php
if ($user->requireUsernameChange('matches a reserved word')) {
    // true: flagged now. false: it was already flagged, so notify nobody twice.
    Notification::send($user, new ChooseNewUsername);
}
```

Hold the account at the form:

```php
Route::middleware(['auth', RequireUsernameChange::class])->group(...);
```

```php
// config/laranail-username-history.php
'change_required' => ['redirect_route' => 'account.username'],
```

The flag clears when the username changes, so there is nothing to clean up on the success path. An
administrator who renames the account directly skips the cooldown and the reserve window, and starts
no cooldown for the holder:

```php
$user->changeUsername('user-4821', UsernameOrigin::Admin);
```

The reason is kept (`usernameSnapshot()->changeRequiredReason`) so a support agent can read why
without asking.

[Username state](../tools/username-state.md) · [Middleware](../tools/middleware.md)

---

[← Docs index](../../README.md#documentation)
