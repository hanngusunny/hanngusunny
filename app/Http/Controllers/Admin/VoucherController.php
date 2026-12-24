<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVoucherRequest;
use App\Models\Voucher;
use App\Services\VoucherImageService;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VoucherController extends Controller
{
    /**
     * Voucher list & creation form
     */
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $query = $this->filteredQuery($request);
        $vouchers = $query->paginate(15)->withQueryString();

        $stats = [
            'total' => Voucher::count(),
            'unused' => Voucher::where('status', Voucher::STATUS_UNUSED)->count(),
            'used' => Voucher::where('status', Voucher::STATUS_USED)->count(),
        ];

        $templateUrl = asset('assets/images/voucher-template.png');

        return view('admin.vouchers.index', [
            'vouchers' => $vouchers,
            'stats' => $stats,
            'filters' => [
                'q' => $q,
                'status' => $status,
            ],
            'templateUrl' => $templateUrl,
        ]);
    }

    /**
     * Export voucher list to real .xlsx (OOXML) with optional created_at date filters.
     */
    public function exportExcel(Request $request): BinaryFileResponse|Response
    {
        $vouchers = $this->filteredQuery($request)->get();

        $rows = [
            ['MÃ VOUCHER', 'HỌC VIÊN', 'SỐ ĐIỆN THOẠI', 'NGÀY SINH', 'TRẠNG THÁI', 'NGÀY TẠO / SỬ DỤNG'],
        ];

        foreach ($vouchers as $v) {
            $dob = $v->dob ? $v->dob->format('d/m/Y') : '—';
            $statusText = $v->isUnused() ? 'CHƯA SỬ DỤNG' : 'ĐÃ SỬ DỤNG';
            $createdText = $v->created_at ? 'Tạo: '.$v->created_at->format('d/m/Y H:i') : '';
            if ($v->isUsed() && $v->used_at) {
                $createdText .= "\nDùng: ".$v->used_at->format('d/m/Y H:i');
            }

            $rows[] = [
                (string) $v->code,
                (string) $v->student_name,
                (string) $v->phone,
                $dob,
                $statusText,
                $createdText,
            ];
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'voucher_xlsx_');
        $xlsxPath = $tmpFile.'.xlsx';
        @unlink($tmpFile);

        $zip = new \ZipArchive();
        if ($zip->open($xlsxPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Không thể khởi tạo file Excel.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Danh sach Voucher" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>');

        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="2">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="1" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment wrapText="1" vertical="center"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>');

        $cols = ['A', 'B', 'C', 'D', 'E', 'F'];
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'
            .'<col min="1" max="1" width="16" customWidth="1"/>'
            .'<col min="2" max="2" width="26" customWidth="1"/>'
            .'<col min="3" max="3" width="18" customWidth="1"/>'
            .'<col min="4" max="4" width="14" customWidth="1"/>'
            .'<col min="5" max="5" width="18" customWidth="1"/>'
            .'<col min="6" max="6" width="28" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>';

        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $styleId = $rIdx === 0 ? 1 : 2;
            $sheetXml .= '<row r="'.$rowNum.'">';
            foreach ($row as $cIdx => $val) {
                $cellRef = $cols[$cIdx].$rowNum;
                $escaped = htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $sheetXml .= '<c r="'.$cellRef.'" t="inlineStr" s="'.$styleId.'"><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
            }
            $sheetXml .= '</row>';
        }

        $sheetXml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $filename = 'danh-sach-voucher-'.date('Ymd-His').'.xlsx';

        return response()->download($xlsxPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function filteredQuery(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $dateMode = trim((string) $request->query('date_mode', 'all'));
        $exactDate = trim((string) $request->query('exact_date', ''));
        $fromDate = trim((string) $request->query('from_date', ''));
        $toDate = trim((string) $request->query('to_date', ''));

        $query = Voucher::query()->with(['userUsed', 'creator'])->orderByDesc('id');

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('code', 'like', "%{$q}%")
                    ->orWhere('student_name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
            });
        }

        if ($status !== '' && in_array($status, [Voucher::STATUS_UNUSED, Voucher::STATUS_USED], true)) {
            $query->where('status', $status);
        }

        if ($dateMode === 'exact' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $exactDate) === 1) {
            $query->whereDate('created_at', $exactDate);
        } elseif ($dateMode === 'range') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate) === 1) {
                $query->whereDate('created_at', '>=', $fromDate);
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate) === 1) {
                $query->whereDate('created_at', '<=', $toDate);
            }
        }

        return $query;
    }

    /**
     * Store new voucher and generate image
     */
    public function store(StoreVoucherRequest $request, VoucherService $voucherService): JsonResponse|RedirectResponse
    {
        $voucher = $voucherService->create($request->validated(), auth()->id());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Tạo mã voucher thành công!',
                'voucher' => $voucherService->toPayload($voucher),
            ]);
        }

        return redirect()->route('admin.vouchers.index')
            ->with('success', "Đã tạo mã voucher: {$voucher->code}")
            ->with('new_voucher_id', $voucher->id);
    }

    /**
     * Check voucher page
     */
    public function checkPage(): View
    {
        return view('admin.vouchers.check');
    }

    /**
     * AJAX endpoint to check voucher code
     */
    public function checkAjax(Request $request): JsonResponse
    {
        $code = trim((string) $request->input('code', ''));

        if ($code === '') {
            return response()->json([
                'found' => false,
                'status' => 'invalid',
                'status_text' => 'ĐÃ SỬ DỤNG / KHÔNG TỒN TẠI',
                'message' => 'Vui lòng nhập mã voucher.',
            ]);
        }

        $voucher = Voucher::where('code', $code)
            ->with(['userUsed', 'creator'])
            ->first();

        if (!$voucher) {
            return response()->json([
                'found' => false,
                'status' => 'not_found',
                'status_text' => 'ĐÃ SỬ DỤNG / KHÔNG TỒN TẠI',
                'message' => 'Mã voucher không tồn tại hoặc đã hết hạn!',
            ]);
        }

        return response()->json([
            'found' => true,
            'status' => $voucher->status,
            'status_text' => $voucher->isUsed() ? 'ĐÃ SỬ DỤNG' : 'CHƯA SỬ DỤNG',
            'is_unused' => $voucher->isUnused(),
            'is_used' => $voucher->isUsed(),
            'voucher' => [
                'id' => $voucher->id,
                'code' => $voucher->code,
                'student_name' => $voucher->student_name,
                'phone' => $voucher->phone,
                'dob' => $voucher->dob ? $voucher->dob->format('d/m/Y') : '—',
                'created_at' => $voucher->created_at ? $voucher->created_at->format('d/m/Y H:i') : '—',
                'used_at' => $voucher->used_at ? $voucher->used_at->format('d/m/Y H:i') : null,
                'used_by_name' => $voucher->userUsed ? ($voucher->userUsed->full_name ?: $voucher->userUsed->name) : null,
                'image_url' => $voucher->imageUrl(),
                'note' => $voucher->note,
            ],
        ]);
    }

    /**
     * Apply / Redeem voucher (Locks the code and marks as ĐÃ SỬ DỤNG)
     */
    public function redeem(Request $request): JsonResponse|RedirectResponse
    {
        $code = trim((string) $request->input('code', ''));
        $voucherId = $request->input('voucher_id');

        $query = Voucher::query();
        if ($voucherId) {
            $query->where('id', $voucherId);
        } else {
            $query->where('code', $code);
        }

        $voucher = $query->first();

        if (!$voucher) {
            $msg = 'Mã voucher không tồn tại.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg, 'status_text' => 'ĐÃ SỬ DỤNG / KHÔNG TỒN TẠI'], 404);
            }
            return back()->with('error', $msg);
        }

        if ($voucher->isUsed()) {
            $msg = 'Voucher này đã được sử dụng trước đó!';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg, 'status_text' => 'ĐÃ SỬ DỤNG'], 422);
            }
            return back()->with('error', $msg);
        }

        // Lock voucher immediately and mark as USED
        $voucher->status = Voucher::STATUS_USED;
        $voucher->used_at = now();
        $voucher->used_by = auth()->id();
        $voucher->save();

        $userName = auth()->user() ? (auth()->user()->full_name ?: auth()->user()->name) : 'Quản lý';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Áp dụng Voucher thành công! Mã đã chuyển sang ĐÃ SỬ DỤNG.',
                'status_text' => 'ĐÃ SỬ DỤNG',
                'voucher' => [
                    'id' => $voucher->id,
                    'code' => $voucher->code,
                    'status' => $voucher->status,
                    'status_text' => 'ĐÃ SỬ DỤNG',
                    'used_at' => $voucher->used_at->format('d/m/Y H:i'),
                    'used_by_name' => $userName,
                ],
            ]);
        }

        return back()->with('success', "Đã áp dụng voucher {$voucher->code} thành công!");
    }

    /**
     * Re-render image for an existing voucher
     */
    public function regenerate(Voucher $voucher, VoucherImageService $imageService): RedirectResponse
    {
        try {
            $imageService->generate($voucher);
            return back()->with('success', "Đã xuất lại ảnh cho voucher {$voucher->code}!");
        } catch (\Throwable $e) {
            return back()->with('error', 'Lỗi khi xuất ảnh: ' . $e->getMessage());
        }
    }

    /**
     * Delete voucher
     */
    public function destroy(Voucher $voucher): RedirectResponse
    {
        if ($voucher->image_path && File::exists(public_path($voucher->image_path))) {
            @File::delete(public_path($voucher->image_path));
        }

        $code = $voucher->code;
        $voucher->delete();

        return back()->with('success', "Đã xóa voucher {$code}.");
    }
}
