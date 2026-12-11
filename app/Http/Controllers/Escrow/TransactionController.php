<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Enums\PartyRole;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Escrow\FilterTransactionsRequest;
use App\Models\DemoWallet;
use App\Models\Escrow\ContractShare;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionTemplate;
use App\Models\User;
use App\Services\Escrow\AuditLogger;
use App\Services\Escrow\TransactionLifecycle;
use App\Services\Escrow\TransactionService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(
        private readonly TransactionService $transactions,
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
    ) {}

    public function index(FilterTransactionsRequest $request): View
    {
        $filters = $request->validated();
        $query = $this->transactionQuery($request->user(), $filters);
        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';

        $transactions = (clone $query)
            ->with(['parties.user', 'creator', 'fundings', 'activeDispute'])
            ->orderBy($sort, $direction)
            ->paginate(10)
            ->withQueryString();

        $fundsByCurrency = (clone $query)
            ->select('currency')
            ->selectRaw('SUM(funded_amount - released_amount - refunded_amount) AS available_funds')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        return view('escrow.index', [
            'transactions' => $transactions,
            'statuses' => TransactionStatus::values(),
            'industries' => TransactionTemplate::query()->distinct()->orderBy('industry')->pluck('industry'),
            'currencies' => array_keys((array) config('escrow.currencies')),
            'filters' => $filters,
            'summary' => [
                'active' => (clone $query)->whereNotIn('status', [
                    TransactionStatus::DRAFT->value,
                    TransactionStatus::COMPLETED->value,
                    TransactionStatus::REFUNDED->value,
                    TransactionStatus::CANCELLED->value,
                    TransactionStatus::EXPIRED->value,
                ])->count(),
                'completed' => (clone $query)->where('status', TransactionStatus::COMPLETED->value)->count(),
                'disputed' => (clone $query)->where('status', TransactionStatus::DISPUTED->value)->count(),
                'fundsByCurrency' => $fundsByCurrency,
            ],
        ]);
    }

    public function create(): View
    {
        return view('escrow.create', [
            'templates' => TransactionTemplate::query()->where('is_active', true)->orderBy('industry')->get(),
            'currencies' => config('escrow.currencies'),
            'releaseConditions' => ['BUYER_CONFIRMATION', 'CLIENT_APPROVAL', 'SELLER_DELIVERY_CONFIRMATION', 'VERIFIED_DELIVERY', 'MILESTONE_COMPLETION', 'ADMIN_DECISION', 'REVIEW_PERIOD_EXPIRY'],
        ]);
    }

    public function templates(Request $request): JsonResponse
    {
        $industry = $request->string('industry')->toString();

        return response()->json([
            'success' => true,
            'data' => TransactionTemplate::query()
                ->where('is_active', true)
                ->when($industry !== '', fn ($q) => $q->where('industry', $industry))
                ->get(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function transactionQuery(User $user, array $filters): Builder
    {
        $query = EscrowTransaction::query()->filterBy($filters);

        if (! $user->isStaff()) {
            $query->where(function (Builder $query) use ($user): void {
                $query->where('created_by', $user->id)
                    ->orWhereHas('parties', fn (Builder $parties) => $parties->where('user_id', $user->id));
            });
        }

        return $query;
    }

    public function store(Request $request): RedirectResponse
    {
        // Ignore fully blank milestone rows so the wizard's starter row never
        // blocks a single-step deal.
        $request->merge([
            'milestones' => array_values(array_filter(
                (array) $request->input('milestones', []),
                static fn (array $m) => trim((string) ($m['name'] ?? '')) !== '' || trim((string) ($m['amount'] ?? '')) !== '',
            )),
        ]);

        $validated = $request->validate([
            'industry' => ['required', 'string', 'max:64'],
            'template_code' => ['nullable', 'string', 'exists:transaction_templates,code'],
            'transaction_type' => ['required', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount' => ['required', 'numeric', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'release_condition' => ['required', 'string', 'max:64'],
            'allow_partial_release' => ['sometimes', 'boolean'],
            'allow_partial_funding' => ['sometimes', 'boolean'],
            'allow_auto_release' => ['sometimes', 'boolean'],
            'funding_deadline_at' => ['nullable', 'date', 'after:now'],
            'delivery_deadline_at' => ['nullable', 'date', 'after:now'],
            'payee_email' => ['required', 'email', 'max:255'],
            'payee_share' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'milestones' => ['nullable', 'array', 'max:20', function ($attribute, $value, $fail) use ($request) {
                if (! is_array($value) || $value === []) {
                    return;
                }
                $sum = '0.00';
                foreach ($value as $milestone) {
                    $sum = bcadd($sum, number_format((float) ($milestone['amount'] ?? 0), 2, '.', ''), 2);
                }
                $amount = number_format((float) $request->input('amount'), 2, '.', '');
                if (bccomp($sum, $amount, 2) !== 0) {
                    $fail('Milestone amounts must add up to the transaction amount ('.$amount.').');
                }
            }],
            'milestones.*.name' => ['required_with:milestones', 'string', 'max:200'],
            'milestones.*.amount' => ['required_with:milestones', 'numeric', 'min:0'],
            'milestones.*.description' => ['nullable', 'string', 'max:2000'],
            'milestones.*.due_date' => ['nullable', 'date'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ], [
            'payee_email.required' => 'The receiving party must be identified by their account email.',
        ]);

        $payeeEmail = trim($validated['payee_email']);
        $payee = User::query()->where('email', $payeeEmail)->first()
            ?? User::query()->whereRaw('LOWER(email) = ?', [Str::lower($payeeEmail)])->first();

        if ($payee === null) {
            return back()
                ->withErrors(['payee_email' => 'No Airlipa account uses that email. Ask the receiving party to register first.'])
                ->withInput();
        }

        try {
            $transaction = $this->transactions->create([
                'industry' => $validated['industry'],
                'template_code' => $validated['template_code'] ?? null,
                'transaction_type' => $validated['transaction_type'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'terms' => ! empty($validated['terms']) ? ['body' => $validated['terms']] : null,
                'amount' => $validated['amount'],
                'currency' => strtoupper($validated['currency']),
                'release_condition' => $validated['release_condition'],
                'allow_partial_release' => (bool) ($validated['allow_partial_release'] ?? true),
                'allow_partial_funding' => (bool) ($validated['allow_partial_funding'] ?? false),
                'allow_auto_release' => (bool) ($validated['allow_auto_release'] ?? false),
                'funding_deadline_at' => $validated['funding_deadline_at'] ?? null,
                'delivery_deadline_at' => $validated['delivery_deadline_at'] ?? null,
                'payer_user_id' => (int) $request->user()->id,
                'payees' => [[
                    'user_id' => (int) $payee->id,
                    'invitation_email' => $validated['payee_email'],
                    'distribution_share' => $validated['payee_share'] ?? 100,
                ]],
                'milestones' => array_map(fn (array $m) => [
                    'name' => $m['name'],
                    'amount' => $m['amount'],
                    'description' => $m['description'] ?? null,
                    'due_date' => $m['due_date'] ?? null,
                ], $validated['milestones'] ?? []),
                'created_via' => 'web',
            ], $request->user());

            $transaction = $this->transactions->sendInvitations($transaction->fresh(), $request->user());
        } catch (DomainException $e) {
            return back()
                ->withErrors(['form' => $e->getMessage()])
                ->withInput();
        }

        return redirect()->route('escrow.show', $transaction)
            ->with('status', 'Transaction '.$transaction->reference.' created and invitations sent.');
    }

    public function show(Request $request, EscrowTransaction $transaction): View
    {
        $this->authorizeView($request->user(), $transaction);

        $transaction->load([
            'parties.user',
            'creator',
            'milestones.deliverables',
            'milestones.attachments',
            'events.actor',
            'fundings',
            'paymentAttempts',
            'releases.payee',
            'refunds.payer',
            'disputes.opener',
            'disputes.assignee',
            'disputes.evidence.submitter',
            'messages.user',
            'attachments',
            'amendments.requester',
            'agreements',
            'fees',
            'riskAssessments',
        ]);

        $journalEntries = DB::table('journal_entries')
            ->join('journal_entry_lines', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.escrow_transaction_id', $transaction->id)
            ->select('journal_entries.*')
            ->distinct()
            ->orderByDesc('journal_entries.id')
            ->get();

        $journalLines = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_entry_lines.ledger_account_id')
            ->where('journal_entries.escrow_transaction_id', $transaction->id)
            ->select('journal_entry_lines.*', 'ledger_accounts.code as account_code', 'ledger_accounts.name as account_name')
            ->orderBy('journal_entry_lines.id')
            ->get();

        $user = $request->user();

        return view('escrow.show', [
            'transaction' => $transaction,
            'journalEntries' => $journalEntries,
            'journalLines' => $journalLines,
            'canRelease' => $this->canRelease($user, $transaction),
            'canRefund' => $this->canRefund($user, $transaction),
            'canDispute' => $this->canDispute($user, $transaction),
            'canHold' => $user->hasEscrowAbility('escrow.risk.manage') || $user->hasEscrowAbility('escrow.transactions.manage'),
            'canDecideDispute' => $user->hasEscrowAbility('escrow.disputes.decide'),
            'isPayer' => $transaction->parties()->where('user_id', $user->id)->whereIn('role', [PartyRole::BUYER->value, PartyRole::CLIENT->value])->exists(),
            'isPayee' => $transaction->parties()->where('user_id', $user->id)->whereIn('role', [PartyRole::SELLER->value, PartyRole::PROVIDER->value, PartyRole::CONTRACTOR->value])->exists(),
            'isParty' => $transaction->parties()->where('user_id', $user->id)->exists(),
            'activeShare' => ContractShare::query()->where('transaction_id', $transaction->id)->active()->latest('id')->first(),
            'walletBalance' => DemoWallet::query()->where('user_id', $user->id)->value('balance'),
            'user' => $user,
        ]);
    }

    public function sendInvitations(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $this->transactions->sendInvitations($transaction, $request->user());

        return back()->with('status', 'Invitations sent.');
    }

    public function accept(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $request->validate(['terms_accepted' => ['accepted']]);

        $this->transactions->accept($transaction, $request->user());

        return back()->with('status', 'You have joined the transaction. Funding is now open.');
    }

    public function decline(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->transactions->decline($transaction, $request->user(), $validated['reason'] ?? null);

        return redirect()->route('escrow.index')->with('status', 'Invitation declined.');
    }

    public function cancel(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $this->lifecycle->transition($transaction, TransactionStatus::CANCELLED, $request->user(), $validated['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Transaction cancelled.');
    }

    public function hold(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $this->lifecycle->transition($transaction, TransactionStatus::ON_HOLD, $request->user(), $validated['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Transaction placed on hold.');
    }

    public function releaseHold(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        if ($transaction->status !== TransactionStatus::ON_HOLD || $transaction->previous_status === null) {
            return back()->withErrors(['reason' => 'This transaction is not on hold.']);
        }

        try {
            $this->lifecycle->transition($transaction, TransactionStatus::from($transaction->previous_status), $request->user(), 'Hold lifted.');
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Hold lifted.');
    }

    private function authorizeView(User $user, EscrowTransaction $transaction): void
    {
        if ($user->isStaff()) {
            return;
        }

        $isParty = $transaction->parties()->where('user_id', $user->id)->exists()
            || (int) $transaction->created_by === (int) $user->id;

        abort_unless($isParty, 403, 'You are not a party to this transaction.');
    }

    private function canRelease(User $user, EscrowTransaction $transaction): bool
    {
        if (! $transaction->status->isFunded() || $transaction->status === TransactionStatus::ON_HOLD) {
            return false;
        }

        if ($user->hasEscrowAbility('escrow.release.approve')) {
            return true;
        }

        return $transaction->parties()->where('user_id', $user->id)->whereIn('role', ['BUYER', 'CLIENT'])->exists();
    }

    private function canRefund(User $user, EscrowTransaction $transaction): bool
    {
        if (! $transaction->status->isFunded()) {
            return false;
        }

        return $user->hasEscrowAbility('escrow.refund.approve')
            || $transaction->parties()->where('user_id', $user->id)->whereIn('role', ['BUYER', 'CLIENT'])->exists();
    }

    private function canDispute(User $user, EscrowTransaction $transaction): bool
    {
        return $transaction->status->isFunded()
            && ! $transaction->activeDispute()->exists()
            && $transaction->parties()->where('user_id', $user->id)->exists();
    }
}
