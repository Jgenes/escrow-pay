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

// Public, read-only shared contract view (behind a revocable share token).
Route::get('/contract/{token}', [\App\Http\Controllers\PublicContractController::class, 'show'])
    ->middleware('throttle:30,1')
    ->where('token', '[A-Za-z0-9]{16,128}')
    ->name('contract.shared');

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

    // ------------------------------------------------------------------
    // Escrow engine
    // ------------------------------------------------------------------
    Route::prefix('escrow')->name('escrow.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Escrow\TransactionController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Escrow\TransactionController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Escrow\TransactionController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/templates', [\App\Http\Controllers\Escrow\TransactionController::class, 'templates'])->name('templates');
        Route::get('/{transaction}', [\App\Http\Controllers\Escrow\TransactionController::class, 'show'])->name('show');

        Route::post('/{transaction}/invite', [\App\Http\Controllers\Escrow\TransactionController::class, 'sendInvitations'])->name('invite');
        Route::post('/{transaction}/share', [\App\Http\Controllers\Escrow\ContractShareController::class, 'store'])->middleware('throttle:10,1')->name('share.store');
        Route::post('/{transaction}/share/revoke', [\App\Http\Controllers\Escrow\ContractShareController::class, 'revoke'])->middleware('throttle:10,1')->name('share.revoke');
        Route::post('/{transaction}/accept', [\App\Http\Controllers\Escrow\TransactionController::class, 'accept'])->name('accept');
        Route::post('/{transaction}/decline', [\App\Http\Controllers\Escrow\TransactionController::class, 'decline'])->name('decline');
        Route::post('/{transaction}/cancel', [\App\Http\Controllers\Escrow\TransactionController::class, 'cancel'])->name('cancel');
        Route::post('/{transaction}/hold', [\App\Http\Controllers\Escrow\TransactionController::class, 'hold'])->name('hold');
        Route::post('/{transaction}/release-hold', [\App\Http\Controllers\Escrow\TransactionController::class, 'releaseHold'])->name('release-hold');

        Route::post('/{transaction}/fund', [\App\Http\Controllers\Escrow\FundingController::class, 'initiate'])->middleware('throttle:10,1')->name('fund');
        Route::post('/{transaction}/fund/wallet', [\App\Http\Controllers\Escrow\FundingController::class, 'fundFromWallet'])->middleware('throttle:10,1')->name('fund.wallet');
        Route::post('/{transaction}/fund/bank', [\App\Http\Controllers\Escrow\FundingController::class, 'initiateBankTransfer'])->middleware('throttle:10,1')->name('fund.bank');
        Route::post('/{transaction}/payments/{payment}/confirm', [\App\Http\Controllers\Escrow\FundingController::class, 'confirmPayment'])->middleware('throttle:10,1')->name('payments.confirm');
        Route::post('/{transaction}/fundings/{funding}/confirm', [\App\Http\Controllers\Escrow\FundingController::class, 'confirm'])->name('fundings.confirm');

        Route::post('/{transaction}/release', [\App\Http\Controllers\Escrow\ReleaseController::class, 'store'])->middleware('throttle:10,1')->name('release');
        Route::post('/{transaction}/refund', [\App\Http\Controllers\Escrow\RefundController::class, 'store'])->middleware('throttle:10,1')->name('refund');

        Route::post('/{transaction}/milestones/{milestone}/submit', [\App\Http\Controllers\Escrow\MilestoneController::class, 'submit'])->name('milestones.submit');
        Route::post('/{transaction}/milestones/{milestone}/approve', [\App\Http\Controllers\Escrow\MilestoneController::class, 'approve'])->name('milestones.approve');
        Route::post('/{transaction}/milestones/{milestone}/revision', [\App\Http\Controllers\Escrow\MilestoneController::class, 'requestRevision'])->name('milestones.revision');

        Route::post('/{transaction}/disputes', [\App\Http\Controllers\Escrow\DisputeController::class, 'store'])->middleware('throttle:10,1')->name('disputes.store');
        Route::post('/{transaction}/disputes/{dispute}/respond', [\App\Http\Controllers\Escrow\DisputeController::class, 'respond'])->name('disputes.respond');
        Route::post('/{transaction}/disputes/{dispute}/evidence', [\App\Http\Controllers\Escrow\DisputeController::class, 'evidence'])->middleware('throttle:10,1')->name('disputes.evidence');
        Route::post('/{transaction}/disputes/{dispute}/assign', [\App\Http\Controllers\Escrow\DisputeController::class, 'assign'])->name('disputes.assign');
        Route::post('/{transaction}/disputes/{dispute}/escalate', [\App\Http\Controllers\Escrow\DisputeController::class, 'escalate'])->name('disputes.escalate');
        Route::post('/{transaction}/disputes/{dispute}/withdraw', [\App\Http\Controllers\Escrow\DisputeController::class, 'withdraw'])->name('disputes.withdraw');
        Route::post('/{transaction}/disputes/{dispute}/decide', [\App\Http\Controllers\Escrow\DisputeController::class, 'decide'])->name('disputes.decide');

        Route::post('/{transaction}/messages', [\App\Http\Controllers\Escrow\MessageController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');
        Route::post('/{transaction}/evidence', [\App\Http\Controllers\Escrow\EvidenceController::class, 'store'])->middleware('throttle:10,1')->name('evidence.store');
        Route::get('/{transaction}/attachments/{attachment}/download', [\App\Http\Controllers\Escrow\EvidenceController::class, 'download'])->name('evidence.download');

        Route::post('/{transaction}/amendments', [\App\Http\Controllers\Escrow\AmendmentController::class, 'store'])->name('amendments.store');
        Route::post('/{transaction}/amendments/{amendment}/approve', [\App\Http\Controllers\Escrow\AmendmentController::class, 'approve'])->name('amendments.approve');
        Route::post('/{transaction}/amendments/{amendment}/reject', [\App\Http\Controllers\Escrow\AmendmentController::class, 'reject'])->name('amendments.reject');
    });

    // ------------------------------------------------------------------
    // Administrative escrow control center
    // ------------------------------------------------------------------
    Route::prefix('admin/escrow')->name('admin.escrow.')->middleware(\App\Http\Middleware\EnsurePlatformAbility::class.':escrow.transactions.viewAny')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'index'])->name('index');
        Route::get('/transactions', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'transactions'])->name('transactions');
        Route::get('/disputes', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'disputes'])->name('disputes');
        Route::get('/ledger', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'ledger'])->name('ledger');
        Route::get('/risk', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'risk'])->name('risk');
        Route::post('/risk/{assessment}/clear', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'clearRisk'])->name('risk.clear');
        Route::get('/providers', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'providers'])->name('providers');
        Route::get('/workflows', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'workflows'])->name('workflows');
        Route::post('/workflows/run', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'runWorkflows'])->name('workflows.run');
        Route::get('/audit', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'audit'])->name('audit');
        Route::get('/settlements', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'settlements'])->name('settlements');
        Route::get('/templates', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'templates'])->name('templates');

        Route::get('/users', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'users'])
            ->middleware(\App\Http\Middleware\EnsurePlatformAbility::class.':escrow.users.manage')->name('users');
        Route::patch('/users/{user}/role', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'updateUserRole'])
            ->middleware(\App\Http\Middleware\EnsurePlatformAbility::class.':escrow.users.manage')->name('users.role');
        Route::patch('/users/{user}/verification', [\App\Http\Controllers\Admin\EscrowAdminController::class, 'updateUserVerification'])
            ->middleware(\App\Http\Middleware\EnsurePlatformAbility::class.':escrow.verification.manage')->name('users.verification');
    });

    // ------------------------------------------------------------------
    // API access tokens (for the /api/escrow REST API)
    // ------------------------------------------------------------------
    Route::get('/settings/api-tokens', [\App\Http\Controllers\Api\ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::post('/settings/api-tokens', [\App\Http\Controllers\Api\ApiTokenController::class, 'store'])->name('api-tokens.store');
    Route::delete('/settings/api-tokens/{token}', [\App\Http\Controllers\Api\ApiTokenController::class, 'destroy'])->name('api-tokens.destroy');
});
