<?php

namespace AndreSuntoro\Database\Eloquent\Tests;

use Illuminate\Database\Eloquent\SoftDeletes;

class SoftDeletingTransaction extends Transaction
{
    use SoftDeletes;

    protected $table = 'transactions';
}
