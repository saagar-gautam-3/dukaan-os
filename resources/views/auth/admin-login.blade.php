@extends('layouts.auth')

@section('title', __('auth.admin_login_title') . ' — ' . config('app.name'))

@section('meta')
    <meta name="robots" content="noindex,nofollow,noarchive">
@endsection

@section('content')
<div class="card shadow-sm border-0 rounded-3">
    <div class="card-body p-4 p-md-5">
        <h4 class="card-title fw-bold text-center mb-2">{{ __('auth.admin_login_title') }}</h4>
        <p class="text-muted small text-center mb-4">{{ __('auth.admin_login_subtitle') }}</p>

        <form method="POST" action="{{ route('admin.login.store') }}">
            @csrf

            <div class="mb-3">
                <label for="email" class="form-label">{{ __('auth.email') }}</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                </div>
                @error('email')
                    <div class="invalid-feedback d-block mt-1">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">{{ __('auth.password_label') }}</label>
                <x-password-input id="password" name="password" autocomplete="current-password" required class="@error('password') is-invalid @enderror">
                    <x-slot:prepend><span class="input-group-text"><i class="bi bi-lock"></i></span></x-slot:prepend>
                </x-password-input>
                @error('password')
                    <div class="invalid-feedback d-block mt-1">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-4 form-check">
                <input type="checkbox" class="form-check-input" id="remember" name="remember" {{ old('remember') ? 'checked' : '' }}>
                <label class="form-check-label" for="remember">{{ __('auth.remember_me') }}</label>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="bi bi-shield-lock me-1"></i>{{ __('auth.admin_login_button') }}
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
