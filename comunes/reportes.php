<?php
/* =====================================================
   SABOR EXPRESS - Catalogo de reportes

   Cada reporte se define UNA sola vez (titulo, columnas y consulta) y de
   ahi salen las tres salidas: la tabla en pantalla, el CSV y el Excel.
   Asi nunca se desfasan entre si.

   Cada columna es [titulo, tipo]:
     texto | entero | dinero | porcentaje
   El tipo decide como se alinea en pantalla y con que formato entra a Excel.
   ===================================================== */

const MESES_ES = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Setiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];

/* '2026-08' -> 'Agosto 2026' */
function mes_legible(string $anio_mes): string
{
    [$anio, $mes] = array_pad(explode('-', $anio_mes), 2, '1');
    return (MESES_ES[(int) $mes] ?? $anio_mes) . ' ' . $anio;
}

/* 14 -> '2:00 PM' */
function hora_legible(int $hora): string
{
    return date('g:00 A', mktime($hora, 0, 0, 1, 1, 2000));
}

/* Reparte un monto sobre el total del periodo, cuidando la division por cero */
function participacion(float $parte, float $total): float
{
    return $total > 0 ? round($parte * 100 / $total, 2) : 0.0;
}

/* Atajo: ejecuta una consulta acotada al restaurante y al rango de fechas */
function consultar(string $sql, string $desde, string $hasta, array $extra = []): array
{
    $consulta = bd()->prepare($sql);
    $consulta->execute([ID_RESTAURANTE, $desde, $hasta, ...$extra]);
    return $consulta->fetchAll();
}

/* ---------- Indicadores del periodo (encabezado gerencial) ---------- */

function indicadores_periodo(string $desde, string $hasta): array
{
    $consulta = bd()->prepare(
        'SELECT COUNT(*) AS pedidos,
                COALESCE(SUM(p.total), 0)       AS total,
                COALESCE(SUM(p.subtotal), 0)    AS subtotal,
                COALESCE(SUM(p.iva), 0)         AS iva,
                COALESCE(SUM(p.costo_envio), 0) AS envios,
                COALESCE(SUM(p.pagado), 0)      AS pagados,
                COUNT(DISTINCT p.cliente_id)    AS clientes,
                COUNT(DISTINCT DATE(p.fecha_pedido)) AS dias
         FROM pedidos p
         WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?'
    );
    $consulta->execute([ID_RESTAURANTE, $desde, $hasta]);
    $datos = $consulta->fetch() ?: [];

    $consulta = bd()->prepare(
        'SELECT COALESCE(SUM(d.cantidad), 0)
         FROM detalle_pedido d
         JOIN pedidos p ON p.pedido_id = d.pedido_id
         WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?'
    );
    $consulta->execute([ID_RESTAURANTE, $desde, $hasta]);
    $datos['articulos'] = (int) $consulta->fetchColumn();

    $pedidos = (int) ($datos['pedidos'] ?? 0);
    $dias    = (int) ($datos['dias'] ?? 0);

    $datos['ticket']       = $pedidos > 0 ? (float) $datos['total'] / $pedidos : 0.0;
    $datos['promedio_dia'] = $dias > 0 ? (float) $datos['total'] / $dias : 0.0;

    return $datos;
}

/* Mismo largo de rango, corrido hacia atras: sirve para el "vs periodo anterior" */
function periodo_anterior(string $desde, string $hasta): array
{
    $dias = (int) ((strtotime($hasta) - strtotime($desde)) / 86400) + 1;

    return [
        date('Y-m-d', strtotime("$desde -$dias days")),
        date('Y-m-d', strtotime("$hasta -$dias days")),
    ];
}

/* ---------- Definicion de los reportes ---------- */

function catalogo_reportes(): array
{
    return [

        /* ---- 1. Ventas por dia ---- */
        'ventas_dia' => [
            'titulo'      => 'Ventas por dia',
            'hoja'        => 'Ventas por dia',
            'descripcion' => 'Cuanto entro cada dia del periodo, con el ticket promedio.',
            'columnas'    => [
                ['Dia', 'texto'], ['Pedidos', 'entero'], ['Articulos', 'entero'],
                ['Subtotal', 'dinero'], ['IVA incluido', 'dinero'], ['Envios', 'dinero'],
                ['Total', 'dinero'], ['Ticket promedio', 'dinero'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    'SELECT DATE(p.fecha_pedido) AS dia,
                            COUNT(*) AS pedidos,
                            COALESCE(SUM(da.articulos), 0)  AS articulos,
                            COALESCE(SUM(p.subtotal), 0)    AS subtotal,
                            COALESCE(SUM(p.iva), 0)         AS iva,
                            COALESCE(SUM(p.costo_envio), 0) AS envios,
                            COALESCE(SUM(p.total), 0)       AS total
                     FROM pedidos p
                     LEFT JOIN (SELECT pedido_id, SUM(cantidad) AS articulos
                                FROM detalle_pedido GROUP BY pedido_id) da
                            ON da.pedido_id = p.pedido_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     GROUP BY DATE(p.fecha_pedido)
                     ORDER BY dia DESC',
                    $desde, $hasta
                );

                return array_map(fn($f) => [
                    date('d/m/Y', strtotime($f['dia'])),
                    (int) $f['pedidos'], (int) $f['articulos'],
                    (float) $f['subtotal'], (float) $f['iva'], (float) $f['envios'],
                    (float) $f['total'],
                    (int) $f['pedidos'] > 0 ? (float) $f['total'] / (int) $f['pedidos'] : 0,
                ], $filas);
            },
        ],

        /* ---- 2. Ventas por mes (lo que pidio la profesora: mensual y trimestral) ---- */
        'ventas_mes' => [
            'titulo'      => 'Ventas por mes',
            'hoja'        => 'Ventas por mes',
            'descripcion' => 'Acumulado mensual para comparar meses o trimestres completos.',
            'columnas'    => [
                ['Mes', 'texto'], ['Dias con venta', 'entero'], ['Pedidos', 'entero'],
                ['Articulos', 'entero'], ['Subtotal', 'dinero'], ['IVA incluido', 'dinero'],
                ['Envios', 'dinero'], ['Total', 'dinero'], ['Ticket promedio', 'dinero'],
                ['% del periodo', 'porcentaje'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    "SELECT DATE_FORMAT(p.fecha_pedido, '%Y-%m') AS mes,
                            COUNT(DISTINCT DATE(p.fecha_pedido)) AS dias,
                            COUNT(*) AS pedidos,
                            COALESCE(SUM(da.articulos), 0)  AS articulos,
                            COALESCE(SUM(p.subtotal), 0)    AS subtotal,
                            COALESCE(SUM(p.iva), 0)         AS iva,
                            COALESCE(SUM(p.costo_envio), 0) AS envios,
                            COALESCE(SUM(p.total), 0)       AS total
                     FROM pedidos p
                     LEFT JOIN (SELECT pedido_id, SUM(cantidad) AS articulos
                                FROM detalle_pedido GROUP BY pedido_id) da
                            ON da.pedido_id = p.pedido_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     GROUP BY DATE_FORMAT(p.fecha_pedido, '%Y-%m')
                     ORDER BY mes DESC",
                    $desde, $hasta
                );

                $total_periodo = array_sum(array_map(fn($f) => (float) $f['total'], $filas));

                return array_map(fn($f) => [
                    mes_legible($f['mes']),
                    (int) $f['dias'], (int) $f['pedidos'], (int) $f['articulos'],
                    (float) $f['subtotal'], (float) $f['iva'], (float) $f['envios'],
                    (float) $f['total'],
                    (int) $f['pedidos'] > 0 ? (float) $f['total'] / (int) $f['pedidos'] : 0,
                    participacion((float) $f['total'], $total_periodo),
                ], $filas);
            },
        ],

        /* ---- 3. Productos vendidos (resumen) ---- */
        'productos' => [
            'titulo'      => 'Productos vendidos',
            'hoja'        => 'Productos vendidos',
            'descripcion' => 'Ranking de productos con su categoria y el peso que tiene cada uno en las ventas.',
            'columnas'    => [
                ['Producto', 'texto'], ['Categoria', 'texto'], ['Unidades', 'entero'],
                ['Pedidos', 'entero'], ['Precio promedio', 'dinero'], ['Ingresos', 'dinero'],
                ['% de los ingresos', 'porcentaje'], ['Primera venta', 'texto'], ['Ultima venta', 'texto'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    "SELECT d.nombre_producto,
                            COALESCE(cat.nombre, 'Sin categoria') AS categoria,
                            SUM(d.cantidad)             AS unidades,
                            COUNT(DISTINCT d.pedido_id) AS pedidos,
                            SUM(d.subtotal)             AS ingresos,
                            MIN(p.fecha_pedido)         AS primera,
                            MAX(p.fecha_pedido)         AS ultima
                     FROM detalle_pedido d
                     JOIN pedidos p ON p.pedido_id = d.pedido_id
                     LEFT JOIN productos pr ON pr.producto_id = d.producto_id
                     LEFT JOIN categorias cat ON cat.categoria_id = pr.categoria_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     GROUP BY d.nombre_producto, COALESCE(cat.nombre, 'Sin categoria')
                     ORDER BY unidades DESC, ingresos DESC",
                    $desde, $hasta
                );

                $total = array_sum(array_map(fn($f) => (float) $f['ingresos'], $filas));

                return array_map(fn($f) => [
                    $f['nombre_producto'], $f['categoria'],
                    (int) $f['unidades'], (int) $f['pedidos'],
                    (int) $f['unidades'] > 0 ? (float) $f['ingresos'] / (int) $f['unidades'] : 0,
                    (float) $f['ingresos'],
                    participacion((float) $f['ingresos'], $total),
                    date('d/m/Y', strtotime($f['primera'])),
                    date('d/m/Y', strtotime($f['ultima'])),
                ], $filas);
            },
        ],

        /* ---- 4. Detalle de productos por pedido ----
           Este es el que pidio la profesora: no solo "se vendieron 5 unidades",
           sino que dia, en cual pedido y a que cliente. */
        'productos_detalle' => [
            'titulo'      => 'Detalle de productos por pedido',
            'hoja'        => 'Detalle por pedido',
            'descripcion' => 'Una linea por producto vendido: dia, hora, pedido, cliente, cantidad y monto.',
            'columnas'    => [
                ['Fecha', 'texto'], ['Hora', 'texto'], ['Pedido', 'texto'], ['Cliente', 'texto'],
                ['Telefono', 'texto'], ['Producto', 'texto'], ['Categoria', 'texto'],
                ['Cantidad', 'entero'], ['Precio unitario', 'dinero'], ['Subtotal', 'dinero'],
                ['Tipo', 'texto'], ['Metodo de pago', 'texto'], ['Pago', 'texto'],
                ['Notas para la cocina', 'texto'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    "SELECT p.fecha_pedido, p.codigo, p.tipo, p.metodo_pago, p.pagado, p.notas,
                            COALESCE(cl.nombre, 'Sin registrar') AS cliente,
                            COALESCE(cl.telefono, '') AS telefono,
                            d.nombre_producto, d.cantidad, d.precio_unitario, d.subtotal,
                            COALESCE(cat.nombre, 'Sin categoria') AS categoria
                     FROM detalle_pedido d
                     JOIN pedidos p ON p.pedido_id = d.pedido_id
                     LEFT JOIN clientes cl ON cl.cliente_id = p.cliente_id
                     LEFT JOIN productos pr ON pr.producto_id = d.producto_id
                     LEFT JOIN categorias cat ON cat.categoria_id = pr.categoria_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     ORDER BY p.fecha_pedido DESC, p.codigo DESC, d.nombre_producto",
                    $desde, $hasta
                );

                return array_map(fn($f) => [
                    date('d/m/Y', strtotime($f['fecha_pedido'])),
                    date('g:i A', strtotime($f['fecha_pedido'])),
                    $f['codigo'], $f['cliente'], $f['telefono'],
                    $f['nombre_producto'], $f['categoria'],
                    (int) $f['cantidad'], (float) $f['precio_unitario'], (float) $f['subtotal'],
                    etiqueta_tipo($f['tipo']), etiqueta_pago($f['metodo_pago']),
                    etiqueta_pagado($f['pagado']),
                    (string) ($f['notas'] ?? ''),
                ], $filas);
            },
        ],

        /* ---- 5. Ventas por categoria ---- */
        'categorias' => [
            'titulo'      => 'Ventas por categoria',
            'hoja'        => 'Ventas por categoria',
            'descripcion' => 'Que linea del menu sostiene el negocio: hamburguesas, pizzas, bebidas...',
            'columnas'    => [
                ['Categoria', 'texto'], ['Productos distintos', 'entero'], ['Unidades', 'entero'],
                ['Pedidos', 'entero'], ['Ingresos', 'dinero'], ['% de los ingresos', 'porcentaje'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    "SELECT COALESCE(cat.nombre, 'Sin categoria') AS categoria,
                            COUNT(DISTINCT d.nombre_producto) AS productos,
                            SUM(d.cantidad)                   AS unidades,
                            COUNT(DISTINCT d.pedido_id)       AS pedidos,
                            SUM(d.subtotal)                   AS ingresos
                     FROM detalle_pedido d
                     JOIN pedidos p ON p.pedido_id = d.pedido_id
                     LEFT JOIN productos pr ON pr.producto_id = d.producto_id
                     LEFT JOIN categorias cat ON cat.categoria_id = pr.categoria_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     GROUP BY COALESCE(cat.nombre, 'Sin categoria')
                     ORDER BY ingresos DESC",
                    $desde, $hasta
                );

                $total = array_sum(array_map(fn($f) => (float) $f['ingresos'], $filas));

                return array_map(fn($f) => [
                    $f['categoria'], (int) $f['productos'], (int) $f['unidades'],
                    (int) $f['pedidos'], (float) $f['ingresos'],
                    participacion((float) $f['ingresos'], $total),
                ], $filas);
            },
        ],

        /* ---- 6. Clientes frecuentes ---- */
        'clientes' => [
            'titulo'      => 'Clientes frecuentes',
            'hoja'        => 'Clientes frecuentes',
            'descripcion' => 'Quien compra mas, cuanto gasta y hace cuanto no vuelve.',
            'columnas'    => [
                ['Cliente', 'texto'], ['Telefono', 'texto'], ['Correo', 'texto'],
                ['Pedidos', 'entero'], ['Articulos', 'entero'], ['Total gastado', 'dinero'],
                ['Ticket promedio', 'dinero'], ['Primer pedido', 'texto'], ['Ultimo pedido', 'texto'],
                ['Dias sin pedir', 'entero'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    'SELECT cl.nombre, cl.telefono, COALESCE(cl.correo, "") AS correo,
                            COUNT(*) AS pedidos,
                            COALESCE(SUM(da.articulos), 0) AS articulos,
                            COALESCE(SUM(p.total), 0)      AS total,
                            MIN(p.fecha_pedido)            AS primero,
                            MAX(p.fecha_pedido)            AS ultimo
                     FROM pedidos p
                     JOIN clientes cl ON cl.cliente_id = p.cliente_id
                     LEFT JOIN (SELECT pedido_id, SUM(cantidad) AS articulos
                                FROM detalle_pedido GROUP BY pedido_id) da
                            ON da.pedido_id = p.pedido_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     GROUP BY cl.cliente_id, cl.nombre, cl.telefono, cl.correo
                     ORDER BY total DESC, pedidos DESC',
                    $desde, $hasta
                );

                $hoy = strtotime(date('Y-m-d'));

                return array_map(fn($f) => [
                    $f['nombre'], $f['telefono'], $f['correo'],
                    (int) $f['pedidos'], (int) $f['articulos'], (float) $f['total'],
                    (int) $f['pedidos'] > 0 ? (float) $f['total'] / (int) $f['pedidos'] : 0,
                    date('d/m/Y', strtotime($f['primero'])),
                    date('d/m/Y', strtotime($f['ultimo'])),
                    max(0, (int) (($hoy - strtotime(date('Y-m-d', strtotime($f['ultimo'])))) / 86400)),
                ], $filas);
            },
        ],

        /* ---- 7. Horas pico ---- */
        'horas' => [
            'titulo'      => 'Horas pico',
            'hoja'        => 'Horas pico',
            'descripcion' => 'A que hora entran los pedidos. Sirve para programar personal y cocina.',
            'columnas'    => [
                ['Hora', 'texto'], ['Pedidos', 'entero'], ['Articulos', 'entero'],
                ['Total', 'dinero'], ['Ticket promedio', 'dinero'], ['% de los pedidos', 'porcentaje'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    'SELECT HOUR(p.fecha_pedido) AS hora,
                            COUNT(*) AS pedidos,
                            COALESCE(SUM(da.articulos), 0) AS articulos,
                            COALESCE(SUM(p.total), 0)      AS total
                     FROM pedidos p
                     LEFT JOIN (SELECT pedido_id, SUM(cantidad) AS articulos
                                FROM detalle_pedido GROUP BY pedido_id) da
                            ON da.pedido_id = p.pedido_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     GROUP BY HOUR(p.fecha_pedido)
                     ORDER BY hora',
                    $desde, $hasta
                );

                $total_pedidos = array_sum(array_map(fn($f) => (int) $f['pedidos'], $filas));

                return array_map(fn($f) => [
                    hora_legible((int) $f['hora']),
                    (int) $f['pedidos'], (int) $f['articulos'], (float) $f['total'],
                    (int) $f['pedidos'] > 0 ? (float) $f['total'] / (int) $f['pedidos'] : 0,
                    participacion((float) $f['pedidos'], (float) $total_pedidos),
                ], $filas);
            },
        ],

        /* ---- 8. Entrega y forma de pago ---- */
        'formas' => [
            'titulo'      => 'Entrega y forma de pago',
            'hoja'        => 'Entrega y pago',
            'descripcion' => 'Como pide y como paga la gente, y cuanto queda pendiente de cobro.',
            'columnas'    => [
                ['Tipo de entrega', 'texto'], ['Metodo de pago', 'texto'], ['Pedidos', 'entero'],
                ['Cobrados', 'entero'], ['Pendientes', 'entero'], ['Envios', 'dinero'],
                ['Total', 'dinero'], ['% de los ingresos', 'porcentaje'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    'SELECT p.tipo, p.metodo_pago,
                            COUNT(*) AS pedidos,
                            COALESCE(SUM(p.pagado), 0)      AS cobrados,
                            COALESCE(SUM(p.costo_envio), 0) AS envios,
                            COALESCE(SUM(p.total), 0)       AS total
                     FROM pedidos p
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     GROUP BY p.tipo, p.metodo_pago
                     ORDER BY total DESC',
                    $desde, $hasta
                );

                $total = array_sum(array_map(fn($f) => (float) $f['total'], $filas));

                return array_map(fn($f) => [
                    etiqueta_tipo($f['tipo']), etiqueta_pago($f['metodo_pago']),
                    (int) $f['pedidos'], (int) $f['cobrados'],
                    (int) $f['pedidos'] - (int) $f['cobrados'],
                    (float) $f['envios'], (float) $f['total'],
                    participacion((float) $f['total'], $total),
                ], $filas);
            },
        ],

        /* ---- 9. Listado de pedidos ---- */
        'pedidos' => [
            'titulo'      => 'Listado de pedidos',
            'hoja'        => 'Listado de pedidos',
            'descripcion' => 'Un pedido por linea, con cliente, direccion, totales y las notas de cocina.',
            'columnas'    => [
                ['Codigo', 'texto'], ['Fecha', 'texto'], ['Hora', 'texto'], ['Cliente', 'texto'],
                ['Telefono', 'texto'], ['Correo', 'texto'], ['Tipo', 'texto'],
                ['Direccion de entrega', 'texto'], ['Metodo de pago', 'texto'], ['Pago', 'texto'],
                ['Articulos', 'entero'], ['Subtotal', 'dinero'], ['IVA incluido', 'dinero'],
                ['Envio', 'dinero'], ['Total', 'dinero'], ['Notas para la cocina', 'texto'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    "SELECT p.codigo, p.fecha_pedido, p.tipo, p.metodo_pago, p.pagado,
                            COALESCE(p.direccion_entrega, '') AS direccion,
                            p.subtotal, p.iva, p.costo_envio, p.total,
                            COALESCE(p.notas, '') AS notas,
                            COALESCE(cl.nombre, 'Sin registrar') AS cliente,
                            COALESCE(cl.telefono, '') AS telefono,
                            COALESCE(cl.correo, '')   AS correo,
                            COALESCE(da.articulos, 0) AS articulos
                     FROM pedidos p
                     LEFT JOIN clientes cl ON cl.cliente_id = p.cliente_id
                     LEFT JOIN (SELECT pedido_id, SUM(cantidad) AS articulos
                                FROM detalle_pedido GROUP BY pedido_id) da
                            ON da.pedido_id = p.pedido_id
                     WHERE p.restaurante_id = ? AND DATE(p.fecha_pedido) BETWEEN ? AND ?
                     ORDER BY p.fecha_pedido DESC",
                    $desde, $hasta
                );

                return array_map(fn($f) => [
                    $f['codigo'],
                    date('d/m/Y', strtotime($f['fecha_pedido'])),
                    date('g:i A', strtotime($f['fecha_pedido'])),
                    $f['cliente'], $f['telefono'], $f['correo'],
                    etiqueta_tipo($f['tipo']), $f['direccion'],
                    etiqueta_pago($f['metodo_pago']), etiqueta_pagado($f['pagado']),
                    (int) $f['articulos'],
                    (float) $f['subtotal'], (float) $f['iva'],
                    (float) $f['costo_envio'], (float) $f['total'],
                    $f['notas'],
                ], $filas);
            },
        ],

        /* ---- 10. Bitacora de movimientos ---- */
        'movimientos' => [
            'titulo'      => 'Bitacora de movimientos',
            'hoja'        => 'Bitacora',
            'descripcion' => 'Que toco el personal en el sistema y cuando: altas, cambios y bajas.',
            'columnas'    => [
                ['Fecha', 'texto'], ['Hora', 'texto'], ['Entidad', 'texto'],
                ['Accion', 'texto'], ['Que paso', 'texto'], ['Usuario', 'texto'],
            ],
            'consulta' => function (string $desde, string $hasta): array {
                $filas = consultar(
                    "SELECT m.fecha, m.entidad, m.accion, m.descripcion,
                            COALESCE(u.nombre, 'Usuario eliminado') AS usuario
                     FROM movimientos m
                     LEFT JOIN usuarios u ON u.usuario_id = m.usuario_id
                     WHERE m.restaurante_id = ? AND DATE(m.fecha) BETWEEN ? AND ?
                     ORDER BY m.fecha DESC, m.movimiento_id DESC",
                    $desde, $hasta
                );

                return array_map(fn($f) => [
                    date('d/m/Y', strtotime($f['fecha'])),
                    date('g:i A', strtotime($f['fecha'])),
                    ucfirst($f['entidad']), etiqueta_accion($f['accion']),
                    $f['descripcion'], $f['usuario'],
                ], $filas);
            },
        ],
    ];
}

/* Ejecuta un reporte y devuelve titulo + columnas + filas ya formateadas.
   Se cachea porque la pantalla y las descargas piden lo mismo. */
function reporte(string $clave, string $desde, string $hasta): array
{
    static $memoria = [];

    $catalogo = catalogo_reportes();
    if (!isset($catalogo[$clave])) {
        return ['titulo' => '', 'hoja' => '', 'descripcion' => '', 'columnas' => [], 'filas' => []];
    }

    $llave = "$clave|$desde|$hasta";
    if (!isset($memoria[$llave])) {
        $definicion = $catalogo[$clave];
        $definicion['filas'] = ($definicion['consulta'])($desde, $hasta);
        unset($definicion['consulta']);
        $memoria[$llave] = $definicion;
    }

    return $memoria[$llave];
}

/* ---------- Salidas ---------- */

/* Un reporte -> una hoja de Excel */
function hoja_excel(array $reporte): array
{
    return [
        'nombre'   => $reporte['hoja'] ?: $reporte['titulo'],
        'columnas' => $reporte['columnas'],
        'filas'    => $reporte['filas'],
    ];
}

/* Portada del libro completo: los indicadores del periodo en una hoja aparte */
function hoja_resumen(string $desde, string $hasta, array $kpi, array $comparado): array
{
    $variacion = $comparado['total'] > 0
        ? round(((float) $kpi['total'] - (float) $comparado['total']) * 100 / (float) $comparado['total'], 1) . ' %'
        : 'Sin base de comparacion';

    return [
        'nombre'   => 'Resumen',
        'columnas' => [['Indicador', 'texto'], ['Valor', 'texto']],
        'filas'    => [
            ['Restaurante',                    restaurante()['nombre'] ?? 'Sabor Express'],
            ['Periodo',                        date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta))],
            ['Generado',                       date('d/m/Y g:i A')],
            ['',                               ''],
            ['Pedidos',                        (string) (int) $kpi['pedidos']],
            ['Articulos vendidos',             (string) (int) $kpi['articulos']],
            ['Clientes distintos',             (string) (int) $kpi['clientes']],
            ['Dias con venta',                 (string) (int) $kpi['dias']],
            ['',                               ''],
            ['Ventas totales',                 colones($kpi['total'])],
            ['Subtotal (productos)',           colones($kpi['subtotal'])],
            ['IVA incluido',                   colones($kpi['iva'])],
            ['Cobro de envios',                colones($kpi['envios'])],
            ['Ticket promedio',                colones($kpi['ticket'])],
            ['Promedio por dia',               colones($kpi['promedio_dia'])],
            ['Pedidos cobrados',               (int) $kpi['pagados'] . ' de ' . (int) $kpi['pedidos']],
            ['',                               ''],
            ['Ventas del periodo anterior',    colones($comparado['total'])],
            ['Variacion vs periodo anterior',  $variacion],
        ],
    ];
}

/* Nombre de archivo sin acentos ni espacios: se ve mejor al descargar */
function nombre_descarga(string $clave, string $desde, string $hasta, string $extension): string
{
    return $clave . '_' . $desde . '_a_' . $hasta . '.' . $extension;
}

/* El CSV recibe los numeros con punto decimal y sin separador de miles, para
   que Excel los tome como numeros y no como texto en cualquier idioma. */
function filas_para_csv(array $reporte): array
{
    $tipos = array_column($reporte['columnas'], 1);

    return array_map(function (array $fila) use ($tipos) {
        foreach ($fila as $i => $valor) {
            $decimales = match ($tipos[$i] ?? 'texto') {
                'entero'                 => 0,
                'dinero', 'porcentaje'   => 2,
                default                  => null,      // texto: se deja tal cual
            };
            if ($decimales !== null) {
                $fila[$i] = number_format((float) $valor, $decimales, '.', '');
            }
        }
        return $fila;
    }, $reporte['filas']);
}
