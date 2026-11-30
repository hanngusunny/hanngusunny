<?php

namespace App\Services;

use App\Models\Voucher;
use Carbon\Carbon;

class VoucherService
{
    public function __construct(private VoucherImageService $imageService)
    {
    }

    /**
     * Parse manual Vietnamese/ISO date strings strictly without calendar overflow.
     */
    public static function parseDob(?string $raw): ?Carbon
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        // Vietnamese dd/mm/yyyy, dd-mm-yyyy, dd.mm.yyyy (optional HH:ii[:ss])
        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            $hour = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : 0;
            $minute = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : 0;
            $second = isset($m[6]) && $m[6] !== '' ? (int) $m[6] : 0;

            if ($year < 1900 || $year > 2100 || ! checkdate($month, $day, $year)) {
                return null;
            }
            if ($hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            return Carbon::create($year, $month, $day, $hour, $minute, $second);
        }

        // ISO yyyy-mm-dd or yyyy/mm/dd (optional HH:ii[:ss])
        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})(?:[T\s]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m) === 1) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            $hour = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : 0;
            $minute = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : 0;
            $second = isset($m[6]) && $m[6] !== '' ? (int) $m[6] : 0;

            if ($year < 1900 || $year > 2100 || ! checkdate($month, $day, $year)) {
                return null;
            }
            if ($hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            return Carbon::create($year, $month, $day, $hour, $minute, $second);
        }

        return null;
    }

    /**
     * Create a voucher and generate its rendered image.
     *
     * @param  array{student_name:string,phone:string,dob:string,note?:string|null}  $validated
     */
    public function create(array $validated, ?int $createdBy = null): Voucher
    {
        $parsedDob = self::parseDob((string) ($validated['dob'] ?? ''));

        $voucher = new Voucher();
        $voucher->code = Voucher::generateUniqueCode('SN-');
        $voucher->student_name = trim((string) $validated['student_name']);
        $voucher->phone = trim((string) $validated['phone']);
        $voucher->dob = $parsedDob;
        $voucher->note = $validated['note'] ?? null;
        $voucher->status = Voucher::STATUS_UNUSED;
        $voucher->created_by = $createdBy;
        $voucher->save();

        try {
            $this->imageService->generate($voucher);
        } catch (\Throwable $e) {
            report($e);
        }

        return $voucher;
    }

    /**
     * Format voucher payload for JSON responses.
     *
     * @return array<string, mixed>
     */
    public function toPayload(Voucher $voucher): array
    {
        return [
            'id' => $voucher->id,
            'code' => $voucher->code,
            'student_name' => $voucher->student_name,
            'phone' => $voucher->phone,
            'dob' => $voucher->dob ? $voucher->dob->format('d/m/Y') : '',
            'status' => $voucher->status,
            'status_text' => $voucher->statusText(),
            'image_url' => $voucher->imageUrl(),
        ];
    }
}
