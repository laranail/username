# The store contract

`Contracts\UsernameHistoryStore` and `Contracts\UsernameStateStore` are the seams every component
speaks.

```php
interface UsernameHistoryStore
{
    /** @return list<UsernameRelease> newest first, at most $limit */
    public function releases(Authenticatable $user, int $limit): array;
    public function record(Authenticatable $user, string $username): void;
    public function prune(Authenticatable $user, int $keep): int;
    public function forget(Authenticatable $user): int;
    public function heldByAnother(string $username, ?Authenticatable $user = null): bool;
}

interface UsernameStateStore
{
    public function snapshot(Authenticatable $user): UsernameSnapshot;
    public function usernameChanged(Authenticatable $user, ?string $outgoing, UsernameOrigin $origin = UsernameOrigin::Chosen, ?CarbonImmutable $at = null): void;
    public function requireChange(Authenticatable $user, string $reason): bool;
    public function clearChangeRequirement(Authenticatable $user): void;
    public function forgetState(Authenticatable $user): int;
}
```

The state contract's purge is `forgetState` and the archive's is `forget`, so one class can implement
both without a name that means two things.

Values are kept in clear and compared as `Username::normalise()` makes them (trimmed, lower-cased,
multibyte-safe). A store must compare what it is given and not apply a looser rule, or the reserve
window and the case-only check disagree.

## What the default does

`EloquentUsernameHistoryStore` persists to the shipped morph models and implements both contracts and
the `UsernameHistoryTenancy` capability. It:

- prunes inline on `record()`, so an application that never schedules the sweep still gets the bound,
  and never removes a release inside the reserve window;
- ignores a second release of the same handle in a row (a double submit);
- writes the archive row and the state row in **one transaction** from `usernameChanged()`;
- upserts the state row against `unique(user_type, user_id)` rather than checking first.

## `heldByAnother`

Whether an account **other than** `$user` released this handle inside `reserve_days`, within the
asker's tenant. `$user` is null for a registration. False when the window is zero and false for a
handle `$user` released itself.

## Tenancy

`UsernameHistoryTenancy::forgetTenant(string $tenantId)` deletes a tenant's whole history and nobody
else's. It is a capability discovered with `instanceof`, so a store without tenancy keeps working.

---

[← Docs index](../../README.md#documentation)
