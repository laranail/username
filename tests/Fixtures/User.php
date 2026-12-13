<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests\Fixtures;

use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\Username\Concerns\HasUsername;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

class User extends Authenticatable implements UsernameHolder
{
    use HasUsername;
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];
}
