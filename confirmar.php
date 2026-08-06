<?php
/* Confirmacion del pedido */

require 'configuracion.php';
require 'comunes/plantilla.php';

/* El carrito se lee siempre desde la base de datos: los precios nunca
   llegan desde el navegador. articulos_carrito() ademas quita de la sesion
   lo que ya no existe o quedo no disponible. */
$cantidad_guardada = array_sum(carrito());
$articulos         = articulos_carrito();

if (!$articulos) {
    redirigir('carrito.php?vacio=1');
}

/* Si algo se cayo del carrito entre el paso anterior y este, hay que avisarlo
   antes de que el cliente vea un total distinto al que tenia. */
$hubo_cambios = $cantidad_guardada !== carrito_total_items();

$subtotal    = carrito_subtotal();
$restaurante = restaurante();
$errores     = [];

/* Valores del formulario (se conservan si la validacion falla) */
$datos = [
    'nombre'    => '',
    'telefono'  => '',
    'correo'    => '',
    'tipo'      => 'llevar',
    'pago'      => 'efectivo',
    'direccion' => '',
    'notas'     => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach (array_keys($datos) as $campo) {
        $datos[$campo] = trim((string) ($_POST[$campo] ?? ''));
    }

    if (!token_valido()) {
        $errores[] = 'La sesion expiro. Revisa los datos y confirma otra vez.';
    }

    if (!in_array($datos['tipo'], TIPOS_PEDIDO, true)) {
        $datos['tipo'] = 'llevar';
    }
    if (!in_array($datos['pago'], METODOS_PAGO, true)) {
        $datos['pago'] = 'efectivo';
    }

    /* Nombre: obligatorio, nombre y apellidos, solo letras */
    if ($datos['nombre'] === '') {
        $errores[] = 'El nombre es obligatorio.';
    } elseif (!nombre_valido($datos['nombre'])) {
        $errores[] = 'Escribi tu nombre y apellidos completos, solo con letras. '
                   . 'Ejemplo: Kevin Morera Rojas';
    }

    /* Telefono: obligatorio, 8 digitos de Costa Rica. Se guarda normalizado */
    if ($datos['telefono'] === '') {
        $errores[] = 'El telefono es obligatorio.';
    } else {
        $telefono = normalizar_telefono($datos['telefono']);
        if ($telefono === null) {
            $errores[] = 'El telefono debe tener 8 digitos y empezar entre 2 y 8. '
                       . 'Ejemplo: 8888-8888';
        } else {
            $datos['telefono'] = $telefono;
        }
    }

    /* Correo: obligatorio y con formato valido. Se guarda en minusculas */
    if ($datos['correo'] === '') {
        $errores[] = 'El correo es obligatorio.';
    } elseif (!correo_valido($datos['correo'])) {
        $errores[] = 'El correo no es valido. Ejemplo: kevin@correo.com';
    } else {
        $datos['correo'] = mb_strtolower($datos['correo']);
    }

    /* Direccion: obligatoria y con detalle suficiente si es delivery */
    if ($datos['tipo'] === 'delivery') {
        if ($datos['direccion'] === '') {
            $errores[] = 'Para delivery necesitamos la direccion de entrega.';
        } elseif (!direccion_valida($datos['direccion'])) {
            $errores[] = 'La direccion es muy corta. Inclui avenida, calle y alguna senal '
                       . '(minimo 10 caracteres).';
        }
    }

    /* Notas: opcionales, pero no pueden pasar del largo de la columna */
    if (mb_strlen($datos['notas']) > 255) {
        $errores[] = 'Las notas no pueden pasar de 255 caracteres.';
    }

    if ($hubo_cambios) {
        $errores[] = 'El carrito cambio porque algun producto dejo de estar disponible. Revisa el resumen antes de confirmar.';
    }

    if (!$errores) {
        $totales = totales_pedido($subtotal, $datos['tipo']);
        $ahora   = date('Y-m-d H:i:s');
        $bd      = bd();

        try {
            $bd->beginTransaction();

            /* Cliente: se identifica por telefono. Si ya pidio antes se actualiza. */
            $consulta = $bd->prepare(
                'SELECT cliente_id FROM clientes WHERE restaurante_id = ? AND telefono = ?'
            );
            $consulta->execute([ID_RESTAURANTE, $datos['telefono']]);
            $cliente = $consulta->fetch();

            if ($cliente) {
                $cliente_id = (int) $cliente['cliente_id'];
                $bd->prepare('UPDATE clientes SET nombre = ?, correo = ? WHERE cliente_id = ?')
                   ->execute([$datos['nombre'], $datos['correo'], $cliente_id]);
            } else {
                $bd->prepare(
                    'INSERT INTO clientes (restaurante_id, nombre, telefono, correo) VALUES (?,?,?,?)'
                )->execute([ID_RESTAURANTE, $datos['nombre'], $datos['telefono'], $datos['correo']]);
                $cliente_id = (int) $bd->lastInsertId();
            }

            /* Codigo corto y unico, tipo SE-1548 */
            $verificar = $bd->prepare('SELECT 1 FROM pedidos WHERE codigo = ?');
            do {
                $codigo = 'SE-' . random_int(1000, 9999);
                $verificar->execute([$codigo]);
            } while ($verificar->fetch());

            $bd->prepare(
                'INSERT INTO pedidos
                 (restaurante_id, cliente_id, codigo, tipo, direccion_entrega,
                  subtotal, iva, costo_envio, total, metodo_pago, pagado,
                  notas, fecha_pedido)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                ID_RESTAURANTE,
                $cliente_id,
                $codigo,
                $datos['tipo'],
                $datos['tipo'] === 'delivery' ? $datos['direccion'] : null,
                $totales['subtotal'],
                $totales['iva'],
                $totales['envio'],
                $totales['total'],
                $datos['pago'],
                0,
                $datos['notas'] ?: null,
                $ahora,
            ]);
            $pedido_id = (int) $bd->lastInsertId();

            /* Detalle con COPIA del nombre y del precio: si manana cambia el
               precio del producto, el historico del pedido no se altera. */
            $insertar_detalle = $bd->prepare(
                'INSERT INTO detalle_pedido
                 (pedido_id, producto_id, nombre_producto, precio_unitario, cantidad, subtotal)
                 VALUES (?,?,?,?,?,?)'
            );
            foreach ($articulos as $articulo) {
                $insertar_detalle->execute([
                    $pedido_id,
                    (int) $articulo['producto']['producto_id'],
                    $articulo['producto']['nombre'],
                    $articulo['producto']['precio'],
                    $articulo['cantidad'],
                    $articulo['subtotal'],
                ]);
            }

            $bd->commit();

            /* Se guarda el codigo en la sesion para "Mis pedidos" y se vacia el carrito */
            $_SESSION['mis_pedidos'][] = $codigo;
            $_SESSION['carrito']       = [];

            redirigir('seguimiento.php?codigo=' . urlencode($codigo) . '&nuevo=1');

        } catch (Throwable $ex) {
            deshacer($bd);
            $errores[] = 'No se pudo registrar el pedido. Intentalo de nuevo.';
        }
    }
}

/* Totales que se muestran en pantalla segun el tipo elegido */
$totales = totales_pedido($subtotal, $datos['tipo']);
$envio   = (float) $restaurante['costo_envio'];

pagina_inicio('Confirmar pedido', 'confirmar');
?>

<h1 class="titulo">Confirmacion del pedido</h1>

<?php if ($hubo_cambios): ?>
  <div class="aviso error">
    Algun producto de tu carrito dejo de estar disponible y se quito automaticamente.
    Revisa el resumen antes de confirmar.
  </div>
<?php endif; ?>

<?php foreach ($errores as $error): ?>
  <div class="aviso error"><?= esc($error) ?></div>
<?php endforeach; ?>

<form method="post" class="confirmar-diseno" id="formulario-pedido">
  <?= campo_token() ?>

  <div class="confirmar-columna">

    <div class="tarjeta seccion">
      <h3>Tipo de pedido</h3>

      <label class="opcion">
        <input type="radio" name="tipo" value="llevar" <?= $datos['tipo'] === 'llevar' ? 'checked' : '' ?>>
        <span>Para llevar <small>(sin costo de envio)</small></span>
      </label>

      <label class="opcion">
        <input type="radio" name="tipo" value="delivery" <?= $datos['tipo'] === 'delivery' ? 'checked' : '' ?>>
        <span>Delivery <small>(+<?= colones($envio) ?>)</small></span>
      </label>

      <div id="caja-direccion" <?= $datos['tipo'] === 'delivery' ? '' : 'hidden' ?>>
        <label class="campo">Direccion de entrega
          <textarea name="direccion" id="campo-direccion" rows="2"
                    minlength="10" maxlength="255" autocomplete="street-address"
                    placeholder="Avenida 5, Calle 3, San Jose. Casa portones negros."><?= esc($datos['direccion']) ?></textarea>
          <small class="ayuda">Avenida, calle y alguna senal para ubicarte.</small>
        </label>
      </div>
    </div>

    <div class="tarjeta seccion">
      <h3>Metodo de pago</h3>
      <label class="opcion">
        <input type="radio" name="pago" value="efectivo" <?= $datos['pago'] === 'efectivo' ? 'checked' : '' ?>>
        <span>Efectivo</span>
      </label>
      <label class="opcion">
        <input type="radio" name="pago" value="tarjeta" <?= $datos['pago'] === 'tarjeta' ? 'checked' : '' ?>>
        <span>Tarjeta de debito / credito</span>
      </label>
      <label class="opcion">
        <input type="radio" name="pago" value="sinpe" <?= $datos['pago'] === 'sinpe' ? 'checked' : '' ?>>
        <span>Sinpe Movil</span>
      </label>
      <p class="nota">El pago se registra como recibido cuando el pedido se entrega.</p>
    </div>

    <div class="tarjeta seccion">
      <h3>Tus datos</h3>

      <label class="campo">Nombre y apellidos
        <input type="text" name="nombre" required minlength="5" maxlength="120"
               autocomplete="name" spellcheck="false"
               title="Nombre y apellidos, solo letras. Ejemplo: Kevin Morera Rojas"
               value="<?= esc($datos['nombre']) ?>" placeholder="Kevin Morera Rojas">
        <small class="ayuda">Nombre y al menos un apellido, sin numeros.</small>
      </label>

      <div class="campos-2">
        <label class="campo">Telefono
          <input type="tel" name="telefono" required maxlength="20"
                 inputmode="tel" autocomplete="tel"
                 pattern="[0-9+()\s\-]{8,20}"
                 title="8 digitos de Costa Rica. Ejemplo: 8888-8888"
                 value="<?= esc($datos['telefono']) ?>" placeholder="8888-8888">
          <small class="ayuda">8 digitos, empieza entre 2 y 8.</small>
        </label>

        <label class="campo">Correo
          <input type="email" name="correo" required maxlength="160"
                 autocomplete="email" spellcheck="false"
                 title="Ejemplo: kevin@correo.com"
                 value="<?= esc($datos['correo']) ?>" placeholder="kevin@correo.com">
          <small class="ayuda">Ahi te enviamos la confirmacion.</small>
        </label>
      </div>

      <label class="campo">Notas para la cocina <small>(opcional)</small>
        <input type="text" name="notas" maxlength="255"
               value="<?= esc($datos['notas']) ?>" placeholder="Sin cebolla, por favor">
      </label>
    </div>
  </div>

  <aside class="tarjeta resumen">
    <h3>Tu pedido</h3>

    <?php foreach ($articulos as $articulo): ?>
      <div class="resumen-linea">
        <span><?= $articulo['cantidad'] ?> &times; <?= esc($articulo['producto']['nombre']) ?></span>
        <span class="num"><?= colones($articulo['subtotal']) ?></span>
      </div>
    <?php endforeach; ?>

    <hr>

    <div class="resumen-linea">
      <span>Subtotal</span>
      <span class="num"><?= colones($totales['subtotal']) ?></span>
    </div>
    <div class="resumen-linea suave">
      <span>IVA incluido (<?= (float) $restaurante['tasa_iva'] ?>%)</span>
      <span class="num"><?= colones($totales['iva']) ?></span>
    </div>
    <div class="resumen-linea" id="linea-envio" <?= $datos['tipo'] === 'delivery' ? '' : 'hidden' ?>>
      <span>Costo de envio</span>
      <span class="num"><?= colones($envio) ?></span>
    </div>

    <div class="resumen-linea total">
      <span>Total</span>
      <span class="num" id="total-pedido"><?= colones($totales['total']) ?></span>
    </div>

    <button class="boton boton-principal boton-bloque" type="submit">Confirmar pedido</button>
    <a class="enlace-centro" href="carrito.php">Volver al carrito</a>
  </aside>
</form>

<script>
/* Muestra la direccion y recalcula el total al cambiar el tipo de pedido.
   El calculo definitivo lo hace el servidor; esto es solo para la vista. */
(function () {
  var subtotal = <?= (float) $totales['subtotal'] ?>;
  var envio    = <?= $envio ?>;

  var caja      = document.getElementById('caja-direccion');
  var direccion = document.getElementById('campo-direccion');
  var lineaEnvio = document.getElementById('linea-envio');
  var totalTexto = document.getElementById('total-pedido');

  function colones(monto) {
    return '₡' + Math.round(monto).toLocaleString('es-CR').replace(/,/g, '.');
  }

  function actualizar() {
    var esDelivery = document.querySelector('input[name="tipo"]:checked').value === 'delivery';
    caja.hidden = !esDelivery;
    lineaEnvio.hidden = !esDelivery;
    direccion.required = esDelivery;
    totalTexto.textContent = colones(subtotal + (esDelivery ? envio : 0));
  }

  document.querySelectorAll('input[name="tipo"]').forEach(function (opcion) {
    opcion.addEventListener('change', actualizar);
  });

  actualizar();
})();
</script>

<?php pagina_fin(); ?>
