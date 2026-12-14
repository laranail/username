<?php

declare(strict_types=1);

use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Username\Support\Confusables;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Builder\UsernameBuilder;
use Simtabi\Laranail\Username\Availability\Availability;
use Simtabi\Laranail\Username\Policies\NormalisationPolicy;
use Simtabi\Laranail\Username\Exceptions\UsernameChangeRefused;

/** @return list<string> */
function profileCodes(string $username, bool $unicode = true): array
{
    $profile = UsernameBuilder::make('t')->unicode($unicode)->build();

    return array_map(static fn (Violation $violation): string => $violation->code, $profile->violations($username));
}

it('folds the lookalikes it claims to fold, and only those', function (): void {
    // Cyrillic u for y, Greek omicron for o, fullwidth latin through NFKC, and the ASCII pairs.
    expect(Confusables::skeleton("pa\u{0443}pal"))->toBe(Confusables::skeleton('paypal'))
        ->and(Confusables::skeleton("g\u{03BF}\u{03BF}gle"))->toBe(Confusables::skeleton('google'))
        ->and(Confusables::skeleton("\u{FF50}\u{FF41}\u{FF59}\u{FF50}\u{FF41}\u{FF4C}"))->toBe(Confusables::skeleton('paypal'))
        ->and(Confusables::skeleton('paypa1'))->toBe(Confusables::skeleton('paypal'))
        ->and(Confusables::skeleton('PayPal'))->toBe(Confusables::skeleton('paypal'));

    // Negative controls: the function can tell different handles apart.
    expect(Confusables::skeleton('paypam'))->not->toBe(Confusables::skeleton('paypal'))
        ->and(Confusables::skeleton('ama'))->not->toBe(Confusables::skeleton('amy'));

    // It inspected a real table, not an empty one.
    $fold = new ReflectionClassConstant(Confusables::class, 'FOLD');
    expect(count((array) $fold->getValue()))->toBeGreaterThan(40);
});

it('sees what a reader cannot', function (): void {
    expect(Confusables::hasInvisible("ama\u{200B}"))->toBeTrue()
        ->and(Confusables::hasInvisible("a\u{202E}ma"))->toBeTrue()
        ->and(Confusables::hasInvisible("ama\u{FEFF}"))->toBeTrue()
        ->and(Confusables::hasInvisible("a\u{3164}ma"))->toBeTrue()
        ->and(Confusables::hasInvisible('ama'))->toBeFalse()
        ->and(Confusables::hasInvisible("\u{00E9}lan"))->toBeFalse();
});

it('refuses mixed scripts but allows the CJK mixes', function (): void {
    expect(Confusables::mixesScripts("pa\u{0443}pal"))->toBeTrue()
        ->and(Confusables::mixesScripts("\u{03B1}b\u{0430}"))->toBeTrue()
        ->and(Confusables::mixesScripts('paypal'))->toBeFalse()
        ->and(Confusables::mixesScripts("\u{043F}\u{0440}\u{0438}\u{0432}\u{0435}\u{0442}"))->toBeFalse()
        ->and(Confusables::mixesScripts("\u{65E5}\u{672C}\u{3042}"))->toBeFalse()
        ->and(Confusables::mixesScripts("\u{65E5}\u{672C}ama"))->toBeFalse();
});

it('puts the lookalike policies on every profile that allows non-ASCII letters', function (): void {
    expect(profileCodes("pa\u{0443}pal"))->toContain('mixed_scripts')
        ->and(profileCodes("ama\u{200B}"))->toContain('invisible_characters')
        ->and(profileCodes("\u{FF41}ma"))->toContain('not_normalised')
        // Lowercasing replaces a broken byte sequence with `?`, so a profile sees a character it refuses.
        ->and(profileCodes("ab\xC3\x28"))->toContain('invalid_characters')
        ->and(array_map(static fn (Violation $violation): string => $violation->code, (new NormalisationPolicy)->check("ab\xC3\x28")))->toBe(['invalid_encoding'])
        // Control: a plain handle gets none of them.
        ->and(profileCodes('paypal'))->toBe([]);
})->skip(! Confusables::canNormalise(), 'needs ext-intl for the NFKC check');

it('lets an ASCII profile refuse the same handles through its characters policy', function (): void {
    foreach (["pa\u{0443}pal", "ama\u{200B}", "\u{FF41}ma", "ab\xC3\x28"] as $handle) {
        expect(profileCodes($handle, unicode: false))->toContain('invalid_characters');
    }

    expect(profileCodes('paypal', unicode: false))->toBe([]);
});

it('treats a lookalike of a live handle as taken', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'paypal']);
    $manager = app(UsernameManager::class);

    expect($manager->check('paypa1')->availability)->toBe(Availability::Taken)
        ->and($manager->check('PAYPAL')->availability)->toBe(Availability::Taken)
        // Negative control: a handle that merely resembles it in length is free.
        ->and($manager->check('paypam')->availability)->toBe(Availability::Available);
});

it('treats a lookalike of a recently released handle as reserved', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'llon']);
    $user->update(['username' => 'zed']);
    $manager = app(UsernameManager::class);

    expect($manager->check('l1on')->availability)->toBe(Availability::Reserved)
        ->and($manager->check('lion')->availability)->toBe(Availability::Available);

    // The releaser is not held back by their own old handle's lookalike.
    expect($manager->check('l1on', $user)->availability)->toBe(Availability::Available);
});

it('does not count the account\'s own handle against it', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'paypal']);

    expect(app(UsernameManager::class)->check('paypa1', $user)->availability)->toBe(Availability::Available);

    $user->changeUsername('paypa1');

    expect($user->fresh()?->username)->toBe('paypa1');
});

it('refuses another account a lookalike through changeUsername', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'paypal']);
    $other = User::create(['email' => 'b@example.com', 'username' => 'zed']);

    expect(fn () => $other->changeUsername('paypa1'))->toThrow(UsernameChangeRefused::class);
    expect($other->fresh()?->username)->toBe('zed');
});

it('stops folding when switched off', function (): void {
    config()->set('laranail.username.confusables.enabled', false);
    User::create(['email' => 'a@example.com', 'username' => 'paypal']);

    expect(app(UsernameManager::class)->check('paypa1')->availability)->toBe(Availability::Available);
});

it('keeps the skeleton on the state row and on the release', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'Pay0ut']);
    expect($user->usernameState()->value('skeleton'))->toBe(Confusables::skeleton('pay0ut'));

    $user->update(['username' => 'other']);

    expect($user->usernameState()->value('skeleton'))->toBe('other')
        ->and($user->usernameHistory()->value('skeleton'))->toBe(Confusables::skeleton('pay0ut'));
});
