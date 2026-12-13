<?php

declare(strict_types=1);

use Random\Randomizer;
use Random\Engine\Mt19937;
use Illuminate\Support\Facades\Event;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Hooks\UsernameHooks;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Styles\StyleRegistry;
use Simtabi\Laranail\Username\Styles\UsernameStyle;
use Simtabi\Laranail\Username\Events\UsernameGenerated;
use Simtabi\Laranail\Username\Generation\GenerationInput;
use Simtabi\Laranail\Username\Generation\UsernameGenerationFailed;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
    app()->instance(Randomizer::class, new Randomizer(new Mt19937(42)));
});

it('builds first.last from a name and folds accents', function (): void {
    expect(app(UsernameManager::class)->generate(new GenerationInput(name: 'Adá Lovelace')))->toBe('ada.lovelace');
});

it('moves to the next variant when the first is taken, then to digits', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'ada.lovelace']);

    $manager = app(UsernameManager::class);

    expect($manager->generate(new GenerationInput(name: 'Ada Lovelace')))->toBe('adalovelace');

    User::create(['email' => 'b@example.com', 'username' => 'adalovelace']);
    User::create(['email' => 'c@example.com', 'username' => 'a.lovelace']);
    User::create(['email' => 'd@example.com', 'username' => 'ada.l']);
    User::create(['email' => 'e@example.com', 'username' => 'lovelace.ada']);

    expect($manager->generate(new GenerationInput(name: 'Ada Lovelace')))->toMatch('/^ada\.lovelace\d{2,4}$/');
});

it('treats taken as case-insensitive, trashed accounts included', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'Kofi.Mensah']);

    expect(app(UsernameManager::class)->generate(new GenerationInput(name: 'Kofi Mensah')))->not->toBe('kofi.mensah');
});

it('never offers a handle another account released inside the window', function (): void {
    $other = User::create(['email' => 'a@example.com', 'username' => 'ada.lovelace']);
    $other->changeUsername('ada.l2');

    expect(app(UsernameManager::class)->generate(new GenerationInput(name: 'Ada Lovelace')))->not->toBe('ada.lovelace');
});

it('offers the account its own released handle back', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ada.lovelace']);
    $user->changeUsername('ada.l2');

    expect(app(UsernameManager::class)->generate(new GenerationInput(name: 'Ada Lovelace'), for: $user))->toBe('ada.lovelace');
});

it('uses the email local part, dropping a plus tag and dots', function (): void {
    expect(app(UsernameManager::class)->generate(new GenerationInput(email: 'Kofi.Mensah+news@example.com'), style: 'email'))
        ->toBe('kofimensah');
});

it('never returns a handle that fails the profile, whatever the style proposes', function (): void {
    // "admin" is reserved: the style's first candidate must be skipped.
    expect(app(UsernameManager::class)->generate(new GenerationInput(name: 'Admin')))->not->toBe('admin');
});

it('generates word pairs and random handles that pass the profile', function (): void {
    $manager = app(UsernameManager::class);

    foreach (['words', 'random'] as $style) {
        $username = $manager->generate(new GenerationInput, style: $style);

        expect($manager->profile()->violations($username))->toBe([])
            ->and($manager->check($username)->passes())->toBeTrue();
    }
});

it('is reproducible under a seeded randomizer', function (): void {
    $first = app(UsernameManager::class)->suggest(new GenerationInput, 3, style: 'words');

    app()->instance(Randomizer::class, new Randomizer(new Mt19937(42)));
    app()->forgetInstance(Simtabi\Laranail\Username\Generation\UsernameGenerator::class);
    app()->forgetInstance(UsernameManager::class);

    expect(app(UsernameManager::class)->suggest(new GenerationInput, 3, style: 'words'))->toBe($first);
});

it('suggests distinct handles and stops at the requested count', function (): void {
    $suggestions = app(UsernameManager::class)->suggest(new GenerationInput(name: 'Ada Lovelace'), 4);

    expect($suggestions)->toHaveCount(4)->and(array_unique($suggestions))->toHaveCount(4);
});

it('gives up after the attempt budget instead of looping', function (): void {
    config()->set('laranail.username.generation.max_attempts', 3);

    // A style that only ever proposes a reserved word can never succeed.
    app(StyleRegistry::class)->extend('stuck', new class implements UsernameStyle
    {
        public function candidates(GenerationInput $input, string $separator, Randomizer $random): Generator
        {
            while (true) {
                yield 'admin';
            }
        }
    });

    expect(fn () => app(UsernameManager::class)->generate(new GenerationInput, style: 'stuck'))
        ->toThrow(UsernameGenerationFailed::class, '3 attempts');
});

it('fails clearly for an unknown style', function (): void {
    expect(fn () => app(UsernameManager::class)->generate(new GenerationInput(name: 'Ada'), style: 'nope'))
        ->toThrow(InvalidArgumentException::class, 'nope');
});

it('dispatches an event without the handle and runs the after-generate hook', function (): void {
    Event::fake([UsernameGenerated::class]);
    $seen = [];
    app(UsernameHooks::class)->afterGenerate(function (string $username, GenerationInput $input) use (&$seen): void {
        $seen[] = $username;
    });

    $username = app(UsernameManager::class)->generate(new GenerationInput(name: 'Ada Lovelace'));

    Event::assertDispatched(UsernameGenerated::class, fn (UsernameGenerated $event): bool => $event->profile === 'default'
        && $event->style === 'name'
        && ! str_contains(json_encode($event), $username));
    expect($seen)->toBe([$username]);
});

it('hands a name style with nothing to build from over to word pairs', function (): void {
    $username = app(UsernameManager::class)->generate(new GenerationInput);

    expect($username)->toMatch('/^[a-z]+\.[a-z]+/');
});
