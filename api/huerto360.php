<?php
require __DIR__ . '/_comun.php';

$d = entrada();
requerir_usuario($conexion);   // cualquier usuario con sesión; los datos del huerto son compartidos

/** Estado completo del huerto, con la misma forma que usa huerto360.html */
function estado(PDO $bd): array
{
    // Coordenadas del huerto
    $coords = null;
    try {
        $stCoords = ejecutar_sp($bd, 'sp_obtener_coordenadas_huerto', [], function($db) {
            return $db->query('SELECT id, nombre, direccion, latitud, longitud, radio_m FROM coordenadas_huerto LIMIT 1');
        });
        if ($stCoords) {
            $fila = $stCoords->fetch();
            if ($fila) {
                $coords = [
                    'id'      => (int)$fila['id'],
                    'name'    => $fila['nombre'],
                    'address' => $fila['direccion'],
                    'lat'     => (float)$fila['latitud'],
                    'lng'     => (float)$fila['longitud'],
                    'radius'  => (int)$fila['radio_m'],
                ];
            }
        }
    } catch (Throwable $e) {
        // Fallback si la tabla no existe aún
    }

    if (!$coords) {
        $coords = [
            'id'      => 1,
            'name'    => 'Huerto360 Principal',
            'address' => 'Valle del Mezquital, Mixquiahuala de Juárez, Hidalgo',
            'lat'     => 20.229440,
            'lng'     => -99.215500,
            'radius'  => 200,
        ];
    }

    // Zonas con coordenadas
    $zonasRaw = [];
    try {
        $zonasRaw = $bd->query('SELECT id, nombre, humedad, riego_auto, latitud, longitud FROM zonas ORDER BY id')->fetchAll();
    } catch (Throwable $e) {
        $zonasRaw = $bd->query('SELECT id, nombre, humedad, riego_auto FROM zonas ORDER BY id')->fetchAll();
    }

    $defaultZoneCoords = [
        1 => ['lat' => 20.229950, 'lng' => -99.215850],
        2 => ['lat' => 20.229200, 'lng' => -99.215100],
        3 => ['lat' => 20.230400, 'lng' => -99.215200],
    ];

    $zones = array_map(function($r) use ($defaultZoneCoords, $coords) {
        $zid = (int)$r['id'];
        $lat = isset($r['latitud']) && $r['latitud'] !== null ? (float)$r['latitud'] : ($defaultZoneCoords[$zid]['lat'] ?? ($coords['lat'] + ($zid * 0.0005)));
        $lng = isset($r['longitud']) && $r['longitud'] !== null ? (float)$r['longitud'] : ($defaultZoneCoords[$zid]['lng'] ?? ($coords['lng'] + ($zid * 0.0004)));
        return [
            'id'       => $zid,
            'name'     => $r['nombre'],
            'humidity' => (int)$r['humedad'],
            'auto'     => (bool)$r['riego_auto'],
            'lat'      => $lat,
            'lng'      => $lng,
        ];
    }, $zonasRaw);

    return [
        'huerto_coords' => $coords,

        'crops' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'name' => $r['nombre'], 'icon' => $r['icono'], 'health' => (int)$r['salud'],
        ], $bd->query('SELECT id, nombre, icono, salud FROM cultivos ORDER BY id')->fetchAll()),

        'zones' => $zones,

        'tasks' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'text' => $r['texto'], 'date' => $r['fecha'],
            'minutes' => (int)$r['minutos'], 'done' => (bool)$r['hecha'],
        ], $bd->query('SELECT id, texto, fecha, minutos, hecha FROM tareas_huerto ORDER BY id')->fetchAll()),

        'events' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'date' => $r['fecha'], 'text' => $r['texto'],
        ], $bd->query('SELECT id, fecha, texto FROM eventos ORDER BY id')->fetchAll()),

        'stock' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'name' => $r['nombre'], 'quantity' => (float)$r['cantidad'],
        ], $bd->query('SELECT id, nombre, cantidad FROM inventario ORDER BY id')->fetchAll()),
    ];
}

function minutos($v): int
{
    if (!is_numeric($v) || (int)$v < 1 || (int)$v > 1440) {
        fallar('Los minutos deben ser entre 1 y 1440.');
    }
    return (int)$v;
}

function cantidad($v): float
{
    if (!is_numeric($v) || (float)$v < 0) {
        fallar('La cantidad no es válida.');
    }
    return (float)$v;
}

function reemplazar_todo(PDO $bd, array $v): void
{
    foreach (['crops', 'zones', 'tasks', 'events'] as $k) {
        if (!isset($v[$k]) || !is_array($v[$k]) || count($v[$k]) > 500) {
            fallar('Formato no válido.');
        }
    }
    $stockLista = isset($v['stock']) && is_array($v['stock']) ? array_slice($v['stock'], 0, 500) : [];

    $bd->beginTransaction();
    try {
        foreach (['cultivos', 'zonas', 'tareas_huerto', 'eventos', 'inventario'] as $t) {
            $bd->exec("DELETE FROM $t");
        }
        $c = $bd->prepare('INSERT INTO cultivos (nombre, icono, salud) VALUES (?,?,?)');
        foreach ($v['crops'] as $x) {
            $c->execute([texto($x['name'] ?? '', 80, 'El cultivo', 2), texto_opcional($x['icon'] ?? '🌱', 10, 'El icono') ?: '🌱',
                         max(0, min(100, (int)($x['health'] ?? 100)))]);
        }
        $z = $bd->prepare('INSERT INTO zonas (nombre, humedad, riego_auto) VALUES (?,?,?)');
        foreach ($v['zones'] as $x) {
            $z->execute([texto($x['name'] ?? '', 80, 'La zona', 2), max(0, min(100, (int)($x['humidity'] ?? 50))), !empty($x['auto']) ? 1 : 0]);
        }
        $t = $bd->prepare('INSERT INTO tareas_huerto (texto, fecha, minutos, hecha) VALUES (?,?,?,?)');
        foreach ($v['tasks'] as $x) {
            $t->execute([texto($x['text'] ?? '', 200, 'La tarea', 3), fecha($x['date'] ?? ''), minutos($x['minutes'] ?? 10), !empty($x['done']) ? 1 : 0]);
        }
        $e = $bd->prepare('INSERT INTO eventos (fecha, texto) VALUES (?,?)');
        foreach ($v['events'] as $x) {
            $e->execute([fecha($x['date'] ?? ''), texto($x['text'] ?? '', 200, 'El evento', 3)]);
        }
        $s = $bd->prepare('INSERT INTO inventario (nombre, cantidad) VALUES (?,?)');
        foreach ($stockLista as $x) {
            $s->execute([texto($x['name'] ?? '', 100, 'El artículo', 2), cantidad($x['quantity'] ?? 0)]);
        }
        $bd->commit();
    } catch (Throwable $err) {
        $bd->rollBack();
        throw $err;
    }
}

$id = (int)($d['id'] ?? 0);

switch ($d['accion'] ?? '') {
    case 'cargar':
        break;

    case 'guardar_coordenadas':
        $nombreDir = texto($d['name'] ?? '', 100, 'El nombre del huerto', 3);
        $dir       = texto($d['address'] ?? '', 255, 'La dirección o referencia', 5);
        $lat       = latitud($d['lat'] ?? null, 'La latitud');
        $lng       = longitud($d['lng'] ?? null, 'La longitud');
        $radio     = (int)($d['radius'] ?? 200);
        if ($radio < 10 || $radio > 10000) {
            fallar('El radio de cobertura debe estar entre 10 y 10000 metros.');
        }

        // Ejecutar SP: sp_guardar_coordenadas_huerto
        ejecutar_sp($conexion, 'sp_guardar_coordenadas_huerto', [$nombreDir, $dir, $lat, $lng, $radio], function($bd, $p) {
            // Fallback SQL
            $bd->exec('CREATE TABLE IF NOT EXISTS coordenadas_huerto (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nombre VARCHAR(100) NOT NULL,
                direccion VARCHAR(255) NOT NULL,
                latitud DECIMAL(10,8) NOT NULL,
                longitud DECIMAL(11,8) NOT NULL,
                radio_m INT UNSIGNED NOT NULL DEFAULT 200
            ) ENGINE=InnoDB');
            $st = $bd->prepare('REPLACE INTO coordenadas_huerto (id, nombre, direccion, latitud, longitud, radio_m) VALUES (1, ?, ?, ?, ?, ?)');
            $st->execute([$p[0], $p[1], $p[2], $p[3], $p[4]]);
        });
        break;

    case 'guardar_coordenadas_zona':
        if ($id <= 0) fallar('Zona inválida.');
        $lat = latitud($d['lat'] ?? null, 'La latitud');
        $lng = longitud($d['lng'] ?? null, 'La longitud');

        ejecutar_sp($conexion, 'sp_guardar_coordenadas_zona', [$id, $lat, $lng], function($bd, $p) {
            try {
                $bd->exec('ALTER TABLE zonas ADD COLUMN latitud DECIMAL(10,8) NULL, ADD COLUMN longitud DECIMAL(11,8) NULL');
            } catch (Throwable $e) {}
            $st = $bd->prepare('UPDATE zonas SET latitud = ?, longitud = ? WHERE id = ?');
            $st->execute([$p[1], $p[2], $p[0]]);
        });
        break;

    case 'regar':
        ejecutar_sp($conexion, 'sp_regar_zona', [$id, 15], function($bd, $p) {
            $bd->prepare('UPDATE zonas SET humedad = LEAST(100, humedad + ?) WHERE id = ?')->execute([$p[1], $p[0]]);
        });
        break;

    case 'riego_auto':
        $autoVal = !empty($d['auto']) ? 1 : 0;
        ejecutar_sp($conexion, 'sp_actualizar_riego_auto', [$id, $autoVal], function($bd, $p) {
            $bd->prepare('UPDATE zonas SET riego_auto = ? WHERE id = ?')->execute([$p[1], $p[0]]);
        });
        break;

    case 'salud':
        $h = $d['health'] ?? null;
        if (!is_numeric($h) || (int)$h != $h || $h < 0 || $h > 100) {
            fallar('Ingresa un número entero entre 0 y 100.');
        }
        ejecutar_sp($conexion, 'sp_actualizar_salud_cultivo', [$id, (int)$h], function($bd, $p) {
            $bd->prepare('UPDATE cultivos SET salud = ? WHERE id = ?')->execute([$p[1], $p[0]]);
        });
        break;

    case 'alternar_tarea':
        $hechaVal = !empty($d['done']) ? 1 : 0;
        ejecutar_sp($conexion, 'sp_alternar_tarea_huerto', [$id, $hechaVal], function($bd, $p) {
            $bd->prepare('UPDATE tareas_huerto SET hecha = ? WHERE id = ?')->execute([$p[1], $p[0]]);
        });
        break;

    case 'editar_tarea':
        $conexion->prepare('UPDATE tareas_huerto SET texto = ?, fecha = ?, minutos = ? WHERE id = ?')->execute([
            texto($d['text'] ?? '', 200, 'La tarea', 3), fecha($d['date'] ?? ''), minutos($d['minutes'] ?? 0), $id,
        ]);
        break;

    case 'crear_cultivo':
        $nomCultivo = texto($d['name'] ?? '', 80, 'El cultivo', 2);
        $icoCultivo = texto_opcional($d['icon'] ?? '🌱', 10, 'El icono') ?: '🌱';
        ejecutar_sp($conexion, 'sp_agregar_cultivo', [$nomCultivo, $icoCultivo, 100], function($bd, $p) {
            $bd->prepare('INSERT INTO cultivos (nombre, icono, salud) VALUES (?,?,?)')->execute([$p[0], $p[1], $p[2]]);
        });
        break;

    case 'crear_tarea':
        $txtTarea = texto($d['text'] ?? '', 200, 'La tarea', 3);
        $fecTarea = fecha($d['date'] ?? '');
        $minTarea = minutos($d['minutes'] ?? 0);
        ejecutar_sp($conexion, 'sp_crear_tarea_huerto', [$txtTarea, $fecTarea, $minTarea], function($bd, $p) {
            $bd->prepare('INSERT INTO tareas_huerto (texto, fecha, minutos, hecha) VALUES (?,?,?,0)')->execute([$p[0], $p[1], $p[2]]);
        });
        break;

    case 'crear_evento':
        $conexion->prepare('INSERT INTO eventos (fecha, texto) VALUES (?,?)')->execute([
            fecha($d['date'] ?? ''), texto($d['text'] ?? '', 200, 'El evento', 3),
        ]);
        break;

    case 'crear_inventario':
        $conexion->prepare('INSERT INTO inventario (nombre, cantidad) VALUES (?,?)')->execute([
            texto($d['name'] ?? '', 100, 'El artículo', 2), cantidad($d['quantity'] ?? null),
        ]);
        break;

    case 'eliminar':
        $tablas = ['cultivo' => 'cultivos', 'tarea' => 'tareas_huerto', 'evento' => 'eventos', 'inventario' => 'inventario'];
        $tabla = $tablas[$d['tabla'] ?? ''] ?? null;
        if (!$tabla) {
            fallar('Registro no válido.');
        }
        $conexion->prepare("DELETE FROM $tabla WHERE id = ?")->execute([$id]);
        break;

    case 'importar':
        reemplazar_todo($conexion, is_array($d['datos'] ?? null) ? $d['datos'] : []);
        break;

    case 'reiniciar':
        reemplazar_todo($conexion, [
            'crops' => [
                ['name' => 'Tomate', 'icon' => '🍅', 'health' => 85], ['name' => 'Lechuga', 'icon' => '🥬', 'health' => 72],
                ['name' => 'Zanahoria', 'icon' => '🥕', 'health' => 91], ['name' => 'Maíz', 'icon' => '🌽', 'health' => 64],
            ],
            'zones' => [
                ['name' => 'Invernadero', 'humidity' => 85, 'auto' => false],
                ['name' => 'Exterior', 'humidity' => 72, 'auto' => true],
                ['name' => 'Huerto norte', 'humidity' => 61, 'auto' => false],
            ],
            'tasks' => [
                ['text' => 'Revisar humedad de Zona 3', 'date' => hoy(), 'minutes' => 10],
                ['text' => 'Cosechar lechuga madura', 'date' => hoy(), 'minutes' => 15],
                ['text' => 'Preparar fertilizante orgánico', 'date' => hoy(), 'minutes' => 20],
            ],
            'events' => [['text' => 'Revisión de riego', 'date' => hoy()]],
            'stock'  => [],
        ]);
        break;

    default:
        fallar('Acción no válida.');
}

responder(['ok' => true, 'datos' => estado($conexion)]);
