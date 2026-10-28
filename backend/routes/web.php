<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['service' => 'maruderm-crm', 'status' => 'ok']);
});
