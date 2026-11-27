<?php
require __DIR__ . '/_comun.php';

$d  = entrada();
$yo = requerir_usuario($conexion, ['trasportista']);
$uid = (int)$yo['id'];

/** Estado completo del transportista, con la misma forma que usa Trasportista.html */
function estado(PDO $bd, int $uid): array
{
    // Coordenadas del huerto (origen de las rutas)
    $huertoLocation = [
        'name'    => 'Huerto360 Almacén Central',
        'address' => 'Valle del Mezquital, Mixquiahuala, Hgo',
        'lat'     => 20.229440,
        'lng'     => -99.215500,
    ];
    try {
        $stH = $bd->query('SELECT nombre, direccion, latitud, longitud FROM coordenadas_huerto LIMIT 1');
        if ($stH && ($fh = $stH->fetch())) {
            $huertoLocation = [
                'name'    => $fh['nombre'],
                'address' => $fh['direccion'],
                'lat'     => (float)$fh['latitud'],
                'lng'     => (float)$fh['longitud'],
            ];
        }
    } catch (Throwable $e) {}

    // Entregas asignadas a este transportista + entregas libres que cualquiera puede tomar
    $sql = 'SELECT id, cliente, direccion, cultivo, cantidad, fecha, estado, nota, entregada_en,
                   latitud, longitud, orden_ruta
              FROM entregas
             WHERE transportista_id IS NULL OR transportista_id = ?
             ORDER BY orden_ruta ASC, id ASC';
    $st = null;
    try {
        $st = ejecutar_sp($bd, 'sp_obtener_entregas_transportista', [$uid], function($db, $p) use ($sql) {
            $s = $db->prepare($sql);
            $s->execute([$p[0]]);
            return $s;
        });
    } catch (Throwable $e) {
        $st = $bd->prepare('SELECT id, cliente, direccion, cultivo, cantidad, fecha, estado, nota, entregada_en FROM entregas WHERE transportista_id IS NULL OR transportista_id = ? ORDER BY id ASC');
        $st->execute([$uid]);
    }

    // Coordenadas por defecto en Hidalgo según el índice de la entrega si no vienen en la BD
    $defaultCoords = [
        1 => ['lat' => 20.231200, 'lng' => -99.212800], // Mixquiahuala Centro
        2 => ['lat' => 20.224100, 'lng' => -99.218300], // Morelos
        3 => ['lat' => 20.248600, 'lng' => -99.191200], // Progreso de Obregón
        4 => ['lat' => 20.264200, 'lng' => -98.941800], // Actopan
        5 => ['lat' => 20.063100, 'lng' => -99.343800], // Tula
    ];

    $deliveries = [];
    $filas = $st->fetchAll();
    foreach ($filas as $idx => $r) {
        $did = (int)$r['id'];
        $lat = isset($r['latitud']) && $r['latitud'] !== null ? (float)$r['latitud'] : ($defaultCoords[$did]['lat'] ?? (20.229440 + (($idx + 1) * 0.008)));
        $lng = isset($r['longitud']) && $r['longitud'] !== null ? (float)$r['longitud'] : ($defaultCoords[$did]['lng'] ?? (-99.215500 + (($idx + 1) * 0.006)));
        $orden = isset($r['orden_ruta']) ? (int)$r['orden_ruta'] : ($idx + 1);

        $deliveries[] = [
            'id'          => $did,
            'client'      => $r['cliente'],
            'address'     => $r['direccion'],
            'crop'        => $r['cultivo'],
            'amount'      => (float)$r['cantidad'],
            'date'        => $r['fecha'],
            'status'      => $r['estado'],
            'note'        => $r['nota'] ?? '',
            'deliveredAt' => iso($r['entregada_en']),
            'lat'         => $lat,
            'lng'         => $lng,
            'routeOrder'  => $orden,
        ];
    }

    $st = $bd->prepare(
        'SELECT i.id, i.entrega_id, i.tipo, i.detalles, i.creada_en
           FROM incidencias i JOIN entregas e ON e.id = i.entrega_id
          WHERE e.transportista_id = ? OR e.transportista_id IS NULL ORDER BY i.id'
    );
    $st->execute([$uid]);
    $incidents = array_map(fn($r) => [
        'id'        => (int)$r['id'],
        'order'     => (int)$r['entrega_id'],
        'type'      => $r['tipo'],
        'details'   => $r['detalles'],
        'createdAt' => iso($r['creada_en']),
    ], $st->fetchAll());

    return [
        'deliveries'     => $deliveries,
        'incidents'      => $incidents,
        'huertoLocation' => $huertoLocation,
    ];
}

$id = (int)($d['id'] ?? 0);

switch ($d['accion'] ?? '') {
    case 'cargar':
        break;

    case 'iniciar':
        // Asignar entrega al transportista e iniciar ruta con SP
        ejecutar_sp($conexion, 'sp_asignar_entrega_transportista', [$id, $uid], function($bd, $p) {
            $st = $bd->prepare(
                'UPDATE entregas SET estado = \'En ruta\', transportista_id = ?
                  WHERE id = ? AND estado = \'Pendiente\' AND (transportista_id IS NULL OR transportista_id = ?)'
            );
            $st->execute([$p[1], $p[0], $p[1]]);
            if ($st->rowCount() === 0) {
                fallar('Esta entrega ya no está disponible.');
            }
        });
        break;

    case 'iniciar_ruta_completa':
        // Pone todas las entregas pendientes disponibles en estado "En ruta" asignadas a este transportista
        $st = $conexion->prepare(
            'UPDATE entregas SET estado = \'En ruta\', transportista_id = ?
              WHERE estado = \'Pendiente\' AND (transportista_id IS NULL OR transportista_id = ?)'
        );
        $st->execute([$uid, $uid]);
        break;

    case 'entregar':
        ejecutar_sp($conexion, 'sp_actualizar_estado_entrega', [$id, $uid, 'Entregada', ''], function($bd, $p) {
            $st = $bd->prepare(
                'UPDATE entregas SET estado = \'Entregada\', entregada_en = NOW()
                  WHERE id = ? AND estado = \'En ruta\' AND transportista_id = ?'
            );
            $st->execute([$p[0], $p[1]]);
            if ($st->rowCount() === 0) {
                fallar('No se pudo actualizar la entrega.');
            }
        });
        break;

    case 'fallar':
        $nota = texto($d['note'] ?? '', 500, 'El motivo de no entrega', 5);
        ejecutar_sp($conexion, 'sp_actualizar_estado_entrega', [$id, $uid, 'No entregada', $nota], function($bd, $p) {
            $st = $bd->prepare(
                'UPDATE entregas SET estado = \'No entregada\', nota = ?, entregada_en = NOW()
                  WHERE id = ? AND estado = \'En ruta\' AND transportista_id = ?'
            );
            $st->execute([$p[3], $p[0], $p[1]]);
            if ($st->rowCount() === 0) {
                fallar('No se pudo actualizar la entrega.');
            }
        });
        break;

    case 'actualizar_coordenadas':
        $lat = latitud($d['lat'] ?? null, 'La latitud de entrega');
        $lng = longitud($d['lng'] ?? null, 'La longitud de entrega');
        ejecutar_sp($conexion, 'sp_actualizar_coordenadas_entrega', [$id, $lat, $lng], function($bd, $p) {
            try {
                $bd->exec('ALTER TABLE entregas ADD COLUMN latitud DECIMAL(10,8) NULL, ADD COLUMN longitud DECIMAL(11,8) NULL');
            } catch (Throwable $e) {}
            $st = $bd->prepare('UPDATE entregas SET latitud = ?, longitud = ? WHERE id = ?');
            $st->execute([$p[1], $p[2], $p[0]]);
        });
        break;

    case 'incidencia':
        $entrega = (int)($d['order'] ?? 0);
        $tipo    = opcion($d['type'] ?? '', ['Retraso', 'Vehículo', 'Producto dañado', 'Dirección incorrecta', 'Otro'], 'El tipo de incidencia');
        $detalle = texto($d['details'] ?? '', 1000, 'Los detalles de la incidencia', 5);

        $st = $conexion->prepare(
            'SELECT 1 FROM entregas WHERE id = ? AND (transportista_id IS NULL OR transportista_id = ?)'
        );
        $st->execute([$entrega, $uid]);
        if (!$st->fetch()) {
            fallar('La entrega seleccionada no existe o no te pertenece.', 404);
        }

        ejecutar_sp($conexion, 'sp_registrar_incidencia_transporte', [$entrega, $tipo, $detalle], function($bd, $p) {
            $bd->prepare(
                'INSERT INTO incidencias (entrega_id, tipo, detalles, creada_en) VALUES (?,?,?,NOW())'
            )->execute([$p[0], $p[1], $p[2]]);
        });
        break;

    default:
        fallar('Acción no válida.');
}

responder(['ok' => true, 'datos' => estado($conexion, $uid)]);
