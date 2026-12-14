# Reserved-name claims and deletion holds

Two ways to make the reserve fit your business: let a vetted account hold a reserved name, and keep a deleted account's handles reserved for a while.

## Claims

A reserved word (`admin`, `support`, a brand) is refused to everyone. A claim lets one account hold one such name; it lifts the `reserved_word` violation for that account only and nothing else, so a name another account holds stays taken.

```bash
php artisan laranail::username.claim acme 42 --reason="verified owner"
php artisan laranail::username.claim acme 42 --revoke
```

From code: `app(UsernameManager::class)->claims()->grant($user, 'acme', 'verified owner')`. Claims live in `username_claims` (`claims_table`), unique per account and name, and are bound through the `UsernameClaims` contract.

## Holding handles after deletion

```php
'hold_after_delete_days' => 60, // null (the default) purges at once
```

When set, deleting an account (force delete included) keeps its current and past handles reserved for that many days instead of purging them, so a deleted account's name cannot be taken the next minute to impersonate it. `laranail::username.prune` sweeps expired holds. To free one early, `php artisan laranail::username.release <handle>`.

---

[← Docs index](../../README.md#documentation)
