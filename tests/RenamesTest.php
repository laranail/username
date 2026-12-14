<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Simtabi\Laranail\Username\Tests\Fixtures\FollowingUser;
use Simtabi\Laranail\Username\Jobs\RewriteUsernameReferences;
use Simtabi\Laranail\Username\Tests\Fixtures\RecordingRewriter;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
    RecordingRewriter::$calls = [];
});

function renamed(string $from = 'ama', string $to = 'kofi'): FollowingUser
{
    $user = FollowingUser::create(['email' => $from . '@example.com', 'username' => $from]);
    $user->update(['username' => $to]);

    return $user;
}

it('finds an account by its current handle however it is typed', function (): void {
    $user = renamed();

    expect(FollowingUser::findByUsername('KOFI')?->is($user))->toBeTrue()
        ->and(FollowingUser::findByUsername(' kofi ')?->is($user))->toBeTrue()
        ->and(FollowingUser::whereUsername('Kofi')->count())->toBe(1)
        // A released handle is not a current one.
        ->and(FollowingUser::findByUsername('ama'))->toBeNull()
        ->and(FollowingUser::findByUsername('nobody'))->toBeNull();
});

it('follows a released handle to the account that released it, and only when asked', function (): void {
    $user = renamed();

    expect(FollowingUser::findByUsername('ama', followRenames: true)?->is($user))->toBeTrue()
        ->and(FollowingUser::whereFormerUsername('ama')->count())->toBe(1)
        ->and(FollowingUser::whereFormerUsername('kofi')->count())->toBe(0)
        ->and(FollowingUser::findByUsername('never-held', followRenames: true))->toBeNull();
});

it('gives the handle to whoever holds it now, never to the previous holder', function (): void {
    config()->set('laranail.username.reserve_days', 0);
    $previous = renamed();
    $holder = FollowingUser::create(['email' => 'b@example.com', 'username' => 'ama']);

    expect(FollowingUser::findByUsername('ama', followRenames: true)?->is($holder))->toBeTrue()
        ->and(FollowingUser::findByUsername('ama', followRenames: true)?->is($previous))->toBeFalse();
});

it('stops following a handle after the model\'s redirect window', function (): void {
    $user = renamed();
    expect(FollowingUser::findByUsername('ama', followRenames: true)?->is($user))->toBeTrue();

    $this->travel(31)->days();

    expect(FollowingUser::findByUsername('ama', followRenames: true))->toBeNull();
});

it('redirects an old address to the current one and serves the current one', function (): void {
    Route::get('/@{user:username}', fn (FollowingUser $user): string => 'profile:' . strval($user->username))
        ->name('profile')
        ->middleware([SubstituteBindings::class, 'laranail-username-redirect:user']);
    app('router')->getRoutes()->refreshNameLookups();

    renamed();

    $this->get('/@ama?tab=posts')->assertStatus(301)->assertRedirect('/@kofi?tab=posts');
    $this->get('/@kofi')->assertOk()->assertSee('profile:kofi');
    // A difference of case is not a rename.
    $this->get('/@KOFI')->assertOk()->assertSee('profile:kofi');
    $this->get('/@never-held')->assertNotFound();
});

it('cannot be steered to another profile by a query parameter named like the route parameter', function (): void {
    Route::get('/@{user:username}', fn (FollowingUser $user): string => 'profile:' . strval($user->username))
        ->name('profile')
        ->middleware([SubstituteBindings::class, 'laranail-username-redirect:user']);
    app('router')->getRoutes()->refreshNameLookups();

    renamed();
    FollowingUser::create(['email' => 'victim@example.com', 'username' => 'admin2']);

    $this->get('/@ama?user=admin2&tab=posts')->assertStatus(301)->assertRedirect('/@kofi?tab=posts&user=admin2');
});

it('does not resolve a released handle for a model that did not opt in', function (): void {
    Route::get('/u/{user:username}', fn (User $user): string => strval($user->username))->middleware(SubstituteBindings::class);

    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);

    $this->get('/u/ama')->assertNotFound();
    $this->get('/u/kofi')->assertOk();
});

it('keeps the typed form for display and the comparison form apart', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'Ama.Mensah']);

    expect($user->displayUsername())->toBe('Ama.Mensah')
        ->and($user->canonicalUsername())->toBe('ama.mensah')
        ->and($user->previouslyKnownAs())->toBeNull();

    $user->update(['username' => 'kofi']);

    expect($user->previouslyKnownAs())->toBe('ama.mensah');
});

it('runs a registered rewriter for a rename and not for a change of case', function (): void {
    app(UsernameManager::class)->hooks()->rewriteReferences(RecordingRewriter::class, queued: false);

    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->changeUsername('AMA');
    expect(RecordingRewriter::$calls)->toBe([]);

    $user->changeUsername('kofi');
    expect(RecordingRewriter::$calls)->toBe([['AMA', 'kofi']]);
});

it('queues the rewrite by default', function (): void {
    Bus::fake();
    app(UsernameManager::class)->hooks()->rewriteReferences(RecordingRewriter::class);

    User::create(['email' => 'a@example.com', 'username' => 'ama'])->changeUsername('kofi');

    Bus::assertDispatched(RewriteUsernameReferences::class, fn (RewriteUsernameReferences $job): bool => $job->from === 'ama' && $job->to === 'kofi' && $job->rewriter === RecordingRewriter::class);
    expect(RecordingRewriter::$calls)->toBe([]);
});
