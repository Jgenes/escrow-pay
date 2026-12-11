@php
    $items = [
        'overview' => ['route' => 'admin.escrow.index', 'label' => 'Overview'],
        'transactions' => ['route' => 'admin.escrow.transactions', 'label' => 'Transactions'],
        'disputes' => ['route' => 'admin.escrow.disputes', 'label' => 'Disputes'],
        'ledger' => ['route' => 'admin.escrow.ledger', 'label' => 'Ledger'],
        'risk' => ['route' => 'admin.escrow.risk', 'label' => 'Risk'],
        'providers' => ['route' => 'admin.escrow.providers', 'label' => 'Providers'],
        'workflows' => ['route' => 'admin.escrow.workflows', 'label' => 'Workflows'],
        'settlements' => ['route' => 'admin.escrow.settlements', 'label' => 'Settlements'],
        'templates' => ['route' => 'admin.escrow.templates', 'label' => 'Templates'],
        'users' => ['route' => 'admin.escrow.users', 'label' => 'Users'],
        'audit' => ['route' => 'admin.escrow.audit', 'label' => 'Audit'],
    ];
@endphp

<nav class="escrow-admin-nav" aria-label="Escrow administration">
    @foreach($items as $key => $item)
        <a href="{{ route($item['route']) }}" @if($active === $key) class="escrow-admin-nav-active" aria-current="page" @endif>
            {{ $item['label'] }}
        </a>
    @endforeach
</nav>
