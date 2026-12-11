<?php

namespace App\Services;

use App\Models\DemoTransfer;
use App\Models\DemoWallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DemoTransferService
{
    public const OPENING_BALANCE = 1000000;

    public const MAX_TRANSFER_AMOUNT = 500000;

    public const DAILY_SEND_LIMIT = 1000000;

    public const MIN_EXTERNAL_FEE = 500;

    public const MAX_EXTERNAL_FEE = 5000;

    public const METHODS = ['mobile_money', 'bank', 'airlipa'];

    public function walletFor(User $user): DemoWallet
    {
        return DemoWallet::query()->firstOrCreate(
            ['user_id' => $user->getKey()],
            ['balance' => self::OPENING_BALANCE],
        );
    }

    /**
     * @return Collection<int, DemoTransfer>
     */
    public function recentTransfers(User $user): Collection
    {
        return DemoTransfer::query()
            ->with([
                'sender:id,name,phone_number',
                'recipient:id,name,phone_number',
            ])
            ->where(function (Builder $query) use ($user): void {
                $query->where('sender_user_id', $user->getKey())
                    ->orWhere('recipient_user_id', $user->getKey());
            })
            ->latest()
            ->limit(8)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function send(User $sender, array $data): DemoTransfer
    {
        $method = (string) ($data['send_method'] ?? '');
        $amount = (int) ($data['amount'] ?? 0);

        if (! in_array($method, self::METHODS, true)) {
            throw ValidationException::withMessages([
                'send_method' => 'Choose a valid demo send method.',
            ]);
        }

        if ($amount < 1 || $amount > self::MAX_TRANSFER_AMOUNT) {
            throw ValidationException::withMessages([
                'amount' => 'Enter an amount between TZS 1 and TZS '.number_format(self::MAX_TRANSFER_AMOUNT).'.',
            ]);
        }

        return DB::transaction(function () use ($sender, $data, $method, $amount): DemoTransfer {
            $recipient = null;
            $recipientIdentifier = null;
            $isControlNumberRecipient = false;

            if ($method === 'airlipa') {
                $recipientIdentifier = (string) $data['recipient_identifier'];
                $isControlNumberRecipient = strlen($recipientIdentifier) === 12;

                $recipient = User::query()
                    ->where(
                        $isControlNumberRecipient ? 'control_number' : 'phone_number',
                        $recipientIdentifier,
                    )
                    ->first();

                if ($recipient === null || $recipient->is($sender)) {
                    throw ValidationException::withMessages([
                        'recipient_identifier' => 'Enter the phone number or control number of another registered Airlipa user.',
                    ]);
                }
            }

            $walletUserIds = collect([$sender->getKey(), $recipient?->getKey()])
                ->filter()
                ->unique()
                ->sort()
                ->values();

            foreach ($walletUserIds as $userId) {
                DemoWallet::query()->firstOrCreate(
                    ['user_id' => $userId],
                    ['balance' => self::OPENING_BALANCE],
                );
            }

            $wallets = DemoWallet::query()
                ->whereIn('user_id', $walletUserIds)
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $senderWallet = $wallets->get($sender->getKey());
            $fee = $this->feeFor($method, $amount);
            $dailyAmount = (int) DemoTransfer::query()
                ->where('sender_user_id', $sender->getKey())
                ->where('created_at', '>=', now()->startOfDay())
                ->sum('amount');

            if ($dailyAmount + $amount > self::DAILY_SEND_LIMIT) {
                throw ValidationException::withMessages([
                    'amount' => 'You have reached the TZS '.number_format(self::DAILY_SEND_LIMIT).' demo daily send limit.',
                ]);
            }

            if ($senderWallet->balance < $amount + $fee) {
                throw ValidationException::withMessages([
                    'amount' => 'Your demo balance is not enough to cover this amount and the demo fee.',
                ]);
            }

            $senderWallet->balance -= $amount + $fee;
            $senderWallet->save();

            if ($recipient !== null) {
                $recipientWallet = $wallets->get($recipient->getKey());
                $recipientWallet->balance += $amount;
                $recipientWallet->save();
            }

            return DemoTransfer::query()->create([
                'sender_user_id' => $sender->getKey(),
                'recipient_user_id' => $recipient?->getKey(),
                'method' => $method,
                'provider' => match ($method) {
                    'mobile_money' => $data['mobile_provider'],
                    'bank' => $data['bank_provider'],
                    default => null,
                },
                'recipient_phone' => $method === 'mobile_money'
                    ? $data['recipient_phone']
                    : ($method === 'airlipa' && ! $isControlNumberRecipient
                        ? $recipientIdentifier
                        : null),
                'recipient_account_last_four' => $method === 'bank'
                    ? substr((string) $data['account_number'], -4)
                    : null,
                'amount' => $amount,
                'fee' => $fee,
                'status' => 'simulated',
                'reference' => 'DEMO-'.Str::uuid(),
            ]);
        });
    }

    public function feeFor(string $method, int $amount): int
    {
        if ($method === 'airlipa') {
            return 0;
        }

        return min(
            self::MAX_EXTERNAL_FEE,
            max(self::MIN_EXTERNAL_FEE, intdiv($amount + 99, 100)),
        );
    }

    /**
     * Debit the payer's Airlipa Wallet to fund escrow. The wallet movement
     * is recorded so it appears in the payer's transfer history.
     */
    public function fundEscrow(User $payer, int $amount, string $transactionReference): DemoTransfer
    {
        if ($amount < 1) {
            throw new DomainException('Wallet transfers must be at least TZS 1.');
        }

        return DB::transaction(function () use ($payer, $amount, $transactionReference): DemoTransfer {
            $this->walletFor($payer);

            $wallet = DemoWallet::query()
                ->where('user_id', $payer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($wallet->balance < $amount) {
                throw new DomainException(
                    'Your Airlipa Wallet balance of TZS '.number_format($wallet->balance).' is not enough for this transfer.',
                );
            }

            $wallet->balance -= $amount;
            $wallet->save();

            return DemoTransfer::query()->create([
                'sender_user_id' => $payer->getKey(),
                'recipient_user_id' => null,
                'method' => 'airlipa',
                'provider' => 'escrow',
                'recipient_account_last_four' => substr($transactionReference, -4),
                'amount' => $amount,
                'fee' => 0,
                'status' => 'completed',
                'reference' => 'ESCW-'.Str::upper(Str::random(12)),
            ]);
        });
    }

    /**
     * Credit a refund back to the payer's Airlipa Wallet.
     */
    public function creditEscrowRefund(User $payer, int $amount, string $reference): DemoTransfer
    {
        if ($amount < 1) {
            throw new DomainException('Wallet refunds must be at least TZS 1.');
        }

        return DB::transaction(function () use ($payer, $amount, $reference): DemoTransfer {
            $this->walletFor($payer);

            $wallet = DemoWallet::query()
                ->where('user_id', $payer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $wallet->balance += $amount;
            $wallet->save();

            return DemoTransfer::query()->create([
                'sender_user_id' => $payer->getKey(),
                'recipient_user_id' => null,
                'method' => 'airlipa',
                'provider' => 'escrow',
                'recipient_account_last_four' => substr($reference, -4),
                'amount' => $amount,
                'fee' => 0,
                'status' => 'completed',
                'reference' => 'ESCR-'.Str::upper(Str::random(12)),
            ]);
        });
    }

}
