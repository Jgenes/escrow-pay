@extends('auth.layout')

@section('title', 'Create your Airlipa account')

@section('content')
    <div class="auth-form-wrap">
        <div class="auth-steps" aria-label="Account setup progress">
            <div class="auth-step auth-step-active"><span>01</span><strong>Account</strong></div>
            <div class="auth-step"><span>02</span><strong>Email OTP</strong></div>
        </div>

        <p class="auth-eyebrow">Create your account</p>
        <h2>Start with Airlipa</h2>
        <p class="auth-intro">Set up your details, then use email OTP to finish signing in.</p>

        @if ($errors->any())
            <div class="auth-alert auth-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form class="auth-form" method="POST" action="{{ route('register.store') }}">
            @csrf
            <label for="name">Full name</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required autofocus>
            @error('name')<p class="auth-field-error">{{ $message }}</p>@enderror

            <label for="email">Email address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required>
            @error('email')<p class="auth-field-error">{{ $message }}</p>@enderror

            <label for="phone_number">Tanzania mobile number</label>
            <input id="phone_number" name="phone_number" type="tel" value="{{ old('phone_number') }}" inputmode="numeric" autocomplete="tel-national" pattern="[0-9]{9}" maxlength="9" placeholder="712345678" required>
            <small class="auth-field-hint">Enter 9 digits without +255. Other users can use this number to find your Airlipa demo wallet.</small>
            @error('phone_number')<p class="auth-field-error">{{ $message }}</p>@enderror

            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
            @error('password')<p class="auth-field-error">{{ $message }}</p>@enderror

            <label for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>

            <button class="auth-submit" type="submit">Create account <span aria-hidden="true">→</span></button>
        </form>

        <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
    </div>
@endsection
