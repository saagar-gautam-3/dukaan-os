@extends('layouts.app')

@section('title', __('stock_takes.create_title') . ' — ' . config('app.name'))

@section('content')
<div class="container-fluid p-0">
    <h2 class="fw-bold mb-3">{{ __('stock_takes.create_title') }}</h2>

    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('stock-takes.store') }}" id="startStockTakeForm">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="category_id">{{ __('stock_takes.category') }}</label>
            <select name="category_id" id="category_id" class="form-select">
                <option value="">{{ __('stock_takes.all_categories') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) $categoryId === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            <div class="form-text">{{ __('stock_takes.product_count_hint', ['count' => $productCount]) }}</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="note">{{ __('stock_takes.note') }}</label>
            <textarea name="note" id="note" class="form-control" rows="3" maxlength="500">{{ old('note') }}</textarea>
        </div>
        <button type="submit" class="btn btn-primary" id="startButton">{{ __('stock_takes.start') }}</button>
    </form>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var form = document.getElementById('startStockTakeForm');
        var button = document.getElementById('startButton');
        if (form && button) {
            form.addEventListener('submit', function () {
                button.disabled = true;
            });
        }
    });
</script>
@endpush
@endsection