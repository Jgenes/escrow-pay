@extends('auth.layout')

@section('title', 'Log in to Airlipa')

@section('content')
    <div class="auth-form-wrap auth-login-wrap">
        <p class="auth-eyebrow">Welcome back</p>
        <h2>Log in to Airlipa</h2>
        <p class="auth-intro">Enter your password. We’ll email you a one-time code to finish signing in.</p>

        @if (session('status'))
            <div class="auth-alert auth-alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any() && ! $errors->has('email') && ! $errors->has('password'))
            <div class="auth-alert auth-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form class="auth-form" method="POST" action="{{ route('login.store') }}">
            @csrf
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            @error('email')<p class="auth-field-error">{{ $message }}</p>@enderror

            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            @error('password')<p class="auth-field-error">{{ $message }}</p>@enderror

            <button class="auth-submit" type="submit">Continue with email OTP <span aria-hidden="true">→</span></button>
        </form>

        <p class="auth-switch">New to Airlipa? <a href="{{ route('register') }}">Create an account</a></p>
    </div>
@endsection
