<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One approved claim: an account allowed to hold a reserved name. */
class UsernameClaim extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'granted_at' => 'immutable_datetime',
    ];

    public function getTable(): string
    {
        $table = config('laranail.username.claims_table', 'username_claims');

        return is_string($table) ? $table : 'username_claims';
    }

    public function getConnectionName(): ?string
    {
        $connection = config('laranail.username.connection');

        return is_string($connection) ? $connection : parent::getConnectionName();
    }

    /** @return MorphTo<Model, $this> */
    public function user(): MorphTo
    {
        return $this->morphTo();
    }
}
