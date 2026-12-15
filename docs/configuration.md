# Configuration

All keys live under the flat `laranail.username.*`; the publishable file is
`config/laranail-username.php`.

| Key | Default | Meaning |
|---|---|---|
| `keep` | `10` | Released usernames remembered per account (`LARANAIL_USERNAME_KEEP`). Never prunes one still reserved |
| `reserve_days` | `30` | Days a released handle is refused to every other account; `0` reserves nothing (`LARANAIL_USERNAME_RESERVE_DAYS`) |
| `change_every_days` | `0` | Days between two holder-chosen changes; `0` allows any time (`LARANAIL_USERNAME_CHANGE_EVERY_DAYS`) |
| `table` | `username_histories` | Released-usernames table |
| `states_table` | `username_states` | The per-account state table |
| `connection` | `null` | One connection for both tables, so a change can be one transaction |
| `tenancy.resolver` | `NullTenantResolver::class` | Resolves the tenant stamped on each row; the default stores NULL |
| `tenancy.user_column` | `tenant_id` | Column `UserColumnTenantResolver` reads off the user model |
| `change_required.redirect_route` | `null` | Where [`RequireUsernameChange`](tools/middleware.md) sends a browser; null answers 428 |
| `guard.rollback.guarded` | `true` | Whether a rollback is refused outside the permitted environments |
| `guard.rollback.allowed` | `false` | Permits a destructive rollback (`LARANAIL_USERNAME_ROLLBACK_ALLOWED`) |
| `guard.rollback.environments` | `MigrationGuard::DEFAULT_ENVIRONMENTS` | Environments a rollback is permitted in |
| `guard.migrate.guarded` | `false` | Whether a destructive migrate is refused (`LARANAIL_USERNAME_MIGRATE_GUARDED`) |
| `guard.migrate.allowed` | `false` | Permits it when guarded (`LARANAIL_USERNAME_MIGRATE_ALLOWED`) |
| `guard.migrate.environments` | `MigrationGuard::DEFAULT_ENVIRONMENTS` | Environments a guarded migrate is permitted in |
| `on_store_error` | `'fail'` | `'fail'` = fail closed; `'degrade'` = report and pass |
| `authkit.adapter` | `false` | `true` answers `laranail/authkit`'s username history from this package (env `LARANAIL_USERNAME_AUTHKIT`); see [the authkit recipe](recipes/authkit.md) |
| `models` | `[]` | Models whose handles must be unique together ([availability](tools/availability.md)); empty means the framework's user model |
| `default_profile` | `'default'` | The profile a model uses unless it overrides `usernameProfile()` |
| `profiles.<name>.length` | `[3, 30]` | Minimum and maximum characters |
| `profiles.<name>.separators` | `'._-'` | Characters allowed between letters and digits; `''` allows none |
| `profiles.<name>.lowercase` | `true` | Store the handle lowercased |
| `profiles.<name>.start_with_letter` | `true` | Must open with a letter |
| `profiles.<name>.allow_numeric_only` | `false` | Allow `12345` |
| `profiles.<name>.unicode` | `false` | Letters from any script; off is ASCII only |
| `profiles.<name>.reserve_names` | `true` | Refuse the `reserved` names |
| `profiles.<name>.reserved` | `[]` | Extra whole names refused by this profile |
| `profiles.<name>.blocked_terms` | `[]` | Terms refused anywhere inside a handle |
| `profiles.<name>.forbidden_patterns` | `[]` | Regular expressions that refuse a match |
| `profiles.<name>.style`, `.separator` | `'name'`, `'.'` | Generation style and its word separator ([generation](tools/generation.md)) |
| `reserved.use_validation_list` | `true` | Also refuse `laranail/validation`'s reserved list when installed |
| `reserved.names` | about 29 names | `admin`, `support`, `root`, and so on |
| `generation.max_attempts` | `25` | Candidates tried before `UsernameGenerationFailed` |
| `generation.on_create` | `false` | Generate a handle when an account is created without one |
| `alerts.enabled` | `false` | Send [alerts](tools/alerts.md) (`LARANAIL_USERNAME_ALERTS`) |
| `alerts.channels` | `['mail', 'database']` | Notification channels |
| `alerts.origins` | `['chosen', 'admin']` | Which changes alert the holder |
| `hold_after_delete_days` | `null` | Days a deleted account's handles stay reserved; `null` purges at once, see [claims and holds](tools/claims-and-holds.md) |
| `claims_table` | `'username_claims'` | Table of approved claims on reserved names |
| `confusables.enabled` | `true` | Treat a lookalike of a held or reserved handle as taken or reserved, see [lookalikes](tools/confusables.md) |
| `reserved.routes` | `true` | Also reserve the first segment of every route the application registers |
| `reserved.routes_except` | `[]` | Route segments to leave out of that reserve |
| `api.limits` | `per_ip 20, per_account 60, global null` | Per-minute budgets of the `laranail-username` limiter |
| `api.min_response_ms` | `0` | Pad each availability answer to this many milliseconds (at most 5000), to blunt timing probes |
| `api.guest_rules` | `[]` | Extra validation rules for the guest routes, keyed by field, e.g. `['captcha' => ['laranail_captcha']]` ([API](tools/api.md#putting-a-challenge-in-front-of-the-guest-routes)) |
| `api.enabled` | `false` | Register the [REST API](tools/api.md) (`LARANAIL_USERNAME_API`) |
| `api.prefix` | `'api/username'` | URL prefix |
| `api.guest_middleware`, `api.middleware` | `['api','throttle:laranail-username']`, `['api','auth']` | Middleware of the guest and the account routes |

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
