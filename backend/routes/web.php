<?php

use Illuminate\Support\Facades\Route;

Route::get('/{any?}', function () {
    $index = public_path('app/index.html');
    abort_unless(is_file($index), 503, 'Frontend build missing. Run npm run build in frontend/.');

    return response()->file($index, ['Content-Type' => 'text/html; charset=UTF-8']);
})->where('any', '^(?!api(?:/|$)|up$|app/|build/|assets/|storage/).*$');
