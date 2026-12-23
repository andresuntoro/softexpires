<?php

namespace AndreSuntoro\Database\Eloquent\Tests;

use AndreSuntoro\Database\Eloquent\SoftExpires;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use SoftExpires;

    public $timestamps = false;

    protected $guarded = [];
}
