<?php

namespace App\Models;

use App\Enums\PlatformRole;
use App\Models\Escrow\ApiToken;
use App\Models\Escrow\AuditLog;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\RiskAssessment;
use App\Models\Escrow\TransactionMessage;
use App\Models\Escrow\TransactionParty;
use App\Models\Escrow\VerificationProfile;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'phone_number',
        'password',
        'role',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'control_number',
        'remember_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'nida_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => PlatformRole::class,
        ];
    }

    public function escrowParties(): HasMany
    {
        return $this->hasMany(TransactionParty::class);
    }

    public function createdTransactions(): HasMany
    {
        return $this->hasMany(EscrowTransaction::class, 'created_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TransactionMessage::class);
    }

    public function verificationProfiles(): HasMany
    {
        return $this->hasMany(VerificationProfile::class);
    }

    public function riskAssessments(): HasMany
    {
        return $this->hasMany(RiskAssessment::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function isStaff(): bool
    {
        return $this->role->isStaff();
    }

    /**
     * Config-driven RBAC check. Permissions are never hardcoded in
     * controllers; they live in config('escrow.abilities').
     */
    public function hasEscrowAbility(string $ability): bool
    {
        $abilities = (array) config('escrow.abilities');
        $roles = $abilities[$ability] ?? [];

        return in_array($this->role->value, $roles, true);
    }
}
