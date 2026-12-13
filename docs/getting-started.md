# Getting started

One trait, and every change to a username is tracked from then on.

> The package does more than track: policies, generation, availability, hooks, alerts and an API.
> This page covers the trait; start with [Policies and the builder](tools/policies-and-builder.md)
> for the rest.

## 1. The trait

```php
use Simtabi\Laranail\Username\Concerns\HasUsername;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

class User extends Authenticatable implements UsernameHolder
{
    use HasUsername;
}
```

The column is `username`. A model that calls it something else says so by overriding one method; there
is no config key restating it:

```php
public function usernameColumn(): string
{
    return 'handle';
}
```

## 2. What is tracked without another line

- **Creating an account with a username** stamps when and how it was set. Nothing is released: there
  was no earlier handle.
- **Saving a different username** releases the old handle into the archive, carrying the `set_at` and
  `origin` of the handle it was, stamps the new ones, clears a forced-change flag, prunes to keep-N
  and dispatches [`UsernameChanged`](tools/events.md) once the transaction has committed.
- **A change of case or surrounding space** (`Ama` to `ama`) is the same handle: nothing is released.
- **Force-deleting the account** removes its archive and its state row. A soft delete keeps both.

A query-builder update (`User::where(...)->update(...)`) fires no model event and is therefore not
seen. Use `changeUsername()`.

## 3. Change a username: `changeUsername()`

```php
use Simtabi\Laranail\Username\Exceptions\UsernameChangeRefused;
use Simtabi\Laranail\Username\Support\UsernameOrigin;

try {
    $user->changeUsername($validated['username']);
} catch (UsernameChangeRefused $refused) {
    // $refused->allowedAt        when the cooldown stopped it
    // $refused->reservedUsername when another account released the handle recently
}

$user->changeUsername('acme-support', UsernameOrigin::Admin);   // a moderation rename
```

It refuses a change the cooldown or the reserve window forbids, then writes the column and the history
in **one transaction**, so a failed history write leaves the old username in place. An `Admin` origin
skips both checks, because a moderation rename is not the holder choosing, and it starts no cooldown.

## 4. Validate on the way in

```php
use Simtabi\Laranail\Username\Rules\UsernameChangeAllowed;
use Simtabi\Laranail\Username\Rules\UsernameNotReserved;

// Registration: nobody has an earlier handle to take back.
'username' => ['required', 'unique:users', new UsernameNotReserved],

// The profile form: the account's own earlier handles are allowed back.
'username' => ['required', 'unique:users,username,' . $user->id, new UsernameNotReserved($user), new UsernameChangeAllowed($user)],
```

Pass the account; the rule never resolves `Auth::user()`. See [the rules](tools/rules.md).

## 5. Read it back

```php
$user->previousUsernames(5);        // list<UsernameRelease>, newest first
$user->usernameChangedAt(5);        // list<CarbonImmutable>
$user->usernameSetAt();             // when the current one was set
$user->hasChosenUsername();         // chosen, or generated / assigned
$user->usernameChangeAllowedAt();   // null when they may change now
$user->hasHeldUsername('ama');      // current or released, any case
```

The same facts as relations: [relationships](tools/relationships.md).

---

[← Docs index](../README.md#documentation)
