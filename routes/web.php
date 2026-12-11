<?php

use App\Http\Controllers\AuthenticationController;
use Illuminate\Support\Facades\Route;

Route::view('/login', 'app')->name('login');

Route::middleware('guest:web')->group(function () {
    Route::post('/register', [AuthenticationController::class, 'register'])->name('register.store');
    Route::post('/login', [AuthenticationController::class, 'login'])->name('login.store');
});

Route::middleware('auth:web')->group(function () {
    Route::get('/auth/session', [AuthenticationController::class, 'session'])->name('auth.session');
    Route::post('/logout', [AuthenticationController::class, 'logout'])->name('logout');
    Route::view('/student/dashboard', 'app')->middleware('role:student')->name('student.dashboard');
    Route::view('/company/dashboard', 'app')->middleware('role:company')->name('company.dashboard');
});

// The React app handles every page. API routes (routes/api.php) are not affected.
Route::view('/{any?}', 'app')->where('any', '^(?!api).*$');
