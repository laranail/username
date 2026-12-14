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
  with `releasedSince(now()->subDays(config('laranail.username.reserve_days')))`.

## The built-in way

Since this release the manual lookup is optional. On the model:

```php
public function usernameFollowsRenames(): bool { return true; }   // route binding also finds former handles
public function usernameRedirectDays(): ?int { return 90; }        // stop following after 90 days; null = the reserve window's own rule
```

```php
Route::get('/@{user:username}', ProfileController::class)
    ->name('profile')
    ->middleware(['laranail-username-redirect:user']);
```

`whereUsername()`, `whereFormerUsername()` and `User::findByUsername($handle, followRenames: true)` do the lookups. The `laranail-username-redirect` middleware answers a former handle with a 301 to the same named route, keeping the query string; a difference of case is not redirected. A handle a live account holds always wins.

---

[← Docs index](../../README.md#documentation)
