<?php

declare(strict_types=1);
use Simtabi\Laranail\Package\Tools\Database\MigrationGuard;
use Simtabi\Laranail\UsernameHistory\Tenancy\NullTenantResolver;

/*
 * Read under the flat `laranail.username-history.*` key, per the org config convention; the file
 * is prefixed so `vendor:publish` cannot clobber an application's own config.
 *
 * Which column holds the username is not configured here: the model answers it through
 * `usernameColumn()` on the trait, which defaults to `username`.
 */
return [

    // How many released usernames to remember per account. Releases still inside the reserve
    // window are never pruned, whatever this says.
    'keep' => (int) env('LARANAIL_USERNAME_HISTORY_KEEP', 10),

    // Days a released username is refused to every other account. 0 reserves nothing: the handle
    // is available the moment it is released.
    'reserve_days' => (int) env('LARANAIL_USERNAME_HISTORY_RESERVE_DAYS', 30),

    // Days between one holder-chosen change and the next. 0 allows changes at any time. An
    // administrator's rename ignores it.
    'change_every_days' => (int) env('LARANAIL_USERNAME_HISTORY_CHANGE_EVERY_DAYS', 0),

    'table' => 'username_histories',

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
            'allowed'      => env('LARANAIL_USERNAME_HISTORY_ROLLBACK_ALLOWED', false),
            'environments' => MigrationGuard::DEFAULT_ENVIRONMENTS,
        ],

        'migrate' => [
            'guarded'      => env('LARANAIL_USERNAME_HISTORY_MIGRATE_GUARDED', false),
            'allowed'      => env('LARANAIL_USERNAME_HISTORY_MIGRATE_ALLOWED', false),
            'environments' => MigrationGuard::DEFAULT_ENVIRONMENTS,
        ],
    ],

    /*
     * What the reserve rule does when the history store itself errors. 'fail' (default) FAILS
     * CLOSED: handing out a handle somebody just released because a table was unreachable is the
     * worse error. 'degrade' opts into availability: the error is report()ed and the rule passes.
     */
    'on_store_error' => 'fail',
];
