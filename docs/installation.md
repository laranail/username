# Installation

The package installs from the laranail VCS repositories and ships two migrations.

## Requirements

| Dimension | Supported |
|---|---|
| PHP | `^8.4.1 \|\| ^8.5` |
| Laravel | `^13.0` |
| `laranail/package-tools` | `^0.1.18` (the shared migration guard) |
| Database | sqlite, mysql, pgsql |

The schema uses no driver-specific column type or index feature: `morphs`, two `string` indexes, one
composite unique and `timestamps`, all portable. The user side is a morph on an unsigned big integer
key, so an application whose users have uuid or ulid keys needs its own migration (see
[your own store](recipes/custom-store.md)).

The logic suite runs on sqlite. The **schema** is proved separately: a `migrations` job runs every
migration up and down against MySQL 8.4 and PostgreSQL 17 and asserts the live PDO driver matches
what it was told to use, so a leg whose configuration never reached PHP fails instead of silently
re-running the sqlite suite. The one-state-row-per-account index is asserted on each driver, because
MySQL's `ON DUPLICATE KEY UPDATE` ignores the columns an upsert names and a wrong index would
duplicate rows there silently.

## Install

laranail packages resolve through git VCS repositories, not Packagist. Add the transitive closure to
your root `composer.json`:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/laranail/username-history" },
        { "type": "vcs", "url": "https://github.com/laranail/package-tools" },
        { "type": "vcs", "url": "https://github.com/laranail/console" }
    ]
}
```

```bash
composer require laranail/username-history
php artisan migrate
```

The migrations create `username_histories` and `username_states` (names and connection are
configurable). Each creates its table only when it is missing, so running them against a database
that already has one is safe. Nothing is added to your `users` table.

`migrate:rollback` is refused outside development, because it drops every released username and
therefore every reserved handle: see [rollback](tools/rollback.md).

Publish the config when defaults need changing:

```bash
php artisan vendor:publish --tag=laranail::username-history-config
```

---

[← Docs index](../README.md#documentation)
