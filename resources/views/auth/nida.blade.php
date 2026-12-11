@extends('auth.layout')

@section('title', 'Verify your identity · Airlipa')

@section('content')
    <div class="auth-form-wrap">
        <div class="auth-steps" aria-label="Account setup progress">
            <div class="auth-step auth-step-done"><span>01</span><strong>Account</strong></div>
            <div class="auth-step auth-step-active"><span>02</span><strong>NIDA check</strong></div>
            <div class="auth-step"><span>03</span><strong>Email OTP</strong></div>
        </div>

        <p class="auth-eyebrow">Identity check</p>
        <h2>Verify your details</h2>
        <p class="auth-intro">Hi {{ $user->name }}, enter the demo reference below to verify this account.</p>

        @if ($errors->any())
            <div class="auth-alert auth-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($mockEnabled)
            <div class="auth-demo-record">
                <span class="auth-demo-label">Local demo record</span>
                <strong>DEMO-NIDA-001</strong>
                <span>Asha Sample · Date of birth: 21 Aug 1995</span>
                <small>This is fictional test data, not a real NIDA record. Mock verification is disabled outside local and test environments.</small>
            </div>

            <form class="auth-form" method="POST" action="{{ route('nida.store') }}">
                @csrf
                <label for="nida_number">Demo NIDA reference</label>
                <input id="nida_number" name="nida_number" type="text" value="{{ old('nida_number') }}" placeholder="DEMO-NIDA-001" autocomplete="off" required>
                @error('nida_number')<p class="auth-field-error">{{ $message }}</p>@enderror
                <button class="auth-submit" type="submit">Verify demo identity <span aria-hidden="true">→</span></button>
            </form>
        @else
            <div class="auth-alert auth-alert-error" role="status">NIDA verification is not configured for this environment.</div>
        @endif

        <p class="auth-switch">Already completed this step? <a href="{{ route('login') }}">Sign in</a></p>
    </div>
@endsection
