# Hooks

Code attached to the username lifecycle without a listener class.

```php
use Simtabi\Laranail\Username\Hooks\UsernameHooks;
use Simtabi\Laranail\Username\Support\UsernameChange;

// AppServiceProvider::boot()
$hooks = app(UsernameHooks::class);

$hooks->beforeChange(fn (UsernameChange $change) => $change->to !== 'root');   // false vetoes
$hooks->afterChange(fn (UsernameChange $change) => $search->reindex($change->account));
$hooks->afterGenerate(fn (string $username, GenerationInput $input) => $metrics->increment('generated'));
```

| Hook | Runs | May veto |
|---|---|---|
| `beforeChange` | in `changeUsername()`, once policies, availability, the cooldown and the reserve window have passed | yes: return `false`, or throw `UsernameChangeRefused` |
| `afterChange` | once the change is written and committed | no |
| `afterGenerate` | when a handle is generated | no |

`UsernameChange` carries the account, the outgoing handle (`null` for a first username), the incoming
handle and the origin. Hooks run in registration order.

## What they do not see

A hook runs in `changeUsername()` only. A plain `$user->update(['username' => ...])` goes through the
model's `updated` event, which tracks the change but cannot refuse it, so a before hook is not the
place for a rule that must hold everywhere: that is a policy or a custom [profile](policies-and-builder.md).

An after hook that throws does not undo the change, which is already committed.

## Hooks or events

A hook is the right size for one closure in your own code. The events (`UsernameChanged`,
`UsernameChangeRequired`, `UsernameGenerated`; see [Events](events.md)) are for queued, decoupled or
multiple listeners, and carry ids rather than handles.

Registrations live for the process, so make them in `boot()`, never per request.

---

[← Docs index](../../README.md#documentation)
