<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Simtabi\Laranail\UsernameHistory\Support\Username;

/**
 * One released username: a handle an account has stopped using.
 *
 * The user side is a morph, not a foreign key: applications with several authenticatable models
 * (users, admins) share one table, and the purge on deletion is the trait's job because a morph
 * cannot cascade.
 *
 * **`set_at` here describes the username THIS ROW holds**, copied off the state row at the moment
 * that username was released, so a row reads: set at `set_at`, origin `origin`, released at
 * `released_at`, a complete per-handle lifetime. `UsernameState` owns the same-named fact for the
 * username that is current NOW. Neither is a copy of the other; said in both docblocks, because the
 * two looking alike is how a second owner gets invented later.
 */
class UsernameHistory extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'set_at'      => 'immutable_datetime',
        'released_at' => 'immutable_datetime',
    ];

    public function getTable(): string
    {
        $table = config('laranail.username-history.table', 'username_histories');

        return is_string($table) ? $table : 'username_histories';
    }

    public function getConnectionName(): ?string
    {
        $connection = config('laranail.username-history.connection');

        return is_string($connection) ? $connection : parent::getConnectionName();
    }

    /**
     * The account that held the handle.
     *
     * @return MorphTo<Model, $this>
     */
    public function user(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Releases of one handle, compared the way the package compares everywhere.
     *
     * @param Builder<UsernameHistory> $query
     */
    public function scopeNamed(Builder $query, string $username): void
    {
        $query->where('username', Username::normalise($username));
    }

    /**
     * Releases at or after $since: the ones a reserve window still holds.
     *
     * @param Builder<UsernameHistory> $query
     */
    public function scopeReleasedSince(Builder $query, DateTimeInterface $since): void
    {
        $query->where('released_at', '>=', $since);
    }
}
