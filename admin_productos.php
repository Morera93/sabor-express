<?php
/* Administracion de productos: alta, cambio, baja e imagen */

require 'configuracion.php';
require 'comunes/plantilla.php';
requiere_admin();

$errores = [];

/* Categorias disponibles para el desplegable */
$consulta = bd()->prepare('SELECT categoria_id, nombre FROM categorias WHERE restaurante_id = ? ORDER BY orden, nombre');
$consulta->execute([ID_RESTAURANTE]);
$categorias   = $consulta->fetchAll();
$ids_categoria = array_map('intval', array_column($categorias, 'categoria_id'));

/* Producto que se esta editando (si aplica) */
function buscar_producto(int $id): ?array
{
    $consulta = bd()->prepare('SELECT * FROM productos WHERE producto_id = ? AND restaurante_id = ?');
    $consulta->execute([$id, ID_RESTAURANTE]);
    return $consulta->fetch() ?: null;
}

/* ---------- Acciones ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!token_valido()) {
        redirigir('admin_productos.php?aviso=expirado');
    }

    $accion = $_POST['accion'] ?? '';

    /* ----- Baja ----- */
    if ($accion === 'eliminar') {
        $id       = (int) ($_POST['id'] ?? 0);
        $producto = buscar_producto($id);

        if (!$producto) {
            redirigir('admin_productos.php?aviso=noexiste');
        }

        /* El detalle del pedido guarda copia del nombre y del precio, y su
           producto_id queda en NULL: borrar no daña el historico de ventas. */
        bd()->prepare('DELETE FROM productos WHERE producto_id = ? AND restaurante_id = ?')
            ->execute([$id, ID_RESTAURANTE]);

        borrar_imagen_producto($producto['ruta_imagen']);
        registrar_movimiento('producto', 'eliminacion', 'Se elimino el producto "' . $producto['nombre'] . '"');

        redirigir('admin_productos.php?aviso=eliminado');
    }

    /* ----- Alta y cambio ----- */
    if ($accion === 'guardar') {
        $id           = (int) ($_POST['id'] ?? 0);
        $nombre       = trim((string) ($_POST['nombre'] ?? ''));
        $descripcion  = trim((string) ($_POST['descripcion'] ?? ''));
        $precio_texto = trim((string) ($_POST['precio'] ?? ''));
        $categoria_id = (int) ($_POST['categoria_id'] ?? 0);
        $disponible   = isset($_POST['disponible']) ? 1 : 0;
        $quitar_imagen = isset($_POST['quitar_imagen']);

        $producto = $id > 0 ? buscar_producto($id) : null;
        if ($id > 0 && !$producto) {
            redirigir('admin_productos.php?aviso=noexiste');
        }

        if ($nombre === '' || mb_strlen($nombre) > 120) {
            $errores[] = 'El nombre es obligatorio y no puede pasar de 120 caracteres.';
        }
        if (mb_strlen($descripcion) > 255) {
            $errores[] = 'La descripcion no puede pasar de 255 caracteres.';
        }
        if (!in_array($categoria_id, $ids_categoria, true)) {
            $errores[] = 'Elegi una categoria valida.';
        }
        if ($precio_texto === '' || !is_numeric(str_replace(',', '.', $precio_texto))) {
            $errores[] = 'El precio debe ser un numero. Ejemplo: 4500';
        } else {
            $precio = round((float) str_replace(',', '.', $precio_texto), 2);
            if ($precio < 0) {
                $errores[] = 'El precio no puede ser negativo.';
            } elseif ($precio > 99999999) {
                $errores[] = 'El precio es demasiado alto.';
            }
        }

        /* Imagen (opcional) */
        $ruta_imagen = $producto['ruta_imagen'] ?? null;
        $imagen_nueva = null;

        if (!$errores) {
            $error_imagen = null;
            $imagen_nueva = guardar_imagen_producto($_FILES['imagen'] ?? [], $nombre, $error_imagen);
            if ($error_imagen !== null) {
                $errores[] = $error_imagen;
            }
        }

        if (!$errores) {
            if ($imagen_nueva !== null) {
                borrar_imagen_producto($ruta_imagen);   // reemplaza la anterior
                $ruta_imagen = $imagen_nueva;
            } elseif ($quitar_imagen) {
                borrar_imagen_producto($ruta_imagen);
                $ruta_imagen = null;
            }

            if ($producto) {
                bd()->prepare(
                    'UPDATE productos
                     SET categoria_id = ?, nombre = ?, descripcion = ?, precio = ?,
                         ruta_imagen = ?, disponible = ?
                     WHERE producto_id = ? AND restaurante_id = ?'
                )->execute([
                    $categoria_id, $nombre, $descripcion ?: null, $precio,
                    $ruta_imagen, $disponible, $id, ID_RESTAURANTE,
                ]);

                registrar_movimiento('producto', 'actualizacion', 'Se actualizo el producto "' . $nombre . '"');
                redirigir('admin_productos.php?aviso=guardado');
            }

            bd()->prepare(
                'INSERT INTO productos
                 (restaurante_id, categoria_id, nombre, descripcion, precio, ruta_imagen, disponible)
                 VALUES (?,?,?,?,?,?,?)'
            )->execute([
                ID_RESTAURANTE, $categoria_id, $nombre, $descripcion ?: null,
                $precio, $ruta_imagen, $disponible,
            ]);

            registrar_movimiento('producto', 'creacion', 'Se agrego el producto "' . $nombre . '"');
            redirigir('admin_productos.php?aviso=creado');
        }

        /* Si hubo errores se vuelve a mostrar el formulario con lo escrito */
        $formulario = [
            'id'           => $id,
            'nombre'       => $nombre,
            'descripcion'  => $descripcion,
            'precio'       => $precio_texto,
            'categoria_id' => $categoria_id,
            'disponible'   => $disponible,
            'ruta_imagen'  => $ruta_imagen,
        ];
    }
}

/* ---------- Que se muestra ---------- */
$vista = $_GET['accion'] ?? 'lista';
$editando = null;

if (!isset($formulario)) {
    if ($vista === 'editar') {
        $editando = buscar_producto((int) ($_GET['id'] ?? 0));
        if (!$editando) {
            redirigir('admin_productos.php?aviso=noexiste');
        }
        $formulario = [
            'id'           => (int) $editando['producto_id'],
            'nombre'       => $editando['nombre'],
            'descripcion'  => (string) $editando['descripcion'],
            'precio'       => (string) (float) $editando['precio'],
            'categoria_id' => (int) $editando['categoria_id'],
            'disponible'   => (int) $editando['disponible'],
            'ruta_imagen'  => $editando['ruta_imagen'],
        ];
    } elseif ($vista === 'nuevo') {
        $formulario = [
            'id' => 0, 'nombre' => '', 'descripcion' => '', 'precio' => '',
            'categoria_id' => $ids_categoria[0] ?? 0, 'disponible' => 1, 'ruta_imagen' => null,
        ];
    }
}

$mostrar_formulario = isset($formulario);

/* Listado */
$consulta = bd()->prepare(
    'SELECT p.*, c.nombre AS categoria
     FROM productos p
     JOIN categorias c ON c.categoria_id = p.categoria_id
     WHERE p.restaurante_id = ?
     ORDER BY c.orden, p.nombre'
);
$consulta->execute([ID_RESTAURANTE]);
$productos = $consulta->fetchAll();

pagina_inicio('Productos', 'admin-productos');

$avisos = [
    'creado'    => ['ok',    'Producto agregado.'],
    'guardado'  => ['ok',    'Cambios guardados.'],
    'eliminado' => ['ok',    'Producto eliminado.'],
    'noexiste'  => ['error', 'Ese producto ya no existe.'],
    'expirado'  => ['error', 'La sesion expiro y no se guardo el cambio.'],
];
?>

<div class="titulo-fila">
  <h1 class="titulo">Productos</h1>
  <?php if (!$mostrar_formulario): ?>
    <a class="boton boton-principal" href="admin_productos.php?accion=nuevo">Agregar producto</a>
  <?php endif; ?>
</div>

<?php if (isset($_GET['aviso'], $avisos[$_GET['aviso']])):
    [$clase, $texto] = $avisos[$_GET['aviso']]; ?>
  <div class="aviso <?= $clase ?>"><?= esc($texto) ?></div>
<?php endif; ?>

<?php foreach ($errores as $error): ?>
  <div class="aviso error"><?= esc($error) ?></div>
<?php endforeach; ?>

<?php if ($mostrar_formulario): ?>

  <form class="tarjeta seccion" method="post" enctype="multipart/form-data">
    <?= campo_token() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= (int) $formulario['id'] ?>">

    <h3><?= $formulario['id'] > 0 ? 'Editar producto' : 'Nuevo producto' ?></h3>

    <div class="campos-2">
      <label class="campo">Nombre
        <input type="text" name="nombre" required maxlength="120"
               value="<?= esc($formulario['nombre']) ?>" placeholder="Pizza Hawaiana">
      </label>

      <label class="campo">Categoria
        <select name="categoria_id" required>
          <?php foreach ($categorias as $categoria): ?>
            <option value="<?= (int) $categoria['categoria_id'] ?>"
              <?= (int) $formulario['categoria_id'] === (int) $categoria['categoria_id'] ? 'selected' : '' ?>>
              <?= esc($categoria['nombre']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <label class="campo">Descripcion <small>(opcional)</small>
      <input type="text" name="descripcion" maxlength="255"
             value="<?= esc($formulario['descripcion']) ?>" placeholder="Mediana, jamon y pina">
    </label>

    <div class="campos-2">
      <label class="campo">Precio en colones
        <input type="number" name="precio" required min="0" step="1" inputmode="numeric"
               value="<?= esc($formulario['precio']) ?>" placeholder="7500">
        <small class="ayuda">El precio ya debe incluir el IVA.</small>
      </label>

      <label class="campo">Imagen <small>(opcional)</small>
        <input type="file" name="imagen" accept="image/jpeg,image/png,image/webp,image/gif">
        <small class="ayuda">JPG, PNG, WEBP o GIF. Maximo 3 MB.</small>
      </label>
    </div>

    <?php if ($formulario['ruta_imagen']): ?>
      <div class="imagen-actual">
        <?php marco_imagen(['ruta_imagen' => $formulario['ruta_imagen'], 'nombre' => $formulario['nombre']], 'miniatura'); ?>
        <div>
          <div class="suave" style="font-size:12px">Imagen actual: <?= esc(basename($formulario['ruta_imagen'])) ?></div>
          <label class="casilla">
            <input type="checkbox" name="quitar_imagen" value="1"> Quitar la imagen actual
          </label>
        </div>
      </div>
    <?php endif; ?>

    <label class="casilla">
      <input type="checkbox" name="disponible" value="1" <?= $formulario['disponible'] ? 'checked' : '' ?>>
      Disponible en el menu
    </label>

    <div class="acciones-formulario">
      <button class="boton boton-principal" type="submit">
        <?= $formulario['id'] > 0 ? 'Guardar cambios' : 'Agregar producto' ?>
      </button>
      <a class="boton" href="admin_productos.php">Cancelar</a>
    </div>
  </form>

<?php endif; ?>

<div class="tarjeta seccion">
  <h3>Menu completo (<?= count($productos) ?>)</h3>

  <?php if (!$productos): ?>
    <div class="vacio">No hay productos todavia.</div>
  <?php else: ?>
    <div class="tabla-scroll">
      <table class="tabla-admin">
        <thead>
          <tr><th>Imagen</th><th>Producto</th><th>Categoria</th><th>Precio</th><th>Estado</th><th>Acciones</th></tr>
        </thead>
        <tbody>
          <?php foreach ($productos as $producto): ?>
            <tr>
              <td><?php marco_imagen($producto, 'miniatura'); ?></td>
              <td>
                <b><?= esc($producto['nombre']) ?></b>
                <?php if ($producto['descripcion']): ?>
                  <div class="suave" style="font-size:11.5px"><?= esc($producto['descripcion']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= esc($producto['categoria']) ?></td>
              <td class="num"><b><?= colones($producto['precio']) ?></b></td>
              <td>
                <span class="marca-pago <?= $producto['disponible'] ? 'si' : '' ?>">
                  <?= $producto['disponible'] ? 'Disponible' : 'Oculto' ?>
                </span>
              </td>
              <td>
                <div class="fila-accion">
                  <a class="boton boton-linea" href="admin_productos.php?accion=editar&id=<?= (int) $producto['producto_id'] ?>">Editar</a>
                  <form method="post" onsubmit="return confirm('Eliminar &quot;<?= esc($producto['nombre']) ?>&quot;? Esta accion no se puede deshacer.')">
                    <?= campo_token() ?>
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="<?= (int) $producto['producto_id'] ?>">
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
