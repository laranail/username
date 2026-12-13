# `laranail::username-history.prune`

Keep-N pruning as a schedulable command.

```bash
php artisan laranail::username-history.prune
php artisan laranail::username-history.prune --keep=3
php artisan laranail::username-history.prune --user=42
php artisan laranail::username-history.prune --model='App\Models\Member'
```

The store already prunes inline on every release, so this is the sweep for history written before the
package, imported data, or a lowered `keep`.

**It never removes a release still inside the reserve window**, whatever `--keep` says: removing one
would hand the handle back early. With `keep=1` and five releases made this morning, a 30-day window
keeps all five until it has passed. With `reserve_days = 0` nothing is reserved and keep-N is exact.

The model is the application's own (`auth.providers.users.model`) unless `--model` says otherwise.

```php
$schedule->command('laranail::username-history.prune')->weekly();
```

---

[← Docs index](../../README.md#documentation)
