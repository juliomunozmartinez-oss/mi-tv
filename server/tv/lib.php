<?php
// MuGa TV · funciones comunes del panel de activación (no se abre directo).
declare(strict_types=1);

const CODE_DIGITS = 8;          // largo del código
const CODE_HOURS = 48;          // horas que dura un código sin usar
const MAX_FAILS_PER_HOUR = 20;  // intentos fallidos por IP antes de bloquear

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $pdo = new PDO('sqlite:' . $dir . '/muga_tv.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS codes (
        code TEXT PRIMARY KEY, label TEXT, server TEXT, user TEXT, pass TEXT,
        created INTEGER, expires INTEGER, used_at INTEGER, used_info TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS fails (ip TEXT, at INTEGER)');
    return $pdo;
}

function setting(string $k): ?string {
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}

function set_setting(string $k, string $v): void {
    db()->prepare('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
}

function new_code(): string {
    $st = db()->prepare('SELECT 1 FROM codes WHERE code = ?');
    do {
        $c = '';
        for ($i = 0; $i < CODE_DIGITS; $i++) $c .= (string)random_int(0, 9);
        $st->execute([$c]);
    } while ($st->fetchColumn());
    return $c;
}

function client_ip(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function too_many_fails(): bool {
    $since = time() - 3600;
    db()->prepare('DELETE FROM fails WHERE at < ?')->execute([$since]);
    $st = db()->prepare('SELECT COUNT(*) FROM fails WHERE ip = ? AND at >= ?');
    $st->execute([client_ip(), $since]);
    return (int)$st->fetchColumn() >= MAX_FAILS_PER_HOUR;
}

function record_fail(): void {
    db()->prepare('INSERT INTO fails (ip, at) VALUES (?, ?)')->execute([client_ip(), time()]);
}

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function pretty_code(string $c): string {
    return trim(chunk_split($c, 4, ' '));
}
