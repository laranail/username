# Redirecting an old handle

Profile links to a handle somebody gave up go dead. `previousUsernames()` is enough to answer them.

```php
Route::get('/@{handle}', function (string $handle) {
    if ($user = User::where('username', $handle)->first()) {
        return view('profile', ['user' => $user]);
    }

    $release = UsernameHistory::query()
        ->named($handle)
        ->latest('released_at')
        ->first();

    $owner = $release?->user;

    abort_unless($owner !== null, 404);

    return redirect('/@' . $owner->username, 301);
});
```

Two cautions, both about the reserve window:

- **A live account always wins.** The lookup above tries the current username first, so once another
  account takes the handle after the window the link goes to them, not back to the old holder.
- **Redirecting a reserved handle is the point of the window; redirecting forever is not.** A redirect
  that outlives the window sends a visitor who followed an old link to a stranger's profile. Bound it
  with `releasedSince(now()->subDays(config('laranail.username-history.reserve_days')))`.

---

[← Docs index](../../README.md#documentation)
