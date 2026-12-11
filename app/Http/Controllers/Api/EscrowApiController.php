<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\JournalEntry;
use App\Models\Escrow\TransactionMilestone;
use App\Services\Escrow\FundingService;
use App\Services\Escrow\MilestoneService;
use App\Services\Escrow\DisputeService;
use App\Services\Escrow\RefundService;
use App\Services\Escrow\ReleaseService;
use App\Services\Escrow\TransactionService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Escrow REST API. Same services as the web UI — no parallel business
 * logic. All authorization is backend-enforced; amounts and statuses
 * from clients are treated as untrusted input.
 */
class EscrowApiController extends Controller
{
    public function __construct(
        private readonly TransactionService $transactions,
        private readonly FundingService $funding,
        private readonly ReleaseService $releases,
        private readonly RefundService $refunds,
        private readonly MilestoneService $milestones,
        private readonly DisputeService $disputes,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.read')) {
            return $denied;
        }

        $query = EscrowTransaction::query()->with(['parties.user', 'milestones']);

        if (! $request->user()->isStaff()) {
            $query->where(function ($q) use ($request) {
                $q->where('created_by', $request->user()->id)
                    ->orWhereHas('parties', fn ($p) => $p->where('user_id', $request->user()->id));
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return $this->ok($query->latest()->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.create')) {
            return $denied;
        }

        if ($request->user()->isStaff() && ! $request->user()->hasEscrowAbility('escrow.transactions.manage')) {
            return $this->fail('Your role is not authorized to create escrow transactions.', 403);
        }

        $validated = $request->validate([
            'industry' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount' => ['required', 'numeric', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'payee_user_id' => ['required', 'integer', 'exists:users,id'],
            'release_condition' => ['nullable', 'string', 'max:64'],
            'milestones' => ['nullable', 'array', 'max:20'],
            'milestones.*.name' => ['required_with:milestones', 'string', 'max:200'],
            'milestones.*.amount' => ['required_with:milestones', 'numeric', 'min:0'],
        ]);

        try {
            $transaction = $this->transactions->create([
                'industry' => $validated['industry'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'amount' => $validated['amount'],
                'currency' => strtoupper($validated['currency']),
                'release_condition' => $validated['release_condition'] ?? 'BUYER_CONFIRMATION',
                'payer_user_id' => (int) $request->user()->id,
                'payees' => [['user_id' => (int) $validated['payee_user_id'], 'distribution_share' => 100]],
                'milestones' => array_map(fn (array $m) => [
                    'name' => $m['name'],
                    'amount' => $m['amount'],
                ], $validated['milestones'] ?? []),
                'created_via' => 'api',
            ], $request->user());

            $transaction = $this->transactions->sendInvitations($transaction->fresh(), $request->user());

            return $this->ok($transaction->fresh(['parties.user', 'milestones']), 201, 'Transaction created.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function show(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.read')) {
            return $denied;
        }

        if (! $this->canView($request, $transaction)) {
            return $this->fail('Not a party to this transaction.', 403);
        }

        return $this->ok($transaction->load(['parties.user', 'milestones', 'fundings', 'releases', 'refunds', 'disputes', 'events']));
    }

    public function timeline(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.read')) {
            return $denied;
        }

        if (! $this->canView($request, $transaction)) {
            return $this->fail('Not a party to this transaction.', 403);
        }

        return $this->ok($transaction->events()->with('actor:id,name')->get());
    }

    public function ledger(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.read')) {
            return $denied;
        }

        if (! $this->canView($request, $transaction)) {
            return $this->fail('Not a party to this transaction.', 403);
        }

        $entries = JournalEntry::query()
            ->with('lines.account')
            ->where('escrow_transaction_id', $transaction->id)
            ->orderBy('id')
            ->get();

        return $this->ok($entries);
    }

    public function accept(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.accept')) {
            return $denied;
        }

        try {
            $transaction = $this->transactions->accept($transaction, $request->user());

            return $this->ok($transaction, 200, 'Invitation accepted.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function fund(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.fund')) {
            return $denied;
        }

        $validated = $request->validate([
            'provider_code' => ['required', 'string', 'max:32'],
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        try {
            $attempt = $this->funding->initiate(
                $transaction,
                $request->user(),
                $validated['provider_code'],
                isset($validated['amount']) ? number_format((float) $validated['amount'], 2, '.', '') : null,
            );

            return $this->ok($attempt, 201, 'Payment initiated.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        } catch (\App\Services\Payments\ProviderNotConfiguredException $e) {
            return $this->fail($e->getMessage(), 503);
        }
    }

    public function storeMilestone(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'milestones.manage')) {
            return $denied;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:1'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
        ]);

        $milestone = $transaction->milestones()->create([
            'sequence' => ((int) $transaction->milestones()->max('sequence')) + 1,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'amount' => number_format((float) $validated['amount'], 2, '.', ''),
            'currency' => $transaction->currency,
            'due_date' => $validated['due_date'] ?? null,
        ]);

        return $this->ok($milestone, 201, 'Milestone created.');
    }

    public function submitMilestone(Request $request, EscrowTransaction $transaction, TransactionMilestone $milestone): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'milestones.manage')) {
            return $denied;
        }

        abort_unless((int) $milestone->escrow_transaction_id === (int) $transaction->id, 404);

        try {
            $milestone = $this->milestones->submit($milestone, $request->user(), [], $request->input('note'));

            return $this->ok($milestone, 200, 'Milestone submitted.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function approveMilestone(Request $request, EscrowTransaction $transaction, TransactionMilestone $milestone): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'milestones.manage')) {
            return $denied;
        }

        abort_unless((int) $milestone->escrow_transaction_id === (int) $transaction->id, 404);

        try {
            $milestone = $this->milestones->approve($milestone, $request->user(), $request->input('note'));

            return $this->ok($milestone, 200, 'Milestone approved.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function release(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.release')) {
            return $denied;
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payee_user_id' => ['required', 'integer', 'exists:users,id'],
            'milestone_id' => ['nullable', 'integer', 'exists:transaction_milestones,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $release = $this->releases->release(
                $transaction,
                number_format((float) $validated['amount'], 2, '.', ''),
                (int) $validated['payee_user_id'],
                $request->user(),
                isset($validated['milestone_id']) ? (int) $validated['milestone_id'] : null,
                $validated['reason'] ?? null,
            );

            return $this->ok($release, 201, 'Funds released.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function storeDispute(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.disputes')) {
            return $denied;
        }

        $validated = $request->validate([
            'reason_code' => ['required', 'string', 'max:64'],
            'explanation' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $dispute = $this->disputes->open($transaction, $request->user(), $validated['reason_code'], $validated['explanation']);

            return $this->ok($dispute, 201, 'Dispute opened.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function refund(Request $request, EscrowTransaction $transaction): JsonResponse
    {
        if ($denied = $this->denyUnlessScoped($request, 'transactions.refund')) {
            return $denied;
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $refund = $this->refunds->refund(
                $transaction,
                number_format((float) $validated['amount'], 2, '.', ''),
                $request->user(),
                $validated['reason'],
            );

            return $this->ok($refund, 201, 'Funds refunded.');
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    /**
     * Token scopes are an additional restriction on top of the owner's role:
     * a token only receives the abilities it was issued with (null = all).
     * Every action is authorized server-side; the token itself is never
     * trusted beyond its recorded scope.
     */
    private function tokenAllows(Request $request, string $scope): bool
    {
        $token = $request->attributes->get('api_token');

        if ($token === null) {
            return true;
        }

        $abilities = trim((string) ($token->abilities ?? ''));
        if ($abilities === '') {
            return true;
        }

        return in_array($scope, array_map('trim', explode(',', $abilities)), true);
    }

    private function denyUnlessScoped(Request $request, string $scope): ?JsonResponse
    {
        return $this->tokenAllows($request, $scope)
            ? null
            : $this->fail('This API token does not have the "'.$scope.'" scope.', 403);
    }

    private function canView(Request $request, EscrowTransaction $transaction): bool
    {
        return $request->user()->isStaff()
            || (int) $transaction->created_by === (int) $request->user()->id
            || $transaction->parties()->where('user_id', $request->user()->id)->exists();
    }

    private function ok(mixed $data, int $status = 200, string $message = 'OK'): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'data' => null], $status);
    }
}
