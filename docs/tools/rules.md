# The rules

Two validation rules. Both take the account **explicitly**: neither resolves `Auth::user()`.

## `UsernameNotReserved`

Refuses a username another account released inside the reserve window.

```php
new UsernameNotReserved;              // registration: nobody has a handle to take back
new UsernameNotReserved($user);      // profile form: the account's own earlier handles are allowed
new UsernameNotReserved($user, 'That name is taken for now.');   // your own message
```

Why not resolve the signed-in user: an administrator creating somebody else's account is signed in
too, and resolving them would quietly exempt the administrator's own old handles from the window.

It does not say which account released the handle: the message is not an oracle for who used to be
who. A store failure **fails closed** (`on_store_error`). A blank value passes, so `required` stays
the one place that decides presence.

## `UsernameChangeAllowed`

Refuses a change made sooner than `change_every_days` allows.

```php
new UsernameChangeAllowed($user);
```

A value equal to the account's current username passes, ignoring case: a form re-submitted unchanged
is not a change. The message carries the date (`can be changed again in 5 days`).

## With `laranail/validation`

When that package is installed, its `username()` builder gains both, registered by this package only
when the class exists. The validator never knows this package exists.

```php
FluentRule::username()->required()->notReserved($user)->changeable($user);
```

Neither rule checks format or uniqueness: the builder's own length, separator and reserved-name rules
and `Rule::unique` do that.

---

[← Docs index](../../README.md#documentation)
