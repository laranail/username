<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\UsernameHistory\Concerns\HasUsernameHistory;

/** A second authenticatable whose username lives in `handle`: proves the column is the model's say. */
class Member extends Authenticatable
{
    use HasUsernameHistory;

    protected $table = 'members';

    protected $guarded = [];

    public function usernameColumn(): string
    {
        return 'handle';
    }
}
