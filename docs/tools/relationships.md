# Relationships

The same facts as Eloquent relations, so they eager-load and compose with the rest of a query.

```php
$user->usernameHistory;      // MorphMany<UsernameHistory>: every released username
$user->usernameState;        // MorphOne<UsernameState>: the current facts

User::with(['usernameHistory', 'usernameState'])->get();   // two extra queries, however many users

$release->user;              // MorphTo: the account that held the handle
$state->user;
```

The user side is a **morph, not a foreign key**: several authenticatable models (`User`, `Admin`,
`Member`) share the two tables, told apart by `user_type`. A morph cannot cascade, so the deletion
purge is the trait's job.

## Scopes on `UsernameHistory`

```php
UsernameHistory::query()->named('  AMA ');            // normalised the way every comparison is
UsernameHistory::query()->releasedSince(now()->subDays(30));   // what a 30-day window still holds
```

## Relation or store

The relations read the shipped tables. The trait's `previousUsernames()`, the rules and the prune
command speak the [store contract](store.md), so they keep working when an application binds its own.
Use the relations for reporting and eager loading, and the trait methods in code that must survive a
store swap.

---

[← Docs index](../../README.md#documentation)
