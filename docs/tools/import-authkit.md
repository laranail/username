# `laranail::username.import-authkit`

Copies `laranail/authkit`'s username history into this package's tables, so an account keeps its cooldown and its released handles when the authkit adapter is switched on.

```bash
php artisan laranail::username.import-authkit            # dry run: counts, writes nothing
php artisan laranail::username.import-authkit --apply    # writes
```

## What it writes

Per account, through `UsernameHistoryImport` on the shipped store, in one transaction:

- **One release per authkit row**, with authkit's own `released_at`, so reserve windows keep running from when the handle was really released. `set_at` is the previous release's instant; the oldest has none. The origin is `chosen` on every row, as the adapter records authkit changes (authkit's only writer is the holder).
- **A state row, when the account has none**, stamped with when its current handle was chosen, so `changeAllowedAt` carries over. The instant is the account's `username_set_at` when the column holds one, which is what authkit's own cooldown ran from, and otherwise the newest release. An account that never released a handle still keeps its cooldown. An existing state row is never replaced.
- The tenant is stamped by the bound `TenantResolver`, as for any other write.

No handle is invented. The current handle stays in the users table, and the state row holds no skeleton: run `backfill` afterwards to fill it. Nothing is pruned; `prune` applies `keep` afterwards.

## Options

| Option | Does |
|---|---|
| `--apply` | write; without it nothing is written, and the same planning code produces the counts |
| `--model=` | the account model; `auth.providers.users.model` when omitted |
| `--guard=` | the guard authkit keyed accounts under; `laranail.authkit.guard` when omitted |
| `--chunk=500` | accounts read per chunk |
| `--after=` | resume after this account key; a stopped run prints it |
| `--dry-run` | deprecated and the default; accepted so older command lines work, refused together with `--apply` |

`--dry-run` used to be the opt-in and writing the default. A script that ran the bare command and expected it to write now needs `--apply`.

## Report

A table of counts with a denominator, authkit's whole table: matched to accounts in this run, imported (or would import), skipped as already present, skipped for an empty handle, skipped for an unreadable time, and not matched. The matched rows equal imported plus the three skips. Not matched means accounts that no longer exist, or, with `--after`, accounts before the resume point.

## Safe to repeat

A release already archived (same handle, same instant) is skipped, so a rerun, or a resume after a failure, changes nothing it already wrote. authkit's table is only read.

## Exit codes

`0` on success. `1`, with a message, when authkit is not installed, the account model is missing, the bound store has no `UsernameHistoryImport`, the options contradict, authkit's table does not exist, or a write fails (the message then names `--after=` to resume).

---

[← Docs index](../../README.md#documentation)
