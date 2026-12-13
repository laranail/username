<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Tests\Fixtures;

use Illuminate\Database\Eloquent\SoftDeletes;

/** The same table as `User`, with soft deletes: removing one keeps the account and its history. */
class SoftUser extends User
{
    use SoftDeletes;
}
