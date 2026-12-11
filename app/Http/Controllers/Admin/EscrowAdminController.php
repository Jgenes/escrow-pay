<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\RiskLevel;
use App\Http\Controllers\Controller;
use App\Models\Escrow\AuditLog;
use App\Models\Escrow\EscrowRelease;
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
use App\Services\Escrow\RiskEngine;
use App\Services\Escrow\WorkflowEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EscrowAdminController extends Controller
{
    public function index(): View
    {
        $volume = EscrowTransaction::query()->whereNotIn('status', ['DRAFT', 'CANCELLED', 'EXPIRED'])->sum('amount');
        $secured = EscrowTransaction::query()->sum('funded_amount');
        $released = EscrowTransaction::query()->sum('released_amount');
        $refunded = EscrowTransaction::query()->sum('refunded_amount');
        $fees = EscrowTransaction::query()->sum('fee_amount');

        return view('admin.escrow.index', [
            'metrics' => [
                'total_volume' => $volume,
                'secured_funds' => bcsub((string) $secured, (string) $released, 2),
                'released' => $released,
                'refunded' => $refunded,
                'platform_fees' => $fees,
                'pending_funding' => EscrowTransaction::query()->whereIn('status', ['AWAITING_FUNDING', 'PAYMENT_PROCESSING'])->count(),
                'disputed' => EscrowTransaction::query()->where('status', 'DISPUTED')->count(),
                'completed' => EscrowTransaction::query()->where('status', 'COMPLETED')->count(),
                'risk_reviews' => RiskAssessment::query()->where('status', 'REVIEW')->count(),
            ],
            'recentTransactions' => EscrowTransaction::query()->with('creator')->latest()->limit(8)->get(),
            'openDisputes' => TransactionDispute::query()->whereIn('status', ['OPEN', 'EVIDENCE_REQUESTED', 'UNDER_REVIEW', 'ESCALATED'])->count(),
            'riskReviews' => RiskAssessment::query()->where('status', 'REVIEW')->count(),
        ]);
    }

    public function transactions(Request $request): View
    {
        $query = EscrowTransaction::query()->with(['parties.user', 'creator'])->latest();

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%");
            });
        }

        return view('admin.escrow.transactions', [
            'transactions' => $query->paginate(15)->withQueryString(),
        ]);
    }

    public function disputes(): View
    {
        return view('admin.escrow.disputes', [
            'disputes' => TransactionDispute::query()->with(['transaction', 'opener', 'assignee'])->latest()->paginate(15),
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
        $query = \App\Models\User::query()->with('verificationProfiles')->orderBy('name');

        if ($search = $request->string('q')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return view('admin.escrow.users', [
            'users' => $query->paginate(20)->withQueryString(),
            'roles' => \App\Enums\PlatformRole::cases(),
            'search' => $search,
        ]);
    }

    public function updateUserRole(Request $request, \App\Models\User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:'.implode(',', array_column(\App\Enums\PlatformRole::cases(), 'value'))],
        ]);

        $actor = $request->user();
        $newRole = \App\Enums\PlatformRole::from($validated['role']);

        if ($newRole === \App\Enums\PlatformRole::SUPER_ADMIN && $actor->role !== \App\Enums\PlatformRole::SUPER_ADMIN) {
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

    public function updateUserVerification(Request $request, \App\Models\User $user): RedirectResponse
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
