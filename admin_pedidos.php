<?php
/* Administracion de pedidos: listado, busqueda y baja */

require 'configuracion.php';
require 'comunes/plantilla.php';
require 'comunes/excel.php';
requiere_permiso('pedidos.ver');

/* ---------- Baja de un pedido ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!token_valido()) {
        redirigir('admin_pedidos.php?aviso=expirado');
    }

    if (($_POST['accion'] ?? '') === 'eliminar') {
        /* Esconder el boton no alcanza: el POST se puede mandar igual */
        requiere_permiso('pedidos.eliminar');

        $id = (int) ($_POST['id'] ?? 0);

        $consulta = bd()->prepare('SELECT codigo FROM pedidos WHERE pedido_id = ? AND restaurante_id = ?');
        $consulta->execute([$id, ID_RESTAURANTE]);
        $pedido = $consulta->fetch();

        if (!$pedido) {
            redirigir('admin_pedidos.php?aviso=noexiste');
        }

        /* detalle_pedido tiene ON DELETE CASCADE: sus lineas se van con el.
           La baja y su anotacion en la bitacora van dentro de una transaccion:
           o quedan las dos, o no queda ninguna. */
        $bd = bd();

        try {
            $bd->beginTransaction();

            $bd->prepare('DELETE FROM pedidos WHERE pedido_id = ? AND restaurante_id = ?')
               ->execute([$id, ID_RESTAURANTE]);

            registrar_movimiento('pedido', 'eliminacion', 'Se elimino el pedido ' . $pedido['codigo']);

            $bd->commit();
        } catch (Throwable $ex) {
            deshacer($bd);
            redirigir('admin_pedidos.php?aviso=nosepudo');
        }

        redirigir('admin_pedidos.php?aviso=eliminado');
    }

    redirigir('admin_pedidos.php');
}

/* ---------- Filtros ---------- */
$busqueda = trim((string) ($_GET['busqueda'] ?? ''));
$tipo     = $_GET['tipo'] ?? '';
$cobro    = $_GET['cobro'] ?? '';
$desde    = trim((string) ($_GET['desde'] ?? ''));
$hasta    = trim((string) ($_GET['hasta'] ?? ''));

if (!in_array($tipo, TIPOS_PEDIDO, true)) {
    $tipo = '';
}
if (!in_array($cobro, ['cobrado', 'pendiente'], true)) {
    $cobro = '';
}
$formato_fecha = '/^\d{4}-\d{2}-\d{2}$/';
if (!preg_match($formato_fecha, $desde)) { $desde = ''; }
if (!preg_match($formato_fecha, $hasta)) { $hasta = ''; }

/* El filtro se arma una sola vez y lo usan las tres consultas: el conteo, el
   listado de pantalla y la descarga. Asi las tres miran exactamente lo mismo. */
$donde      = ' WHERE p.restaurante_id = ?';
$parametros = [ID_RESTAURANTE];

if ($busqueda !== '') {
    $donde .= ' AND (p.codigo LIKE ? OR c.nombre LIKE ? OR c.telefono LIKE ?)';
    $comodin = '%' . $busqueda . '%';
    array_push($parametros, $comodin, $comodin, $comodin);
}
if ($tipo !== '') {
    $donde .= ' AND p.tipo = ?';
    $parametros[] = $tipo;
}
/* Los pedidos que entran por la web nacen sin cobrar: alguien tiene que
   cotejar el comprobante del SINPE contra el banco. Este filtro es la lista
   de trabajo de esa persona. */
if ($cobro !== '') {
    $donde .= $cobro === 'cobrado' ? ' AND p.pagado = 1' : ' AND p.pagado = 0';
}
if ($desde !== '') {
    $donde .= ' AND DATE(p.fecha_pedido) >= ?';
    $parametros[] = $desde;
}
if ($hasta !== '') {
    $donde .= ' AND DATE(p.fecha_pedido) <= ?';
    $parametros[] = $hasta;
}

$seleccion = 'SELECT p.*, c.nombre AS cliente, c.telefono AS telefono,
                     (SELECT COALESCE(SUM(d.cantidad), 0) FROM detalle_pedido d
                       WHERE d.pedido_id = p.pedido_id) AS articulos';
$origen    = ' FROM pedidos p LEFT JOIN clientes c ON c.cliente_id = p.cliente_id';
$orden     = ' ORDER BY p.fecha_pedido DESC, p.pedido_id DESC';

/* Totales del filtro COMPLETO, sin el tope de filas. Antes se sumaban solo
   las filas que sobrevivian al LIMIT, asi que pasados los 200 pedidos el
   encabezado anunciaba "200 pedidos" y un monto que no era el del filtro. */
$consulta = bd()->prepare('SELECT COUNT(*) AS cantidad, COALESCE(SUM(p.total), 0) AS suma' . $origen . $donde);
$consulta->execute($parametros);
$resumen_filtro = $consulta->fetch();

$cantidad_total = (int) $resumen_filtro['cantidad'];
$suma           = (float) $resumen_filtro['suma'];

/* ---------- Descargas (antes de imprimir nada) ----------
   Se resuelven aqui, con el filtro completo y sin tope de filas. Antes los
   botones apuntaban a admin_reportes.php, que no entiende "busqueda" ni
   "tipo": se filtraba por delivery y se bajaba el mes entero sin avisar. */
$descarga = (string) ($_GET['descargar'] ?? '');

if ($descarga === 'excel' || $descarga === 'csv') {
    $consulta = bd()->prepare($seleccion . $origen . $donde . $orden);
    $consulta->execute($parametros);

    $columnas_salida = [
        ['Codigo', 'texto'], ['Fecha', 'texto'], ['Hora', 'texto'],
        ['Cliente', 'texto'], ['Telefono', 'texto'], ['Tipo', 'texto'],
        ['Direccion de entrega', 'texto'], ['Metodo de pago', 'texto'],
        ['Pago', 'texto'], ['Comprobante', 'texto'],
        ['Articulos', 'entero'], ['Subtotal', 'dinero'],
        ['IVA incluido', 'dinero'], ['Envio', 'dinero'], ['Total', 'dinero'],
        ['Notas para la cocina', 'texto'],
    ];

    $filas = [];
    foreach ($consulta->fetchAll() as $fila) {
        $momento = strtotime($fila['fecha_pedido']);
        $filas[] = [
            $fila['codigo'],
            date('d/m/Y', $momento),
            date('g:i A', $momento),
            $fila['cliente'] ?? 'Sin registrar',
            (string) $fila['telefono'],
            etiqueta_tipo($fila['tipo']),
            (string) $fila['direccion_entrega'],
            etiqueta_pago($fila['metodo_pago']),
            etiqueta_pagado($fila['pagado']),
            (string) $fila['referencia_pago'],
            (int) $fila['articulos'],
            (float) $fila['subtotal'],
            (float) $fila['iva'],
            (float) $fila['costo_envio'],
            (float) $fila['total'],
            (string) $fila['notas'],
        ];
    }

    $archivo = 'pedidos_' . date('Y-m-d');

    if ($descarga === 'csv') {
        descargar_csv($archivo . '.csv', array_column($columnas_salida, 0), $filas);
    }

    descargar_excel($archivo . '.xlsx', [[
        'nombre'   => 'Pedidos',
        'columnas' => $columnas_salida,
        'filas'    => $filas,
    ]]);
}

/* ---------- Listado de pantalla ----------
   Se topa en 200 filas para que la pagina no se vuelva eterna; el encabezado
   avisa cuantas quedaron fuera y la descarga las trae todas. */
const TOPE_LISTADO = 200;

$consulta = bd()->prepare($seleccion . $origen . $donde . $orden . ' LIMIT ' . TOPE_LISTADO);
$consulta->execute($parametros);
$pedidos = $consulta->fetchAll();

pagina_inicio('Pedidos', 'admin-pedidos');

$avisos = [
    'eliminado' => ['ok',    'Pedido eliminado.'],
    'guardado'  => ['ok',    'Cambios guardados.'],
    'creado'    => ['ok',    'Pedido registrado.'],
    'noexiste'  => ['error', 'Ese pedido ya no existe.'],
    'expirado'  => ['error', 'La sesion expiro y no se guardo el cambio.'],
    'nosepudo'  => ['error', 'No se pudo eliminar el pedido. Intentalo de nuevo.'],
];
?>

<div class="titulo-fila">
  <h1 class="titulo">Pedidos</h1>
  <a class="boton boton-principal" href="admin_pedido.php">Registrar pedido</a>
</div>

<?php if (isset($_GET['aviso'], $avisos[$_GET['aviso']])):
    [$clase, $texto] = $avisos[$_GET['aviso']]; ?>
  <div class="aviso <?= $clase ?>"><?= esc($texto) ?></div>
<?php endif; ?>

<form class="tarjeta filtros-caja" method="get">
  <label class="campo">Buscar
    <input type="text" name="busqueda" value="<?= esc($busqueda) ?>" placeholder="Codigo, cliente o telefono">
  </label>
  <label class="campo">Tipo
    <select name="tipo">
      <option value="">Todos</option>
      <option value="llevar"   <?= $tipo === 'llevar'   ? 'selected' : '' ?>>Para llevar</option>
      <option value="delivery" <?= $tipo === 'delivery' ? 'selected' : '' ?>>Delivery</option>
    </select>
  </label>
  <label class="campo">Cobro
    <select name="cobro">
      <option value="">Todos</option>
      <option value="pendiente" <?= $cobro === 'pendiente' ? 'selected' : '' ?>>Pendientes</option>
      <option value="cobrado"   <?= $cobro === 'cobrado'   ? 'selected' : '' ?>>Cobrados</option>
    </select>
  </label>
  <label class="campo">Desde
    <input type="date" name="desde" value="<?= esc($desde) ?>">
  </label>
  <label class="campo">Hasta
    <input type="date" name="hasta" value="<?= esc($hasta) ?>">
  </label>
  <div class="acciones-formulario">
    <button class="boton boton-principal" type="submit">Filtrar</button>
    <a class="boton" href="admin_pedidos.php">Limpiar</a>
  </div>
</form>

<div class="tarjeta seccion">
  <div class="seccion-cabecera">
    <h3><?= $cantidad_total ?> pedidos &middot; <?= colones($suma) ?></h3>
    <?php
    /* La descarga se lleva el filtro tal cual esta en pantalla */
    $filtro_actual = http_build_query(array_filter([
        'busqueda' => $busqueda,
        'tipo'     => $tipo,
        'cobro'    => $cobro,
        'desde'    => $desde,
        'hasta'    => $hasta,
    ], static fn($valor) => $valor !== ''), '', '&amp;');
    $filtro_actual = $filtro_actual !== '' ? '&amp;' . $filtro_actual : '';
    ?>
    <div class="acciones-descarga">
      <a class="boton boton-linea" href="admin_pedidos.php?descargar=excel<?= $filtro_actual ?>">Excel</a>
      <a class="boton boton-linea" href="admin_pedidos.php?descargar=csv<?= $filtro_actual ?>">CSV</a>
    </div>
  </div>

  <?php if (!$pedidos): ?>
    <div class="vacio">No hay pedidos que coincidan con el filtro.</div>
  <?php else: ?>
    <div class="tabla-scroll">
      <table class="tabla-admin">
        <thead>
          <tr>
            <th>Codigo</th><th>Cliente</th><th>Tipo</th><th>Articulos</th>
            <th>Fecha</th><th>Total</th><th>Pago</th><th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pedidos as $pedido): ?>
            <tr>
              <td><a class="enlace" href="admin_pedido.php?id=<?= (int) $pedido['pedido_id'] ?>"><?= esc($pedido['codigo']) ?></a></td>
              <td>
                <?= esc($pedido['cliente'] ?? 'Sin registrar') ?>
                <?php if ($pedido['telefono']): ?>
                  <div class="suave" style="font-size:11.5px"><?= esc($pedido['telefono']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= esc(etiqueta_tipo($pedido['tipo'])) ?></td>
              <td class="num"><?= (int) $pedido['articulos'] ?></td>
              <td class="suave"><?= esc(fecha_corta($pedido['fecha_pedido'])) ?></td>
              <td class="num"><b><?= colones($pedido['total']) ?></b></td>
              <td>
                <span class="marca-pago <?= (int) $pedido['pagado'] === 1 ? 'si' : '' ?>">
                  <?= esc(etiqueta_pagado($pedido['pagado'])) ?>
                </span>
                <?php if ($pedido['referencia_pago']): ?>
                  <div class="suave" style="font-size:11px">
                    SINPE <?= esc($pedido['referencia_pago']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <div class="fila-accion">
                  <a class="boton boton-linea" href="admin_pedido.php?id=<?= (int) $pedido['pedido_id'] ?>">
                    <?= puede('pedidos.editar') ? 'Ver / editar' : 'Ver' ?>
                  </a>
                  <a class="boton boton-linea" href="factura.php?id=<?= (int) $pedido['pedido_id'] ?>">Factura</a>
                  <?php if (puede('pedidos.eliminar')): ?>
                    <form method="post" onsubmit="return confirm('Eliminar el pedido ' + <?= esc_js($pedido['codigo']) ?> + '? Se borran tambien sus lineas.')">
                      <?= campo_token() ?>
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id" value="<?= (int) $pedido['pedido_id'] ?>">
                      <button class="boton boton-linea boton-plano" type="submit">Eliminar</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($cantidad_total > count($pedidos)): ?>
      <p class="nota">
        Se muestran los <?= count($pedidos) ?> pedidos mas recientes de
        <b><?= $cantidad_total ?></b> que cumplen el filtro.
        La descarga en Excel o CSV los trae todos.
      </p>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php pagina_fin(); ?>
