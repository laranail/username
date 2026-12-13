# A sign-up flow with suggestions

A form that checks as the user types, offers alternatives, and gives anyone who skips the field a
handle anyway.

## 1. Enable the API and give the model its contract

```php
use Simtabi\Laranail\Username\Concerns\HasUsername;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

class User extends Authenticatable implements UsernameHolder
{
    use HasUsername;
}
```

```env
LARANAIL_USERNAME_API=true
```

## 2. Check and suggest from the form

```js
const r = await fetch(`/api/username/availability?username=${encodeURIComponent(value)}`);
const { data } = await r.json();           // { available, violations: [{ code, message }] }

if (!data.available && data.violations.length === 0) {
  // free of policy problems but not free: offer alternatives
  const s = await fetch(`/api/username/suggestions?name=${encodeURIComponent(fullName)}&count=3`);
  show((await s.json()).data.suggestions);
}
```

## 3. Validate on the server too

```php
'username' => ['nullable', 'string', new UsernameMatchesProfile($manager), new UsernameIsAvailable($availability)],
```

The endpoint is advice; the server-side rule is the check.

## 4. Generate for anyone who skips it

```php
// config: 'generation' => ['on_create' => true]
User::create(['name' => $name, 'email' => $email, 'password' => $hash]);
```

A blank username becomes `ada.lovelace`, or a word pair when there is no name and no email. It is
recorded as **generated**, so the holder's first real choice is never delayed by a cooldown, and you can
prompt for it later with [`requireUsernameChange()`](../tools/middleware.md).

---

[← Docs index](../../README.md#documentation)
