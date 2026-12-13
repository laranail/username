# Using it with laranail/authkit

`laranail/authkit` keeps its own username history today, behind `UsernameHistoryInterface`, in its own
table. This package covers the same ground as a standalone, store-backed package, the way
`laranail/password-history` does for passwords, and it can sit behind that interface.

## The two are not the same shape, so read this before switching

| | authkit's own | this package |
|---|---|---|
| Account key | a digest of guard and identifier | a morph (`user_type`, `user_id`) |
| Cooldown reads | `users.username_set_at` | the state row's `set_at` |
| Reserve window | `usernames.reserve_days` | `reserve_days` |
| Origin of a handle | not kept | `chosen`, `generated`, `admin` |
| Forced rename | not kept | `requireUsernameChange()` |
| Tenancy | none | `tenant_id`, window scoped by it |
| Event | `UsernameChanged` (ids only) | `UsernameChanged` (ids and origin) |

The two events share a short name and live in different namespaces. Listen to one, not both.

## How the interface maps

```php
final readonly class UsernameHistory implements UsernameHistoryInterface
{
    public function __construct(private UsernameHistoryStore $releases, private UsernameStateStore $state) {}

    public function rule(Authenticatable $user): ?ValidationRule { return new UsernameNotReserved($user); }
    public function heldByAnother(string $u, Authenticatable $user): bool { return $this->releases->heldByAnother($u, $user); }
    public function remember(Authenticatable $user, string $u): void { $this->state->usernameChanged($user, $u); }
    public function changedAt(Authenticatable $user): ?array { return array_map(fn ($r) => $r->releasedAt, $this->releases->releases($user, 100)); }
    public function changeAllowedAt(Authenticatable $user): ?CarbonImmutable { return $this->state->snapshot($user)->changeAllowedAt; }
    public function forget(Authenticatable $user): void { $this->releases->forget($user); $this->state->forgetState($user); }
}
```

That adapter is **a sketch, not shipped**: authkit's actions call `remember()` before the column
changes and inside their own transaction, which suits `usernameChanged()`, but the cooldown there is
read from `username_set_at`, so moving it is a decision for authkit's next release, and so is moving
existing rows. This package changes nothing in authkit, and an application not using authkit needs
none of this.

---

[← Docs index](../../README.md#documentation)
