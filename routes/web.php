<?php

use Illuminate\Support\Facades\Route;

// The React app handles every page. API routes (routes/api.php) are not affected.
Route::view('/{any?}', 'app')->where('any', '^(?!api).*$');
