# Multi-tenancy

The default stores NULL, so a non-tenant application behaves exactly as if `tenant_id` did not exist.

## Single database, a column on the user

```php
// config/laranail-username-history.php
'tenancy' => [
    'resolver'    => Simtabi\Laranail\UsernameHistory\Tenancy\UserColumnTenantResolver::class,
    'user_column' => 'tenant_id',
],
```

## Anything else: a one-class resolver

```php
final class AmbientTenantResolver implements TenantResolver
{
    public function currentTenantId(?Authenticatable $user = null): ?string
    {
        return tenant()?->getTenantKey();   // your tenancy package's own call
    }
}
```

`TenantResolver` takes a nullable user because a registration has none: the resolver must answer from
ambient context there. A resolver that cannot answer returns null, which means "no tenant", so a
misconfigured one fails toward the non-tenant behaviour rather than toward mixing tenants.

## What the tenant does and does not do

The tenant is **stamped on write** and read in exactly two places:

- the reserve window, because `@ama` released in one tenant belongs to a different person than `@ama`
  in another, so a release in one must not block the other;
- `forgetTenant($id)`, a deletion by tenant, which takes a tenant's whole history with it.

Every other query is keyed on the account. The deletion purge and the prune sweep therefore find rows
in any tenancy context, including a console command months later that has none.

```php
app(UsernameHistoryStore::class)->forgetTenant('acme');   // rows removed
```

---

[← Docs index](../../README.md#documentation)
