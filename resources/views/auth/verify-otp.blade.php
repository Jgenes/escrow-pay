@extends('auth.layout')

@section('title', 'Verify your sign-in · Airlipa')

@section('content')
    <div class="auth-form-wrap auth-login-wrap">
        <div class="auth-steps" aria-label="Sign-in progress">
            <div class="auth-step auth-step-done"><span>01</span><strong>Password</strong></div>
            <div class="auth-step auth-step-active"><span>02</span><strong>Email OTP</strong></div>
        </div>

        <p class="auth-eyebrow">One more step</p>
        <h2>Check your email</h2>
        <p class="auth-intro">We sent a 6-digit sign-in code to <strong>{{ $email }}</strong>. It expires in 10 minutes.</p>

        @if (session('status'))
            <div class="auth-alert auth-alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="auth-alert auth-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form class="auth-form" method="POST" action="{{ route('otp.store') }}">
            @csrf
            <label for="code">Email verification code</label>
            <input class="auth-code-input" id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus>
            @error('code')<p class="auth-field-error">{{ $message }}</p>@enderror
            <button class="auth-submit" type="submit">Verify and log in <span aria-hidden="true">→</span></button>
        </form>

        <form class="auth-resend-form" method="POST" action="{{ route('otp.resend') }}">
            @csrf
            <span>Didn't receive it?</span>
            <button type="submit">Send a new code</button>
        </form>
    </div>
@endsection
