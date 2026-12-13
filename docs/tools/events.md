# Events and hooks

Everything the package reacts to, and the one thing it announces.

## What it hooks

| Hook | Where | Does |
|---|---|---|
| `created` | the model | stamps when and how the first username was set |
| `updated` | the model | releases the old handle, stamps the new one, announces it |
| `deleted` | the model | on a **force** delete, purges the archive and the state row |
| validation | the rules and the `laranail/validation` macros | refuses a reserved handle, a change made too soon |
| middleware | `RequireUsernameChange` | holds a flagged account at the rename form |

## The other two events

| Event | Fields | When |
|---|---|---|
| `UsernameChangeRequired` | `userType`, `userId` | `requireUsernameChange()` newly flags an account; after commit; never says why |
| `UsernameGenerated` | `profile`, `style` | a handle was generated; carries no handle |

## `UsernameChanged`

```php
final readonly class UsernameChanged implements ShouldDispatchAfterCommit
{
    public string $userType;   // model class
    public string $userId;
    public string $origin;     // chosen | generated | admin
    public string $changedAt;  // ISO 8601
}
```

It carries **neither the account nor the handles**: a listener that logged old and new values would
rebuild, in the application's own log, the record this package keeps in one bounded place with a
reserve window on it. A listener loads what it needs:

```php
Event::listen(UsernameChanged::class, function (UsernameChanged $event): void {
    $user = $event->userType::find($event->userId);
    $old  = $user?->previousUsernames(1)[0]->username ?? null;   // only where your policy allows it
    // invalidate a cache, notify the holder, rewrite a slug...
});
```

It is dispatched **after commit**, so a queued listener never runs before the change it reports is
visible, whatever transaction the change was written in. A change of case alone, and the first
username, announce nothing.

---

[← Docs index](../../README.md#documentation)
