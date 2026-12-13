# Rollback

This package's `down()` methods refuse to run outside the environments that rebuild their schema as
part of normal work.

## Why

`php artisan migrate:rollback` is one keystroke from `php artisan migrate`, and these migrations drop
every released username and every forced-change flag. The schema comes back on the next migrate; the
rows do not. Every reserved handle becomes available to anyone again, and an account flagged for a
rename silently stops being asked to change it. Nothing in the framework asks whether that was
intended.

## What happens

Outside those environments a rollback throws `MigrationRefused` before anything is dropped. The
refusal names the migration, the environment, what would be lost and how to allow it:

> `laranail/username-history refuses to <migration> during a rollback in the "production"
> environment: this drops the username state, including every forced-change flag and cooldown, and
> the rows do not come back with the schema. Run it in local/localhost/dev/..., or set
> laranail.username-history.guard.rollback.allowed (LARANAIL_USERNAME_HISTORY_ROLLBACK_ALLOWED=true)
> if it really is intended. Take a backup first.`

The permitted environments are `MigrationGuard::DEFAULT_ENVIRONMENTS` in `laranail/package-tools`:
local machines, automated tests and throwaway environments. **`staging`, `uat`, `qa` and `demo` are
never on it by default**: they are shared and often hold data nobody can rebuild.

Both migrations carry `#[Destructive]` naming what they drop, and the package registers one
`GuardMigrations` listener on the migrator's own `MigrationStarted` event, so the refusal does not
depend on a line a future migration could forget.

## Allowing it

```dotenv
LARANAIL_USERNAME_HISTORY_ROLLBACK_ALLOWED=true
```

The value is read with `config()`, never `env()`, so `config:cache` cannot shut the hatch. A destructive
**migrate** is not guarded by default; `guard.migrate.guarded` turns that on.

---

[← Docs index](../../README.md#documentation)
