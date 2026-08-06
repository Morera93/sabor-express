<?php
/* Carrito de compras */

require 'configuracion.php';
require 'comunes/plantilla.php';

/* ---------- Acciones sobre el carrito (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!token_valido()) {
        redirigir('carrito.php?expirado=1');
    }

    $accion      = $_POST['accion'] ?? '';
    $producto_id = (int) ($_POST['producto_id'] ?? 0);

    if (!isset($_SESSION['carrito'])) {
        $_SESSION['carrito'] = [];
    }

    switch ($accion) {

        case 'agregar':
            /* El producto debe existir, ser de este restaurante y estar disponible */
            $consulta = bd()->prepare(
                'SELECT producto_id FROM productos
                 WHERE producto_id = ? AND restaurante_id = ? AND disponible = 1'
            );
            $consulta->execute([$producto_id, ID_RESTAURANTE]);

            if ($consulta->fetch()) {
                $actual = (int) ($_SESSION['carrito'][$producto_id] ?? 0);
                $_SESSION['carrito'][$producto_id] = min($actual + 1, MAX_POR_PRODUCTO);

                /* Volver al menu conservando el filtro de categoria */
                $categoria = (int) ($_POST['categoria'] ?? 0);
                redirigir('index.php?agregado=1' . ($categoria > 0 ? '&categoria=' . $categoria : ''));
            }
            redirigir('index.php?nodisponible=1');

        case 'actualizar':
            $cantidad = (int) ($_POST['cantidad'] ?? 1);
            if ($cantidad < 1) {
                unset($_SESSION['carrito'][$producto_id]);
            } elseif (isset($_SESSION['carrito'][$producto_id])) {
                $_SESSION['carrito'][$producto_id] = min($cantidad, MAX_POR_PRODUCTO);
            }
            break;

        case 'quitar':
            unset($_SESSION['carrito'][$producto_id]);
            break;

        case 'vaciar':
            $_SESSION['carrito'] = [];
            break;
    }

    redirigir('carrito.php');
}

/* ---------- Vista del carrito ---------- */
$articulos   = articulos_carrito();
$subtotal    = carrito_subtotal();
$restaurante = restaurante();

/* En el carrito todavia no se sabe el tipo de pedido: se muestra el total
   para llevar y aparte, como referencia, cuanto costaria el envio. */
$totales = totales_pedido($subtotal, 'llevar');

pagina_inicio('Mi carrito', 'carrito');
?>

<div class="titulo-fila">
  <h1 class="titulo">Mi carrito</h1>
  <?php if ($articulos): ?>
    <form method="post" onsubmit="return confirm('Se van a quitar todos los productos del carrito. Continuar?')">
      <?= campo_token() ?>
      <input type="hidden" name="accion" value="vaciar">
      <button class="boton boton-plano boton-linea" type="submit">Vaciar carrito</button>
    </form>
  <?php endif; ?>
</div>

<?php if (isset($_GET['expirado'])): ?>
  <div class="aviso error">La sesion expiro y no se pudo aplicar el cambio. Intentalo de nuevo.</div>
<?php elseif (isset($_GET['vacio'])): ?>
  <div class="aviso error">
    No hay productos disponibles en el carrito, asi que no se puede continuar con el pedido.
  </div>
<?php endif; ?>

<?php if (!$articulos): ?>

  <div class="vacio">
    Tu carrito esta vacio.<br>
    <a class="boton boton-principal" style="margin-top:14px" href="index.php">Ir al menu</a>
  </div>

<?php else: ?>

<div class="carrito-diseno">

  <div class="tarjeta tabla-carrito">
    <div class="fila-carrito fila-encabezado">
      <span>Producto</span>
      <span>Precio</span>
      <span>Cantidad</span>
      <span>Subtotal</span>
      <span></span>
    </div>

    <?php foreach ($articulos as $articulo): $producto = $articulo['producto']; ?>
      <div class="fila-carrito">
        <span class="celda-producto">
          <?php marco_imagen($producto, 'miniatura'); ?>
          <span><?= esc($producto['nombre']) ?></span>
        </span>

        <span class="num"><?= colones($producto['precio']) ?></span>

        <span>
          <form class="contador" method="post">
            <?= campo_token() ?>
            <input type="hidden" name="accion" value="actualizar">
            <input type="hidden" name="producto_id" value="<?= (int) $producto['producto_id'] ?>">
            <button type="submit" name="cantidad" value="<?= $articulo['cantidad'] - 1 ?>"
                    aria-label="Quitar una unidad">&minus;</button>
            <b><?= $articulo['cantidad'] ?></b>
            <button type="submit" name="cantidad" value="<?= $articulo['cantidad'] + 1 ?>"
                    aria-label="Agregar una unidad"
                    <?= $articulo['cantidad'] >= MAX_POR_PRODUCTO ? 'disabled' : '' ?>>+</button>
          </form>
        </span>

        <span class="num"><b><?= colones($articulo['subtotal']) ?></b></span>

        <span>
          <form method="post">
            <?= campo_token() ?>
            <input type="hidden" name="accion" value="quitar">
            <input type="hidden" name="producto_id" value="<?= (int) $producto['producto_id'] ?>">
            <button class="quitar" type="submit" title="Quitar del carrito"
                    aria-label="Quitar <?= esc($producto['nombre']) ?>">&times;</button>
          </form>
        </span>
      </div>
    <?php endforeach; ?>
  </div>

  <aside class="tarjeta resumen">
    <h3>Resumen</h3>

    <div class="resumen-linea">
      <span>Subtotal</span>
      <span class="num"><?= colones($totales['subtotal']) ?></span>
    </div>
    <div class="resumen-linea suave">
      <span>IVA incluido (<?= (float) $restaurante['tasa_iva'] ?>%)</span>
      <span class="num"><?= colones($totales['iva']) ?></span>
    </div>

    <div class="resumen-linea total">
      <span>Total</span>
      <span class="num"><?= colones($totales['total']) ?></span>
    </div>

    <p class="nota">
      Si elegis <b>delivery</b>, en el siguiente paso se suman
      <?= colones($restaurante['costo_envio']) ?> de envio.
      El IVA ya viene incluido en los precios, no se cobra aparte.
    </p>

    <a class="boton boton-principal boton-bloque" href="confirmar.php">Continuar con el pedido</a>
    <a class="enlace-centro" href="index.php">Seguir comprando</a>
  </aside>

</div>

<?php endif; ?>
<?php pagina_fin(); ?>
