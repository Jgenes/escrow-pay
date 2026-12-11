@extends('auth.dashboard-layout')

@section('title', 'Templates | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Templates'])

            <main class="account-main escrow-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Templates</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                @include('admin.escrow.partials.navigation', ['active' => 'templates'])

                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>Code</th><th>Industry</th><th>Name</th><th>Type</th><th>Transactions</th><th>Active</th></tr></thead>
                        <tbody>
                            @foreach($templates as $template)
                                <tr>
                                    <td><code>{{ $template->code }}</code></td>
                                    <td>{{ $template->industry }}</td>
                                    <td>{{ $template->name }}</td>
                                    <td>{{ $template->transaction_type }}</td>
                                    <td>{{ $template->transactions_count }}</td>
                                    <td>{{ $template->is_active ? 'Yes' : 'No' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>
@endsection
