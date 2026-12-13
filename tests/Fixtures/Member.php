<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\Username\Concerns\HasUsername;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

/** A second authenticatable whose username lives in `handle`: proves the column is the model's say. */
class Member extends Authenticatable implements UsernameHolder
{
    use HasUsername;

    protected $table = 'members';

    protected $guarded = [];

    public function usernameColumn(): string
    {
        return 'handle';
    }
}
