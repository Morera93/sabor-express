<?php
/* Ficha del pedido: ver el detalle, editarlo o registrar uno nuevo */

require 'configuracion.php';
require 'comunes/plantilla.php';
requiere_permiso('pedidos.ver');

function cargar_pedido(int $id): ?array
{
    $consulta = bd()->prepare(
        'SELECT p.*, c.nombre AS cliente_nombre, c.telefono AS cliente_telefono,
                c.correo AS cliente_correo
         FROM pedidos p
         LEFT JOIN clientes c ON c.cliente_id = p.cliente_id
         WHERE p.pedido_id = ? AND p.restaurante_id = ?'
    );
    $consulta->execute([$id, ID_RESTAURANTE]);
    return $consulta->fetch() ?: null;
}

function cargar_lineas(int $pedido_id): array
{
    $consulta = bd()->prepare('SELECT * FROM detalle_pedido WHERE pedido_id = ? ORDER BY detalle_pedido_id');
    $consulta->execute([$pedido_id]);
    return $consulta->fetchAll();
}

/* Productos disponibles para armar o ampliar un pedido */
$consulta = bd()->prepare(
    'SELECT p.producto_id, p.nombre, p.precio, c.nombre AS categoria
     FROM productos p
     JOIN categorias c ON c.categoria_id = p.categoria_id
     WHERE p.restaurante_id = ? AND p.disponible = 1
     ORDER BY c.orden, p.nombre'
);
$consulta->execute([ID_RESTAURANTE]);
$catalogo = $consulta->fetchAll();

$errores = [];
$id      = (int) ($_GET['id'] ?? 0);

/* Valores del formulario */
/* El pedido que registra el personal nace COBRADO: lo esta tomando alguien que
   tiene al cliente enfrente o al telefono y le cobra en el momento. El cajero
   solo desmarca la casilla en la excepcion, no en cada pedido. */
$datos = [
    'nombre'      => '',
    'telefono'    => '',
    'correo'      => '',
    'tipo'        => 'llevar',
    'pago'        => 'efectivo',
    'comprobante' => '',
    'direccion'   => '',
    'notas'       => '',
    'pagado'      => 1,
];

/* ---------- Guardar ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!token_valido()) {
        redirigir('admin_pedidos.php?aviso=expirado');
    }

    /* Esconder el boton de guardar no alcanza: el POST se puede mandar igual */
    requiere_permiso('pedidos.editar');

    $id     = (int) ($_POST['id'] ?? 0);
    $pedido = $id > 0 ? cargar_pedido($id) : null;

    if ($id > 0 && !$pedido) {
        redirigir('admin_pedidos.php?aviso=noexiste');
    }

    foreach (['nombre', 'telefono', 'correo', 'tipo', 'pago', 'comprobante', 'direccion', 'notas'] as $campo) {
        $datos[$campo] = trim((string) ($_POST[$campo] ?? ''));
    }
    $datos['pagado'] = isset($_POST['pagado']) ? 1 : 0;

    if (!in_array($datos['tipo'], TIPOS_PEDIDO, true)) { $datos['tipo'] = 'llevar'; }
    if (!in_array($datos['pago'], METODOS_PAGO, true)) { $datos['pago'] = 'efectivo'; }

    /* --- Datos del cliente (mismas reglas que en la tienda) --- */
    if ($datos['nombre'] === '') {
        $errores[] = 'El nombre del cliente es obligatorio.';
    } elseif (!nombre_valido($datos['nombre'])) {
        $errores[] = 'El nombre debe traer nombre y apellidos, solo con letras.';
    }

    $telefono = normalizar_telefono($datos['telefono']);
    if ($datos['telefono'] === '') {
        $errores[] = 'El telefono del cliente es obligatorio.';
    } elseif ($telefono === null) {
        $errores[] = 'El telefono debe tener 8 digitos y empezar entre 2 y 8.';
    } else {
        $datos['telefono'] = $telefono;
    }

    if ($datos['correo'] === '') {
        $errores[] = 'El correo del cliente es obligatorio.';
    } elseif (!correo_valido($datos['correo'])) {
        $errores[] = 'El correo no es valido.';
    } else {
        $datos['correo'] = mb_strtolower($datos['correo']);
    }

    if ($datos['tipo'] === 'delivery' && !direccion_valida($datos['direccion'])) {
        $errores[] = $datos['direccion'] === ''
            ? 'Para delivery la direccion de entrega es obligatoria.'
            : 'La direccion es muy corta (minimo 10 caracteres).';
    }
    if (mb_strlen($datos['notas']) > 255) {
        $errores[] = 'Las notas no pueden pasar de 255 caracteres.';
    }

    /* Aca el comprobante es opcional: el cajero cobra en efectivo o con
       datafono y no siempre hay una transferencia detras. Pero si lo escribe,
       tiene que ser un numero utilizable para cotejarlo con el banco. */
    if ($datos['comprobante'] !== '') {
        $comprobante = normalizar_comprobante($datos['comprobante']);
        if ($comprobante === null) {
            $errores[] = 'El comprobante debe tener entre 6 y 25 digitos.';
        } else {
            $datos['comprobante'] = $comprobante;
        }
    }

    /* --- Lineas del pedido --- */
    $precios_catalogo = array_column($catalogo, null, 'producto_id');

    /* Lineas que ya existen: se conserva su precio historico */
    $lineas_actuales = $id > 0 ? cargar_lineas($id) : [];
    $cantidades      = (array) ($_POST['cantidad'] ?? []);
    $lineas_finales  = [];   // [ ['detalle_id'|null, 'producto_id', 'nombre', 'precio', 'cantidad'] ]

    foreach ($lineas_actuales as $linea) {
        /* Un 0 explicito quita la linea; si el campo no vino en el formulario
           la cantidad se deja como estaba (nunca se borra por omision). */
        $cantidad = array_key_exists($linea['detalle_pedido_id'], $cantidades)
            ? (int) $cantidades[$linea['detalle_pedido_id']]
            : (int) $linea['cantidad'];

        if ($cantidad < 1) {
            continue;   // se quita del pedido
        }
        $lineas_finales[] = [
            'detalle_id'  => (int) $linea['detalle_pedido_id'],
            'producto_id' => $linea['producto_id'] !== null ? (int) $linea['producto_id'] : null,
            'nombre'      => $linea['nombre_producto'],
            'precio'      => (float) $linea['precio_unitario'],
            'cantidad'    => min($cantidad, 99),
        ];
    }

    /* Productos que se agregan (al crear se elige de la lista completa;
       al editar, del desplegable "agregar producto") */
    $agregados = (array) ($_POST['agregar'] ?? []);
    foreach ($agregados as $producto_id => $cantidad) {
        $producto_id = (int) $producto_id;
        $cantidad    = (int) $cantidad;

        if ($cantidad < 1 || !isset($precios_catalogo[$producto_id])) {
            continue;
        }
        $cantidad = min($cantidad, 99);
        $producto = $precios_catalogo[$producto_id];

        /* Si ese producto ya estaba en el pedido, se suma a su linea */
        $encontrado = false;
        foreach ($lineas_finales as &$linea) {
            if ($linea['producto_id'] === $producto_id) {
                $linea['cantidad'] = min($linea['cantidad'] + $cantidad, 99);
                $encontrado = true;
                break;
            }
        }
        unset($linea);

        if (!$encontrado) {
            $lineas_finales[] = [
                'detalle_id'  => null,
                'producto_id' => $producto_id,
                'nombre'      => $producto['nombre'],
                'precio'      => (float) $producto['precio'],
                'cantidad'    => $cantidad,
            ];
        }
    }

    if (!$lineas_finales) {
        $errores[] = 'El pedido debe llevar al menos un producto.';
    }

    /* --- Guardar --- */
    if (!$errores) {
        $subtotal = 0.0;
        foreach ($lineas_finales as $linea) {
            $subtotal += $linea['precio'] * $linea['cantidad'];
        }
        $totales = totales_pedido($subtotal, $datos['tipo']);
        $bd      = bd();

        try {
            $bd->beginTransaction();

            /* Cliente: se identifica por telefono. La funcion vive en
               configuracion.php porque la tienda hace exactamente lo mismo. */
            $cliente_id = cliente_por_telefono(
                $bd,
                $datos['nombre'],
                $datos['telefono'],
                $datos['correo']
            );

            $direccion = $datos['tipo'] === 'delivery' ? $datos['direccion'] : null;

            if ($pedido) {
                $bd->prepare(
                    'UPDATE pedidos
                     SET cliente_id = ?, tipo = ?, direccion_entrega = ?, subtotal = ?, iva = ?,
                         costo_envio = ?, total = ?, metodo_pago = ?, referencia_pago = ?,
                         pagado = ?, notas = ?
                     WHERE pedido_id = ? AND restaurante_id = ?'
                )->execute([
                    $cliente_id, $datos['tipo'], $direccion,
                    $totales['subtotal'], $totales['iva'], $totales['envio'], $totales['total'],
                    $datos['pago'], $datos['comprobante'] ?: null,
                    $datos['pagado'], $datos['notas'] ?: null,
                    $id, ID_RESTAURANTE,
                ]);

                /* Se borran las lineas que ya no estan */
                $conservados = array_filter(array_column($lineas_finales, 'detalle_id'));
                if ($conservados) {
                    $marcas = implode(',', array_fill(0, count($conservados), '?'));
                    $bd->prepare("DELETE FROM detalle_pedido WHERE pedido_id = ? AND detalle_pedido_id NOT IN ($marcas)")
                       ->execute([$id, ...$conservados]);
                } else {
                    $bd->prepare('DELETE FROM detalle_pedido WHERE pedido_id = ?')->execute([$id]);
                }

                $actualizar = $bd->prepare('UPDATE detalle_pedido SET cantidad = ?, subtotal = ? WHERE detalle_pedido_id = ? AND pedido_id = ?');
                $insertar   = $bd->prepare(
                    'INSERT INTO detalle_pedido (pedido_id, producto_id, nombre_producto, precio_unitario, cantidad, subtotal)
                     VALUES (?,?,?,?,?,?)'
                );

                foreach ($lineas_finales as $linea) {
                    $importe = $linea['precio'] * $linea['cantidad'];
                    if ($linea['detalle_id'] !== null) {
                        $actualizar->execute([$linea['cantidad'], $importe, $linea['detalle_id'], $id]);
                    } else {
                        $insertar->execute([
                            $id, $linea['producto_id'], $linea['nombre'],
                            $linea['precio'], $linea['cantidad'], $importe,
                        ]);
                    }
                }

                $bd->commit();
                registrar_movimiento('pedido', 'actualizacion', 'Se actualizo el pedido ' . $pedido['codigo']);
                redirigir('admin_pedido.php?id=' . $id . '&aviso=guardado');
            }

            /* Pedido nuevo */
            $codigo = codigo_pedido_libre($bd);

            $bd->prepare(
                'INSERT INTO pedidos
                 (restaurante_id, cliente_id, codigo, tipo, direccion_entrega, subtotal, iva,
                  costo_envio, total, metodo_pago, referencia_pago, pagado, notas, fecha_pedido)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                ID_RESTAURANTE, $cliente_id, $codigo, $datos['tipo'], $direccion,
                $totales['subtotal'], $totales['iva'], $totales['envio'], $totales['total'],
                $datos['pago'], $datos['comprobante'] ?: null,
                $datos['pagado'], $datos['notas'] ?: null, date('Y-m-d H:i:s'),
            ]);
            $nuevo_id = (int) $bd->lastInsertId();

            $insertar = $bd->prepare(
                'INSERT INTO detalle_pedido (pedido_id, producto_id, nombre_producto, precio_unitario, cantidad, subtotal)
                 VALUES (?,?,?,?,?,?)'
            );
            foreach ($lineas_finales as $linea) {
                $insertar->execute([
                    $nuevo_id, $linea['producto_id'], $linea['nombre'],
                    $linea['precio'], $linea['cantidad'], $linea['precio'] * $linea['cantidad'],
                ]);
            }

            $bd->commit();
            registrar_movimiento('pedido', 'creacion', 'Se registro el pedido ' . $codigo . ' desde el panel');
            redirigir('admin_pedido.php?id=' . $nuevo_id . '&aviso=creado');

        } catch (Throwable $ex) {
            deshacer($bd);
            $errores[] = 'No se pudo guardar el pedido. Revisa los datos e intentalo de nuevo.';
        }
    }
}

/* ---------- Cargar para mostrar ---------- */
$pedido = $id > 0 ? cargar_pedido($id) : null;
if ($id > 0 && !$pedido) {
    redirigir('admin_pedidos.php?aviso=noexiste');
}

$lineas = $pedido ? cargar_lineas($id) : [];

/* Si no venimos de un POST fallido, el formulario muestra lo que hay en la base */
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $pedido) {
    $datos = [
        'nombre'      => (string) $pedido['cliente_nombre'],
        'telefono'    => (string) $pedido['cliente_telefono'],
        'correo'      => (string) $pedido['cliente_correo'],
        'tipo'        => $pedido['tipo'],
        'pago'        => $pedido['metodo_pago'],
        'comprobante' => (string) $pedido['referencia_pago'],
        'direccion'   => (string) $pedido['direccion_entrega'],
        'notas'       => (string) $pedido['notas'],
        'pagado'      => (int) $pedido['pagado'],
    ];
}

pagina_inicio($pedido ? 'Pedido ' . $pedido['codigo'] : 'Registrar pedido', 'admin-pedidos');

$avisos = [
    'guardado' => 'Cambios guardados.',
    'creado'   => 'Pedido registrado.',
];
?>

<div class="titulo-fila">
  <h1 class="titulo"><?= $pedido ? 'Pedido ' . esc($pedido['codigo']) : 'Registrar pedido' ?></h1>
  <a class="boton" href="admin_pedidos.php">Volver a pedidos</a>
</div>

<?php if (isset($_GET['aviso'], $avisos[$_GET['aviso']])): ?>
  <div class="aviso ok"><?= esc($avisos[$_GET['aviso']]) ?></div>
<?php endif; ?>

<?php foreach ($errores as $error): ?>
  <div class="aviso error"><?= esc($error) ?></div>
<?php endforeach; ?>

<?php if ($pedido): ?>
  <div class="aviso info">
    Registrado el <?= esc(fecha_larga($pedido['fecha_pedido'])) ?>.
    Subtotal <?= colones($pedido['subtotal']) ?> &middot;
    IVA incluido <?= colones($pedido['iva']) ?> &middot;
    Envio <?= colones($pedido['costo_envio']) ?> &middot;
    <b>Total <?= colones($pedido['total']) ?></b>
  </div>
<?php endif; ?>

<form method="post" class="confirmar-diseno">
  <?= campo_token() ?>
  <input type="hidden" name="id" value="<?= (int) $id ?>">

  <div class="confirmar-columna">

    <div class="tarjeta seccion">
      <h3>Datos del cliente</h3>

      <label class="campo">Nombre y apellidos
        <input type="text" name="nombre" required minlength="5" maxlength="120"
               value="<?= esc($datos['nombre']) ?>" placeholder="Kevin Morera Rojas">
      </label>

      <div class="campos-2">
        <label class="campo">Telefono
          <input type="tel" name="telefono" required maxlength="20"
                 value="<?= esc($datos['telefono']) ?>" placeholder="8888-8888">
        </label>
        <label class="campo">Correo
          <input type="email" name="correo" required maxlength="160"
                 value="<?= esc($datos['correo']) ?>" placeholder="kevin@correo.com">
        </label>
      </div>
      <?php if ($pedido): ?>
        <p class="nota">Si cambias el telefono, el pedido queda asociado a otro cliente
           (o se crea uno nuevo si ese numero no existe).</p>
      <?php endif; ?>
    </div>

    <div class="tarjeta seccion">
      <h3>Entrega y pago</h3>

      <div class="campos-2">
        <label class="campo">Tipo de pedido
          <select name="tipo" id="campo-tipo">
            <option value="llevar"   <?= $datos['tipo'] === 'llevar'   ? 'selected' : '' ?>>Para llevar</option>
            <option value="delivery" <?= $datos['tipo'] === 'delivery' ? 'selected' : '' ?>>Delivery</option>
          </select>
        </label>
        <label class="campo">Metodo de pago
          <select name="pago">
            <?php foreach (METODOS_PAGO as $metodo): ?>
              <option value="<?= $metodo ?>" <?= $datos['pago'] === $metodo ? 'selected' : '' ?>>
                <?= esc(etiqueta_pago($metodo)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div id="caja-direccion" <?= $datos['tipo'] === 'delivery' ? '' : 'hidden' ?>>
        <label class="campo">Direccion de entrega
          <textarea name="direccion" rows="2" maxlength="255"
                    placeholder="Avenida 5, Calle 3, San Jose"><?= esc($datos['direccion']) ?></textarea>
        </label>
      </div>

      <label class="campo">Notas <small>(opcional)</small>
        <input type="text" name="notas" maxlength="255" value="<?= esc($datos['notas']) ?>"
               placeholder="Sin cebolla, por favor">
      </label>

      <label class="campo">Comprobante del SINPE <small>(si aplica)</small>
        <input type="text" name="comprobante" maxlength="30" inputmode="numeric"
               autocomplete="off" value="<?= esc($datos['comprobante']) ?>"
               placeholder="Numero de documento de la transferencia">
        <small class="ayuda">
          Lo llena el cliente cuando pide por la web. Aca sirve para cotejar el
          pago contra el banco antes de darlo por cobrado.
        </small>
      </label>

      <label class="casilla">
        <input type="checkbox" name="pagado" value="1" <?= $datos['pagado'] ? 'checked' : '' ?>>
        El pedido ya esta pagado
      </label>
    </div>

    <div class="tarjeta seccion">
      <h3><?= $pedido ? 'Productos del pedido' : 'Elegi los productos' ?></h3>

      <?php if ($pedido && $lineas): ?>
        <div class="tabla-scroll">
          <table class="tabla-admin">
            <thead>
              <tr><th>Producto</th><th>Precio unitario</th><th>Cantidad</th></tr>
            </thead>
            <tbody>
              <?php foreach ($lineas as $linea): ?>
                <tr>
                  <td><b><?= esc($linea['nombre_producto']) ?></b></td>
                  <td class="num"><?= colones($linea['precio_unitario']) ?></td>
                  <td>
                    <input class="entrada-cantidad" type="number" min="0" max="99"
                           name="cantidad[<?= (int) $linea['detalle_pedido_id'] ?>]"
                           value="<?= (int) $linea['cantidad'] ?>">
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p class="nota">Pone la cantidad en <b>0</b> para quitar un producto del pedido.
           El precio unitario queda como estaba el dia del pedido.</p>
      <?php endif; ?>

      <?php if (!$catalogo): ?>
        <div class="vacio">No hay productos disponibles. Agrega alguno en la seccion Productos.</div>
      <?php else: ?>
        <h4 class="subtitulo" style="margin-top:18px"><?= $pedido ? 'Agregar mas productos' : 'Catalogo' ?></h4>
        <div class="tabla-scroll">
          <table class="tabla-admin">
            <thead>
              <tr><th>Producto</th><th>Categoria</th><th>Precio</th><th>Cantidad</th></tr>
            </thead>
            <tbody>
              <?php foreach ($catalogo as $producto): ?>
                <tr>
                  <td><?= esc($producto['nombre']) ?></td>
                  <td class="suave"><?= esc($producto['categoria']) ?></td>
                  <td class="num"><?= colones($producto['precio']) ?></td>
                  <td>
                    <input class="entrada-cantidad" type="number" min="0" max="99"
                           name="agregar[<?= (int) $producto['producto_id'] ?>]" value="0">
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <aside class="tarjeta resumen">
    <h3>Guardar</h3>
    <p class="nota">
      Los totales se recalculan solos con los productos y el tipo de pedido.
      El IVA se desglosa del precio, no se suma aparte.
      <?php if ($pedido): ?>
        <br><br>Este pedido tiene <b><?= count($lineas) ?></b> lineas y su codigo
        (<?= esc($pedido['codigo']) ?>) no cambia.
      <?php endif; ?>
    </p>

    <?php if (puede('pedidos.editar')): ?>
      <button class="boton boton-principal boton-bloque" type="submit">
        <?= $pedido ? 'Guardar cambios' : 'Registrar pedido' ?>
      </button>
    <?php else: ?>
      <div class="aviso info" style="margin:12px 0 0">
        Tu cuenta puede consultar los pedidos pero no modificarlos.
      </div>
    <?php endif; ?>

    <?php if ($pedido): ?>
      <a class="boton boton-bloque" href="factura.php?id=<?= (int) $id ?>">Imprimir factura</a>
      <a class="enlace-centro" href="seguimiento.php?codigo=<?= urlencode($pedido['codigo']) ?>">
        Ver como lo ve el cliente
      </a>
    <?php endif; ?>
  </aside>
</form>

<script>
/* Muestra la direccion solo cuando el pedido es delivery */
(function () {
  var tipo = document.getElementById('campo-tipo');
  var caja = document.getElementById('caja-direccion');
  if (!tipo || !caja) { return; }

  function actualizar() {
    caja.hidden = tipo.value !== 'delivery';
    var campo = caja.querySelector('textarea');
    if (campo) { campo.required = !caja.hidden; }
  }

  tipo.addEventListener('change', actualizar);
  actualizar();
})();
</script>

<?php pagina_fin(); ?>
