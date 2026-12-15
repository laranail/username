<?php

declare(strict_types=1);
use Simtabi\Laranail\Username\Tenancy\NullTenantResolver;
use Simtabi\Laranail\Package\Tools\Database\MigrationGuard;

/*
 * Read under the flat `laranail.username.*` key, per the org config convention; the file
 * is prefixed so `vendor:publish` cannot clobber an application's own config.
 *
 * Which column holds the username is not configured here: the model answers it through
 * `usernameColumn()` on the trait, which defaults to `username`.
 */
return [

    // How many released usernames to remember per account. Releases still inside the reserve
    // window are never pruned, whatever this says.
    'keep' => (int) env('LARANAIL_USERNAME_KEEP', 10),

    // Days a released username is refused to every other account. 0 reserves nothing: the handle
    // is available the moment it is released.
    'reserve_days' => (int) env('LARANAIL_USERNAME_RESERVE_DAYS', 30),

    // Days between one holder-chosen change and the next. 0 allows changes at any time. An
    // administrator's rename ignores it.
    'change_every_days' => (int) env('LARANAIL_USERNAME_CHANGE_EVERY_DAYS', 0),

    // Days a handle stays reserved after its account is force-deleted. null purges it with the
    // account (the account's history is removed, so the handle is free at once); a number keeps
    // every handle the account held reserved for that long, then the prune command sweeps them.
    'hold_after_delete_days' => null,

    /*
     * Lookalike protection. With it on, a handle whose skeleton (`Support\Confusables::skeleton()`)
     * equals another account's, or one released inside the reserve window, is refused as taken or
     * reserved. `l`/`1`, `o`/`0` and the Cyrillic, Greek and Armenian letters that pass for Latin
     * ones are folded together; it is a subset of UTS #39, not the whole table. Skeletons are kept
     * from the moment an account changes its username, so run `laranail::username.backfill` for
     * accounts that existed before.
     */
    'confusables' => [
        'enabled' => true,
    ],

    /*
     * Models whose usernames must be unique together, for the availability check. Empty means the
     * framework's own user model (`auth.providers.users.model`). Each must use `HasUsername`.
     */
    'models' => [],

    // The profile a model uses unless its `usernameProfile()` names another.
    'default_profile' => 'default',

    /*
     * Named username standards. Every key is optional and the shown values are the defaults.
     *
     *   length              [min, max], counted in characters
     *   separators          characters allowed between letters and digits; '' allows none
     *   lowercase           store the handle lowercased
     *   start_with_letter   must open with a letter
     *   allow_numeric_only  allow a handle made only of digits
     *   unicode             allow letters from any script (off: ASCII only, which blocks lookalikes)
     *   reserve_names       also refuse everything in `reserved` below
     *   reserved            names this profile alone refuses
     *   blocked_terms       refused anywhere inside a handle; the package ships none
     *   forbidden_patterns  regular expressions, with delimiters, that refuse a match
     *   style               how a handle is generated: name, email, words, random, or a registered one
     *   separator           what generated handles join words with; must be an allowed separator
     *
     * An application can also define one in code: `app(ProfileRegistry::class)->define(...)`.
     */
    'profiles' => [
        'default' => [
            'length'             => [3, 30],
            'separators'         => '._-',
            'lowercase'          => true,
            'start_with_letter'  => true,
            'allow_numeric_only' => false,
            'unicode'            => false,
            'reserve_names'      => true,
            'reserved'           => [],
            'blocked_terms'      => [],
            'forbidden_patterns' => [],
            'style'              => 'name',
            'separator'          => '.',
        ],
    ],

    /*
     * Names every profile with `reserve_names` refuses. These are names that break something
     * concrete (impersonation, route collisions), not names that are merely undesirable. With
     * `laranail/validation` installed its reserved list is added too, unless this is switched off.
     */
    'reserved' => [
        'use_validation_list' => true,

        // Also reserve the first path segment of every route the application registers (`/billing`,
        // `/pricing`), so a handle cannot shadow a page. `routes_except` lists segments to leave out,
        // for a route that is deliberately also a profile name.
        'routes'        => true,
        'routes_except' => [],

        'names' => [
            'admin', 'administrator', 'root', 'system', 'support', 'help', 'security', 'staff',
            'moderator', 'mod', 'owner', 'official', 'api', 'www', 'mail', 'postmaster',
            'webmaster', 'noreply', 'abuse', 'null', 'undefined', 'me', 'login', 'logout',
            'register', 'signup', 'settings', 'account', 'billing',
        ],
    ],

    'generation' => [
        // How many candidates one generate() or suggest() tries before giving up.
        'max_attempts' => 25,

        // Give an account created with no username a generated one. A model can override this
        // with `generatesUsername()`.
        'on_create' => false,
    ],

    /*
     * Alerts to the account holder, queued after commit. Off by default: a package should not send
     * mail unasked. `origins` limits which changes alert (chosen, generated, admin); an admin
     * rename is the one a holder most needs to hear about.
     */
    'alerts' => [
        'enabled'  => env('LARANAIL_USERNAME_ALERTS', false),
        'channels' => ['mail', 'database'],
        'origins'  => ['chosen', 'admin'],
    ],

    /*
     * The REST API: availability and suggestions for a guest, and the signed-in account's own
     * username (read, change, history). Off by default. Routes are named `laranail-username.*`.
     * The account model must implement `Contracts\UsernameHolder` to use the `me` routes.
     *
     * `guest_middleware` answers anyone, so keep its throttle tight: availability is an
     * enumeration oracle by nature. Taken, reserved and lookalike are never told apart.
     *
     * The shipped throttle is the `laranail-username` limiter this package registers, built from
     * `limits`: requests a minute per IP address, per signed-in account, and in total across
     * everyone (null for no total). A scripted sweep from many addresses is bounded by `global`.
     * `min_response_ms` (capped at 5000) pads every availability answer to at least that long, so a fast answer
     * cannot say "taken"; 0 is off, because it holds a worker for the padding.
     * `guest_rules`: extra validation rules for the guest routes, keyed by input field. Use it to put
     * a challenge in front of the oracle, e.g. `['captcha' => ['laranail_captcha']]` with
     * laranail/captcha installed. Empty by default; the built-in fields cannot be replaced.
     */
    'api' => [
        'enabled'          => env('LARANAIL_USERNAME_API', false),
        'prefix'           => 'api/username',
        'guest_middleware' => ['api', 'throttle:laranail-username'],
        'limits'           => ['per_ip' => 20, 'per_account' => 60, 'global' => null],
        'min_response_ms'  => 0,
        'guest_rules'      => [],
        'middleware'       => ['api', 'auth'],
    ],

    'table' => 'username_histories',

    // Approved claims on reserved names (see the claim command).
    'claims_table' => 'username_claims',

    // The per-account facts: when the current username was set, where it came from, and whether a
    // change has been forced. One row per authenticatable.
    'states_table' => 'username_states',

    // One connection for BOTH tables, deliberately: a username change writes the archive row and
    // the state row in one transaction, and two configurable connections make that impossible.
    'connection' => null,

    /*
     * Multi-tenancy. The default stores NULL, so a non-tenant application behaves exactly as if
     * `tenant_id` did not exist.
     *
     * Unlike the purge and the prune sweep, the reserve window IS scoped by tenant: the same
     * handle in two tenants belongs to two people, so a release in one must not block the other.
     * The tenant is resolved at write time and stamped on the row; the account's own queries stay
     * keyed on (user_type, user_id), so a purge months later finds every row in any tenancy
     * context.
     */
    'tenancy' => [
        'resolver'    => NullTenantResolver::class,
        'user_column' => 'tenant_id',
    ],

    /*
     * Where RequireUsernameChange sends a browser whose account has a forced change pending: a
     * route name, or null to answer 428 for every request. JSON requests always get the 428.
     */
    'change_required' => [
        'redirect_route' => null,
    ],

    /*
     * The migration guard. These migrations' down() methods drop every released username and clear
     * every forced-change flag, and the rows do not come back with the schema, so a rollback is
     * refused outside the environments that rebuild their schema, unless `allowed` is true.
     *
     * `allowed` is read with config(), never env(), so `config:cache` cannot shut the hatch.
     * staging, uat and qa are never in the default list: they are shared and hold data nobody can
     * rebuild.
     */
    'guard' => [
        'rollback' => [
            'guarded'      => true,
            'allowed'      => env('LARANAIL_USERNAME_ROLLBACK_ALLOWED', false),
            'environments' => MigrationGuard::DEFAULT_ENVIRONMENTS,
        ],

        'migrate' => [
            'guarded'      => env('LARANAIL_USERNAME_MIGRATE_GUARDED', false),
            'allowed'      => env('LARANAIL_USERNAME_MIGRATE_ALLOWED', false),
            'environments' => MigrationGuard::DEFAULT_ENVIRONMENTS,
        ],
    ],

    /*
     * What the reserve rule does when the history store itself errors. 'fail' (default) FAILS
     * CLOSED: handing out a handle somebody just released because a table was unreachable is the
     * worse error. 'degrade' opts into availability: the error is report()ed and the rule passes.
     */
    'on_store_error' => 'fail',

    /**
     * `laranail/authkit` integration. With the adapter on and authkit installed, authkit's username
     * history is answered by this package's tables instead of its own `authkit_username_history`:
     * authkit's existing rows are not read afterwards. See docs/recipes/authkit.md first.
     */
    'authkit' => [
        'adapter' => env('LARANAIL_USERNAME_AUTHKIT', false),
    ],
];
