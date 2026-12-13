# Registration and the profile form

Where each rule and call goes in the two forms that touch a username.

## Registration

```php
$validated = $request->validate([
    'username' => ['required', 'string', 'unique:users,username', new UsernameNotReserved],
]);

$user = User::make(['email' => $validated['email'], 'username' => $validated['username']]);
$user->save();     // the model's created hook stamps when and how it was set
```

When the application derives the handle itself, say so, so `hasChosenUsername()` means something and no
cooldown delays the first real choice:

```php
User::make([...])->withUsernameOrigin(UsernameOrigin::Generated)->save();
```

## The profile form

```php
$validated = $request->validate([
    'username' => [
        'required', 'string',
        Rule::unique('users', 'username')->ignore($user->id),
        new UsernameNotReserved($user),
        new UsernameChangeAllowed($user),
    ],
]);

$user->changeUsername($validated['username']);
```

The rules put the reason beside the field. `changeUsername()` repeats both checks, because a call that
does not come from a form still has to be safe, and writes the column and the history in one
transaction. Catch `UsernameChangeRefused` only where a request can reach it without validating first
(a race between the form and the submit).

## Ordering

Validate, then change. Recording before acceptance would release a handle that never changed.

---

[← Docs index](../../README.md#documentation)
