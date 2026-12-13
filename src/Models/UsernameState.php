<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * The per-account username facts: exactly one row per authenticatable, enforced by
 * `unique(user_type, user_id)` rather than by a check a race can slip past.
 *
 * **This row owns `set_at` for the username that is current now, and nothing else does.** An
 * archived `UsernameHistory` row carries its own `set_at` describing the handle *it* holds.
 *
 * It holds no username. The current one stays in the application's own users table, where it
 * already was; this table holds only facts about it. Why a second table rather than columns on the
 * archive: cardinality (one row per account against many), and `change_required_at` must be
 * settable on an account with no release at all, such as a legacy account flagged on day one.
 */
class UsernameState extends Model
{
    protected $guarded = [];

    protected $casts = [
        'set_at'             => 'immutable_datetime',
        'change_required_at' => 'immutable_datetime',
        'created_at'         => 'immutable_datetime',
        'updated_at'         => 'immutable_datetime',
    ];

    public function getTable(): string
    {
        $table = config('laranail.username-history.states_table', 'username_states');

        return is_string($table) ? $table : 'username_states';
    }

    /**
     * The same connection as the archive table, deliberately: a username change writes both in one
     * transaction, and two configurable connections make that transaction impossible.
     */
    public function getConnectionName(): ?string
    {
        $connection = config('laranail.username-history.connection');

        return is_string($connection) ? $connection : parent::getConnectionName();
    }

    /** @return MorphTo<Model, $this> */
    public function user(): MorphTo
    {
        return $this->morphTo();
    }
}
