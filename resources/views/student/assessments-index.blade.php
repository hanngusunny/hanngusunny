@extends('layouts.app', ['active' => 'assessments'])

@php
    $assessments = $assessments ?? [];
    $levelTitle = trim((string) ($activeLevel->title ?? ''));
@endphp

@section('title', 'Bài thi'.($levelTitle !== '' ? ' · '.$levelTitle : ''))

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/student-assessment.css') }}?v={{ @filemtime(public_path('assets/css/student-assessment.css')) ?: 9 }}">
@endpush

@section('content')
<div class="sn-exam-page sn-exam-list-page">
    <section class="sn-exam-surface sn-exam-list-surface" aria-labelledby="snExamListHeading">
        <header class="sn-exam-list-head">
            <h1 class="sn-exam-heading" id="snExamListHeading">Bài thi</h1>
        </header>

        @include('student.partials.assessment-cards', [
            'assessments' => $assessments,
            'emptyTitle' => 'Chưa có bài thi nào',
            'emptyDesc' => 'Bài thi sẽ hiển thị tại đây khi giáo viên lên lịch trong khóa học của bạn.',
            'defaultItemTitle' => 'Bài thi',
            'closedFallbackText' => 'Bài thi đã kết thúc',
            'takeQuery' => ['trinh-do' => $activeLevelId ?? 0],
        ])
    </section>
</div>
@endsection
