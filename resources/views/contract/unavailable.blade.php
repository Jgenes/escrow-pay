<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>Contract link unavailable | Airlipa escrow</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="auth-page">
        <main class="contract-share-page">
            <section class="contract-share-card contract-share-centered">
                <h1>This contract link is no longer available</h1>
                <p>
                    @if(($reason ?? 'unavailable') === 'revoked')
                        The sharing parties revoked this link.
                    @else
                        The link is invalid or has expired.
                    @endif
                    Ask them to share it again, or
                    <a href="{{ route('login') }}">sign in to Airlipa</a> if you are a party to the contract.
                </p>
            </section>
        </main>
    </body>
</html>
