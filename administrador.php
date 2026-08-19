<?php
/* Panel de administrador - resumen general y ultimos movimientos */

require 'configuracion.php';
require 'comunes/plantilla.php';
requiere_permiso('panel');

$hoy = date('Y-m-d');

/* Indicadores del dia */
$consulta = bd()->prepare(
    'SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS ventas
     FROM pedidos WHERE restaurante_id = ? AND DATE(fecha_pedido) = ?'
);
$consulta->execute([ID_RESTAURANTE, $hoy]);
$resumen_hoy = $consulta->fetch();

/* Acumulado historico */
$consulta = bd()->prepare(
    'SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS ventas
     FROM pedidos WHERE restaurante_id = ?'
);
$consulta->execute([ID_RESTAURANTE]);
$historico = $consulta->fetch();

$consulta = bd()->prepare('SELECT COUNT(*) FROM clientes WHERE restaurante_id = ?');
$consulta->execute([ID_RESTAURANTE]);
$total_clientes = (int) $consulta->fetchColumn();

$consulta = bd()->prepare('SELECT COUNT(*) FROM productos WHERE restaurante_id = ?');
$consulta->execute([ID_RESTAURANTE]);
$total_productos = (int) $consulta->fetchColumn();

/* Producto mas vendido */
$consulta = bd()->prepare(
    'SELECT d.nombre_producto, SUM(d.cantidad) AS unidades
     FROM detalle_pedido d
     JOIN pedidos p ON p.pedido_id = d.pedido_id
     WHERE p.restaurante_id = ?
     GROUP BY d.nombre_producto
     ORDER BY unidades DESC
     LIMIT 1'
);
$consulta->execute([ID_RESTAURANTE]);
$mas_vendido = $consulta->fetch();

/* Ultimos movimientos del personal */
$consulta = bd()->prepare(
    'SELECT m.*, u.nombre AS usuario
     FROM movimientos m
     LEFT JOIN usuarios u ON u.usuario_id = m.usuario_id
     WHERE m.restaurante_id = ?
     ORDER BY m.fecha DESC, m.movimiento_id DESC
     LIMIT 15'
);
$consulta->execute([ID_RESTAURANTE]);
$movimientos = $consulta->fetchAll();

/* Ultimos pedidos */
$consulta = bd()->prepare(
    'SELECT p.pedido_id, p.codigo, p.tipo, p.total, p.fecha_pedido, c.nombre AS cliente
     FROM pedidos p
     LEFT JOIN clientes c ON c.cliente_id = p.cliente_id
     WHERE p.restaurante_id = ?
     ORDER BY p.fecha_pedido DESC, p.pedido_id DESC
     LIMIT 8'
);
$consulta->execute([ID_RESTAURANTE]);
$ultimos_pedidos = $consulta->fetchAll();

pagina_inicio('Panel de administrador', 'administrador');
?>

<div class="titulo-fila">
  <h1 class="titulo">Resumen</h1>
  <span class="saludo-admin">
    Sesion de <b><?= esc(usuario_actual()['nombre']) ?></b>
    (<?= esc(usuario_actual()['rol']) ?>)
  </span>
</div>

<?php /* Aca rebota quien intenta una accion para la que su rol no alcanza.
         Sin este aviso aterrizaba en el resumen sin entender por que. */ ?>
<?php if (isset($_GET['permiso'])): ?>
  <div class="aviso error">
    Tu cuenta no tiene permiso para esa accion. Si te hace falta, pediselo a un
    administrador.
  </div>
<?php endif; ?>

<div class="indicadores">
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $resumen_hoy['cantidad'] ?></div>
    <div class="indicador-texto">Pedidos de hoy</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= colones($resumen_hoy['ventas']) ?></div>
    <div class="indicador-texto">Ventas de hoy</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= colones($historico['ventas']) ?></div>
    <div class="indicador-texto">Ventas acumuladas</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= $total_clientes ?></div>
    <div class="indicador-texto">Clientes registrados</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= $total_productos ?></div>
    <div class="indicador-texto">Productos en el menu</div>
  </div>
</div>

<?php if ($mas_vendido): ?>
  <div class="aviso info">
    Producto mas vendido: <b><?= esc($mas_vendido['nombre_producto']) ?></b>
    con <?= (int) $mas_vendido['unidades'] ?> unidades.
  </div>
<?php endif; ?>

<div class="admin-columnas">

  <div class="tarjeta seccion">
    <div class="seccion-cabecera">
      <h3>Ultimos pedidos</h3>
      <a class="boton boton-linea" href="admin_pedidos.php">Ver todos</a>
    </div>

    <?php if (!$ultimos_pedidos): ?>
      <div class="vacio">Todavia no hay pedidos.</div>
    <?php else: ?>
      <div class="tabla-scroll">
        <table class="tabla-admin">
          <thead>
            <tr><th>Codigo</th><th>Cliente</th><th>Tipo</th><th>Fecha</th><th>Total</th></tr>
          </thead>
          <tbody>
            <?php foreach ($ultimos_pedidos as $pedido): ?>
              <tr>
                <td><a class="enlace" href="admin_pedido.php?id=<?= (int) $pedido['pedido_id'] ?>"><?= esc($pedido['codigo']) ?></a></td>
                <td><?= esc($pedido['cliente'] ?? 'Sin registrar') ?></td>
                <td><?= esc(etiqueta_tipo($pedido['tipo'])) ?></td>
                <td class="suave"><?= esc(fecha_corta($pedido['fecha_pedido'])) ?></td>
                <td class="num"><b><?= colones($pedido['total']) ?></b></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="tarjeta seccion">
    <div class="seccion-cabecera">
      <h3>Movimientos recientes</h3>
      <a class="boton boton-linea" href="admin_logs.php">Ver logs</a>
    </div>

    <?php if (!$movimientos): ?>
      <div class="vacio">Todavia no hay movimientos registrados.</div>
    <?php else: ?>
      <ul class="movimientos">
        <?php foreach ($movimientos as $movimiento): ?>
          <li class="movimiento">
            <span class="movimiento-accion <?= esc($movimiento['accion']) ?>">
              <?= esc(etiqueta_accion($movimiento['accion'])) ?>
            </span>
            <div>
              <div><?= esc($movimiento['descripcion']) ?></div>
              <div class="suave" style="font-size:11.5px">
                <?= esc(fecha_corta($movimiento['fecha'])) ?>
                &middot; <?= esc($movimiento['usuario'] ?? 'Usuario eliminado') ?>
              </div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

</div>

<?php pagina_fin(); ?>
