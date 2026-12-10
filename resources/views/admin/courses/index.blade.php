@extends('layouts.app', ['active' => !empty($scheduleMode) ? 'schedule' : 'courses'])

@section('title', !empty($scheduleMode) ? 'Quản lý lịch dạy' : 'Khóa học')

@section('content')
<div class="op-stack">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ !empty($scheduleMode) ? 'Quản lý lịch dạy' : 'Khóa học' }}</h1>
            <p class="mt-1 text-sm text-slate-500">Lớp học thực tế: học sinh, giáo viên, lịch học và chương trình áp dụng.</p>
        </div>
        @if (empty($scheduleMode))
            <x-button href="{{ route('admin.courses.create') }}" icon="fa-solid fa-plus">Tạo khóa học</x-button>
        @endif
    </div>

    <section class="op-panel">
        <div class="op-panel-head is-static">
            <div class="op-panel-tools">
                <form class="flex flex-wrap items-center justify-end gap-2" method="get" action="{{ route('admin.courses.index') }}">
                    @if (!empty($scheduleMode))
                        <input type="hidden" name="view" value="schedule">
                    @endif
                    <select name="program_id" class="px-3 py-2 text-sm" onchange="this.form.submit()" aria-label="Lọc theo chương trình">
                        <option value="0">Tất cả chương trình</option>
                        @foreach ($programFilters as $programFilter)
                            <option value="{{ $programFilter->id }}" @selected((int) $filters['program_id'] === (int) $programFilter->id)>{{ $programFilter->title }}</option>
                        @endforeach
                    </select>
                    <select name="status" class="px-3 py-2 text-sm sm:w-40" onchange="this.form.submit()">
                        <option value="">Tất cả trạng thái</option>
                        <option value="active" @selected($filters['status'] === 'active')>Đang mở</option>
                        <option value="cancelled" @selected($filters['status'] === 'cancelled')>Đã hủy</option>
                    </select>
                    <select name="visibility" class="px-3 py-2 text-sm" onchange="this.form.submit()" aria-label="Lọc theo trạng thái hiển thị">
                        <option value="">Đang hiển thị và đã ẩn</option>
                        <option value="visible" @selected($filters['visibility'] === 'visible')>Đang hiển thị</option>
                        <option value="hidden" @selected($filters['visibility'] === 'hidden')>Đã ẩn</option>
                    </select>
                    <div class="flex">
                        <input type="search" name="q" value="{{ $filters['search'] }}" placeholder="Tìm tên lớp, giáo viên..." class="rounded-r-none px-3 py-2 text-sm sm:w-56">
                        <button class="op-btn rounded-l-none" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </form>
            </div>
        </div>
        <div class="op-panel-body is-flush">
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-medium">Khóa học</th>
                            <th class="px-5 py-3 font-medium">Chương trình</th>
                            <th class="px-5 py-3 font-medium">Giáo viên</th>
                            <th class="px-5 py-3 font-medium">Lịch học</th>
                            <th class="px-5 py-3 font-medium">Học viên</th>
                            <th class="px-5 py-3 font-medium">Trạng thái</th>
                            <th class="px-5 py-3 text-right font-medium">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($courses as $course)
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-5 py-3">
                                    <a href="{{ route('admin.courses.show', ['id' => $course->id, 'tab' => !empty($scheduleMode) && $course->isActive() && $course->program_id ? 'schedule' : 'info']) }}" class="font-medium text-slate-900 hover:text-orange-600">{{ $course->title }}</a>
                                    @if ($course->description)
                                        <p class="mt-0.5 line-clamp-1 text-xs text-slate-400">{{ $course->description }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-slate-600">{{ $course->program?->title ?: '—' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $course->teacher?->name ?: '—' }}</td>
                                <td class="px-5 py-3 text-slate-600">
                                    @if ($course->weekly_schedule_days)
                                        {{ $scheduleService->formatWeekdayLabels($scheduleService->decodeWeekdaysForForm($course->weekly_schedule_days)) }} · {{ $course->default_start_time ? substr((string) $course->default_start_time, 0, 5) : '—' }}–{{ $course->default_end_time ? substr((string) $course->default_end_time, 0, 5) : '—' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-slate-600">{{ $course->active_members_count }}</td>
                                <td class="px-5 py-3">
                                    @if ($course->isHidden())
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Đã ẩn</span>
                                    @elseif ($course->isCancelled())
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Đã hủy</span>
                                    @else
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Đang học</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex justify-end gap-1.5">
                                        <a href="{{ route('admin.courses.show', ['id' => $course->id, 'tab' => !empty($scheduleMode) && $course->isActive() && $course->program_id ? 'schedule' : 'info']) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600" title="{{ !empty($scheduleMode) ? 'Quản lý lịch' : 'Sửa lớp' }}">
                                            <i class="fa-solid fa-pen"></i>
                                        </a>
                                        @if (!$course->isCancelled())
                                            <form method="post" action="{{ route('admin.courses.visibility.toggle', $course->id) }}">
                                                @csrf
                                                <input type="hidden" name="q" value="{{ $filters['search'] }}">
                                                <input type="hidden" name="status" value="{{ $filters['status'] }}">
                                                <input type="hidden" name="program_id" value="{{ $filters['program_id'] }}">
                                                <input type="hidden" name="view" value="{{ !empty($scheduleMode) ? 'schedule' : '' }}">
                                                <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600" title="{{ $course->isHidden() ? 'Hiện lớp' : 'Ẩn lớp' }}" aria-label="{{ $course->isHidden() ? 'Hiện lớp' : 'Ẩn lớp' }}">
                                                    <i class="fa-regular fa-eye{{ $course->isHidden() ? '-slash' : '' }}"></i>
                                                </button>
                                            </form>
                                        @endif
                                        @if ($course->canBeDeleted())
                                            <form method="post" action="{{ route('admin.courses.destroy', $course->id) }}" onsubmit="return confirm('Xóa vĩnh viễn lớp này? Dữ liệu liên quan sẽ bị xóa.');">
                                                @csrf
                                                <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-red-100 bg-red-50 text-red-600" title="Xóa lớp" aria-label="Xóa lớp">
                                                    <i class="fa-regular fa-trash-can"></i>
                                                </button>
                                            </form>
                                        @else
                                            <button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-red-100 bg-red-50 text-red-600" title="Không thể xóa lớp đang có học viên" aria-label="Không thể xóa lớp đang có học viên" onclick="alert('Không thể xóa lớp đang có học viên. Hãy ẩn lớp để giữ nguyên dữ liệu.');">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-slate-500">Chưa có khóa học phù hợp với bộ lọc.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($courses->hasPages())
                <div class="os-pager">
                    {{ $courses->onEachSide(1)->links('pagination.office') }}
                </div>
            @endif
        </div>
    </section>
</div>
@endsection
