@extends('layouts.app', ['active' => 'rules'])

@php
    $rules = $rules ?? null;
    $rulesTitle = trim((string) ($rules?->title ?? '')) ?: 'Nội quy lớp học';
    $savedContent = old('content', $rules?->content ?? '');
    $hasSaveError = session()->has('error') || $errors->any();
@endphp

@section('title', 'Chỉnh sửa nội quy')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/school-rules.css') }}?v=3">
@endpush

@section('content')
<div class="sr-design-edit" data-rules-editor data-show-url="{{ route('school-rules.show') }}" data-dirty-on-load="{{ $hasSaveError ? 'true' : 'false' }}">
    <section class="sr-design-surface">
        <header class="sr-design-head">
            <div class="sr-design-head-main">
                <span class="sr-design-icon" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                        <path d="M12.37 8.87891H17.62M6.38 8.87891L7.13 9.62891L9.38 7.37891M12.37 15.8789H17.62M6.38 15.8789L7.13 16.6289L9.38 14.3789" stroke="#292D32" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M9 22H15C20 22 22 20 22 15V9C22 4 20 2 15 2H9C4 2 2 4 2 9V15C2 20 4 22 9 22Z" stroke="#292D32" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <div class="sr-design-head-copy">
                    <h1 class="sr-design-title">{{ $rulesTitle }}</h1>
                    <p class="sr-design-sub">Đang chỉnh sửa · Học viên xem nội dung này ở mục Nội quy</p>
                </div>
            </div>
        </header>

        <form class="sr-design-form" method="post" action="{{ route('school-rules.update') }}" data-rules-form>
            @csrf
            <input type="hidden" name="title" value="{{ old('title', $rulesTitle) }}">

            <section class="sr-design-well" aria-label="Trình soạn thảo nội quy">
                @if (session('error'))
                    <div class="sr-design-error" role="alert">
                        <span aria-hidden="true">!</span>
                        <p>{{ session('error') }}</p>
                    </div>
                @endif
                @if ($errors->any())
                    <div class="sr-design-error" role="alert">
                        <span aria-hidden="true">!</span>
                        <p>{{ $errors->first() }}</p>
                    </div>
                @endif

                <div class="sr-editor-frame">
                    <textarea class="js-rules-editor" id="content" name="content" aria-label="Nội dung nội quy">{{ $savedContent }}</textarea>
                </div>
            </section>

            <footer class="sr-design-actions">
                <p class="sr-save-state" data-save-state aria-live="polite">Chưa có thay đổi</p>
                <div class="sr-action-buttons">
                    <button class="sr-btn-secondary" type="button" data-rules-cancel>Hủy</button>
                    <button class="sr-btn-primary" type="submit" data-rules-save disabled>
                        <span data-save-label>Lưu thay đổi</span>
                    </button>
                </div>
            </footer>
        </form>
    </section>

    <div class="sr-leave-overlay" data-leave-dialog hidden>
        <section class="sr-leave-dialog" role="dialog" aria-modal="true" aria-labelledby="sr-leave-title" aria-describedby="sr-leave-copy">
            <div>
                <h2 id="sr-leave-title">Bạn có thay đổi chưa lưu</h2>
                <p id="sr-leave-copy">Nội dung nội quy vừa chỉnh sửa sẽ bị mất nếu bạn rời trang.</p>
            </div>
            <div class="sr-leave-actions">
                <button type="button" class="sr-btn-secondary" data-stay-editing>Tiếp tục chỉnh sửa</button>
                <button type="button" class="sr-btn-danger" data-confirm-leave>Rời trang</button>
            </div>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.body.dataset.tinymceBase = @json(asset('assets/tinymce'));
</script>
<script src="{{ asset('assets/tinymce/tinymce.min.js') }}"></script>
<script src="{{ asset('assets/js/rules-form.js') }}?v=3"></script>
@endpush
