<?php
// Utilidades compartidas por todos los archivos de /api
declare(strict_types=1);

date_default_timezone_set('America/Mexico_City');

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/../conecion.php';   // define $conexion (PDO)

function responder(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fallar(string $mensaje, int $codigo = 400): void
{
    responder(['error' => $mensaje], $codigo);
}

/** Solo acepta POST y devuelve el cuerpo JSON como arreglo. */
function entrada(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        fallar('Método no permitido.', 405);
    }
    $crudo = file_get_contents('php://input');
    $json  = json_decode($crudo === false ? '' : $crudo, true);
    return is_array($json) ? $json : [];
}

/** Exige sesión iniciada. Si se pasan roles, también exige que coincida. */
function requerir_usuario(PDO $bd, array $roles = []): array
{
    $id = $_SESSION['uid'] ?? null;
    if (!$id) {
        fallar('Debes iniciar sesión.', 401);
    }
    $st = $bd->prepare('SELECT id, nombre, rol, correo, telefono, direccion FROM usuarios WHERE id = ?');
    $st->execute([(int)$id]);
    $fila = $st->fetch();
    if (!$fila) {
        session_unset();
        fallar('Debes iniciar sesión.', 401);
    }
    if ($roles && !in_array($fila['rol'], $roles, true)) {
        fallar('No tienes permiso para esta sección.', 403);
    }
    return $fila;
}

function texto($valor, int $max, string $campo, int $min = 1): string
{
    $t = trim((string)($valor ?? ''));
    if (mb_strlen($t) < $min) {
        fallar("$campo debe contener al menos $min caracteres.");
    }
    if (mb_strlen($t) > $max) {
        fallar("$campo es demasiado largo (máximo $max caracteres).");
    }
    return $t;
}

function texto_opcional($valor, int $max, string $campo): string
{
    $t = trim((string)($valor ?? ''));
    if (mb_strlen($t) > $max) {
        fallar("$campo es demasiado largo (máximo $max caracteres).");
    }
    return $t;
}

function fecha($valor, string $campo = 'La fecha'): string
{
    $v = (string)($valor ?? '');
    $d = DateTime::createFromFormat('Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) {
        fallar("$campo no es válida.");
    }
    return $v;
}

function numero_positivo($valor, string $campo): float
{
    if (!is_numeric($valor) || (float)$valor <= 0) {
        fallar("$campo debe ser un número mayor que cero.");
    }
    return (float)$valor;
}

function latitud($valor, string $campo = 'La latitud'): float
{
    if (!is_numeric($valor)) {
        fallar("$campo debe ser un valor numérico decimal.");
    }
    $lat = (float)$valor;
    if ($lat < -90.0 || $lat > 90.0) {
        fallar("$campo debe estar entre -90.0 y 90.0 grados.");
    }
    return $lat;
}

function longitud($valor, string $campo = 'La longitud'): float
{
    if (!is_numeric($valor)) {
        fallar("$campo debe ser un valor numérico decimal.");
    }
    $lng = (float)$valor;
    if ($lng < -180.0 || $lng > 180.0) {
        fallar("$campo debe estar entre -180.0 y 180.0 grados.");
    }
    return $lng;
}

function opcion($valor, array $permitidas, string $campo): string
{
    $v = (string)($valor ?? '');
    if (!in_array($v, $permitidas, true)) {
        fallar("$campo no es válido.");
    }
    return $v;
}

function hoy(): string
{
    return date('Y-m-d');
}

function ahora(): string
{
    return date('Y-m-d H:i:s');
}

/** DATETIME de MySQL -> ISO 8601 */
function iso(?string $dt): ?string
{
    return $dt ? (new DateTime($dt))->format('c') : null;
}

/**
 * Ejecuta un Stored Procedure (SP) en MySQL, con fallback en caso de que la BD
 * aún no tenga importado el SP (error 1305 / 42000).
 */
function ejecutar_sp(PDO $bd, string $spNombre, array $params, ?callable $fallback = null)
{
    try {
        $marks = implode(',', array_fill(0, count($params), '?'));
        $st = $bd->prepare("CALL $spNombre($marks)");
        $st->execute($params);
        return $st;
    } catch (PDOException $e) {
        if ($fallback !== null && (strpos($e->getMessage(), '1305') !== false || $e->getCode() === '42000')) {
            return $fallback($bd, $params);
        }
        throw $e;
    }
}
