<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Models\DepositRequest as BankDepositRequest;
use App\Models\Escrow\EscrowTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $terminalStatuses = array_map(
            static fn (TransactionStatus $status) => $status->value,
            array_filter(TransactionStatus::cases(), static fn (TransactionStatus $status) => $status->isTerminal()),
        );

        $escrowScope = EscrowTransaction::query()
            ->where(function ($query) use ($user) {
                $query->where('created_by', $user->id)
                    ->orWhereHas('parties', fn ($party) => $party->where('user_id', $user->id));
            });

        $escrowActiveCount = (clone $escrowScope)
            ->whereNotIn('status', $terminalStatuses)
            ->count();

        // Funds held in escrow for the user's live agreements, kept per currency.
        $escrowHeldByCurrency = (clone $escrowScope)
            ->whereNotIn('status', $terminalStatuses)
            ->selectRaw('currency, COALESCE(SUM(funded_amount - released_amount - refunded_amount), 0) as held')
            ->groupBy('currency')
            ->pluck('held', 'currency');

        return view('auth.dashboard', [
            'user' => $user,
            'escrowActiveCount' => $escrowActiveCount,
            'escrowHeldByCurrency' => $escrowHeldByCurrency,
        ]);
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
