# Artisan commands

Every command is named `laranail::username.<command>`.

| Command | Does |
|---|---|
| `prune` | keep-N history sweep and expired deletion holds, see [prune](prune.md) |
| `check {username} {--profile=} {--suggest=}` | prints the stored form, availability, violations and alternatives; exits non-zero when it fails |
| `backfill {--model=} {--origin=generated} {--dry-run}` | gives accounts that predate the package a state row, and fills missing skeletons |
| `import-authkit {--apply} {--model=} {--guard=} {--chunk=} {--after=}` | copies `laranail/authkit`'s history and cooldowns in; a dry run unless `--apply`, see [import-authkit](import-authkit.md) |
| `claim {username} {user} {--model=} {--reason=} {--revoke}` | approves or revokes a [claim](claims-and-holds.md) |
| `release {username} {--force}` | frees a reserved handle ahead of its window |

`backfill` and `import-authkit` are safe to repeat and have a dry run (for `import-authkit` it is the default). Backfill records the existing username as `generated` by default, so no account starts a cooldown it never chose, and uses `created_at` as when it was set. `import-authkit` recomputes authkit's account key with authkit's own `AccountKey`, reads its table and leaves it unchanged; rows of accounts that no longer exist are counted and left behind. Run it before turning the adapter on.

---

[← Docs index](../../README.md#documentation)
