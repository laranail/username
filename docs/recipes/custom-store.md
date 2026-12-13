# Your own store

An application with an existing table, a different schema or an external identity service implements
the two contracts instead of adopting the shipped models.

```php
final class IdentityServiceStore implements UsernameHistoryStore, UsernameStateStore
{
    // releases, record, prune, forget, heldByAnother  +  snapshot, usernameChanged,
    // requireChange, clearChangeRequirement, forgetState
}
```

```php
// AppServiceProvider::register()
$this->app->singleton(UsernameHistoryStore::class, IdentityServiceStore::class);
```

The package binds with `singletonIf`, so yours wins regardless of provider order. The state contract
resolves to the object bound for the archive when it implements both; bind `UsernameStateStore`
separately when it does not.

## What a store owes

- **Compare what you are given.** Values arrive normalised; do not apply a looser comparison.
- **Honour the window in `prune()`.** Never remove a release the reserve window still holds.
- **`heldByAnother` excludes the account itself**, and answers for a null account (a registration).
- **`usernameChanged()` is atomic**: the release and the new state in one transaction.
- **Fail loudly.** A store that errors makes [`UsernameNotReserved`](../tools/rules.md) fail closed by
  default, which is the behaviour you want while it is down.

## Uuid or ulid keys

The shipped migrations use `morphs('user')`, an unsigned big integer `user_id`. For uuid or ulid user
keys, publish the migrations and change both to `uuidMorphs('user')` or `ulidMorphs('user')`:

```bash
php artisan vendor:publish --tag=laranail::username-history-migrations
```

---

[← Docs index](../../README.md#documentation)
