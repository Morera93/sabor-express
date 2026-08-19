<?php
/* Seguimiento del pedido */

require 'configuracion.php';
require 'comunes/plantilla.php';

$codigo        = strtoupper(trim((string) ($_GET['codigo'] ?? '')));
$codigo_valido = $codigo === '' ? null : normalizar_codigo($codigo);
$formato_malo  = $codigo !== '' && $codigo_valido === null;
$telefono      = trim((string) ($_GET['telefono'] ?? ''));

$pedido = null;
$lineas = [];

/* Pedidos hechos desde este navegador (se guardan en la sesion) */
$mis_codigos = array_values(array_unique($_SESSION['mis_pedidos'] ?? []));

if ($codigo_valido !== null) {
    $consulta = bd()->prepare(
        'SELECT p.*, c.telefono AS cliente_telefono
         FROM pedidos p
         LEFT JOIN clientes c ON c.cliente_id = p.cliente_id
         WHERE p.codigo = ? AND p.restaurante_id = ?'
    );
    $consulta->execute([$codigo_valido, ID_RESTAURANTE]);
    $encontrado = $consulta->fetch() ?: null;

    /* El codigo son 4 digitos: solo 9000 combinaciones, que cualquiera puede
       recorrer en segundos y quedarse con la direccion de entrega y las notas
       de todos los pedidos. Para abrir uno que no salio de este navegador hay
       que dar ademas el telefono con el que se hizo.
       Si no coincide se responde lo mismo que si el codigo no existiera, para
       no confirmarle a nadie que ese pedido esta ahi. */
    if ($encontrado) {
        $es_mio      = in_array($codigo_valido, $mis_codigos, true);
        $normalizado = $telefono === '' ? null : normalizar_telefono($telefono);
        $coincide    = $normalizado !== null
                    && $normalizado === (string) $encontrado['cliente_telefono'];

        if ($es_mio || $coincide) {
            $pedido = $encontrado;
        }
    }
}

if ($pedido) {
    $consulta = bd()->prepare(
        'SELECT * FROM detalle_pedido WHERE pedido_id = ? ORDER BY detalle_pedido_id'
    );
    $consulta->execute([$pedido['pedido_id']]);
    $lineas = $consulta->fetchAll();
}

$historial = [];

if ($mis_codigos) {
    $marcas   = implode(',', array_fill(0, count($mis_codigos), '?'));
    $consulta = bd()->prepare(
        "SELECT * FROM pedidos
         WHERE codigo IN ($marcas) AND restaurante_id = ?
         ORDER BY fecha_pedido DESC"
    );
    $consulta->execute([...$mis_codigos, ID_RESTAURANTE]);
    $historial = $consulta->fetchAll();
}

/* Lineas de todos los pedidos del historial, en una sola consulta.
   Se traen de una vez para que "Ver detalle" abra y cierre en el momento,
   sin recargar la pagina. Queda [pedido_id => [linea, linea, ...]]. */
$lineas_historial = [];

if ($historial) {
    $ids      = array_column($historial, 'pedido_id');
    $marcas   = implode(',', array_fill(0, count($ids), '?'));
    $consulta = bd()->prepare(
        "SELECT * FROM detalle_pedido
         WHERE pedido_id IN ($marcas)
         ORDER BY detalle_pedido_id"
    );
    $consulta->execute($ids);

    foreach ($consulta->fetchAll() as $linea) {
        $lineas_historial[(int) $linea['pedido_id']][] = $linea;
    }
}

pagina_inicio('Mis pedidos', 'seguimiento');
?>

<h1 class="titulo">Seguimiento del pedido</h1>

<?php if (isset($_GET['nuevo']) && $pedido): ?>
  <div class="aviso ok">
    Pedido confirmado. Guarda tu codigo: <b><?= esc($pedido['codigo']) ?></b>
  </div>
<?php endif; ?>

<form class="tarjeta buscador" method="get">
  <label class="campo">Codigo del pedido
    <input type="text" name="codigo" required maxlength="7"
           pattern="[Ss][Ee]-[0-9]{4}" title="Formato SE-1234"
           value="<?= esc($codigo) ?>" placeholder="SE-1548">
  </label>
  <label class="campo">Telefono del pedido
    <input type="tel" name="telefono" maxlength="20" inputmode="tel"
           title="El telefono con el que se hizo el pedido"
           value="<?= esc($telefono) ?>" placeholder="8888-8888">
  </label>
  <button class="boton boton-principal" type="submit">Buscar</button>
  <small class="ayuda">El telefono solo hace falta si el pedido se hizo desde otro dispositivo.</small>
</form>

<?php if ($formato_malo): ?>
  <div class="aviso error">
    El codigo <b><?= esc($codigo) ?></b> no tiene el formato correcto.
    Debe ser SE- seguido de 4 numeros. Ejemplo: SE-1548
  </div>
<?php elseif ($codigo_valido !== null && !$pedido): ?>
  <div class="aviso error">
    No encontramos ningun pedido con el codigo <b><?= esc($codigo_valido) ?></b>.
    Si lo pediste desde otro dispositivo, escribi tambien el telefono con el
    que lo hiciste.
  </div>
<?php endif; ?>

<?php if ($pedido): ?>

  <div class="tarjeta pedido-detalle">

    <div class="pedido-cabecera">
      <div>
        <h2>Pedido <?= esc($pedido['codigo']) ?></h2>
        <div class="pedido-meta">
          <?= esc(fecha_larga($pedido['fecha_pedido'])) ?><br>
          <?= esc(etiqueta_tipo($pedido['tipo'])) ?> ·
          <?= esc(etiqueta_pago($pedido['metodo_pago'])) ?>
          <?php if ($pedido['referencia_pago']): ?>
            <br>Comprobante: <?= esc($pedido['referencia_pago']) ?>
            <?php if ((int) $pedido['pagado'] !== 1): ?>
              <br><b>Estamos verificando tu pago.</b>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($pedido['direccion_entrega']): ?>
            <br>Entrega: <?= esc($pedido['direccion_entrega']) ?>
          <?php endif; ?>
          <?php if ($pedido['notas']): ?>
            <br>Notas: <?= esc($pedido['notas']) ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <h3 class="subtitulo">Detalle</h3>

    <?php foreach ($lineas as $linea): ?>
      <div class="resumen-linea">
        <span><?= (int) $linea['cantidad'] ?> &times; <?= esc($linea['nombre_producto']) ?>
          <small class="suave">(<?= colones($linea['precio_unitario']) ?> c/u)</small>
        </span>
        <span class="num"><?= colones($linea['subtotal']) ?></span>
      </div>
    <?php endforeach; ?>

    <hr style="border:0;border-top:1px solid var(--linea-suave);margin:12px 0">

    <div class="resumen-linea">
      <span>Subtotal</span>
      <span class="num"><?= colones($pedido['subtotal']) ?></span>
    </div>
    <div class="resumen-linea suave">
      <span>IVA incluido</span>
      <span class="num"><?= colones($pedido['iva']) ?></span>
    </div>
    <?php if ((float) $pedido['costo_envio'] > 0): ?>
      <div class="resumen-linea">
        <span>Costo de envio</span>
        <span class="num"><?= colones($pedido['costo_envio']) ?></span>
      </div>
    <?php endif; ?>
    <div class="resumen-linea total">
      <span>Total</span>
      <span class="num"><?= colones($pedido['total']) ?></span>
    </div>

    <a class="boton boton-principal boton-bloque" href="factura.php?codigo=<?= urlencode($pedido['codigo']) ?>">
      Ver e imprimir la factura
    </a>
  </div>

<?php endif; ?>

<?php if ($historial): ?>
  <h3 class="subtitulo">Pedidos hechos en este navegador</h3>

  <?php foreach ($historial as $registro):
      $lineas_registro = $lineas_historial[(int) $registro['pedido_id']] ?? [];
      ?>
    <details class="tarjeta pedido-mini">
      <summary class="pedido-mini-cabecera">
        <div>
          <b>Pedido <?= esc($registro['codigo']) ?></b>
          <div class="pedido-meta">
            <?= esc(fecha_larga($registro['fecha_pedido'])) ?> ·
            <?= esc(etiqueta_tipo($registro['tipo'])) ?> ·
            Total: <b class="num"><?= colones($registro['total']) ?></b>
          </div>
        </div>
        <span class="boton boton-linea">
          <span class="texto-cerrado">Ver detalle</span>
          <span class="texto-abierto">Ocultar detalle</span>
        </span>
      </summary>

      <div class="pedido-mini-cuerpo">
        <?php if ($registro['direccion_entrega']): ?>
          <div class="pedido-meta">Entrega: <?= esc($registro['direccion_entrega']) ?></div>
        <?php endif; ?>
        <div class="pedido-meta">Pago: <?= esc(etiqueta_pago($registro['metodo_pago'])) ?></div>

        <?php if ($registro['notas']): ?>
          <div class="aviso info" style="margin:12px 0 4px">
            Notas para la cocina: <b><?= esc($registro['notas']) ?></b>
          </div>
        <?php endif; ?>

        <h3 class="subtitulo">Detalle</h3>

        <?php if (!$lineas_registro): ?>
          <div class="vacio">Este pedido no tiene lineas registradas.</div>
        <?php else: ?>
          <?php foreach ($lineas_registro as $linea): ?>
            <div class="resumen-linea">
              <span><?= (int) $linea['cantidad'] ?> &times; <?= esc($linea['nombre_producto']) ?>
                <small class="suave">(<?= colones($linea['precio_unitario']) ?> c/u)</small>
              </span>
              <span class="num"><?= colones($linea['subtotal']) ?></span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>

        <div class="resumen-linea suave">
          <span>IVA incluido</span>
          <span class="num"><?= colones($registro['iva']) ?></span>
        </div>
        <?php if ((float) $registro['costo_envio'] > 0): ?>
          <div class="resumen-linea">
            <span>Costo de envio</span>
            <span class="num"><?= colones($registro['costo_envio']) ?></span>
          </div>
        <?php endif; ?>
        <div class="resumen-linea total">
          <span>Total</span>
          <span class="num"><?= colones($registro['total']) ?></span>
        </div>
      </div>
    </details>
  <?php endforeach; ?>

<?php elseif (!$pedido): ?>
  <div class="vacio">
    Todavia no has hecho pedidos en este navegador.<br>
    <a class="boton boton-principal" style="margin-top:14px" href="menu.php">Ir al menu</a>
  </div>
<?php endif; ?>

<?php pagina_fin(); ?>
