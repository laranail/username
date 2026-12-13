<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\UsernameHistory\Concerns\HasUsernameHistory;

class User extends Authenticatable
{
    use HasUsernameHistory;

    protected $table = 'users';

    protected $guarded = [];
}
