<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/ll', function () {
    if (! app()->environment(['local', 'testing'])) {
        abort(404);
    }

    Artisan::call('migrate', ['--force' => true]);

    return response()->json([
        'message' => 'Migrations completed.',
        'output' => Artisan::output(),
    ]);
});
