<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Escrow engine configuration
    |--------------------------------------------------------------------------
    | All financial behaviour is driven from here or from the database
    | (templates, workflow rules, risk rules). Nothing is hardcoded in
    | controllers or views.
    */

    'reference_prefix' => env('ESCROW_REFERENCE_PREFIX', 'ESC'),

    'currencies' => [
        'TZS' => ['name' => 'Tanzanian Shilling', 'decimals' => 2, 'symbol' => 'TZS'],
        'USD' => ['name' => 'US Dollar', 'decimals' => 2, 'symbol' => '$'],
    ],

    'default_currency' => env('ESCROW_DEFAULT_CURRENCY', 'TZS'),

    /*
    |--------------------------------------------------------------------------
    | Fees (basis points: 250 = 2.50%)
    |--------------------------------------------------------------------------
    */
    'fees' => [
        'platform_basis_points' => (int) env('ESCROW_FEE_BPS', 250),
        'platform_fee_cap' => env('ESCROW_FEE_CAP', null), // amount in transaction currency, null = no cap
        'gateway_basis_points' => (int) env('ESCROW_GATEWAY_FEE_BPS', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Deadlines and review periods (hours)
    |--------------------------------------------------------------------------
    */
    'deadlines' => [
        'funding_days' => (int) env('ESCROW_FUNDING_DAYS', 7),
        'delivery_days' => (int) env('ESCROW_DELIVERY_DAYS', 30),
        'review_hours' => (int) env('ESCROW_REVIEW_HOURS', 72),
        'dispute_response_hours' => (int) env('ESCROW_DISPUTE_RESPONSE_HOURS', 120),
        'evidence_hours' => (int) env('ESCROW_EVIDENCE_HOURS', 168),
        'invitation_days' => (int) env('ESCROW_INVITATION_DAYS', 14),
    ],

    /*
    |--------------------------------------------------------------------------
    | Release behaviour
    |--------------------------------------------------------------------------
    */
    'release' => [
        // Automatic release after the review period expires is only allowed
        // when the template enables it AND no dispute / hold / risk block is active.
        'allow_auto_release_after_review' => true,
        'min_release_amount' => '0.01',
    ],

    /*
    |--------------------------------------------------------------------------
    | Risk engine thresholds
    |--------------------------------------------------------------------------
    */
    'risk' => [
        'high_value_amount_tzs' => (int) env('ESCROW_RISK_HIGH_VALUE_TZS', 5000000),
        'critical_value_amount_tzs' => (int) env('ESCROW_RISK_CRITICAL_VALUE_TZS', 25000000),
        'failed_payment_window_hours' => 24,
        'failed_payment_threshold' => 3,
        'dispute_threshold' => 2,
        'recent_dispute_window_days' => 90,
        'medium_score' => 25,
        'high_score' => 50,
        'critical_score' => 75,
    ],

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    */
    'uploads' => [
        'disk' => 'local',
        'directory' => 'escrow-evidence',
        'max_kilobytes' => (int) env('ESCROW_UPLOAD_MAX_KB', 10240),
        'allowed_mimes' => ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv', 'zip'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment providers
    |--------------------------------------------------------------------------
    | The 'sandbox' driver is the only driver that can confirm funds without
    | external credentials. Every other adapter documents the production
    | integration contract and refuses to fabricate payment results.
    */
    'providers' => [
        'sandbox' => [
            'driver' => 'sandbox',
            'name' => 'Airlipa Sandbox Gateway',
            'enabled' => env('ESCROW_SANDBOX_PROVIDER', true),
            'webhook_secret' => env('ESCROW_SANDBOX_WEBHOOK_SECRET', 'sandbox-webhook-secret'),
        ],
        'pesapal' => [
            'driver' => 'http',
            'name' => 'Pesapal',
            'enabled' => env('PESAPAL_ENABLED', false),
            'base_url' => env('PESAPAL_BASE_URL'),
            'consumer_key' => env('PESAPAL_CONSUMER_KEY'),
            'consumer_secret' => env('PESAPAL_CONSUMER_SECRET'),
            'callback_url' => env('PESAPAL_CALLBACK_URL'),
        ],
        'selcom' => [
            'driver' => 'http',
            'name' => 'Selcom',
            'enabled' => env('SELCOM_ENABLED', false),
            'base_url' => env('SELCOM_BASE_URL'),
            'api_key' => env('SELCOM_API_KEY'),
            'api_secret' => env('SELCOM_API_SECRET'),
        ],
        'mpesa' => [
            'driver' => 'http',
            'name' => 'M-Pesa (Vodacom)',
            'enabled' => env('MPESA_ENABLED', false),
            'base_url' => env('MPESA_BASE_URL'),
            'consumer_key' => env('MPESA_CONSUMER_KEY'),
            'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
            'shortcode' => env('MPESA_SHORTCODE'),
            'passkey' => env('MPESA_PASSKEY'),
        ],
        'airtel' => [
            'driver' => 'http',
            'name' => 'Airtel Money',
            'enabled' => env('AIRTEL_ENABLED', false),
            'base_url' => env('AIRTEL_BASE_URL'),
            'client_id' => env('AIRTEL_CLIENT_ID'),
            'client_secret' => env('AIRTEL_CLIENT_SECRET'),
        ],
        'tigo' => [
            'driver' => 'http',
            'name' => 'Tigo Pesa',
            'enabled' => env('TIGO_ENABLED', false),
            'base_url' => env('TIGO_BASE_URL'),
            'api_key' => env('TIGO_API_KEY'),
            'api_secret' => env('TIGO_API_SECRET'),
        ],
        'bank' => [
            'driver' => 'http',
            'name' => 'Bank Transfer',
            'enabled' => env('BANK_TRANSFER_ENABLED', false),
            'base_url' => env('BANK_TRANSFER_BASE_URL'),
            'api_key' => env('BANK_TRANSFER_API_KEY'),
        ],
        'stripe' => [
            'driver' => 'http',
            'name' => 'Stripe (International cards)',
            'enabled' => env('STRIPE_ENABLED', false),
            'base_url' => 'https://api.stripe.com',
            'secret_key' => env('STRIPE_SECRET_KEY'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Role-based access control
    |--------------------------------------------------------------------------
    | Abilities map platform roles to allowed actions. Transaction-scoped
    | permissions (party relationships) are enforced by policies on top of
    | this matrix. Least privilege by default.
    */
    /*
    |--------------------------------------------------------------------------
    | Bank transfer collection account (direct-to-escrow bank lane)
    |--------------------------------------------------------------------------
    | Shown to payers when they fund escrow by bank transfer. Configure the
    | real collection account via environment variables; the empty defaults
    | make the gap obvious instead of hiding it.
    */
    'bank_transfer' => [
        'account_name' => env('ESCROW_BANK_TRANSFER_ACCOUNT_NAME', 'Airlipa Escrow Collections'),
        'bank_name' => env('ESCROW_BANK_TRANSFER_BANK_NAME', ''),
        'account_number' => env('ESCROW_BANK_TRANSFER_ACCOUNT_NUMBER', ''),
        'branch' => env('ESCROW_BANK_TRANSFER_BRANCH', ''),
    ],

    'abilities' => [
        'escrow.transactions.viewAny' => ['SUPER_ADMIN', 'FINANCE_ADMIN', 'COMPLIANCE_OFFICER', 'DISPUTE_OFFICER', 'SUPPORT_AGENT'],
        'escrow.transactions.manage' => ['SUPER_ADMIN', 'FINANCE_ADMIN'],
        'escrow.funding.confirm' => ['SUPER_ADMIN', 'FINANCE_ADMIN'],
        'escrow.release.approve' => ['SUPER_ADMIN', 'FINANCE_ADMIN'],
        'escrow.refund.approve' => ['SUPER_ADMIN', 'FINANCE_ADMIN'],
        'escrow.disputes.manage' => ['SUPER_ADMIN', 'DISPUTE_OFFICER'],
        'escrow.disputes.decide' => ['SUPER_ADMIN', 'DISPUTE_OFFICER'],
        'escrow.verification.manage' => ['SUPER_ADMIN', 'COMPLIANCE_OFFICER'],
        'escrow.risk.manage' => ['SUPER_ADMIN', 'COMPLIANCE_OFFICER'],
        'escrow.workflows.manage' => ['SUPER_ADMIN'],
        'escrow.providers.manage' => ['SUPER_ADMIN', 'FINANCE_ADMIN'],
        'escrow.templates.manage' => ['SUPER_ADMIN'],
        'escrow.audit.view' => ['SUPER_ADMIN', 'COMPLIANCE_OFFICER'],
        'escrow.settlements.view' => ['SUPER_ADMIN', 'FINANCE_ADMIN'],
        'escrow.users.manage' => ['SUPER_ADMIN', 'FINANCE_ADMIN', 'COMPLIANCE_OFFICER'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook processing
    |--------------------------------------------------------------------------
    */
    'webhooks' => [
        'tolerance_seconds' => 300,
    ],
];
