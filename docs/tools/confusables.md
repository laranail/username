# Lookalikes, invisible characters and mixed scripts

Four protections that stop one account passing for another: Unicode normalisation, invisible-character and mixed-script refusal, and a lookalike (skeleton) check against every held and reserved handle.

## What is refused, and what is not rewritten

`Username::normalise()` still only trims and lowercases, so the stored value is the checked value. Profiles that allow non-ASCII letters (`->unicode()`) add two policies that **refuse** rather than rewrite:

| Code | Refused when |
|---|---|
| `invalid_encoding` | the text is not valid UTF-8 |
| `invisible_characters` | it holds a zero-width, bidirectional-control, joiner or filler code point |
| `not_normalised` | NFKC would change it (fullwidth letters, ligatures, compatibility forms) |
| `mixed_scripts` | it mixes scripts, such as Latin with Cyrillic; Latin with Han, Hiragana, Katakana, Bopomofo or Hangul is allowed |

An ASCII-only profile already refuses all of these through its character policy. NFKC needs `ext-intl`; without it `not_normalised` is not reported, and a profile built with `->unicode()` should require the extension.

## The skeleton check

Every current handle is stored with a **skeleton**: NFKC, lowercase, invisibles removed, then a fold of Cyrillic, Greek and Armenian lookalikes to Latin, plus `0` to `o` and `1` to `l`. `UsernameManager::check()` compares an asked handle's skeleton with:

- a live account's handle: the answer is `Taken`;
- a released handle still inside `reserve_days` or a deletion hold: `Reserved`.

The asking account never counts against itself, and tenancy applies as it does to exact matches. The fold is a deliberate subset of Unicode TR39, not the full confusables table: PHP's `Spoofchecker` has no skeleton method. Extend `Support\Confusables::FOLD` through a pull request if you meet a lookalike it misses.

```php
config(['laranail.username.confusables.enabled' => false]); // exact matching only
```

Accounts created before the package have no skeleton until [`laranail::username.backfill`](commands.md) runs. The [authkit adapter](../recipes/authkit.md) passes no incoming handle, so it records none.

---

[← Docs index](../../README.md#documentation)
