# Availability

Whether a handle is free for an account right now.

```php
$check = app(UsernameManager::class)->check('Kofi.Mensah', $user);

$check->normalised;     // 'kofi.mensah'
$check->violations;     // list<Violation>, from the profile's policies
$check->availability;   // Availability::Available | Taken | Reserved
$check->passes();       // no violations and available
```

| Result | Meaning |
|---|---|
| `Taken` | a live account holds it, compared without regard to case. A soft-deleted account keeps its handle |
| `Reserved` | another account released it inside the reserve window |
| `Available` | neither |

The asking account is never counted against itself: its own current handle reads as available to it,
and so does one it released.

## Which models

`laranail.username.models` lists the models whose handles must be unique together; empty means the
framework's own user model. Each uses `HasUsername` and implements `UsernameHolder`. The comparison is
`lower(column) = ?` with the column quoted by the connection's grammar and the candidate bound, and it
runs through each model's own query, so the application's global scopes (tenancy included) apply.

## Taken is not a substitute for a unique index

Availability is a read; two requests can both see a handle free. Keep the database's unique index on
the column. A race that gets past the check ends in a constraint violation, which is the database's
job to refuse.

## Rules

```php
use Simtabi\Laranail\Username\Rules\UsernameIsAvailable;

'username' => ['required', new UsernameMatchesProfile($manager), new UsernameIsAvailable($availability, $user)],
```

`UsernameIsAvailable` says **"not available"** for taken and reserved alike, and never which account.
`UsernameNotReserved` (reserve window only) and `UsernameChangeAllowed` (cooldown) are the narrower
rules from the history side; see [The rules](rules.md).

## Your own implementation

Bind `Availability\UsernameAvailability` to check another source (a directory, a reserved-handle
service). `singletonIf` is used, so yours wins whatever the provider order.

---

[← Docs index](../../README.md#documentation)
