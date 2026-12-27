<?php

namespace App\Support;

class HtmlContent
{
    public static function has(?string $html): bool
    {
        $raw = (string) $html;

        if (preg_match('/<(img|audio|video|iframe|table|ul|ol|figure)\b/i', $raw) === 1) {
            return true;
        }

        $plain = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $plain) ?? '') !== '';
    }

    public static function render(?string $html): string
    {
        return MediaUrl::rewriteHtml(self::sanitize($html));
    }

    public static function sanitize(?string $html): string
    {
        $html = trim(self::decode((string) $html));

        if ($html === '') {
            return '';
        }

        // Gỡ hoàn toàn nội dung thẻ <script> và <style> trước khi strip_tags
        $html = preg_replace('/<\s*(script|style)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $html) ?? $html;

        $allowed = '<p><br><strong><b><em><i><u><s><ul><ol><li><a><h1><h2><h3><h4><h5><h6><img><span><div><table><thead><tbody><tr><td><th><blockquote><hr><video><source><iframe><pre><code><sub><sup><figure><figcaption>';

        $clean = strip_tags($html, $allowed);

        // Gỡ thuộc tính event handler (onerror, onclick, onload, ...) và URI nguy hiểm (javascript:, vbscript:, data:text/html)
        $clean = preg_replace('/\s+on[a-z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $clean) ?? $clean;
        $clean = preg_replace('/\b(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data\s*:\s*text\/html)\s*:[^"\']*\2/iu', '$1=$2#$2', $clean) ?? $clean;
        $clean = preg_replace('/\b(href|src)\s*=\s*(?:javascript|vbscript|data\s*:\s*text\/html)\s*:[^\s>]+/iu', '$1="#"', $clean) ?? $clean;

        return trim($clean);
    }

    public static function plain(?string $html): string
    {
        $text = strip_tags(self::decode((string) $html));
        $text = str_replace("\xc2\xa0", ' ', $text);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private static function decode(string $html): string
    {
        $decoded = $html;

        for ($i = 0; $i < 8; $i++) {
            $next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if ($next === $decoded) {
                break;
            }

            $decoded = $next;
        }

        return $decoded;
    }
}
