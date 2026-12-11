<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\DisputeStatus;
use App\Enums\PlatformRole;
use App\Enums\RiskLevel;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Escrow\FilterTransactionsRequest;
use App\Models\Escrow\AuditLog;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\JournalEntry;
use App\Models\Escrow\PaymentProvider;
use App\Models\Escrow\ReconciliationRecord;
use App\Models\Escrow\RiskAssessment;
use App\Models\Escrow\SettlementRecord;
use App\Models\Escrow\TransactionDispute;
use App\Models\Escrow\TransactionTemplate;
use App\Models\Escrow\WorkflowExecution;
use App\Models\Escrow\WorkflowRule;
use App\Models\User;
use App\Services\Escrow\RiskEngine;
use App\Services\Escrow\WorkflowEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EscrowAdminController extends Controller
{
    public function index(): View
    {
        $excludedStatuses = [
            TransactionStatus::DRAFT->value,
            TransactionStatus::CANCELLED->value,
            TransactionStatus::EXPIRED->value,
        ];
        $currencyMetrics = EscrowTransaction::query()
            ->select('currency')
            ->selectRaw(
                'SUM(CASE WHEN status NOT IN (?, ?, ?) THEN amount ELSE 0 END) AS transaction_volume',
                $excludedStatuses,
            )
            ->selectRaw('SUM(funded_amount - released_amount - refunded_amount) AS secured_funds')
            ->selectRaw('SUM(released_amount) AS released_funds')
            ->selectRaw('SUM(fee_amount) AS platform_fees')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $databaseDriver = DB::connection()->getDriverName();
        $monthExpression = match ($databaseDriver) {
            'mysql', 'mariadb' => "DATE_FORMAT(escrow_transactions.created_at, '%Y-%m')",
            'sqlite' => "strftime('%Y-%m', escrow_transactions.created_at)",
            'pgsql' => "TO_CHAR(escrow_transactions.created_at, 'YYYY-MM')",
            'sqlsrv' => "FORMAT(escrow_transactions.created_at, 'yyyy-MM')",
            default => throw new \LogicException("Monthly escrow metrics are not supported for [{$databaseDriver}]."),
        };
        $monthlyRows = EscrowTransaction::query()
            ->selectRaw("{$monthExpression} AS month, currency, SUM(amount) AS volume")
            ->whereNotIn('status', $excludedStatuses)
            ->where('created_at', '>=', now()->startOfMonth()->subMonths(5))
            ->groupBy('month', 'currency')
            ->get()
            ->keyBy(fn (object $row): string => $row->month.'|'.$row->currency);
        $monthlyMaximums = $monthlyRows
            ->groupBy('currency')
            ->map(fn ($rows): float => (float) $rows->max('volume'));
        $chartMonths = collect(range(5, 0))
            ->map(fn (int $offset) => now()->startOfMonth()->subMonths($offset));
        $monthlyVolumeChart = $currencyMetrics->mapWithKeys(function (object $currency) use ($chartMonths, $monthlyMaximums, $monthlyRows): array {
            $maximum = $monthlyMaximums->get($currency->currency, 0);

            return [$currency->currency => $chartMonths->map(function ($month) use ($currency, $maximum, $monthlyRows): array {
                $volume = (float) ($monthlyRows->get($month->format('Y-m').'|'.$currency->currency)?->volume ?? 0);

                return [
                    'label' => $month->format('M'),
                    'volume' => $volume,
                    'width' => $maximum > 0 ? round($volume / $maximum * 100, 1) : 0,
                ];
            })];
        });
        $statusCounts = EscrowTransaction::query()
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $completed = EscrowTransaction::query()->where('status', TransactionStatus::COMPLETED->value)->count();
        $closed = EscrowTransaction::query()->whereIn('status', [
            TransactionStatus::COMPLETED->value,
            TransactionStatus::REFUNDED->value,
            TransactionStatus::CANCELLED->value,
            TransactionStatus::EXPIRED->value,
        ])->count();

        return view('admin.escrow.index', [
            'metrics' => [
                'total_transactions' => EscrowTransaction::query()->count(),
                'active_transactions' => EscrowTransaction::query()->whereNotIn('status', [
                    TransactionStatus::DRAFT->value,
                    TransactionStatus::COMPLETED->value,
                    TransactionStatus::REFUNDED->value,
                    TransactionStatus::CANCELLED->value,
                    TransactionStatus::EXPIRED->value,
                ])->count(),
                'completed' => $completed,
                'success_rate' => $closed > 0 ? round($completed / $closed * 100, 1) : null,
                'pending_funding' => EscrowTransaction::query()->whereIn('status', [
                    TransactionStatus::AWAITING_FUNDING->value,
                    TransactionStatus::PAYMENT_PROCESSING->value,
                ])->count(),
                'disputed' => EscrowTransaction::query()->where('status', TransactionStatus::DISPUTED->value)->count(),
                'risk_reviews' => RiskAssessment::query()->where('status', 'REVIEW')->count(),
            ],
            'currencyMetrics' => $currencyMetrics,
            'monthlyVolumeChart' => $monthlyVolumeChart,
            'statusCounts' => $statusCounts,
            'recentTransactions' => EscrowTransaction::query()->with([
                'creator',
                'parties.user',
                'activeDispute',
            ])->latest()->limit(8)->get(),
            'openDisputes' => TransactionDispute::query()->whereIn('status', ['OPEN', 'EVIDENCE_REQUESTED', 'UNDER_REVIEW', 'ESCALATED'])->count(),
            'riskReviews' => RiskAssessment::query()->where('status', 'REVIEW')->count(),
        ]);
    }

    public function transactions(FilterTransactionsRequest $request): View
    {
        $filters = $request->validated();
        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';
        $transactions = EscrowTransaction::query()
            ->filterBy($filters)
            ->with(['parties.user', 'creator', 'fundings', 'activeDispute'])
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        return view('admin.escrow.transactions', [
            'transactions' => $transactions,
            'filters' => $filters,
            'statuses' => TransactionStatus::values(),
            'industries' => TransactionTemplate::query()->distinct()->orderBy('industry')->pluck('industry'),
            'currencies' => array_keys((array) config('escrow.currencies')),
        ]);
    }

    public function disputes(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_column(DisputeStatus::cases(), 'value'))],
        ]);
        $query = TransactionDispute::query()->with([
            'transaction.parties.user',
            'opener',
            'assignee',
            'evidence.submitter',
        ])->latest();

        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }

        if ($search = $filters['search'] ?? null) {
            $term = '%'.$search.'%';
            $query->where(function (Builder $query) use ($term): void {
                $query->where('reason_code', 'like', $term)
                    ->orWhere('explanation', 'like', $term)
                    ->orWhereHas('transaction', function (Builder $transaction) use ($term): void {
                        $transaction->where('reference', 'like', $term)
                            ->orWhere('title', 'like', $term)
                            ->orWhereHas('parties', function (Builder $parties) use ($term): void {
                                $parties->where('invitation_email', 'like', $term)
                                    ->orWhereHas('user', function (Builder $users) use ($term): void {
                                        $users->where('name', 'like', $term)
                                            ->orWhere('email', 'like', $term);
                                    });
                            });
                    });
            });
        }

        return view('admin.escrow.disputes', [
            'disputes' => $query->paginate(15)->withQueryString(),
            'filters' => $filters,
            'statuses' => DisputeStatus::cases(),
        ]);
    }

    public function ledger(Request $request): View
    {
        $entries = JournalEntry::query()->with(['lines.account', 'transaction'])->latest('id')->paginate(15);

        return view('admin.escrow.ledger', ['entries' => $entries]);
    }

    public function risk(): View
    {
        return view('admin.escrow.risk', [
            'assessments' => RiskAssessment::query()->with(['transaction', 'user'])->latest()->paginate(15),
            'levels' => RiskLevel::cases(),
        ]);
    }

    public function clearRisk(Request $request, RiskAssessment $assessment, RiskEngine $risk): RedirectResponse
    {
        $validated = $request->validate(['notes' => ['required', 'string', 'max:1000']]);

        $risk->clear($assessment, $request->user(), $validated['notes']);

        return back()->with('status', 'Risk review cleared.');
    }

    public function providers(): View
    {
        return view('admin.escrow.providers', [
            'providers' => PaymentProvider::query()->get(),
        ]);
    }

    public function workflows(): View
    {
        return view('admin.escrow.workflows', [
            'rules' => WorkflowRule::query()->withCount('executions')->get(),
            'executions' => WorkflowExecution::query()->with(['rule', 'transaction'])->latest('id')->limit(20)->get(),
        ]);
    }

    public function runWorkflows(Request $request, WorkflowEngine $engine): RedirectResponse
    {
        $ran = $engine->processDue($request->user());

        return back()->with('status', sprintf('%d workflow action(s) executed.', $ran));
    }

    public function audit(Request $request): View
    {
        $query = AuditLog::query()->with('user')->latest('id');

        if ($search = $request->string('action')->toString()) {
            $query->where('action', 'like', "%{$search}%");
        }

        return view('admin.escrow.audit', [
            'logs' => $query->paginate(20)->withQueryString(),
        ]);
    }

    public function settlements(): View
    {
        return view('admin.escrow.settlements', [
            'settlements' => SettlementRecord::query()->with('release')->latest()->paginate(15),
            'reconciliations' => ReconciliationRecord::query()->latest()->limit(20)->get(),
        ]);
    }

    public function templates(): View
    {
        return view('admin.escrow.templates', [
            'templates' => TransactionTemplate::query()->withCount('transactions')->orderBy('industry')->get(),
        ]);
    }

    public function users(Request $request): View
    {
        $query = User::query()->with('verificationProfiles')->orderBy('name');

        if ($search = $request->string('q')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return view('admin.escrow.users', [
            'users' => $query->paginate(20)->withQueryString(),
            'roles' => PlatformRole::cases(),
            'search' => $search,
        ]);
    }

    public function updateUserRole(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:'.implode(',', array_column(PlatformRole::cases(), 'value'))],
        ]);

        $actor = $request->user();
        $newRole = PlatformRole::from($validated['role']);

        if ($newRole === PlatformRole::SUPER_ADMIN && $actor->role !== PlatformRole::SUPER_ADMIN) {
            abort(403, 'Only a super admin may grant the super admin role.');
        }

        if ((int) $user->id === (int) $actor->id && $newRole !== $actor->role) {
            return back()->withErrors(['role' => 'You cannot change your own role.']);
        }

        $previous = $user->role;
        $user->update(['role' => $newRole]);

        AuditLog::query()->create([
            'action' => 'admin.user.role_updated',
            'auditable_type' => $user::class,
            'auditable_id' => $user->id,
            'user_id' => $actor->id,
            'before' => ['role' => $previous?->value],
            'after' => ['role' => $newRole->value],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('status', "{$user->name} is now {$newRole->value}.");
    }

    public function updateUserVerification(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:APPROVED,REJECTED'],
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $profile = $user->verificationProfiles()->latest('id')->first();
        if ($profile === null) {
            return back()->withErrors(['status' => 'This user has no verification profile to review.']);
        }

        $actor = $request->user();
        $profile->update([
            'status' => $validated['status'],
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_notes' => $validated['review_notes'] ?? null,
        ]);

        if ($validated['status'] === 'APPROVED' && $profile->type === 'INDIVIDUAL') {
            $user->forceFill(['nida_verified_at' => now()])->save();
        }

        AuditLog::query()->create([
            'action' => 'admin.user.verification_reviewed',
            'auditable_type' => $profile::class,
            'auditable_id' => $profile->id,
            'user_id' => $actor->id,
            'after' => ['status' => $validated['status']],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('status', "Verification {$validated['status']} for {$user->name}.");
    }
}
