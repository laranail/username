# Alerts

Telling the account holder their username changed, or must.

```php
// config/laranail-username.php
'alerts' => [
    'enabled'  => true,                      // or LARANAIL_USERNAME_ALERTS=true
    'channels' => ['mail', 'database'],
    'origins'  => ['chosen', 'admin'],
],
```

Off by default: a package does not send mail unasked.

| Alert | When | Says |
|---|---|---|
| `UsernameChangedNotification` | after a change whose origin is in `origins` | the old and the new handle, and what to do if it was not them |
| `UsernameChangeRequiredNotification` | when `requireUsernameChange()` flags an account | that a new username is needed, **never the reason** |

The recipient is the only account entitled to see both handles, which is why this notification may
carry them while the event may not. An **admin** rename is the one a holder most needs to hear about,
which is why `admin` is in the default `origins`.

## How it is delivered

The events carry ids, so the listener loads the account and reads the current handle from the column
and the previous one from the newest history row. It is queued, after commit. An account that has
gone, or has no notifications, is skipped.

A delivery failure is **reported and dropped**, not thrown: on a `sync` queue an exception would
otherwise surface from `changeUsername()` after the change had committed. Check your exception
reporter if alerts go missing.

The `database` channel needs your application's `notifications` table. The shipped notifications are
ordinary classes, so you can replace or extend them, or ignore this and listen to the events yourself.

---

[← Docs index](../../README.md#documentation)
