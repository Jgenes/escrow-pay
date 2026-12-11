<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#f5f6fb">
        <title>@yield('title', 'Airlipa account')</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="auth-page">
        <div class="auth-shell">
            <aside class="auth-aside">
                <a class="auth-brand" href="{{ route('home') }}">
                    <span class="auth-brand-mark" aria-hidden="true">A</span>
                    <span>Airlipa</span>
                </a>

                <div class="auth-aside-copy">
                    <p class="auth-kicker">Service payments, with confidence</p>
                    <h1>Keep every service payment protected.</h1>
                    <p>Agree on the work, fund the escrow, and release payment when the service is complete.</p>

                    <div class="auth-promise">
                        <span class="auth-promise-icon" aria-hidden="true">✓</span>
                        <div>
                            <strong>Clear steps. Safer payments.</strong>
                            <span>Built for service buyers and providers.</span>
                        </div>
                    </div>
                </div>

                <p class="auth-aside-foot">Payments in TZS and USD · Made for services</p>
            </aside>

            <main class="auth-main">
                <div class="auth-topline">
                    <a class="auth-mobile-brand" href="{{ route('home') }}">
                        <span class="auth-brand-mark" aria-hidden="true">A</span>
                        Airlipa
                    </a>
                    <a class="auth-back-link" href="{{ route('home') }}">Back to Airlipa</a>
                </div>

                @yield('content')
            </main>
        </div>
    </body>
</html>
