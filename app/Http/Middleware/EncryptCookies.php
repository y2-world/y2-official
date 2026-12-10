<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array
     */
    protected $except = [
        // Yuki's Setlists の一覧の表示（card / compact）。画面の JS が書き、アーティストのページのふだんの並びに使う
        'slListView',
    ];
}
