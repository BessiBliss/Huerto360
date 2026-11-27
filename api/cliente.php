<?php
require __DIR__ . '/_comun.php';

$d  = entrada();
$yo = requerir_usuario($conexion, ['cliente']);
$uid = (int)$yo['id'];

/** Estado completo del cliente, con la misma forma que usa cliente.html (precios en centavos). */
function estado(PDO $bd, int $uid): array
{
    $st = $bd->prepare('SELECT nombre, telefono, direccion FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $u = $st->fetch();
    $profile = [
        'name'    => $u['nombre'],
        'phone'   => $u['telefono'] ?? '',
        'address' => $u['direccion'] ?? '',
    ];

    $products = array_map(fn($r) => [
        'id'    => (int)$r['id'],
        'name'  => $r['nombre'],
        'icon'  => $r['icono'],
        'price' => (int)$r['precio'],
        'stock' => (int)$r['stock'],
    ], $bd->query('SELECT id, nombre, icono, precio, stock FROM productos ORDER BY id')->fetchAll());

    $st = $bd->prepare('SELECT producto_id, cantidad FROM carrito_items WHERE usuario_id = ? ORDER BY producto_id');
    $st->execute([$uid]);
    $cart = array_map(fn($r) => [
        'id'       => (int)$r['producto_id'],
        'quantity' => (int)$r['cantidad'],
    ], $st->fetchAll());

    $st = $bd->prepare(
        'SELECT numero, cliente_nombre, telefono, direccion, total, estado, creado_en
           FROM pedidos WHERE usuario_id = ? ORDER BY numero'
    );
    $st->execute([$uid]);
    $pedidos = $st->fetchAll();

    $orders = [];
    $stItems = $bd->prepare('SELECT nombre, precio, cantidad FROM pedido_items WHERE pedido_numero = ? ORDER BY id');
    foreach ($pedidos as $p) {
        $stItems->execute([(int)$p['numero']]);
        $orders[] = [
            'number'    => (int)$p['numero'],
            'customer'  => [
                'name'    => $p['cliente_nombre'],
                'phone'   => $p['telefono'],
                'address' => $p['direccion'],
            ],
            'items'     => array_map(fn($r) => [
                'name'     => $r['nombre'],
                'price'    => (int)$r['precio'],
                'quantity' => (int)$r['cantidad'],
            ], $stItems->fetchAll()),
            'total'     => (int)$p['total'],
            'createdAt' => iso($p['creado_en']),
            'status'    => $p['estado'],
        ];
    }

    return ['profile' => $profile, 'products' => $products, 'cart' => $cart, 'orders' => $orders];
}

/** Valida nombre, teléfono (10 dígitos) y dirección del formulario. */
function datos_cliente(array $d): array
{
    $nombre = texto($d['name'] ?? '', 100, 'El nombre', 3);
    $dir    = texto($d['address'] ?? '', 255, 'La dirección', 5);
    $tel    = trim((string)($d['phone'] ?? ''));
    if (!preg_match('/^[0-9]{10}$/', $tel)) {
        fallar('El teléfono debe tener exactamente 10 dígitos numéricos.');
    }
    return [$nombre, $tel, $dir];
}

function guardar_perfil(PDO $bd, int $uid, string $nombre, string $tel, string $dir): void
{
    $bd->prepare('UPDATE usuarios SET nombre = ?, telefono = ?, direccion = ? WHERE id = ?')
       ->execute([$nombre, $tel, $dir, $uid]);
}

switch ($d['accion'] ?? '') {
    case 'cargar':
        break;

    case 'agregar':
        $idp = (int)($d['id'] ?? 0);
        $st = $conexion->prepare('SELECT stock FROM productos WHERE id = ?');
        $st->execute([$idp]);
        $prod = $st->fetch();
        if (!$prod) {
            fallar('El producto no existe.', 404);
        }
        $st = $conexion->prepare('SELECT cantidad FROM carrito_items WHERE usuario_id = ? AND producto_id = ?');
        $st->execute([$uid, $idp]);
        $actual = (int)($st->fetchColumn() ?: 0);
        if ($actual >= (int)$prod['stock']) {
            fallar('No hay más cantidad disponible de este producto.');
        }
        $conexion->prepare(
            'INSERT INTO carrito_items (usuario_id, producto_id, cantidad) VALUES (?,?,1)
             ON DUPLICATE KEY UPDATE cantidad = cantidad + 1'
        )->execute([$uid, $idp]);
        break;

    case 'restar':
        $idp = (int)($d['id'] ?? 0);
        $conexion->prepare(
            'UPDATE carrito_items SET cantidad = cantidad - 1 WHERE usuario_id = ? AND producto_id = ?'
        )->execute([$uid, $idp]);
        $conexion->prepare(
            'DELETE FROM carrito_items WHERE usuario_id = ? AND producto_id = ? AND cantidad <= 0'
        )->execute([$uid, $idp]);
        break;

    case 'quitar':
        $conexion->prepare('DELETE FROM carrito_items WHERE usuario_id = ? AND producto_id = ?')
                 ->execute([$uid, (int)($d['id'] ?? 0)]);
        break;

    case 'guardar_perfil':
        [$nombre, $tel, $dir] = datos_cliente($d);
        guardar_perfil($conexion, $uid, $nombre, $tel, $dir);
        break;

    case 'pedido':
        [$nombre, $tel, $dir] = datos_cliente($d);

        $conexion->beginTransaction();
        try {
            $st = $conexion->prepare(
                'SELECT c.producto_id, c.cantidad, p.nombre, p.precio, p.stock
                   FROM carrito_items c JOIN productos p ON p.id = c.producto_id
                  WHERE c.usuario_id = ? FOR UPDATE'
            );
            $st->execute([$uid]);
            $lineas = $st->fetchAll();
            if (!$lineas) {
                throw new RuntimeException('Tu carrito está vacío.');
            }

            $total = 0;
            foreach ($lineas as $l) {
                if ((int)$l['cantidad'] > (int)$l['stock']) {
                    throw new RuntimeException('Revisa la disponibilidad de los productos.');
                }
                $total += (int)$l['precio'] * (int)$l['cantidad'];
            }

            // Crear pedido mediante SP o fallback
            ejecutar_sp($conexion, 'sp_crear_pedido', [$uid, $nombre, $tel, $dir, $total, null], function($bd, $p) {
                $bd->prepare(
                    'INSERT INTO pedidos (usuario_id, cliente_nombre, telefono, direccion, total, estado, creado_en)
                     VALUES (?,?,?,?,?,\'Pendiente\', NOW())'
                )->execute([$p[0], $p[1], $p[2], $p[3], $p[4]]);
            });

            // CORRECCIÓN: lastInsertId() devuelve 0 después de un CALL (procedimiento almacenado).
            // LAST_INSERT_ID() consultado con SELECT sí conserva el número del pedido recién creado.
            $numero = (int)$conexion->query('SELECT LAST_INSERT_ID()')->fetchColumn();
            if ($numero <= 0) {
                throw new RuntimeException('No se pudo generar el número de pedido.');
            }

            $insItem = $conexion->prepare(
                'INSERT INTO pedido_items (pedido_numero, producto_id, nombre, precio, cantidad) VALUES (?,?,?,?,?)'
            );
            $resta = $conexion->prepare('UPDATE productos SET stock = stock - ? WHERE id = ?');
            
            // Generar coordenadas ligeramente dispersas en Hidalgo para el transportista
            $baseLat = 20.229440;
            $baseLng = -99.215500;
            $offset = ($numero % 10) * 0.005;

            $insEntrega = $conexion->prepare(
                'INSERT INTO entregas (pedido_numero, cliente, direccion, cultivo, cantidad, fecha, estado, latitud, longitud, orden_ruta)
                 VALUES (?,?,?,?,?, NOW(), \'Pendiente\', ?, ?, ?)'
            );

            $orden = 1;
            foreach ($lineas as $l) {
                $insItem->execute([$numero, $l['producto_id'], $l['nombre'], $l['precio'], $l['cantidad']]);
                $resta->execute([$l['cantidad'], $l['producto_id']]);
                $insEntrega->execute([
                    $numero,
                    $nombre,
                    $dir,
                    $l['nombre'],
                    $l['cantidad'],
                    $baseLat + $offset + ($orden * 0.003),
                    $baseLng + $offset - ($orden * 0.002),
                    $orden
                ]);
                $orden++;
            }

            $conexion->prepare('DELETE FROM carrito_items WHERE usuario_id = ?')->execute([$uid]);
            guardar_perfil($conexion, $uid, $nombre, $tel, $dir);

            // Obtener datos del cliente registrado para el ticket y envío de correo
            $stUser = $conexion->prepare('SELECT correo, nombre FROM usuarios WHERE id = ?');
            $stUser->execute([$uid]);
            $userData = $stUser->fetch(PDO::FETCH_ASSOC);
            $clienteCorreo = $userData['correo'] ?? '';
            $clienteNombreRegistrado = $userData['nombre'] ?? $nombre;

            // Formatear items para el ticket
            $itemsTicketHtml = '';
            $itemsTicketArray = [];
            foreach ($lineas as $l) {
                $sub = (int)$l['precio'] * (int)$l['cantidad'];
                $subFmt = number_format($sub / 100, 2);
                $precioFmt = number_format((int)$l['precio'] / 100, 2);
                $itemsTicketHtml .= "<tr>
                    <td style='padding:8px; border-bottom:1px solid #e0e0e0;'>{$l['nombre']}</td>
                    <td style='padding:8px; border-bottom:1px solid #e0e0e0; text-align:center;'>{$l['cantidad']} kg</td>
                    <td style='padding:8px; border-bottom:1px solid #e0e0e0; text-align:right;'>\${$precioFmt}</td>
                    <td style='padding:8px; border-bottom:1px solid #e0e0e0; text-align:right;'>\${$subFmt}</td>
                </tr>";
                $itemsTicketArray[] = [
                    'nombre' => $l['nombre'],
                    'cantidad' => (int)$l['cantidad'],
                    'precio' => (int)$l['precio'],
                    'subtotal' => $sub
                ];
            }

            $totalFmt = number_format($total / 100, 2);
            $fechaTicket = date('d/m/Y H:i:s');

            $ticketHtml = "
            <div style='font-family:Arial,sans-serif; max-width:550px; margin:auto; background:#ffffff; border:1px solid #d5e6d6; border-radius:12px; overflow:hidden;'>
                <div style='background:#103c2f; color:#ffffff; padding:20px; text-align:center;'>
                    <h2 style='margin:0 0 5px;'>🌱 AGRO MAP | HUERTO360</h2>
                    <p style='margin:0; font-size:13px; color:#b9d96b;'>Comprobante Oficial de Compra</p>
                </div>
                <div style='padding:20px; color:#20352a;'>
                    <p style='margin:0 0 10px;'><strong>Folio / Pedido #:</strong> #{$numero}</p>
                    <p style='margin:0 0 10px;'><strong>Fecha:</strong> {$fechaTicket}</p>
                    <p style='margin:0 0 10px;'><strong>Cliente:</strong> {$nombre}</p>
                    <p style='margin:0 0 10px;'><strong>Correo de registro:</strong> {$clienteCorreo}</p>
                    <p style='margin:0 0 10px;'><strong>Teléfono:</strong> {$tel}</p>
                    <p style='margin:0 0 15px;'><strong>Dirección de Entrega:</strong> {$dir}</p>
                    
                    <table style='width:100%; border-collapse:collapse; margin-top:15px; font-size:14px;'>
                        <thead>
                            <tr style='background:#f4f8f3; color:#174d32;'>
                                <th style='padding:8px; text-align:left;'>Producto</th>
                                <th style='padding:8px; text-align:center;'>Cant.</th>
                                <th style='padding:8px; text-align:right;'>Precio</th>
                                <th style='padding:8px; text-align:right;'>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            {$itemsTicketHtml}
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan='3' style='padding:12px 8px; text-align:right; font-weight:bold; font-size:15px;'>TOTAL:</td>
                                <td style='padding:12px 8px; text-align:right; font-weight:bold; font-size:16px; color:#1f6b43;'>\${$totalFmt} MXN</td>
                            </tr>
                        </tfoot>
                    </table>

                    <div style='margin-top:20px; padding:12px; background:#f6f9f5; border-radius:8px; text-align:center; font-size:12px; color:#556;'>
                        Tu pedido ha sido asignado al equipo logístico de Agro Map.<br>
                        ¡Gracias por apoyar a los productores locales!
                    </div>
                </div>
            </div>";

            // Enviar por correo al cliente
            $ticketEnviado = false;
            if (filter_var($clienteCorreo, FILTER_VALIDATE_EMAIL)) {
                $asunto = "Ticket de Compra #{$numero} - Agro Map Huerto 360";
                $headers = "MIME-Version: 1.0\r\n";
                $headers .= "Content-type: text/html; charset=UTF-8\r\n";
                $headers .= "From: Agro Map <no-reply@agromap-huerto360.com>\r\n";
                $ticketEnviado = @mail($clienteCorreo, $asunto, $ticketHtml, $headers);
            }

            $ticketInfo = [
                'numero' => $numero,
                'fecha' => $fechaTicket,
                'cliente' => $nombre,
                'correo' => $clienteCorreo,
                'telefono' => $tel,
                'direccion' => $dir,
                'total' => $total,
                'totalFmt' => '$' . $totalFmt . ' MXN',
                'items' => $itemsTicketArray,
                'html' => $ticketHtml,
                'enviadoCorreo' => $ticketEnviado
            ];

            $conexion->commit();
        } catch (RuntimeException $e) {
            $conexion->rollBack();
            fallar($e->getMessage());
        } catch (Throwable $e) {
            $conexion->rollBack();
            throw $e;
        }
        break;

    case 'cancelar':
        $numero = (int)($d['id'] ?? 0);
        $st = $conexion->prepare('SELECT estado FROM pedidos WHERE numero = ? AND usuario_id = ?');
        $st->execute([$numero, $uid]);
        $est = $st->fetchColumn();
        if (!$est) {
            fallar('El pedido no existe.', 404);
        }
        if ($est !== 'Pendiente') {
            fallar('Solo se pueden cancelar pedidos pendientes.');
        }

        $conexion->beginTransaction();
        try {
            $conexion->prepare('UPDATE pedidos SET estado = \'Cancelado\' WHERE numero = ?')->execute([$numero]);
            $st = $conexion->prepare('SELECT producto_id, cantidad FROM pedido_items WHERE pedido_numero = ?');
            $st->execute([$numero]);
            $devuelve = $conexion->prepare('UPDATE productos SET stock = stock + ? WHERE id = ?');
            foreach ($st->fetchAll() as $it) {
                if ($it['producto_id']) {
                    $devuelve->execute([$it['cantidad'], $it['producto_id']]);
                }
            }
            $conexion->prepare('DELETE FROM entregas WHERE pedido_numero = ? AND estado = \'Pendiente\'')->execute([$numero]);
            $conexion->commit();
        } catch (Throwable $e) {
            $conexion->rollBack();
            throw $e;
        }
        break;

    default:
        fallar('Acción no válida.');
}

$resp = ['ok' => true, 'datos' => estado($conexion, $uid)];
if (isset($ticketInfo)) {
    $resp['ticket'] = $ticketInfo;
}
responder($resp);