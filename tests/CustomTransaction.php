<?php

namespace AndreSuntoro\Database\Eloquent\Tests;

use AndreSuntoro\Database\Eloquent\SoftExpires;
use Illuminate\Database\Eloquent\Model;

class CustomTransaction extends Model
{
    use SoftExpires;

    const EXPIRED_AT = 'my_expired_at';
    const EXPIRED_AT_VALUE = 600;

    public $timestamps = false;

    protected $guarded = [];
}
