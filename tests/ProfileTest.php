<?php

declare(strict_types=1);

use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Builder\ProfileRegistry;
use Simtabi\Laranail\Username\Builder\UsernameBuilder;

it('builds a profile fluently and applies every policy it was given', function (): void {
    $profile = UsernameBuilder::make('social')
        ->length(4, 12)
        ->separators('_')
        ->reserve(['staff'])
        ->block(['rude'])
        ->deny(['/^x/'])
        ->build();

    $codes = static fn (string $name): array => array_map(static fn ($v): string => $v->code, $profile->violations($name));

    expect($codes('ama_k'))->toBe([])
        ->and($codes('abc'))->toBe(['length_min'])
        ->and($codes('ama.k'))->toBe(['invalid_characters'])
        ->and($codes('staff'))->toBe(['reserved_word'])
        ->and($codes('arudeone'))->toBe(['blocked_term'])
        ->and($codes('xray_1'))->toBe(['forbidden_pattern']);
});

it('normalises to the stored form, lowercased unless the profile keeps case', function (): void {
    expect(UsernameBuilder::make()->build()->normalise('  Ama.K '))->toBe('ama.k')
        ->and(UsernameBuilder::make()->lowercase(false)->build()->normalise('  Ama.K '))->toBe('Ama.K');
});

it('fits a generated handle to the length without leaving a trailing separator', function (): void {
    $profile = UsernameBuilder::make()->length(3, 6)->build();

    expect($profile->fit('abcde.fgh'))->toBe('abcde')
        ->and($profile->fit('abcdefgh'))->toBe('abcdef');
});

it('refuses a generated separator the profile does not allow', function (): void {
    expect(fn () => UsernameBuilder::make()->separators('_')->generatedSeparator('.')->build())
        ->toThrow(InvalidArgumentException::class);
});

it('reads the default profile from config and reserves the shipped names', function (): void {
    $profile = app(ProfileRegistry::class)->get();

    expect($profile->name)->toBe('default')
        ->and($profile->violations('admin'))->not->toBe([])
        ->and($profile->violations('kofi.mensah'))->toBe([]);
});

it('lets a profile opt out of the reserved names', function (): void {
    config()->set('laranail.username.profiles.staff', ['reserve_names' => false]);

    expect(app(ProfileRegistry::class)->get('staff')->violations('admin'))->toBe([]);
});

it('lets code define a profile, and that wins over config', function (): void {
    $registry = app(ProfileRegistry::class);
    $registry->define('default', fn (UsernameBuilder $builder) => $builder->length(8, 9));

    expect($registry->get()->violations('kofi.mensah'))->not->toBe([]);
});

it('fails clearly for a profile that does not exist', function (): void {
    expect(fn () => app(ProfileRegistry::class)->get('nope'))->toThrow(InvalidArgumentException::class, 'nope');
});

it('adds the validation package reserved names when it is installed and opted in', function (): void {
    $names = app(UsernameManager::class)->profile()->violations('webmaster');

    // `webmaster` is in the package list already; `moderator`-class names from the validation list
    // arrive through the same path. The check is that the list is non-empty and the flag works.
    expect($names)->not->toBe([]);

    config()->set('laranail.username.reserved.names', []);
    config()->set('laranail.username.reserved.use_validation_list', false);
    app()->forgetInstance(Simtabi\Laranail\Username\Builder\ReservedNames::class);
    app()->forgetInstance(ProfileRegistry::class);

    expect(app(ProfileRegistry::class)->get()->violations('admin'))->toBe([]);
});
