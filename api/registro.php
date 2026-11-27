<?php
require __DIR__ . '/_comun.php';

$d = entrada();

$nombre = texto($d['nombre'] ?? '', 100, 'El nombre completo', 10);
$rol    = opcion($d['rol'] ?? '', ['agricultor', 'cliente', 'jornalero', 'trasportista'], 'El rol');
$correo = mb_strtolower(trim((string)($d['correo'] ?? '')));
$clave  = (string)($d['contrasena'] ?? '');

if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
    fallar('Ingresa un correo electrónico con formato válido.');
}
if (mb_strlen($clave) < 8) {
    fallar('La contraseña debe tener al menos 8 caracteres.');
}
if (!preg_match('/[A-Z]/', $clave)) {
    fallar('La contraseña debe incluir al menos una letra mayúscula (A-Z).');
}
if (!preg_match('/[a-z]/', $clave)) {
    fallar('La contraseña debe incluir al menos una letra minúscula (a-z).');
}
if (!preg_match('/[0-9]/', $clave)) {
    fallar('La contraseña debe incluir al menos un número (0-9).');
}
if (!preg_match('/[^a-zA-Z0-9]/', $clave)) {
    fallar('La contraseña debe incluir al menos un carácter especial (@, $, !, %, *, #, ?, etc.).');
}

$st = $conexion->prepare('SELECT 1 FROM usuarios WHERE correo = ?');
$st->execute([$correo]);
if ($st->fetch()) {
    fallar('Ya existe una cuenta con este correo. Por favor inicia sesión.', 409);
}

$hash = password_hash($clave, PASSWORD_DEFAULT);
$nuevoId = null;

try {
    // Intentar registrar mediante Procedimiento Almacenado
    ejecutar_sp($conexion, 'sp_registrar_usuario', [$nombre, $rol, $correo, $hash, null], function($bd, $p) {
        $st = $bd->prepare('INSERT INTO usuarios (nombre, rol, correo, contrasena) VALUES (?, ?, ?, ?)');
        $st->execute([$p[0], $p[1], $p[2], $p[3]]);
    });
    $nuevoId = (int)$conexion->lastInsertId();
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        fallar('Ya existe una cuenta con este correo. Por favor inicia sesión.', 409);
    }
    throw $e;
}

session_regenerate_id(true);
$_SESSION['uid'] = $nuevoId;

responder(['ok' => true, 'usuario' => ['nombre' => $nombre, 'rol' => $rol, 'correo' => $correo]], 201);
