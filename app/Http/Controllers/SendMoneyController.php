<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DemoTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SendMoneyController extends Controller
{
    private const MOBILE_MONEY_PROVIDERS = [
        'mpesa' => 'M-Pesa',
        'mixx' => 'Mixx by Yas',
        'airtel_money' => 'Airtel Money',
        'selcom' => 'Selcom',
    ];

    private const BANK_PROVIDERS = [
        'crdb' => 'CRDB Bank',
        'nmb' => 'NMB Bank',
        'nbc' => 'NBC Bank',
        'selcom' => 'Selcom',
    ];

    public function __construct(private DemoTransferService $demoTransferService) {}

    public function create(Request $request): View
    {
        $user = $this->authenticatedUser($request);

        return view('auth.send', [
            'user' => $user,
            'wallet' => $this->demoTransferService->walletFor($user),
            'recentTransfers' => $this->demoTransferService->recentTransfers($user),
            'mobileProviders' => self::MOBILE_MONEY_PROVIDERS,
            'bankProviders' => self::BANK_PROVIDERS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $method = (string) $request->input('send_method');

        $methodRules = match ($method) {
            'mobile_money' => [
                'mobile_provider' => ['required', Rule::in(array_keys(self::MOBILE_MONEY_PROVIDERS))],
                'recipient_phone' => ['required', 'regex:/^[0-9]{9}$/'],
            ],
            'bank' => [
                'bank_provider' => ['required', Rule::in(array_keys(self::BANK_PROVIDERS))],
                'recipient_name' => ['required', 'string', 'max:120'],
                'account_number' => ['required', 'regex:/^[0-9]{6,20}$/'],
            ],
            'airlipa' => [
                'recipient_identifier' => ['required', 'regex:/^(?:[0-9]{9}|[0-9]{12})$/'],
            ],
            default => [],
        };

        $validator = Validator::make($request->all(), array_merge([
            'send_method' => ['required', Rule::in(DemoTransferService::METHODS)],
            'amount' => ['required', 'integer', 'min:1', 'max:'.DemoTransferService::MAX_TRANSFER_AMOUNT],
        ], $methodRules));

        if ($validator->fails()) {
            return redirect()->route('send.create')
                ->withErrors($validator)
                ->withInput($request->except(['account_number', '_token']))
                ->with('active_send_tab', $method);
        }

        $validated = $validator->validated();
        $request->request->remove('account_number');
        $request->query->remove('account_number');

        $transfer = $this->demoTransferService->send(
            $this->authenticatedUser($request),
            $validated,
        );

        return redirect()->route('send.create')
            ->with('active_send_tab', $transfer->method)
            ->with('send_notice', 'Demo transfer recorded. No real money moved. Reference: '.$transfer->reference);
    }

    public function storePhoneNumber(Request $request): RedirectResponse
    {
        $user = $this->authenticatedUser($request);
        $validated = $request->validate([
            'phone_number' => [
                'required',
                'regex:/^[0-9]{9}$/',
                Rule::unique('users', 'phone_number')->ignore($user->getKey()),
            ],
        ]);

        $user->update(['phone_number' => $validated['phone_number']]);

        return redirect()->route('send.create')
            ->with('send_notice', 'Your Airlipa number has been saved. Other demo users can now send to this number.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
