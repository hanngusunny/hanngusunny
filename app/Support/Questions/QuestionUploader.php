<?php

namespace App\Support\Questions;

use Illuminate\Http\UploadedFile;

class QuestionUploader
{
    public function storeAnswerImage(UploadedFile $file): ?string
    {
        if (! $file->isValid() || $file->getSize() > 10 * 1024 * 1024) {
            return null;
        }

        $mime = strtolower((string) $file->getMimeType());
        $ext = match (true) {
            str_contains($mime, 'jpeg'), str_contains($mime, 'jpg') => 'jpg',
            str_contains($mime, 'png') => 'png',
            str_contains($mime, 'gif') => 'gif',
            str_contains($mime, 'webp') => 'webp',
            default => null,
        };

        if ($ext === null) {
            return null;
        }

        $uploadDir = public_path('uploads/question-bank/images');

        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
            return null;
        }

        $fileName = 'qb-img-'.date('Ymd-His').'-'.bin2hex(random_bytes(6)).'.'.$ext;
        $file->move($uploadDir, $fileName);

        return 'uploads/question-bank/images/'.$fileName;
    }

    public function storeStudentRecording(UploadedFile $file): ?string
    {
        if (! $file->isValid() || $file->getSize() > 15 * 1024 * 1024) {
            return null;
        }

        $mime = strtolower((string) $file->getMimeType());
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $allowedExts = ['webm', 'ogg', 'mp3', 'wav', 'm4a', 'mp4', 'aac'];
        $ok = str_contains($mime, 'audio')
            || str_contains($mime, 'webm')
            || str_contains($mime, 'ogg')
            || str_contains($mime, 'mp4')
            || str_contains($mime, 'm4a')
            || str_contains($mime, 'aac')
            || in_array($ext, $allowedExts, true);

        if (! $ok) {
            return null;
        }

        $uploadDir = public_path('uploads/student-audio');

        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
            return null;
        }

        // Ưu tiên xác định đuôi thực tế theo MIME/phần mở rộng để file Safari/iOS (audio/mp4) không bị đổi nhầm sang .webm
        $safeExt = match (true) {
            str_contains($mime, 'mp4') || str_contains($mime, 'm4a') || in_array($ext, ['mp4', 'm4a'], true) => ($ext === 'm4a' ? 'm4a' : 'mp4'),
            str_contains($mime, 'aac') || $ext === 'aac' => 'm4a',
            str_contains($mime, 'ogg') || $ext === 'ogg' => 'ogg',
            str_contains($mime, 'mpeg') || str_contains($mime, 'mp3') || $ext === 'mp3' => 'mp3',
            str_contains($mime, 'wav') || $ext === 'wav' => 'wav',
            default => 'webm',
        };
        $fileName = 'rec-'.date('Ymd-His').'-'.bin2hex(random_bytes(6)).'.'.$safeExt;
        $file->move($uploadDir, $fileName);

        return 'uploads/student-audio/'.$fileName;
    }

    public function storePairImage(UploadedFile $file): ?string
    {
        return app(QuestionParser::class)->storePairImageUpload($file);
    }

    public function storeListeningAudio(UploadedFile $file): ?string
    {
        if (! $file->isValid() || $file->getSize() > 20 * 1024 * 1024) {
            return null;
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ext, ['mp3', 'm4a'], true)) {
            return null;
        }

        $mime = strtolower((string) $file->getMimeType());
        $allowedAudioMime = str_contains($mime, 'audio/mpeg')
            || str_contains($mime, 'audio/mp3')
            || str_contains($mime, 'audio/mp4')
            || str_contains($mime, 'audio/x-m4a')
            || str_contains($mime, 'audio/m4a')
            || str_contains($mime, 'audio/aac')
            || str_contains($mime, 'video/mp4');

        if (! $allowedAudioMime) {
            // Only accept octet-stream when binary header matches real MP3 (ID3 / MPEG frame sync) or M4A (ISO BMFF ftyp)
            if ($mime !== 'application/octet-stream') {
                return null;
            }
            $realPath = $file->getRealPath();
            $header = ($realPath !== false && is_readable($realPath)) ? (string) @file_get_contents($realPath, false, null, 0, 16) : '';
            $isMp3Header = str_starts_with($header, 'ID3')
                || (strlen($header) >= 2 && ord($header[0]) === 0xFF && (ord($header[1]) & 0xE0) === 0xE0);
            $isM4aHeader = strlen($header) >= 8 && substr($header, 4, 4) === 'ftyp';
            if (! $isMp3Header && ! $isM4aHeader) {
                return null;
            }
        }

        $uploadDir = public_path('uploads/question-bank/audio');

        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
            return null;
        }

        $safeExt = $ext === 'm4a' || str_contains($mime, 'm4a') || str_contains($mime, 'mp4') ? 'm4a' : 'mp3';
        $fileName = 'qb-audio-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.' . $safeExt;
        $file->move($uploadDir, $fileName);

        return 'uploads/question-bank/audio/' . $fileName;
    }

    public function storePreSessionVideo(UploadedFile $file): ?string
    {
        if (! $file->isValid() || $file->getSize() > 200 * 1024 * 1024) {
            return null;
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        $allowed = ['mp4', 'webm', 'mov', 'm4v', 'ogg'];

        if (! in_array($ext, $allowed, true)) {
            return null;
        }

        $uploadDir = public_path('uploads/session-videos');

        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
            return null;
        }

        $fileName = 'pre-video-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
        $file->move($uploadDir, $fileName);

        return 'uploads/session-videos/' . $fileName;
    }

    public function storeRecordVideo(UploadedFile $file): ?string
    {
        if (! $file->isValid() || $file->getSize() > 200 * 1024 * 1024) {
            return null;
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        $allowed = ['mp4', 'webm', 'mov', 'm4v', 'ogg'];

        if (! in_array($ext, $allowed, true)) {
            return null;
        }

        $uploadDir = public_path('uploads/record-videos');

        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
            return null;
        }

        $fileName = 'record-video-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
        $file->move($uploadDir, $fileName);

        return 'uploads/record-videos/' . $fileName;
    }
}
