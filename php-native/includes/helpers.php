<?php
declare(strict_types=1);

require_once __DIR__ . '/constants.php';

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function format_rupiah(float|int|string|null $value): string
{
    $num = (float) ($value ?? 0);
    return 'Rp ' . number_format($num, 0, ',', '.');
}

function format_short_rupiah(float|int|string|null $value): string
{
    $num = (float) ($value ?? 0);
    if ($num >= 1_000_000_000) {
        return 'Rp ' . number_format($num / 1_000_000_000, 1, ',', '.') . ' M';
    }
    if ($num >= 1_000_000) {
        return 'Rp ' . number_format($num / 1_000_000, 1, ',', '.') . ' jt';
    }
    if ($num >= 1_000) {
        return 'Rp ' . number_format($num / 1_000, 0, ',', '.') . ' rb';
    }
    return format_rupiah($num);
}

function format_date_id(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return e($value);
    }
    $months = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $m = $months[(int) date('n', $ts)] ?? date('M', $ts);
    return date('d', $ts) . ' ' . $m . ' ' . date('Y', $ts);
}

function format_datetime_id(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return e($value);
    }
    return format_date_id($value) . ', ' . date('H:i', $ts);
}

function to_mysql_datetime(?string $input): ?string
{
    $val = trim((string) ($input ?? ''));
    if ($val === '') {
        return null;
    }
    $val = str_replace('T', ' ', $val);
    if (strlen($val) === 16) {
        $val .= ':00';
    }
    return $val;
}

function to_input_datetime(?string $value = null): string
{
    if (!$value) {
        return date('Y-m-d\TH:i');
    }
    $ts = strtotime($value);
    return $ts !== false ? date('Y-m-d\TH:i', $ts) : date('Y-m-d\TH:i');
}

function user_initials(string $fullName): string
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $initials .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $initials ?: 'U';
}

function render_pipeline_badge(string $status): string
{
    $meta = PIPELINE_META[$status] ?? PIPELINE_META['New'];
    return sprintf(
        '<span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold %s"><span class="h-1.5 w-1.5 rounded-full %s"></span>%s</span>',
        $meta['badge'],
        $meta['dot'],
        e($status)
    );
}

function render_priority_badge(string $priority): string
{
    $cls = PRIORITY_META[$priority] ?? PRIORITY_META['Medium'];
    return sprintf(
        '<span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold %s">%s</span>',
        $cls,
        e($priority)
    );
}

function render_lifecycle_badge(string $status): string
{
    if ($status === 'Customer') {
        return '<span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 dark:bg-emerald-500/20 dark:border-emerald-500/30 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Customer</span>';
    }
    return '<span class="inline-flex items-center gap-1.5 rounded-full border border-sky-200 bg-sky-50 dark:bg-sky-500/20 dark:border-sky-500/30 px-2.5 py-0.5 text-xs font-semibold text-sky-700 dark:text-sky-300"><span class="h-1.5 w-1.5 rounded-full bg-sky-500"></span>Prospect</span>';
}

function render_channel_badge(string $channel): string
{
    $map = [
        'WhatsApp' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/20 dark:text-emerald-300 dark:border-emerald-500/30',
        'Phone' => 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-500/20 dark:text-sky-300 dark:border-blue-500/30',
        'Email' => 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-500/20 dark:text-violet-300 dark:border-violet-500/30',
        'Meeting' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/20 dark:text-amber-300 dark:border-amber-500/30',
    ];
    $cls = $map[$channel] ?? $map['WhatsApp'];
    return sprintf(
        '<span class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold %s">%s</span>',
        $cls,
        e($channel)
    );
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function null_if_empty(?string $val): ?string
{
    $trimmed = trim((string) ($val ?? ''));
    return $trimmed === '' ? null : $trimmed;
}

/**
 * Mengubah nomor HP/WhatsApp Indonesia (08xx / +628xx / 628xx) menjadi link wa.me siap klik.
 */
function whatsapp_url(?string $rawPhone, string $message = ''): ?string
{
    $digits = preg_replace('/\D+/', '', (string) ($rawPhone ?? ''));
    if (!$digits || strlen($digits) < 8) {
        return null;
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (!str_starts_with($digits, '62') && str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }
    $url = 'https://wa.me/' . $digits;
    if ($message !== '') {
        $url .= '?text=' . rawurlencode($message);
    }
    return $url;
}
