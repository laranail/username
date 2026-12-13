# Policies and the username builder

What a username may look like, written once as a named profile and enforced everywhere: on a change,
in a form rule, in the API and when one is generated.

## A profile

A profile is an immutable standard: how a candidate is normalised and the policies it must pass.
The package ships one, `default`; an application adds more.

```php
// config/laranail-username.php
'profiles' => [
    'default' => ['length' => [3, 30], 'separators' => '._-', 'lowercase' => true],
    'handle'  => ['length' => [2, 15], 'separators' => '_', 'blocked_terms' => ['rude'], 'style' => 'words'],
],
```

Every key is listed, with its default, in [Configuration](../configuration.md). A model chooses its
profile by overriding one method:

```php
public function usernameProfile(): ?string
{
    return 'handle';   // null is the configured `default_profile`
}
```

## The fluent builder

The config array and the builder are one path: `fromArray()` fills a builder, `build()` makes the
profile. Use it directly, or define a profile in code (a definition wins over a config entry of the
same name):

```php
use Simtabi\Laranail\Username\Builder\ProfileRegistry;
use Simtabi\Laranail\Username\Builder\UsernameBuilder;

app(ProfileRegistry::class)->define('staff', fn (UsernameBuilder $b) => $b
    ->length(2, 40)
    ->separators('._-')
    ->reserve(['payroll'])
    ->deny(['/^tmp\d+$/'])
    ->style('name'));
```

| Method | Meaning |
|---|---|
| `length($min, $max)` | counted in characters, not bytes |
| `separators('._-')` | what may sit between letters and digits; `''` allows none |
| `lowercase()` | store the handle lowercased |
| `startWithLetter()` | must open with a letter |
| `allowNumericOnly()` | allow `12345` |
| `unicode()` | letters from any script (off: ASCII only, which blocks lookalikes) |
| `reserve([...])` | whole names refused: `admin`, `support` |
| `block([...])` | terms refused anywhere inside a handle |
| `deny([...])` | regular expressions, with delimiters, that refuse a match |
| `policy($policy)` | any `UsernamePolicy` of your own |
| `style($name)`, `generatedSeparator($s)` | how a handle is generated ([Generation](generation.md)) |

A generated separator that the profile does not allow, a pattern that does not compile and a length
range that makes no sense all fail **when the profile is built**, never at the first candidate.

## The shipped policies

| Policy | Violation codes |
|---|---|
| `LengthPolicy` | `length_min`, `length_max` |
| `CharactersPolicy` | `invalid_characters`, `starts_with_separator`, `ends_with_separator`, `consecutive_separators`, `must_start_with_letter`, `numeric_only` |
| `ReservedWordsPolicy` | `reserved_word`: whole-name, ignoring case and separators, so `ad.min` is `admin` |
| `BlockedTermsPolicy` | `blocked_term`: anywhere inside, separators ignored, so `b.a.d` is `bad` |
| `PatternPolicy` | `forbidden_pattern` |

A violation carries a code and the numbers a message needs. It never carries the candidate, a
configured term or a reserved name, so a rendered error cannot teach a user which word was on the
list. Messages are under `laranail/username::policy.*`; publish the translations to reword them.

The package ships **no blocked-terms list**: what is offensive is the application's call.

## Your own policy

```php
final readonly class NotAnEmailPolicy implements UsernamePolicy
{
    public function check(string $username): array
    {
        return str_contains($username, '@') ? [new Violation('looks_like_email')] : [];
    }
}

UsernameBuilder::make('x')->policy(new NotAnEmailPolicy)->build();
```

A policy is pure: it sees the stored form of the candidate and nothing else. Whether a handle is
taken or reserved is [availability](availability.md), kept apart so a form can show a policy error
without a database query.

## Reserved names

Every profile with `reserve_names` (the default) refuses `reserved.names` from config, plus
`laranail/validation`'s reserved list when that package is installed and
`reserved.use_validation_list` is on. That is detected once, in the provider.

## The rule

```php
use Simtabi\Laranail\Username\Rules\UsernameMatchesProfile;

'username' => ['required', 'string', new UsernameMatchesProfile($manager, 'handle')],
```

One message per violation. Pair it with [`UsernameIsAvailable`](availability.md).

---

[← Docs index](../../README.md#documentation)
