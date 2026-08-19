<?php
/* Factura del pedido, lista para imprimir o guardar en PDF.

   Es una pagina aparte, sin barra lateral: lo unico que interesa es el
   comprobante. El boton "Imprimir" abre el cuadro del navegador, que es el
   que deja elegir impresora o "Guardar como PDF"; asi no hace falta ninguna
   libreria externa y funciona igual en cualquier XAMPP.

   Quien puede verla:
     - El personal con permiso sobre pedidos, cualquier factura.
     - El cliente, solo las de los pedidos hechos desde su propio navegador
       (los que quedaron guardados en su sesion). */

require 'configuracion.php';

$id     = (int) ($_GET['id'] ?? 0);
$codigo = normalizar_codigo((string) ($_GET['codigo'] ?? ''));

/* El personal entra por id desde el panel; el cliente, por codigo */
$personal = puede('pedidos.ver');

if ($id > 0) {
    $consulta = bd()->prepare(
        'SELECT p.*, c.nombre AS cliente, c.telefono AS cliente_telefono, c.correo AS cliente_correo
         FROM pedidos p LEFT JOIN clientes c ON c.cliente_id = p.cliente_id
         WHERE p.pedido_id = ? AND p.restaurante_id = ?'
    );
    $consulta->execute([$id, ID_RESTAURANTE]);
} elseif ($codigo !== null) {
    $consulta = bd()->prepare(
        'SELECT p.*, c.nombre AS cliente, c.telefono AS cliente_telefono, c.correo AS cliente_correo
         FROM pedidos p LEFT JOIN clientes c ON c.cliente_id = p.cliente_id
         WHERE p.codigo = ? AND p.restaurante_id = ?'
    );
    $consulta->execute([$codigo, ID_RESTAURANTE]);
} else {
    $consulta = null;
}

$pedido = $consulta ? ($consulta->fetch() ?: null) : null;

/* Un cliente solo puede imprimir lo suyo. Si no, se responde igual que si el
   pedido no existiera: no hay por que confirmarle a nadie que esta ahi. */
if ($pedido && !$personal
    && !in_array($pedido['codigo'], $_SESSION['mis_pedidos'] ?? [], true)) {
    $pedido = null;
}

if (!$pedido) {
    http_response_code(404);
}

$lineas = [];
if ($pedido) {
    $consulta = bd()->prepare('SELECT * FROM detalle_pedido WHERE pedido_id = ? ORDER BY detalle_pedido_id');
    $consulta->execute([$pedido['pedido_id']]);
    $lineas = $consulta->fetchAll();
}

$restaurante = restaurante();

/* Con ?imprimir=1 el cuadro de impresion se abre solo al cargar la pagina */
$abrir_solo = isset($_GET['imprimir']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $pedido ? 'Factura ' . esc($pedido['codigo']) : 'Factura' ?> · Sabor Express</title>
<link rel="icon" type="image/svg+xml" href="recursos/logo.svg">
<style>
/* Estilos propios: la factura no comparte estructura con el resto del sitio.
   Van aqui adentro para que la pagina sea autosuficiente al imprimirse. */
:root {
  --papel: #FFFFFF; --fondo: #F5F5F4; --linea-suave: #E0E0DC; --linea: #C6C6C1;
  --texto: #2E2E2B; --texto-suave: #74746E; --acento: #C2571B;
  --tipo: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: var(--tipo); background: var(--fondo); color: var(--texto); font-size: 14px; line-height: 1.5; padding: 26px 16px; }

.acciones { max-width: 720px; margin: 0 auto 16px; display: flex; gap: 9px; flex-wrap: wrap; align-items: center; }
.boton {
  display: inline-block; border: 1px solid var(--linea); border-radius: 4px;
  background: var(--papel); color: var(--texto); padding: 9px 16px;
  font: 600 13.5px var(--tipo); cursor: pointer; text-decoration: none;
}
.boton:hover { background: #ECECEA; }
.boton-principal { background: var(--acento); border-color: var(--acento); color: #FFFFFF; font-weight: 700; }
.boton-principal:hover { background: #A84813; border-color: #A84813; }
.pista { font-size: 12.5px; color: var(--texto-suave); flex-basis: 100%; }

.factura {
  max-width: 720px; margin: 0 auto; background: var(--papel);
  border: 1px solid var(--linea); border-radius: 6px; padding: 34px 38px;
}

.cabecera { display: flex; justify-content: space-between; gap: 20px; align-items: flex-start; padding-bottom: 18px; border-bottom: 2px solid var(--texto); }
.emisor { display: flex; gap: 12px; align-items: center; }
.emisor img { width: 46px; height: 46px; border-radius: 10px; display: block; }
.emisor h1 { font-size: 19px; font-weight: 700; letter-spacing: -.01em; }
.emisor p  { font-size: 12px; color: var(--texto-suave); }
.comprobante { text-align: right; }
.comprobante .tipo { font-size: 10.5px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: var(--texto-suave); }
.comprobante .codigo { font-size: 23px; font-weight: 700; letter-spacing: -.02em; color: var(--acento); }
.comprobante .fecha { font-size: 12px; color: var(--texto-suave); }

.datos { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; padding: 18px 0; border-bottom: 1px solid var(--linea-suave); }
.datos h2 { font-size: 10px; font-weight: 700; letter-spacing: .13em; text-transform: uppercase; color: var(--texto-suave); margin-bottom: 6px; }
.datos p { font-size: 13.5px; }
.datos .suave { color: var(--texto-suave); font-size: 12.5px; }

table { width: 100%; border-collapse: collapse; margin: 18px 0; }
th { text-align: left; font-size: 10px; font-weight: 700; letter-spacing: .11em; text-transform: uppercase; color: var(--texto-suave); padding: 0 0 8px; border-bottom: 1px solid var(--linea); }
td { padding: 9px 0; border-bottom: 1px solid var(--linea-suave); font-size: 13.5px; vertical-align: top; }
th.num, td.num { text-align: right; font-variant-numeric: tabular-nums; }

.totales { margin-left: auto; width: 100%; max-width: 290px; }
.totales div { display: flex; justify-content: space-between; padding: 5px 0; font-size: 13.5px; }
.totales .suave { color: var(--texto-suave); font-size: 12.5px; }
.totales .total { border-top: 2px solid var(--texto); margin-top: 6px; padding-top: 9px; font-size: 17px; font-weight: 700; }

.sello { margin-top: 22px; display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; }
.marca-estado { border: 1.5px solid var(--linea); border-radius: 4px; padding: 5px 13px; font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--texto-suave); }
.marca-estado.pagado { border-color: #2E6B1F; color: #2E6B1F; }

.pie-factura { margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--linea-suave); font-size: 11.5px; color: var(--texto-suave); text-align: center; }
.aviso-vacio { max-width: 720px; margin: 0 auto; background: var(--papel); border: 1px dashed var(--linea); border-radius: 6px; padding: 44px 24px; text-align: center; color: var(--texto-suave); }

@media (max-width: 620px) {
  .cabecera, .datos { grid-template-columns: 1fr; flex-direction: column; }
  .comprobante { text-align: left; }
  .factura { padding: 24px 20px; }
}

/* Al imprimir: fuera los botones y el fondo, y que la factura ocupe la hoja */
@media print {
  @page { size: A4 portrait; margin: 14mm; }
  body { background: #FFFFFF; padding: 0; font-size: 12px; }
  .sin-imprimir { display: none !important; }
  .factura { max-width: none; border: 0; border-radius: 0; padding: 0; }
  table { page-break-inside: auto; }
  tr { page-break-inside: avoid; }
}
</style>
</head>
<body>

<?php if (!$pedido): ?>

  <div class="acciones sin-imprimir">
    <a class="boton" href="menu.php">Volver al menu</a>
  </div>
  <div class="aviso-vacio">
    No encontramos esa factura.<br>
    Revisa el codigo, o abrila desde tu seguimiento de pedido.
  </div>

<?php else: ?>

  <div class="acciones sin-imprimir">
    <button class="boton boton-principal" type="button" onclick="window.print()">Imprimir</button>
    <a class="boton" href="<?= $personal ? 'admin_pedidos.php' : 'seguimiento.php?codigo=' . urlencode($pedido['codigo']) ?>">Volver</a>
    <p class="pista">
      En el cuadro de impresion podes elegir la impresora, o <b>Guardar como PDF</b>
      (en Windows aparece como <i>Microsoft Print to PDF</i>) si queres el archivo
      en vez del papel.
    </p>
  </div>

  <div class="factura">

    <div class="cabecera">
      <div class="emisor">
        <img src="recursos/logo.svg" alt="">
        <div>
          <h1><?= esc($restaurante['nombre'] ?? 'Sabor Express') ?></h1>
          <p><?= esc($restaurante['direccion'] ?? '') ?></p>
          <p>Tel. <?= esc($restaurante['telefono'] ?? '') ?></p>
        </div>
      </div>
      <div class="comprobante">
        <div class="tipo">Factura</div>
        <div class="codigo"><?= esc($pedido['codigo']) ?></div>
        <div class="fecha"><?= esc(fecha_larga($pedido['fecha_pedido'])) ?></div>
      </div>
    </div>

    <div class="datos">
      <div>
        <h2>Cliente</h2>
        <p><?= esc($pedido['cliente'] ?? 'Sin registrar') ?></p>
        <?php if ($pedido['cliente_telefono']): ?>
          <p class="suave"><?= esc($pedido['cliente_telefono']) ?></p>
        <?php endif; ?>
        <?php if ($pedido['cliente_correo']): ?>
          <p class="suave"><?= esc($pedido['cliente_correo']) ?></p>
        <?php endif; ?>
      </div>
      <div>
        <h2>Entrega y pago</h2>
        <p><?= esc(etiqueta_tipo($pedido['tipo'])) ?> &middot; <?= esc(etiqueta_pago($pedido['metodo_pago'])) ?></p>
        <?php if ($pedido['referencia_pago']): ?>
          <p class="suave">Comprobante: <?= esc($pedido['referencia_pago']) ?></p>
        <?php endif; ?>
        <?php if ($pedido['direccion_entrega']): ?>
          <p class="suave"><?= esc($pedido['direccion_entrega']) ?></p>
        <?php endif; ?>
        <?php if ($pedido['notas']): ?>
          <p class="suave">Notas: <?= esc($pedido['notas']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>Producto</th>
          <th class="num">Cant.</th>
          <th class="num">Precio</th>
          <th class="num">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($lineas as $linea): ?>
          <tr>
            <td><?= esc($linea['nombre_producto']) ?></td>
            <td class="num"><?= (int) $linea['cantidad'] ?></td>
            <td class="num"><?= colones($linea['precio_unitario']) ?></td>
            <td class="num"><?= colones($linea['subtotal']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="totales">
      <div><span>Subtotal</span><span class="num"><?= colones($pedido['subtotal']) ?></span></div>
      <div class="suave">
        <span>IVA incluido (<?= (float) ($restaurante['tasa_iva'] ?? 13) ?>%)</span>
        <span class="num"><?= colones($pedido['iva']) ?></span>
      </div>
      <?php if ((float) $pedido['costo_envio'] > 0): ?>
        <div><span>Costo de envio</span><span class="num"><?= colones($pedido['costo_envio']) ?></span></div>
      <?php endif; ?>
      <div class="total"><span>Total</span><span class="num"><?= colones($pedido['total']) ?></span></div>
    </div>

    <div class="sello">
      <span class="marca-estado <?= (int) $pedido['pagado'] === 1 ? 'pagado' : '' ?>">
        <?= esc(etiqueta_pagado($pedido['pagado'])) ?>
      </span>
      <span class="suave" style="font-size:11.5px">
        El IVA ya viene incluido en los precios del menu.
      </span>
    </div>

    <div class="pie-factura">
      Gracias por su compra &middot; <?= esc($restaurante['nombre'] ?? 'Sabor Express') ?><br>
      Documento generado el <?= esc(date('d/m/Y g:i A')) ?>
    </div>

  </div>

  <?php if ($abrir_solo): ?>
    <script>
      /* Con ?imprimir=1 el cuadro se abre solo. El navegador no permite
         imprimir sin mostrarlo: es una proteccion suya, no del sistema. */
      window.addEventListener('load', function () { window.print(); });
    </script>
  <?php endif; ?>

<?php endif; ?>

</body>
</html>
