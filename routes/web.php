<?php

use App\Http\Controllers\Auth\EmailOtpController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NidaKycController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\ControlNumberController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SendMoneyController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('register.store');

    Route::get('/nida-verification', [NidaKycController::class, 'create'])->name('nida.show');
    Route::post('/nida-verification', [NidaKycController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('nida.store');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');

    Route::get('/verify-email-otp', [EmailOtpController::class, 'create'])->name('otp.show');
    Route::post('/verify-email-otp', [EmailOtpController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('otp.store');
    Route::post('/verify-email-otp/resend', [EmailOtpController::class, 'resend'])
        ->middleware('throttle:3,1')
        ->name('otp.resend');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/deposit', [DashboardController::class, 'createDeposit'])->name('deposit.create');
    Route::post('/deposit', [DashboardController::class, 'storeDeposit'])
        ->middleware('throttle:5,1')
        ->name('deposit.store');
    Route::post('/deposit/bank', [DashboardController::class, 'storeBankDeposit'])
        ->middleware('throttle:5,1')
        ->name('deposit.bank.store');
    Route::get('/send', [SendMoneyController::class, 'create'])->name('send.create');
    Route::post('/send', [SendMoneyController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('send.store');
    Route::post('/send/phone-number', [SendMoneyController::class, 'storePhoneNumber'])
        ->middleware('throttle:5,1')
        ->name('send.phone-number.store');
    Route::get('/control-numbers', [ControlNumberController::class, 'show'])->name('control-numbers.show');
    Route::post('/control-numbers', [ControlNumberController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('control-numbers.store');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
