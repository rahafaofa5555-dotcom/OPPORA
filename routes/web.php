<?php

use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\CompanyApplicationController;
use App\Http\Controllers\CompanyOpportunityController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\CvController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\OpportunityController;
use App\Http\Controllers\StudentProfileController;
use App\Http\Middleware\ExpireIdleSession;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::view('/login', 'app')->name('login');

Route::middleware('guest:web')->group(function () {
    Route::post('/register', [AuthenticationController::class, 'register'])->middleware('throttle:register')->name('register.store');
    Route::post('/login', [AuthenticationController::class, 'login'])->middleware('throttle:login')->name('login.store');

    // Continue with Google (off unless GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are set).
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->middleware('throttle:20,1')->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:20,1')->name('google.callback');
    Route::get('/auth/google/pending', [GoogleAuthController::class, 'pending'])->name('google.pending');
    Route::post('/register/google', [GoogleAuthController::class, 'register'])->middleware('throttle:register')->name('google.register');
});

Route::middleware('auth:web')->group(function () {
    Route::get('/auth/session', [AuthenticationController::class, 'session'])->name('auth.session');
    Route::post('/logout', [AuthenticationController::class, 'logout'])->name('logout');
    Route::view('/student/dashboard', 'app')->middleware('role:student')->name('student.dashboard');
    Route::view('/company/dashboard', 'app')->middleware('role:company')->name('company.dashboard');
});

// Profiles (FR-03, FR-04). JSON endpoints used by the React pages.
Route::middleware(['auth:web', 'role:student'])->prefix('api/student')->group(function () {
    Route::get('/profile', [StudentProfileController::class, 'show'])->name('student.profile.show');
    Route::put('/profile', [StudentProfileController::class, 'update'])->name('student.profile.update');

    // CV management (FR-03, NFR-02): upload or replace, and open your own CV.
    Route::post('/cv', [CvController::class, 'store'])->name('student.cv.store');
    Route::get('/cv', [CvController::class, 'show'])->name('student.cv.show');

    Route::get('/applications', [ApplicationController::class, 'index'])->name('student.applications.index');
    Route::post('/applications', [ApplicationController::class, 'store'])->name('student.applications.store');
});

// Opportunities for students (FR-06): open ones with a future deadline.
Route::middleware(['auth:web', 'role:student'])->prefix('api')->group(function () {
    Route::get('/opportunities', [OpportunityController::class, 'index'])->name('opportunities.index');
    Route::get('/opportunities/{id}', [OpportunityController::class, 'show'])->whereNumber('id')->name('opportunities.show');
});

Route::middleware(['auth:web', 'role:company'])->prefix('api/company')->group(function () {
    Route::get('/profile', [CompanyProfileController::class, 'show'])->name('company.profile.show');
    Route::put('/profile', [CompanyProfileController::class, 'update'])->name('company.profile.update');

    // Manage opportunities (FR-05): publish, edit and close.
    Route::get('/opportunities', [CompanyOpportunityController::class, 'index'])->name('company.opportunities.index');
    Route::post('/opportunities', [CompanyOpportunityController::class, 'store'])->name('company.opportunities.store');
    Route::get('/opportunities/{opportunity}', [CompanyOpportunityController::class, 'show'])->name('company.opportunities.show');
    Route::put('/opportunities/{opportunity}', [CompanyOpportunityController::class, 'update'])->name('company.opportunities.update');
    Route::patch('/opportunities/{opportunity}/close', [CompanyOpportunityController::class, 'close'])->name('company.opportunities.close');

    // Review and update applications for the signed-in company's opportunities.
    Route::get('/opportunities/{opportunity}/applications', [CompanyApplicationController::class, 'index'])->name('company.applications.index');
    Route::get('/applications/{application}', [CompanyApplicationController::class, 'show'])->name('company.applications.show');
    Route::patch('/applications/{application}/status', [CompanyApplicationController::class, 'updateStatus'])->name('company.applications.status');
    Route::get('/applications/{application}/cv', [CvController::class, 'showForApplication'])->name('company.applications.cv');
});

// Uptime monitoring (NFR-04): checks the database and private storage.
// No session or cookies, so frequent checks leave nothing behind.
Route::get('/health', HealthController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        ExpireIdleSession::class,
    ])
    ->name('health');

// The React app handles every page. API routes (routes/api.php) are not affected.
Route::view('/{any?}', 'app')->where('any', '^(?!api).*$');
