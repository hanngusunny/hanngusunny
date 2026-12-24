@extends('layouts.app', ['active' => 'vouchers'])

@section('title', 'Quản lý Voucher')

@section('subnav')
    <a href="{{ route('admin.vouchers.index') }}" class="os-tab is-on"><i class="fa-solid fa-ticket"></i> Danh sách & Tạo Voucher</a>
    <a href="{{ route('admin.vouchers.check') }}" class="os-tab"><i class="fa-solid fa-qrcode"></i> Kiểm tra & Áp dụng mã</a>
@endsection

@push('styles')
<style>
    body.os-body .os-main input.voucher-input-icon {
        padding-left: 44px !important;
    }
</style>
@endpush

@section('content')
<div class="op-stack space-y-6">
    <x-page-title kicker="Quản trị" icon="fa-ticket" title="Quản lý Voucher">
        <x-slot:lead>
            Tạo mã voucher ngẫu nhiên gắn với học viên, tự động xuất ảnh đè lên phôi và hỗ trợ copy ảnh để gửi qua Zalo / Facebook.
        </x-slot:lead>
        <x-slot:aside>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                    onclick="navigator.clipboard?.writeText('{{ route('public.vouchers.create') }}').then(() => showAppToast('success', 'Đã copy link tạo voucher công khai!'))"
                    class="op-btn flex items-center gap-2"
                    title="{{ route('public.vouchers.create') }}">
                    <i class="fa-solid fa-link text-orange-500"></i> Copy link tạo công khai
                </button>
                <a href="{{ route('admin.vouchers.check') }}" class="op-btn is-primary flex items-center gap-2">
                    <i class="fa-solid fa-magnifying-glass"></i> Đi đến trang check mã
                </a>
            </div>
        </x-slot:aside>
    </x-page-title>

    <!-- Thống kê tổng quan -->
    <div class="op-stat-grid is-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <article class="op-stat bg-white p-5 rounded-2xl border border-slate-100 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs uppercase font-bold text-slate-400 tracking-wider">Tổng mã phát hành</p>
                <strong class="text-2xl font-black text-slate-800">{{ number_format($stats['total']) }}</strong>
            </div>
            <span class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl">
                <i class="fa-solid fa-ticket"></i>
            </span>
        </article>

        <article class="op-stat bg-white p-5 rounded-2xl border border-slate-100 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs uppercase font-bold text-emerald-600 tracking-wider">Chưa sử dụng</p>
                <strong class="text-2xl font-black text-emerald-600">{{ number_format($stats['unused']) }}</strong>
            </div>
            <span class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl">
                <i class="fa-solid fa-circle-check"></i>
            </span>
        </article>

        <article class="op-stat bg-white p-5 rounded-2xl border border-slate-100 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs uppercase font-bold text-rose-500 tracking-wider">Đã sử dụng</p>
                <strong class="text-2xl font-black text-rose-600">{{ number_format($stats['used']) }}</strong>
            </div>
            <span class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xl">
                <i class="fa-solid fa-circle-xmark"></i>
            </span>
        </article>

        <article class="op-stat bg-white p-5 rounded-2xl border border-slate-100 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs uppercase font-bold text-amber-500 tracking-wider">Tỷ lệ sử dụng</p>
                <strong class="text-2xl font-black text-amber-600">
                    {{ $stats['total'] > 0 ? round(($stats['used'] / $stats['total']) * 100, 1) : 0 }}%
                </strong>
            </div>
            <span class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl">
                <i class="fa-solid fa-chart-pie"></i>
            </span>
        </article>
    </div>

    <!-- Khu vực Tạo mã & Cài đặt phôi -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Form Tạo mã Voucher mới (7 cols) -->
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-6 min-w-0">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-4 mb-5">
                <div class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center text-lg font-bold shrink-0">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-lg font-bold text-slate-800">Tạo mã Voucher học viên mới</h2>
                    <p class="text-xs text-slate-500">Mã ngẫu nhiên 8 ký tự (ví dụ: SN-98765) được tạo và tự động xuất thành ảnh voucher gửi học viên.</p>
                </div>
            </div>

            <form id="createVoucherForm" method="POST" action="{{ route('admin.vouchers.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2 min-w-0">
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Họ và Tên học viên <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none z-10">
                                <i class="fa-solid fa-user"></i>
                            </span>
                            <input type="text" name="student_name" id="student_name" required maxlength="255"
                                placeholder="Ví dụ: Nguyễn Văn A"
                                style="padding-left: 44px !important;"
                                class="voucher-input-icon w-full min-w-0 text-base pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:border-orange-500 focus:ring-2 focus:ring-orange-200 transition">
                        </div>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Số Điện Thoại <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none z-10">
                                <i class="fa-solid fa-phone"></i>
                            </span>
                            <input type="tel" name="phone" id="phone" required maxlength="50"
                                placeholder="Ví dụ: 0912 345 678"
                                style="padding-left: 44px !important;"
                                class="voucher-input-icon w-full min-w-0 text-base pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:border-orange-500 focus:ring-2 focus:ring-orange-200 transition">
                        </div>
                    </div>

                    <div class="min-w-0">
                        <label for="dob" class="block text-sm font-semibold text-slate-700 mb-1">
                            Ngày tháng năm sinh <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none z-10">
                                <i class="fa-solid fa-calendar"></i>
                            </span>
                            <input type="text" name="dob" id="dob" required maxlength="10"
                                inputmode="numeric" autocomplete="off"
                                placeholder="dd/mm/yyyy (VD: 25/11/2000)"
                                style="padding-left: 44px !important;"
                                class="voucher-input-icon w-full min-w-0 text-base pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:border-orange-500 focus:ring-2 focus:ring-orange-200 transition">
                        </div>
                    </div>

                    <div class="sm:col-span-2 min-w-0">
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Ghi chú / Khóa học áp dụng (Tùy chọn)
                        </label>
                        <input type="text" name="note" id="note" maxlength="500"
                            placeholder="Ví dụ: Áp dụng khóa Tiếng Hàn sơ cấp 1, giảm 500.000đ"
                            class="w-full min-w-0 text-base sm:text-sm px-4 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:border-orange-500 focus:ring-2 focus:ring-orange-200 transition">
                    </div>
                </div>

                <div class="pt-2 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500 flex items-center gap-1.5">
                        <i class="fa-solid fa-shield-halved text-emerald-500"></i>
                        Ảnh voucher tạo xong sẽ tự động hiện lên với nút <strong>Copy ảnh</strong>.
                    </p>
                    <button type="submit" id="btnSubmitCreate"
                        class="w-full sm:w-auto justify-center px-6 py-3 rounded-xl font-bold text-white bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 shadow-md shadow-orange-500/20 flex items-center gap-2 transition transform active:scale-95">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                        <span>Tạo mã & Xuất ảnh</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Phôi Voucher Chuẩn (5 cols) -->
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-100 shadow-sm p-6 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center text-lg font-bold">
                            <i class="fa-solid fa-ticket"></i>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-slate-800">Phôi Voucher chuẩn</h2>
                            <p class="text-xs text-slate-500">Giảm ngay 1.000.000đ khi đăng ký học online</p>
                        </div>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                        Phôi chuẩn
                    </span>
                </div>

                <!-- Phôi Preview -->
                <div class="relative rounded-xl overflow-hidden border border-slate-200 group bg-slate-950 shadow-inner">
                    <img src="{{ $templateUrl }}?v={{ time() }}" alt="Phôi voucher" class="w-full h-auto object-cover object-center group-hover:scale-[1.02] transition duration-300">
                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent flex items-end p-3">
                        <span class="text-xs text-white/95 font-medium flex items-center gap-1.5">
                            <i class="fa-solid fa-circle-check text-emerald-400"></i> Phôi mẫu chính thức của Tiếng Hàn Sunny
                        </span>
                    </div>
                </div>

                <div class="mt-4 p-3.5 bg-orange-50/60 rounded-xl border border-orange-100 text-xs text-slate-600 space-y-1.5">
                    <div class="font-bold text-orange-700 flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-info"></i> Các trường tự động điền đè lên phôi:
                    </div>
                    <ul class="list-disc list-inside space-y-1 text-slate-600 pl-1">
                        <li><strong>Mã Voucher:</strong> Tự động gen ngẫu nhiên vào ô lớn</li>
                        <li><strong>Họ và tên:</strong> Điền vào ô học viên hàng 1</li>
                        <li><strong>Số điện thoại:</strong> Điền vào ô SĐT hàng 2</li>
                        <li><strong>Ngày sinh:</strong> Điền vào ô ngày sinh hàng 3</li>
                    </ul>
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 mt-4 flex items-center justify-between text-xs text-slate-400">
                <span>Định dạng xuất: PNG chất lượng cao</span>
                <span class="text-slate-500 font-mono">1531 x 681 px</span>
            </div>
        </div>
    </div>

    <!-- Bảng danh sách Voucher gần đây -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center font-bold">
                    <i class="fa-solid fa-list-check"></i>
                </span>
                <div>
                    <h3 class="font-bold text-slate-800">Danh sách Voucher đã phát hành</h3>
                    <p class="text-xs text-slate-400">Hiển thị các mã vừa tạo và trạng thái sử dụng</p>
                </div>
            </div>

            <!-- Bộ lọc tìm kiếm -->
            <form method="GET" action="{{ route('admin.vouchers.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="status" class="px-3 py-2 text-sm rounded-xl border border-slate-200 bg-slate-50/50" onchange="this.form.submit()">
                    <option value="">Tất cả trạng thái</option>
                    <option value="unused" @selected($filters['status'] === 'unused')>CHƯA SỬ DỤNG</option>
                    <option value="used" @selected($filters['status'] === 'used')>ĐÃ SỬ DỤNG</option>
                </select>

                <div class="flex">
                    <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Tìm mã, Tên, SĐT..."
                        class="px-3 py-2 text-sm rounded-l-xl border border-r-0 border-slate-200 bg-slate-50/50 w-44 sm:w-60 focus:bg-white focus:outline-none">
                    <button type="submit" class="px-3.5 py-2 text-sm rounded-r-xl border border-slate-200 bg-slate-100 text-slate-600 hover:bg-slate-200">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                </div>
                @if ($filters['q'] || $filters['status'])
                    <a href="{{ route('admin.vouchers.index') }}" class="px-3 py-2 text-sm rounded-xl text-slate-500 hover:text-slate-800" title="Bỏ lọc">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                @endif

                <button type="button" id="openVoucherExportModalBtn"
                    class="px-3.5 py-2 text-sm font-semibold rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 inline-flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-file-excel"></i>
                    <span>Tải Excel</span>
                </button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50/80 text-xs uppercase tracking-wider text-slate-500 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5 font-semibold">Mã Voucher</th>
                        <th class="px-5 py-3.5 font-semibold">Học viên</th>
                        <th class="px-5 py-3.5 font-semibold">Số điện thoại</th>
                        <th class="px-5 py-3.5 font-semibold">Ngày sinh</th>
                        <th class="px-5 py-3.5 font-semibold">Trạng thái</th>
                        <th class="px-5 py-3.5 font-semibold">Ngày tạo / Sử dụng</th>
                        <th class="px-5 py-3.5 text-right font-semibold">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($vouchers as $v)
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="px-5 py-3.5 font-mono">
                                <span class="px-2.5 py-1 rounded-lg bg-orange-50 font-bold text-orange-600 border border-orange-200 text-sm inline-flex items-center gap-1.5">
                                    <i class="fa-solid fa-ticket text-xs"></i>
                                    {{ $v->code }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 font-semibold text-slate-800">
                                {{ $v->student_name }}
                                @if ($v->note)
                                    <p class="text-xs font-normal text-slate-400 truncate max-w-xs">{{ $v->note }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 font-mono text-slate-600">
                                {{ $v->phone }}
                            </td>
                            <td class="px-5 py-3.5 text-slate-600">
                                {{ $v->dob ? $v->dob->format('d/m/Y') : '—' }}
                            </td>
                            <td class="px-5 py-3.5">
                                @if ($v->isUnused())
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold bg-emerald-50 text-emerald-600 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        CHƯA SỬ DỤNG
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold bg-rose-50 text-rose-600 border border-rose-200">
                                        <i class="fa-solid fa-lock text-[10px]"></i>
                                        ĐÃ SỬ DỤNG
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-xs text-slate-500">
                                <div><i class="fa-regular fa-clock text-slate-400 mr-1"></i> Tạo: {{ $v->created_at->format('d/m/Y H:i') }}</div>
                                @if ($v->isUsed())
                                    <div class="text-rose-600 mt-0.5"><i class="fa-solid fa-check text-slate-400 mr-1"></i> Dùng: {{ $v->used_at ? $v->used_at->format('d/m/Y H:i') : '' }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                        onclick="openVoucherModal({
                                            code: '{{ $v->code }}',
                                            name: '{{ addslashes($v->student_name) }}',
                                            phone: '{{ $v->phone }}',
                                            dob: '{{ $v->dob ? $v->dob->format('d/m/Y') : '' }}',
                                            status: '{{ $v->status }}',
                                            status_text: '{{ $v->statusText() }}',
                                            imageUrl: '{{ $v->imageUrl() }}'
                                        })"
                                        class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-orange-50 text-orange-600 hover:bg-orange-100 transition inline-flex items-center gap-1"
                                        title="Xem ảnh và copy gửi học viên">
                                        <i class="fa-solid fa-image"></i> Xem / Copy ảnh
                                    </button>

                                    @if ($v->imageUrl())
                                        <a href="{{ $v->imageUrl() }}" download="Voucher_{{ $v->code }}.png"
                                            class="p-1.5 rounded-lg text-xs text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition"
                                            title="Tải ảnh về máy">
                                            <i class="fa-solid fa-download"></i>
                                        </a>
                                    @endif

                                    <form method="POST" action="{{ route('admin.vouchers.destroy', $v->id) }}" onsubmit="return confirm('Bạn có chắc muốn xóa voucher {{ $v->code }}?');" class="inline">
                                        @csrf
                                        <button type="submit" class="p-1.5 rounded-lg text-xs text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition" title="Xóa voucher">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center text-slate-400">
                                <i class="fa-solid fa-ticket-simple text-4xl mb-3 text-slate-300 block"></i>
                                Chưa có voucher nào được tạo. Hãy điền form phía trên để cấp mã đầu tiên!
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($vouchers->hasPages())
            <div class="p-4 border-t border-slate-100 flex justify-end">
                {{ $vouchers->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Modal Tải Excel Voucher theo ngày tạo -->
<div id="voucherExportModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" role="dialog" aria-modal="true" aria-labelledby="voucherExportTitle">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="fa-solid fa-file-excel"></i>
                </span>
                <div>
                    <h3 id="voucherExportTitle" class="font-bold text-slate-800 text-base">Tải danh sách Voucher (Excel)</h3>
                    <p class="text-xs text-slate-400">Lọc theo ngày tạo voucher trước khi tải xuống</p>
                </div>
            </div>
            <button type="button" id="closeVoucherExportModalBtn" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center" aria-label="Đóng">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="GET" action="{{ route('admin.vouchers.export') }}" id="voucherExportForm" class="p-5 space-y-4">
            @if ($filters['q'] !== '')
                <input type="hidden" name="q" value="{{ $filters['q'] }}">
            @endif
            @if ($filters['status'] !== '')
                <input type="hidden" name="status" value="{{ $filters['status'] }}">
            @endif

            <div class="space-y-2">
                <label class="block text-sm font-semibold text-slate-700">Chọn ngày tạo voucher</label>
                <div class="grid grid-cols-3 gap-2">
                    <label class="cursor-pointer">
                        <input type="radio" name="date_mode" value="all" checked class="peer sr-only" data-export-date-mode>
                        <span class="block text-center px-2.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-checked:text-emerald-700 transition">
                            Tất cả ngày
                        </span>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="date_mode" value="exact" class="peer sr-only" data-export-date-mode>
                        <span class="block text-center px-2.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-checked:text-emerald-700 transition">
                            Ngày chính xác
                        </span>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="date_mode" value="range" class="peer sr-only" data-export-date-mode>
                        <span class="block text-center px-2.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-checked:text-emerald-700 transition">
                            Khoảng ngày
                        </span>
                    </label>
                </div>
            </div>

            <div id="exportExactDateWrap" class="hidden">
                <label for="exportExactDateInput" class="block text-xs font-semibold text-slate-600 mb-1">Ngày tạo chính xác</label>
                <input type="date" id="exportExactDateInput" name="exact_date" value="{{ date('Y-m-d') }}"
                    class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-emerald-500 focus:outline-none">
            </div>

            <div id="exportRangeDateWrap" class="hidden grid grid-cols-2 gap-3">
                <div>
                    <label for="exportFromDateInput" class="block text-xs font-semibold text-slate-600 mb-1">Từ ngày</label>
                    <input type="date" id="exportFromDateInput" name="from_date" value="{{ date('Y-m-01') }}"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label for="exportToDateInput" class="block text-xs font-semibold text-slate-600 mb-1">Đến ngày</label>
                    <input type="date" id="exportToDateInput" name="to_date" value="{{ date('Y-m-d') }}"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-emerald-500 focus:outline-none">
                </div>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2 border-t border-slate-100">
                <button type="button" id="cancelVoucherExportModalBtn" class="px-4 py-2 text-sm font-semibold rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50">
                    Hủy
                </button>
                <button type="submit" class="px-4 py-2 text-sm font-bold rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 inline-flex items-center gap-1.5 shadow-sm">
                    <i class="fa-solid fa-download"></i>
                    <span>Tải xuống Excel</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    const modal = document.getElementById('voucherExportModal');
    const openBtn = document.getElementById('openVoucherExportModalBtn');
    const closeBtn = document.getElementById('closeVoucherExportModalBtn');
    const cancelBtn = document.getElementById('cancelVoucherExportModalBtn');
    const exactWrap = document.getElementById('exportExactDateWrap');
    const rangeWrap = document.getElementById('exportRangeDateWrap');
    const modeRadios = document.querySelectorAll('[data-export-date-mode]');

    if (!modal || !openBtn) return;

    const syncDateInputs = () => {
        const checked = document.querySelector('[data-export-date-mode]:checked');
        const mode = checked ? checked.value : 'all';
        if (exactWrap) exactWrap.classList.toggle('hidden', mode !== 'exact');
        if (rangeWrap) rangeWrap.classList.toggle('hidden', mode !== 'range');
    };

    const openModal = () => {
        syncDateInputs();
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    };

    const closeModal = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    openBtn.addEventListener('click', openModal);
    closeBtn?.addEventListener('click', closeModal);
    cancelBtn?.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });
    modeRadios.forEach((r) => r.addEventListener('change', syncDateInputs));
    document.getElementById('voucherExportForm')?.addEventListener('submit', () => {
        window.setTimeout(closeModal, 300);
    });
})();
</script>

<!-- ================= MODAL HIỂN THỊ ẢNH VOUCHER & NÚT COPY ẢNH ================= -->
<div id="voucherModal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4">
    <!-- Backdrop -->
    <div id="voucherModalBackdrop" class="absolute inset-0 bg-slate-900/70 backdrop-blur-sm transition-opacity"></div>

    <!-- Modal Box -->
    <div class="relative bg-white rounded-3xl max-w-2xl w-full shadow-2xl overflow-hidden z-10 border border-slate-100 animate-in fade-in zoom-in-95 duration-200">
        <!-- Header -->
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-orange-50 via-white to-amber-50">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-2xl bg-orange-500 text-white flex items-center justify-center text-lg font-bold shadow-md shadow-orange-500/30">
                    <i class="fa-solid fa-gift"></i>
                </span>
                <div>
                    <h3 class="font-black text-slate-800 text-lg flex items-center gap-2">
                        Voucher Học Viên: <span id="modalCodeBadge" class="font-mono text-orange-600 bg-white px-2.5 py-0.5 rounded-lg border border-orange-200 text-base font-extrabold"></span>
                    </h3>
                    <p class="text-xs text-slate-500">Ảnh đã được hệ thống tự động chèn chữ đè lên phôi</p>
                </div>
            </div>
            <button type="button" onclick="closeVoucherModal()" class="w-9 h-9 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center transition">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <!-- Body: Ảnh voucher lớn -->
        <div class="p-6 space-y-4">
            <div class="relative rounded-2xl overflow-hidden border border-slate-200 bg-slate-950 shadow-inner group">
                <img id="modalVoucherImg" src="" alt="Voucher Image" class="w-full h-auto object-contain max-h-[380px] mx-auto block transition group-hover:scale-[1.01]">
                <div id="modalImgLoading" class="absolute inset-0 bg-slate-900/60 flex items-center justify-center text-white text-sm font-semibold hidden">
                    <i class="fa-solid fa-spinner fa-spin mr-2"></i> Đang tải ảnh voucher...
                </div>
            </div>

            <!-- Thông tin tóm tắt học sinh -->
            <div class="grid grid-cols-3 gap-2 bg-slate-50 p-3.5 rounded-xl border border-slate-100 text-xs">
                <div>
                    <span class="text-slate-400 block font-medium">Học viên</span>
                    <strong id="modalStudentName" class="text-slate-800 font-bold text-sm truncate block"></strong>
                </div>
                <div>
                    <span class="text-slate-400 block font-medium">Số điện thoại</span>
                    <strong id="modalPhone" class="text-slate-800 font-mono font-bold text-sm block"></strong>
                </div>
                <div>
                    <span class="text-slate-400 block font-medium">Trạng thái</span>
                    <span id="modalStatusBadge" class="font-bold"></span>
                </div>
            </div>
        </div>

        <!-- Footer Actions: COPY ẢNH, TẢI VỀ, COPY MÃ -->
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <button type="button" onclick="copyVoucherCode()" id="btnCopyCode"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition flex items-center gap-1.5 shadow-sm">
                <i class="fa-solid fa-hashtag text-orange-500"></i>
                <span id="btnCopyCodeText">Copy mã</span>
            </button>

            <div class="flex items-center gap-2">
                <a id="btnDownloadVoucher" href="#" download=""
                    class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition flex items-center gap-1.5 shadow-sm">
                    <i class="fa-solid fa-download text-blue-500"></i>
                    <span>Tải ảnh về máy</span>
                </a>

                <!-- NÚT QUAN TRỌNG NHẤT: COPY ẢNH VÀO CLIPBOARD -->
                <button type="button" onclick="copyVoucherImageToClipboard()" id="btnCopyVoucherImg"
                    class="px-6 py-2.5 rounded-xl text-white font-black text-sm bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 shadow-md shadow-orange-500/30 flex items-center gap-2 transition transform active:scale-95">
                    <i class="fa-solid fa-copy text-base"></i>
                    <span id="btnCopyImgText">Copy ảnh (Paste vào Zalo / FB)</span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    let currentModalVoucher = null;

    (function bindAdminManualDobFormat() {
        const dobInput = document.getElementById('dob');
        if (!dobInput) return;

        dobInput.addEventListener('input', function (e) {
            const raw = dobInput.value;
            if (e.inputType && e.inputType.startsWith('delete')) {
                return;
            }
            const digits = raw.replace(/\D/g, '').slice(0, 8);
            let formatted = digits;
            if (digits.length > 4) {
                formatted = digits.slice(0, 2) + '/' + digits.slice(2, 4) + '/' + digits.slice(4);
            } else if (digits.length > 2) {
                formatted = digits.slice(0, 2) + '/' + digits.slice(2);
            } else if (digits.length === 2 && raw.endsWith('/')) {
                formatted = digits + '/';
            }
            dobInput.value = formatted;
        });
    })();

    // Toast helper
    function showAppToast(type, msg) {
        if (window.TemplateUI && typeof TemplateUI.toast === 'function') {
            TemplateUI.toast(type, msg);
        } else {
            alert(msg);
        }
    }

    // Xử lý submit form tạo voucher bằng AJAX để mượt mà hiển thị modal ảnh
    const createForm = document.getElementById('createVoucherForm');
    createForm?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const submitBtn = document.getElementById('btnSubmitCreate');
        const origBtnHtml = submitBtn.innerHTML;

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Đang tạo & xuất ảnh...';

        try {
            const formData = new FormData(createForm);
            const res = await fetch(createForm.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: formData
            });

            const data = await res.json();

            if (res.ok && data.success) {
                showAppToast('success', data.message || 'Tạo mã voucher thành công!');
                createForm.reset();

                // Mở Modal hiển thị ảnh voucher với nút Copy ảnh
                openVoucherModal({
                    code: data.voucher.code,
                    name: data.voucher.student_name,
                    phone: data.voucher.phone,
                    dob: data.voucher.dob,
                    status: data.voucher.status,
                    status_text: data.voucher.status_text,
                    imageUrl: data.voucher.image_url
                });

                // Tự động tải lại trang sau khi đóng modal để cập nhật bảng, hoặc reload nhẹ
                window._shouldReloadOnClose = true;
            } else {
                const errorMsg = data.message || (data.errors ? Object.values(data.errors)[0][0] : 'Có lỗi xảy ra khi tạo voucher');
                showAppToast('error', errorMsg);
            }
        } catch (err) {
            console.error('Error creating voucher:', err);
            // Fallback: nếu lỗi AJAX thì submit form truyền thống
            createForm.submit();
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origBtnHtml;
        }
    });

    // Mở modal
    function openVoucherModal(v) {
        currentModalVoucher = v;
        document.getElementById('modalCodeBadge').textContent = v.code;
        document.getElementById('modalStudentName').textContent = v.name;
        document.getElementById('modalPhone').textContent = v.phone;

        const statusBadge = document.getElementById('modalStatusBadge');
        if (v.status === 'unused') {
            statusBadge.className = 'text-emerald-600 font-extrabold';
            statusBadge.textContent = 'CHƯA SỬ DỤNG';
        } else {
            statusBadge.className = 'text-rose-600 font-extrabold';
            statusBadge.textContent = 'ĐÃ SỬ DỤNG';
        }

        const imgEl = document.getElementById('modalVoucherImg');
        const dlBtn = document.getElementById('btnDownloadVoucher');
        imgEl.src = v.imageUrl;
        dlBtn.href = v.imageUrl;
        dlBtn.download = `Voucher_${v.code}.png`;

        document.getElementById('voucherModal').classList.remove('hidden');
    }

    // Đóng modal
    function closeVoucherModal() {
        document.getElementById('voucherModal').classList.add('hidden');
        if (window._shouldReloadOnClose) {
            window.location.reload();
        }
    }

    document.getElementById('voucherModalBackdrop')?.addEventListener('click', closeVoucherModal);

    // Copy mã voucher dạng text
    function copyVoucherCode() {
        if (!currentModalVoucher) return;
        navigator.clipboard.writeText(currentModalVoucher.code).then(() => {
            const btnText = document.getElementById('btnCopyCodeText');
            const orig = btnText.textContent;
            btnText.textContent = 'Đã chép!';
            setTimeout(() => { btnText.textContent = orig; }, 2000);
            showAppToast('success', `Đã sao chép mã ${currentModalVoucher.code} vào clipboard!`);
        });
    }

    // COPY ẢNH VOUCHER VÀO CLIPBOARD (HỖ TRỢ PASTE VÀO ZALO / MESSENGER / FACEBOOK)
    async function copyVoucherImageToClipboard() {
        if (!currentModalVoucher || !currentModalVoucher.imageUrl) {
            showAppToast('error', 'Chưa tìm thấy ảnh voucher!');
            return;
        }

        const btn = document.getElementById('btnCopyVoucherImg');
        const btnText = document.getElementById('btnCopyImgText');
        const origHtml = btn.innerHTML;

        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Đang sao chép ảnh...';

        try {
            // Fetch ảnh từ URL thành Blob
            const response = await fetch(currentModalVoucher.imageUrl, { cache: 'no-cache' });
            if (!response.ok) throw new Error('Không thể tải file ảnh.');
            const blob = await response.blob();

            // Đảm bảo định dạng là image/png để ClipboardItem của Chromium chấp nhận
            let pngBlob = blob;
            if (blob.type !== 'image/png') {
                pngBlob = await convertBlobToPng(blob);
            }

            // Ghi trực tiếp vào clipboard dưới dạng ảnh
            await navigator.clipboard.write([
                new ClipboardItem({
                    'image/png': pngBlob
                })
            ]);

            btn.innerHTML = '<i class="fa-solid fa-check"></i> Đã sao chép ảnh!';
            showAppToast('success', 'ĐÃ COPY ẢNH VÀO BỘ NHỚ TẠM! Bạn chỉ cần nhấn phím Ctrl + V (hoặc Dán) vào ô chat Zalo, Facebook Messenger để gửi.');

            setTimeout(() => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }, 3000);
        } catch (err) {
            console.error('Lỗi khi copy ảnh vào clipboard:', err);
            btn.disabled = false;
            btn.innerHTML = origHtml;

            // Fallback: nếu clipboard image bị chặn (ví dụ do iframe hoặc bảo mật)
            showAppToast('info', 'Trình duyệt yêu cầu cấp quyền hoặc không cho chép ảnh tự động. Bạn có thể nhấn nút "Tải ảnh về máy" hoặc click chuột phải vào ảnh chọn "Sao chép hình ảnh".');
        }
    }

    // Hàm chuyển Blob bất kỳ sang PNG blob qua canvas nếu cần
    function convertBlobToPng(blob) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => {
                const canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth || img.width;
                canvas.height = img.naturalHeight || img.height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0);
                canvas.toBlob((b) => {
                    if (b) resolve(b);
                    else reject(new Error('Canvas toBlob failed'));
                }, 'image/png');
            };
            img.onerror = reject;
            img.src = URL.createObjectURL(blob);
        });
    }

    // Nếu vừa tạo xong từ session flash truyền thống
    @if (session('new_voucher_id'))
        @php
            $newV = \App\Models\Voucher::find(session('new_voucher_id'));
        @endphp
        @if ($newV)
            document.addEventListener('DOMContentLoaded', () => {
                openVoucherModal({
                    code: '{{ $newV->code }}',
                    name: '{{ addslashes($newV->student_name) }}',
                    phone: '{{ $newV->phone }}',
                    dob: '{{ $newV->dob ? $newV->dob->format('d/m/Y') : '' }}',
                    status: '{{ $newV->status }}',
                    status_text: '{{ $newV->statusText() }}',
                    imageUrl: '{{ $newV->imageUrl() }}'
                });
            });
        @endif
    @endif
</script>
@endpush
