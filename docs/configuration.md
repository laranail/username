# Configuration

All keys live under the flat `laranail.username-history.*`; the publishable file is
`config/laranail-username-history.php`.

| Key | Default | Meaning |
|---|---|---|
| `keep` | `10` | Released usernames remembered per account (`LARANAIL_USERNAME_HISTORY_KEEP`). Never prunes one still reserved |
| `reserve_days` | `30` | Days a released handle is refused to every other account; `0` reserves nothing (`LARANAIL_USERNAME_HISTORY_RESERVE_DAYS`) |
| `change_every_days` | `0` | Days between two holder-chosen changes; `0` allows any time (`LARANAIL_USERNAME_HISTORY_CHANGE_EVERY_DAYS`) |
| `table` | `username_histories` | Released-usernames table |
| `states_table` | `username_states` | The per-account state table |
| `connection` | `null` | One connection for both tables, so a change can be one transaction |
| `tenancy.resolver` | `NullTenantResolver::class` | Resolves the tenant stamped on each row; the default stores NULL |
| `tenancy.user_column` | `tenant_id` | Column `UserColumnTenantResolver` reads off the user model |
| `change_required.redirect_route` | `null` | Where [`RequireUsernameChange`](tools/middleware.md) sends a browser; null answers 428 |
| `guard.rollback.guarded` | `true` | Whether a rollback is refused outside the permitted environments |
| `guard.rollback.allowed` | `false` | Permits a destructive rollback (`LARANAIL_USERNAME_HISTORY_ROLLBACK_ALLOWED`) |
| `guard.rollback.environments` | `MigrationGuard::DEFAULT_ENVIRONMENTS` | Environments a rollback is permitted in |
| `guard.migrate.guarded` | `false` | Whether a destructive migrate is refused (`LARANAIL_USERNAME_HISTORY_MIGRATE_GUARDED`) |
| `guard.migrate.allowed` | `false` | Permits it when guarded (`LARANAIL_USERNAME_HISTORY_MIGRATE_ALLOWED`) |
| `guard.migrate.environments` | `MigrationGuard::DEFAULT_ENVIRONMENTS` | Environments a guarded migrate is permitted in |
| `on_store_error` | `'fail'` | `'fail'` = fail closed; `'degrade'` = report and pass |

There is no `model`, `column` or `store` key. The user model is `auth.providers.users.model`, the
column is `usernameColumn()` on the model, and a custom store is bound in a provider: see
[your own store](recipes/custom-store.md).

## The failure policy

When the store errors, [`UsernameNotReserved`](tools/rules.md) **fails closed** by default: handing
out a handle somebody just released because a table was unreachable is the worse error. Set
`on_store_error` to `'degrade'` where availability wins; the exception is then `report()`ed and the
rule passes.

## The two windows

`reserve_days` protects a **released** handle from everyone else. `change_every_days` limits how often
**this account** may choose. They are independent: a deployment can reserve with no cooldown, or the
reverse. The cooldown runs only from a handle the holder **chose**, so a generated signup handle never
delays the first real choice.

---

[← Docs index](../README.md#documentation)
