<?php
/* Catalogo de productos */

require 'configuracion.php';
require 'comunes/plantilla.php';

/* Categorias activas del restaurante */
$consulta = bd()->prepare(
    'SELECT categoria_id, nombre FROM categorias
     WHERE restaurante_id = ? AND activo = 1
     ORDER BY orden, nombre'
);
$consulta->execute([ID_RESTAURANTE]);
$categorias = $consulta->fetchAll();

/* Filtro por categoria (menu.php?categoria=ID). Se valida contra la lista
   real para no dejar activo un filtro que no existe. */
$categoria_id  = isset($_GET['categoria']) ? (int) $_GET['categoria'] : 0;
$ids_validos   = array_map('intval', array_column($categorias, 'categoria_id'));
if ($categoria_id > 0 && !in_array($categoria_id, $ids_validos, true)) {
    $categoria_id = 0;
}

$sql = 'SELECT p.*, c.nombre AS categoria
        FROM productos p
        JOIN categorias c ON c.categoria_id = p.categoria_id
        WHERE p.restaurante_id = ? AND p.disponible = 1 AND c.activo = 1';
$parametros = [ID_RESTAURANTE];

if ($categoria_id > 0) {
    $sql .= ' AND p.categoria_id = ?';
    $parametros[] = $categoria_id;
}
$sql .= ' ORDER BY c.orden, p.nombre';

$consulta = bd()->prepare($sql);
$consulta->execute($parametros);
$productos = $consulta->fetchAll();

pagina_inicio('Nuestro menu', 'inicio');
?>

<h1 class="titulo">Nuestro menu</h1>

<?php if (isset($_GET['agregado'])): ?>
  <div class="aviso ok">
    Producto agregado al carrito. <a href="carrito.php">Ver carrito</a>
  </div>
<?php elseif (isset($_GET['nodisponible'])): ?>
  <div class="aviso error">Ese producto ya no esta disponible.</div>
<?php elseif (isset($_GET['permiso'])): ?>
  <div class="aviso error">
    Tu cuenta no tiene permiso para entrar al panel de administracion.
  </div>
<?php endif; ?>

<div class="filtros">
  <a class="filtro <?= $categoria_id === 0 ? 'activo' : '' ?>" href="menu.php">Todos</a>
  <?php foreach ($categorias as $categoria): ?>
    <a class="filtro <?= $categoria_id === (int) $categoria['categoria_id'] ? 'activo' : '' ?>"
       href="menu.php?categoria=<?= (int) $categoria['categoria_id'] ?>">
      <?= esc($categoria['nombre']) ?>
    </a>
  <?php endforeach; ?>
</div>

<?php if (!$productos): ?>
  <div class="vacio">No hay productos disponibles en esta categoria todavia.</div>
<?php else: ?>

<div class="rejilla-productos">
  <?php foreach ($productos as $producto): ?>
    <article class="tarjeta-producto">
      <?php marco_imagen($producto); ?>
      <div class="producto-cuerpo">
        <span class="producto-categoria"><?= esc($producto['categoria']) ?></span>
        <h3 class="producto-nombre"><?= esc($producto['nombre']) ?></h3>
        <p class="producto-descripcion"><?= esc($producto['descripcion']) ?></p>
        <div class="producto-pie">
          <span class="producto-precio num"><?= colones($producto['precio']) ?></span>
          <form method="post" action="carrito.php">
            <?= campo_token() ?>
            <input type="hidden" name="accion" value="agregar">
            <input type="hidden" name="producto_id" value="<?= (int) $producto['producto_id'] ?>">
            <input type="hidden" name="categoria" value="<?= $categoria_id ?>">
            <button class="boton boton-principal boton-linea" type="submit">Agregar</button>
          </form>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
</div>

<p class="nota">Los precios ya incluyen el IVA (<?= (float) restaurante()['tasa_iva'] ?>%).</p>

<?php endif; ?>
<?php pagina_fin(); ?>
