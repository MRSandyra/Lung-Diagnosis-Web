<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DiagnosisController;
use App\Http\Controllers\AuthController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application.
|
*/

Route::get('/', function () {
    return view('home');
})->name('home');

// Authentication Routes
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Routes yang memerlukan authentication
Route::middleware('auth')->group(function () {
    Route::post('/upload', [DiagnosisController::class, 'uploadXray'])->middleware('throttle:10,1');
    Route::get('/xray/{filename}', [DiagnosisController::class, 'viewXray'])->name('xray.view');
    Route::get('/symptom', [DiagnosisController::class, 'showSymptomForm']);
    Route::post('/diagnosis', [DiagnosisController::class, 'processDiagnosis'])->middleware('throttle:5,1');
    Route::post('/profile/update', [\App\Http\Controllers\UserController::class, 'update'])->name('profile.update');
    Route::get('/user', [DiagnosisController::class, 'showUserDashboard'])->name('user.dashboard');
    
    // Route untuk riwayat dan pengaturan (jika diperlukan)
    Route::get('/history', function () {
        return view('history'); // Buat view ini jika diperlukan
    })->name('user.history');
    
    Route::get('/settings', function () {
        return view('settings'); // Buat view ini jika diperlukan
    })->name('user.settings');
});
