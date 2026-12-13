# Username state

The per-account facts, in one value that is never null.

```php
$snapshot = $user->usernameSnapshot();   // UsernameSnapshot

$snapshot->setAt;                 // when the CURRENT username was set; null = unknown
$snapshot->origin;                // UsernameOrigin::Chosen | Generated | Admin; null = unknown
$snapshot->chosen();              // bool, never null
$snapshot->changeRequired();      // bool: a rename is forced and not yet done
$snapshot->changeRequiredReason;  // why, kept rather than announced and thrown away
$snapshot->changeAllowedAt;       // earliest moment the holder may choose again, or null
$snapshot->coolingDown();         // changeAllowedAt !== null
$snapshot->known();               // anything is known at all
```

An account with no state row gets `UsernameSnapshot::empty()`, so no caller writes `?->` and no accessor
answers "I do not know whether this is installed".

## Origin

| Origin | Meaning | Cooldown |
|---|---|---|
| `Chosen` | The holder chose it | starts one |
| `Generated` | The system made it: from an email, a provider profile, a sequence | none |
| `Admin` | Someone with authority set it | none |

Set it for an ordinary save with `withUsernameOrigin()`, or through `changeUsername()`'s second
argument. The origin applies to **one** save and does not leak into the next.

```php
User::make(['username' => 'user8841'])->withUsernameOrigin(UsernameOrigin::Generated)->save();
```

## The cooldown

`change_every_days` counts from `setAt`, and only when the origin is `Chosen`: a handle the system or an
administrator picked leaves the holder free to choose theirs straight away. `changeUsername()` throws
`UsernameChangeRefused::tooSoon()`, and [`UsernameChangeAllowed`](rules.md) reports it beside the field.

## A forced change

```php
$user->requireUsernameChange('reserved word');   // true once; false if already flagged
$user->usernameChangeRequired();                 // true
$user->clearUsernameChangeRequirement();
```

A change of username clears the flag by itself. [`RequireUsernameChange`](middleware.md) holds a
flagged account at the form that satisfies it. Flagging works on an account that has no state row yet,
which is why the state is a table of its own.

## The index

`unique(user_type, user_id)` is the cardinality: one row per account. `tenant_id` is deliberately not in
it, and a test pins the index on every driver: see [architecture](../architecture.md).

---

[← Docs index](../../README.md#documentation)
