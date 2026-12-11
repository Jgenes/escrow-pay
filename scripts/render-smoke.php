<?php
// Boots the framework and renders every escrow-facing page as a real user.
declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;

$admin = \App\Models\User::query()->where('role', \App\Enums\PlatformRole::SUPER_ADMIN)->first()
    ?? \App\Models\User::query()->firstOrFail();

$transaction = \App\Models\Escrow\EscrowTransaction::query()->first();
if ($transaction === null) {
    $buyer = $admin;
    $seller = \App\Models\User::query()->where('id', '!=', $admin->id)->firstOrFail();
    $transaction = app(\App\Services\Escrow\TransactionService::class)->create([
        'industry' => 'FREELANCING',
        'title' => 'Smoke render engagement',
        'description' => 'Created by scripts/render-smoke.php to exercise the detail page.',
        'amount' => '100000.00',
        'currency' => 'TZS',
        'release_condition' => 'BUYER_CONFIRMATION',
        'payer_user_id' => (int) $buyer->id,
        'payees' => [['user_id' => (int) $seller->id, 'distribution_share' => 100]],
    ], $buyer);
    $transaction = app(\App\Services\Escrow\TransactionService::class)->sendInvitations($transaction->fresh(), $buyer);
}

$paths = [
    '/dashboard',
    '/escrow',
    '/escrow/create',
    '/escrow/'.$transaction->id,
    '/admin/escrow',
    '/admin/escrow/transactions',
    '/admin/escrow/disputes',
    '/admin/escrow/ledger',
    '/admin/escrow/risk',
    '/admin/escrow/providers',
    '/admin/escrow/workflows',
    '/admin/escrow/settlements',
    '/admin/escrow/templates',
    '/admin/escrow/users',
    '/admin/escrow/audit',
    '/settings/api-tokens',
    '/api/documentation',
    '/api/openapi.yaml',
];

$app['auth']->login($admin);

$exceptions = new class implements \Illuminate\Contracts\Debug\ExceptionHandler
{
    public ?\Throwable $last = null;

    public function shouldReport(\Throwable $e): bool
    {
        return true;
    }

    public function report(\Throwable $e): void
    {
        $this->last = $e;
    }

    public function render($request, \Throwable $e)
    {
        $this->last = $e;

        throw $e;
    }

    public function renderForConsole($output, \Throwable $e): void {}
};
$app->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, $exceptions);

$fail = 0;
foreach ($paths as $path) {
    $request = Request::create($path, 'GET');
    $request->setLaravelSession($app['session']->driver());
    $app['auth']->login($admin);
    $exceptions->last = null;
    try {
        $response = $kernel->handle($request);
        $status = $response->getStatusCode();
    } catch (\Throwable $e) {
        $status = 500;
        printf("ERR 500 %s\n    %s: %s\n", $path, $e::class, $e->getMessage());
        $fail++;
        continue;
    }
    $ok = $status < 400;
    printf("%s %3d %s\n", $ok ? 'OK ' : 'ERR', $status, $path);
    if (! $ok) {
        $fail++;
        echo substr(strip_tags((string) $response->getContent()), 0, 400)."\n";
    }
    $kernel->terminate($request, $response);
}
exit($fail > 0 ? 1 : 0);
