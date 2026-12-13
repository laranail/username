<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** An account without `HasUsername`: the shape authkit's profile action writes to on its own. */
class PlainUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}
