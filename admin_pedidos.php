<?php
/* Administracion de pedidos: listado, busqueda y baja */

require 'configuracion.php';
require 'comunes/plantilla.php';
requiere_admin();

/* ---------- Baja de un pedido ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!token_valido()) {
        redirigir('admin_pedidos.php?aviso=expirado');
    }

    if (($_POST['accion'] ?? '') === 'eliminar') {
        $id = (int) ($_POST['id'] ?? 0);

        $consulta = bd()->prepare('SELECT codigo FROM pedidos WHERE pedido_id = ? AND restaurante_id = ?');
        $consulta->execute([$id, ID_RESTAURANTE]);
        $pedido = $consulta->fetch();

        if (!$pedido) {
            redirigir('admin_pedidos.php?aviso=noexiste');
        }

        /* detalle_pedido tiene ON DELETE CASCADE: sus lineas se van con el */
        bd()->prepare('DELETE FROM pedidos WHERE pedido_id = ? AND restaurante_id = ?')
            ->execute([$id, ID_RESTAURANTE]);

        registrar_movimiento('pedido', 'eliminacion', 'Se elimino el pedido ' . $pedido['codigo']);
        redirigir('admin_pedidos.php?aviso=eliminado');
    }

    redirigir('admin_pedidos.php');
}

/* ---------- Filtros ---------- */
$busqueda = trim((string) ($_GET['busqueda'] ?? ''));
$tipo     = $_GET['tipo'] ?? '';
$desde    = trim((string) ($_GET['desde'] ?? ''));
$hasta    = trim((string) ($_GET['hasta'] ?? ''));

if (!in_array($tipo, TIPOS_PEDIDO, true)) {
    $tipo = '';
}
$formato_fecha = '/^\d{4}-\d{2}-\d{2}$/';
if (!preg_match($formato_fecha, $desde)) { $desde = ''; }
if (!preg_match($formato_fecha, $hasta)) { $hasta = ''; }

$sql = 'SELECT p.*, c.nombre AS cliente, c.telefono AS telefono,
               (SELECT COALESCE(SUM(d.cantidad), 0) FROM detalle_pedido d WHERE d.pedido_id = p.pedido_id) AS articulos
        FROM pedidos p
        LEFT JOIN clientes c ON c.cliente_id = p.cliente_id
        WHERE p.restaurante_id = ?';
$parametros = [ID_RESTAURANTE];

if ($busqueda !== '') {
    $sql .= ' AND (p.codigo LIKE ? OR c.nombre LIKE ? OR c.telefono LIKE ?)';
    $comodin = '%' . $busqueda . '%';
    array_push($parametros, $comodin, $comodin, $comodin);
}
if ($tipo !== '') {
    $sql .= ' AND p.tipo = ?';
    $parametros[] = $tipo;
}
if ($desde !== '') {
    $sql .= ' AND DATE(p.fecha_pedido) >= ?';
    $parametros[] = $desde;
}
if ($hasta !== '') {
    $sql .= ' AND DATE(p.fecha_pedido) <= ?';
    $parametros[] = $hasta;
}

$sql .= ' ORDER BY p.fecha_pedido DESC, p.pedido_id DESC LIMIT 200';

$consulta = bd()->prepare($sql);
$consulta->execute($parametros);
$pedidos = $consulta->fetchAll();

$suma = array_sum(array_column($pedidos, 'total'));

pagina_inicio('Pedidos', 'admin-pedidos');

$avisos = [
    'eliminado' => ['ok',    'Pedido eliminado.'],
    'guardado'  => ['ok',    'Cambios guardados.'],
    'creado'    => ['ok',    'Pedido registrado.'],
    'noexiste'  => ['error', 'Ese pedido ya no existe.'],
    'expirado'  => ['error', 'La sesion expiro y no se guardo el cambio.'],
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
    <h3><?= count($pedidos) ?> pedidos &middot; <?= colones($suma) ?></h3>
    <?php $rango_pedidos = ($desde !== '' ? '&desde=' . urlencode($desde) : '')
                         . ($hasta !== '' ? '&hasta=' . urlencode($hasta) : ''); ?>
    <div class="acciones-descarga">
      <a class="boton boton-linea" href="admin_reportes.php?descargar=pedidos&formato=excel<?= $rango_pedidos ?>">Excel</a>
      <a class="boton boton-linea" href="admin_reportes.php?descargar=pedidos&formato=csv<?= $rango_pedidos ?>">CSV</a>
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
              </td>
              <td>
                <div class="fila-accion">
                  <a class="boton boton-linea" href="admin_pedido.php?id=<?= (int) $pedido['pedido_id'] ?>">Ver / editar</a>
                  <form method="post" onsubmit="return confirm('Eliminar el pedido <?= esc($pedido['codigo']) ?>? Se borran tambien sus lineas.')">
                    <?= campo_token() ?>
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="<?= (int) $pedido['pedido_id'] ?>">
                    <button class="boton boton-linea boton-plano" type="submit">Eliminar</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php pagina_fin(); ?>
