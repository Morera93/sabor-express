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
    'nombre'      => '',
    'telefono'    => '',
    'correo'      => '',
    'tipo'        => 'llevar',
    'pago'        => 'sinpe',
    'comprobante' => '',
    'direccion'   => '',
    'notas'       => '',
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
    /* En la tienda el unico metodo es SINPE. Efectivo no aplica porque nadie
       esta cobrando del otro lado, y tarjeta necesita una pasarela que todavia
       no existe. Se fuerza aqui aunque el formulario ya lo limite: los campos
       del navegador se pueden manipular. */
    if (!in_array($datos['pago'], METODOS_PAGO_CLIENTE, true)) {
        $datos['pago'] = 'sinpe';
    }

    /* Comprobante del SINPE: sin el no se genera el pedido */
    if ($datos['comprobante'] === '') {
        $errores[] = 'Escribi el numero de comprobante del SINPE. '
                   . 'Sin ese dato no se puede generar el pedido.';
    } else {
        $comprobante = normalizar_comprobante($datos['comprobante']);
        if ($comprobante === null) {
            $errores[] = 'El comprobante del SINPE no parece valido: '
                       . 'tiene que tener entre 6 y 25 digitos.';
        } else {
            $datos['comprobante'] = $comprobante;
        }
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

            /* Cliente: se identifica por telefono. Si ya pidio antes se actualiza.
               Vive en configuracion.php porque el panel hace exactamente lo mismo. */
            $cliente_id = cliente_por_telefono(
                $bd,
                $datos['nombre'],
                $datos['telefono'],
                $datos['correo']
            );

            /* Codigo corto y libre, tipo SE-1548 */
            $codigo = codigo_pedido_libre($bd);

            $bd->prepare(
                'INSERT INTO pedidos
                 (restaurante_id, cliente_id, codigo, tipo, direccion_entrega,
                  subtotal, iva, costo_envio, total, metodo_pago, referencia_pago,
                  pagado, notas, fecha_pedido)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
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
                $datos['comprobante'],
                /* Nace SIN cobrar: el comprobante es lo que el cliente dice
                   haber pagado, no una prueba. Lo confirma el personal contra
                   el banco. Cuando exista la pasarela, ese paso lo hara ella. */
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

/* La confirmacion es el ultimo paso del carrito, asi que se deja iluminada esa
   opcion del menu. Antes se pasaba 'confirmar', que no existe entre las
   opciones de plantilla.php, y no se resaltaba ninguna. */
pagina_inicio('Confirmar pedido', 'carrito');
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
      <h3>Pago</h3>

      <label class="opcion">
        <input type="radio" name="pago" value="sinpe" checked>
        <span>Sinpe Movil <small>(unico metodo disponible en linea)</small></span>
      </label>

      <?php /* Tarjeta se muestra para que se entienda que esta prevista, pero
               no se puede elegir: falta la pasarela de pagos. */ ?>
      <label class="opcion desactivada">
        <input type="radio" disabled>
        <span>Tarjeta de debito / credito
          <small>Proximamente &mdash; requiere pasarela de pagos</small>
        </span>
      </label>

      <div class="caja-sinpe">
        <div class="sinpe-linea">
          <span>Transferi a</span>
          <b class="num"><?= esc(SINPE_NUMERO) ?></b>
        </div>
        <div class="sinpe-linea">
          <span>Monto exacto</span>
          <b class="num" id="monto-sinpe"><?= colones($totales['total']) ?></b>
        </div>
      </div>

      <label class="campo">Numero de comprobante del SINPE
        <input type="text" name="comprobante" required inputmode="numeric" maxlength="30"
               autocomplete="off" spellcheck="false"
               title="El numero de documento que devuelve la transferencia"
               value="<?= esc($datos['comprobante']) ?>" placeholder="Ej. 4471028355">
        <small class="ayuda">
          Es el numero de documento que te queda al hacer el SINPE.
          Sin ese dato no se genera el pedido.
        </small>
      </label>

      <p class="nota">
        Tu pedido queda registrado al instante. El personal verifica el
        comprobante contra el banco antes de prepararlo.
      </p>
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
  var montoSinpe = document.getElementById('monto-sinpe');

  function colones(monto) {
    return '₡' + Math.round(monto).toLocaleString('es-CR').replace(/,/g, '.');
  }

  function actualizar() {
    var esDelivery = document.querySelector('input[name="tipo"]:checked').value === 'delivery';
    caja.hidden = !esDelivery;
    lineaEnvio.hidden = !esDelivery;
    direccion.required = esDelivery;

    /* El monto a transferir tiene que seguir al total: si el cliente cambia a
       delivery despues de leerlo, transferiria de menos. */
    var total = colones(subtotal + (esDelivery ? envio : 0));
    totalTexto.textContent = total;
    if (montoSinpe) { montoSinpe.textContent = total; }
  }

  document.querySelectorAll('input[name="tipo"]').forEach(function (opcion) {
    opcion.addEventListener('change', actualizar);
  });

  actualizar();
})();
</script>

<?php pagina_fin(); ?>
