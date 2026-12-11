<?php

namespace App\Http\Controllers;

use App\Models\DepositRequest as BankDepositRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        return view('auth.dashboard', ['user' => $request->user()]);
    }

    public function createDeposit(Request $request): View
    {
        return view('auth.deposit', ['user' => $request->user()]);
    }

    public function storeDeposit(Request $request): RedirectResponse
    {
        $request->validate([
            'country' => ['required', 'in:TZ'],
            'amount' => ['required', 'numeric', 'min:1'],
            'phone_number' => ['required', 'regex:/^[0-9]{9}$/'],
        ]);

        return redirect()->route('deposit.create')
            ->with('deposit_notice', 'Mobile money deposits are not available yet. No funds were charged.');
    }

    public function storeBankDeposit(Request $request): RedirectResponse
    {
        $transactionReference = $request->input('transaction_reference');

        if (is_string($transactionReference)) {
            $request->merge(['transaction_reference' => trim($transactionReference)]);
        }

        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:120'],
            'account_holder_name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999999999.99', 'decimal:0,2'],
            'transaction_reference' => ['required', 'string', 'max:100', 'unique:deposit_requests,transaction_reference'],
            'transfer_date' => ['required', 'date', 'before_or_equal:today'],
            'transfer_completed' => ['accepted'],
        ]);

        BankDepositRequest::query()->create([
            'user_id' => $request->user()->id,
            'bank_name' => $validated['bank_name'],
            'account_holder_name' => $validated['account_holder_name'],
            'amount' => $validated['amount'],
            'transaction_reference' => $validated['transaction_reference'],
            'transfer_date' => $validated['transfer_date'],
            'status' => 'pending',
        ]);

        return redirect()->route('deposit.create')
            ->with('active_deposit_tab', 'bank')
            ->with('deposit_notice', 'Your bank deposit request was submitted for verification. Your wallet will only be credited after the transfer is confirmed.');
    }
}
