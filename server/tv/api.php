<?php
// MuGa TV · la app manda el código y recibe los datos de la cuenta (una sola vez).
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (too_many_fails()) out(429, ['ok' => false, 'error' => 'Demasiados intentos. Espera una hora.']);

$code = preg_replace('/\D/', '', (string)($_POST['code'] ?? $_GET['code'] ?? ''));
if (strlen($code) !== CODE_DIGITS) {
    record_fail();
    out(400, ['ok' => false, 'error' => 'El código debe tener ' . CODE_DIGITS . ' números.']);
}

$pdo = db();
$pdo->beginTransaction();
$st = $pdo->prepare('SELECT * FROM codes WHERE code = ?');
$st->execute([$code]);
$row = $st->fetch();
if (!$row) {
    $pdo->rollBack();
    record_fail();
    out(404, ['ok' => false, 'error' => 'Ese código no existe. Revisa los números.']);
}
if ($row['used_at']) {
    $pdo->rollBack();
    out(410, ['ok' => false, 'error' => 'Ese código ya se usó. Pide uno nuevo.']);
}
if ((int)$row['expires'] < time()) {
    $pdo->rollBack();
    out(410, ['ok' => false, 'error' => 'Ese código ya caducó. Pide uno nuevo.']);
}
$info = substr((string)($_POST['device'] ?? $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120);
$pdo->prepare('UPDATE codes SET used_at = ?, used_info = ? WHERE code = ?')->execute([time(), $info, $code]);
$pdo->commit();

out(200, [
    'ok' => true,
    'label' => $row['label'],
    'server' => $row['server'],
    'user' => $row['user'],
    'pass' => $row['pass'],
]);
