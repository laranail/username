# Generating usernames

A name, an email, or nothing at all in; a handle that passes the profile and is free out.

```php
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Generation\GenerationInput;

$manager = app(UsernameManager::class);

$manager->generate(new GenerationInput(name: 'Ada Lovelace'));          // 'ada.lovelace'
$manager->suggest(new GenerationInput(name: 'Ada Lovelace'), count: 5); // five distinct, valid, free handles
$manager->generate(new GenerationInput, style: 'words');                // 'quiet.otter'
```

## How a candidate is chosen

The style proposes candidates, best first. Each is fitted to the profile's length (without leaving a
trailing separator), normalised, checked against the policies and then against
[availability](availability.md); the first that passes wins. `generation.max_attempts` (default 25)
ends a style that never runs dry, and `UsernameGenerationFailed` says so, with the profile and style.

Pass the asking account as `for:` and its own current and released handles are not held against it.

## The styles

| Style | Proposes |
|---|---|
| `name` | `ada.lovelace`, `adalovelace`, `a.lovelace`, `ada.l`, `lovelace.ada`, then the first with digits. Falls back to the email's local part when there is no name |
| `email` | the local part (a `+tag` and dots dropped), then it with digits |
| `words` | `quiet.otter`, `brave.falcon`, then with digits, from the bundled neutral word lists |
| `random` | `user` plus eight characters from an alphabet without `0/1/l/o/i` |

A style that proposes **nothing** (a name style given no name and no email) hands over to `words`,
so an account with no personal details still gets a handle. A style whose proposals all fail does
not: that is a real failure and says so.

The separator between words is the profile's `separator` (default `.`), and must be one of its
allowed separators.

## Your own style

```php
final class AnimalStyle implements UsernameStyle
{
    public function candidates(GenerationInput $input, string $separator, Randomizer $random): Generator
    {
        while (true) {
            yield 'cat' . $separator . $random->getInt(100, 999);
        }
    }
}

app(StyleRegistry::class)->extend('animal', new AnimalStyle);
```

A style may be infinite; the attempt budget ends it. A style knows nothing of policies or
availability.

## Randomness

The injected `Random\Randomizer` is the only source, a CSPRNG by default. Bind a seeded one in a
test and generation is reproducible:

```php
app()->instance(Randomizer::class, new Randomizer(new Mt19937(42)));
```

## Generating when an account is created

```php
// config: 'generation' => ['on_create' => true]
User::create(['email' => 'ada@example.com', 'name' => 'Ada Lovelace']);   // username: 'ada.lovelace'
```

Only when the username is blank. The model's `usernameSeed()` says what to build from (the `name` and
`email` attributes by default), `usernameStyle()` picks a style, and `generatesUsername()` overrides
the config per model. The handle is recorded with the **`Generated`** origin, so it starts no change
cooldown and `hasChosenUsername()` is false until the holder picks one.

`UsernameGenerated` is dispatched with the profile and style, never the handle. See also
[hooks](hooks.md) for `afterGenerate`.

---

[← Docs index](../../README.md#documentation)
