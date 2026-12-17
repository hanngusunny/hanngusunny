@extends('layouts.app', ['active' => 'courses'])

@section('title', 'Tạo khóa học')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-courses-figma.css') }}?v={{ @filemtime(public_path('assets/css/admin-courses-figma.css')) }}">
@endpush

@section('content')
<div class="ac-page">
    <form class="ac-card" method="post" action="{{ route('admin.courses.store') }}" id="acCreateForm" novalidate style="max-width:760px">
        @csrf
        <div class="ac-detail-title-row">
            <a href="{{ route('admin.courses.index') }}" class="ac-back-btn" aria-label="Về danh sách khóa học">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
            </a>
            <h1 class="ac-title">Tạo khóa học</h1>
        </div>
        @include('admin.courses.partials.ac-course-form', ['course' => null, 'readonly' => false, 'lockProgram' => false])
        <div class="ac-form-actions">
            <a href="{{ route('admin.courses.index') }}" class="ac-btn ac-btn-outline">Hủy</a>
            <button type="submit" class="ac-btn ac-btn-primary">Tạo khóa học</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-courses-figma.js') }}?v={{ @filemtime(public_path('assets/js/admin-courses-figma.js')) }}"></script>
@endpush
