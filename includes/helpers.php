<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah(float|int|string $amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function indo_date(?string $date, bool $withTime = false): string
{
    if (!$date) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    $months = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    $day = date('d', $ts);
    $mon = $months[(int)date('n', $ts)] ?? date('M', $ts);
    $yr  = date('Y', $ts);
    $res = "$day $mon $yr";
    if ($withTime) {
        $res .= ', ' . date('H:i', $ts);
    }
    return $res;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function current_script(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
}

function nav_class(string ...$scripts): string
{
    return in_array(current_script(), $scripts, true) ? 'active' : '';
}

function generate_doc_number(PDO $pdo, string $table, string $column, string $prefix): string
{
    $datePart = date('Ymd');
    $like = $prefix . '-' . $datePart . '-%';
    $stmt = $pdo->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$like]);
    $last = $stmt->fetchColumn();
    $next = 1;
    if ($last && preg_match('/-(\d+)$/', (string)$last, $m)) {
        $next = (int)$m[1] + 1;
    }
    return sprintf('%s-%s-%03d', $prefix, $datePart, $next);
}
