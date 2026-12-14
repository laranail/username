# Rewriting references when a username changes

Handles are stored in other tables (mentions, slugs, a search index). Register one class and it runs on every rename.

```php
final class RewriteMentions implements RewritesUsernameReferences
{
    public function rewrite(string $userType, string $userId, string $from, string $to): void
    {
        Mention::where('handle', $from)->update(['handle' => $to]);
    }
}

app(UsernameManager::class)->hooks()->rewriteReferences(RewriteMentions::class); // queued
app(UsernameManager::class)->hooks()->rewriteReferences(RewriteMentions::class, queued: false);
```

It does not run for a first username or a change of case only. Make the rewrite idempotent: a queued job can run twice. Pair it with [redirects for the old handle](old-handle-redirects.md).

---

[← Docs index](../../README.md#documentation)
