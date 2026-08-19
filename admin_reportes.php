<?php
/* Reportes gerenciales. Cada reporte se puede ver en pantalla y bajar en
   Excel (.xlsx) o CSV. Las consultas y las columnas estan en
   comunes/reportes.php: aqui solo se filtra el periodo y se dibuja. */

require 'configuracion.php';
require 'comunes/plantilla.php';
require 'comunes/reportes.php';
require 'comunes/excel.php';
requiere_permiso('reportes.ver');

/* Cuantas filas se muestran en pantalla. La descarga siempre trae todo:
   en la pantalla solo estorban y el reporte de detalle puede ser larguisimo. */
const FILAS_EN_PANTALLA = 40;

/* ---------- Periodo ---------- */

/* Rangos rapidos: la profesora pidio poder ver el mes y el trimestre */
function rango_rapido(string $clave): ?array
{
    $hoy = date('Y-m-d');

    return match ($clave) {
        'hoy'       => [$hoy, $hoy],
        'semana'    => [date('Y-m-d', strtotime('monday this week')), $hoy],
        'mes'       => [date('Y-m-01'), $hoy],
        'trimestre' => [date('Y-m-01', strtotime('first day of -2 months')), $hoy],
        'anio'      => [date('Y-01-01'), $hoy],
        default     => null,
    };
}

$formato_fecha = '/^\d{4}-\d{2}-\d{2}$/';
$rango_activo  = (string) ($_GET['rango'] ?? '');

if ($predefinido = rango_rapido($rango_activo)) {
    [$desde, $hasta] = $predefinido;
} else {
    $rango_activo = '';
    $desde = trim((string) ($_GET['desde'] ?? ''));
    $hasta = trim((string) ($_GET['hasta'] ?? ''));

    if (!preg_match($formato_fecha, $desde)) { $desde = date('Y-m-01'); }
    if (!preg_match($formato_fecha, $hasta)) { $hasta = date('Y-m-d'); }
    if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
}

$enlace_rango = '&desde=' . urlencode($desde) . '&hasta=' . urlencode($hasta);
$catalogo     = catalogo_reportes();

/* ---------- Descargas (antes de imprimir nada) ---------- */

$descarga = (string) ($_GET['descargar'] ?? '');
$formato  = ($_GET['formato'] ?? 'excel') === 'csv' ? 'csv' : 'excel';

/* Libro completo: una hoja de resumen mas una hoja por reporte */
if ($descarga === 'todo') {
    $kpi       = indicadores_periodo($desde, $hasta);
    $comparado = indicadores_periodo(...periodo_anterior($desde, $hasta));

    $hojas = [hoja_resumen($desde, $hasta, $kpi, $comparado)];
    foreach (array_keys($catalogo) as $clave) {
        $hojas[] = hoja_excel(reporte($clave, $desde, $hasta));
    }

    descargar_excel(nombre_descarga('reportes_sabor_express', $desde, $hasta, 'xlsx'), $hojas);
}

if (isset($catalogo[$descarga])) {
    $datos = reporte($descarga, $desde, $hasta);

    if ($formato === 'csv') {
        descargar_csv(
            nombre_descarga($descarga, $desde, $hasta, 'csv'),
            array_column($datos['columnas'], 0),
            filas_para_csv($datos)
        );
    }

    descargar_excel(
        nombre_descarga($descarga, $desde, $hasta, 'xlsx'),
        [hoja_excel($datos)]
    );
}

/* ---------- Datos para la pantalla ---------- */

$kpi       = indicadores_periodo($desde, $hasta);
$comparado = indicadores_periodo(...periodo_anterior($desde, $hasta));

$variacion = (float) $comparado['total'] > 0
    ? round(((float) $kpi['total'] - (float) $comparado['total']) * 100 / (float) $comparado['total'], 1)
    : null;

/* Dibuja una celda segun el tipo de columna declarado en el catalogo */
function celda_reporte($valor, string $tipo): string
{
    return match ($tipo) {
        'dinero'     => '<td class="num">' . colones($valor) . '</td>',
        'entero'     => '<td class="num">' . number_format((float) $valor, 0, ',', '.') . '</td>',
        'porcentaje' => '<td class="num suave">' . number_format((float) $valor, 1, ',', '.') . ' %</td>',
        default      => '<td>' . esc($valor) . '</td>',
    };
}

pagina_inicio('Reportes', 'admin-reportes');
?>

<div class="titulo-fila">
  <h1 class="titulo">Reportes</h1>
  <a class="boton boton-principal" href="admin_reportes.php?descargar=todo<?= $enlace_rango ?>">
    Descargar todo en Excel
  </a>
</div>

<form class="tarjeta filtros-caja" method="get">
  <label class="campo">Desde
    <input type="date" name="desde" value="<?= esc($desde) ?>" required>
  </label>
  <label class="campo">Hasta
    <input type="date" name="hasta" value="<?= esc($hasta) ?>" required>
  </label>
  <div class="acciones-formulario">
    <button class="boton boton-principal" type="submit">Aplicar</button>
  </div>
</form>

<div class="filtros">
  <?php
  $rangos = [
      'hoy'       => 'Hoy',
      'semana'    => 'Esta semana',
      'mes'       => 'Este mes',
      'trimestre' => 'Ultimos 3 meses',
      'anio'      => 'Este ano',
  ];
  foreach ($rangos as $clave => $texto): ?>
    <a class="filtro <?= $rango_activo === $clave ? 'activo' : '' ?>"
       href="admin_reportes.php?rango=<?= $clave ?>"><?= esc($texto) ?></a>
  <?php endforeach; ?>
</div>

<div class="indicadores">
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= colones($kpi['total']) ?></div>
    <div class="indicador-texto">Ventas del periodo</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $kpi['pedidos'] ?></div>
    <div class="indicador-texto">Pedidos</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= colones($kpi['ticket']) ?></div>
    <div class="indicador-texto">Ticket promedio</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= colones($kpi['promedio_dia']) ?></div>
    <div class="indicador-texto">Promedio por dia</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $kpi['articulos'] ?></div>
    <div class="indicador-texto">Articulos vendidos</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $kpi['clientes'] ?></div>
    <div class="indicador-texto">Clientes distintos</div>
  </div>
</div>

<div class="aviso info">
  Periodo del <b><?= esc(date('d/m/Y', strtotime($desde))) ?></b>
  al <b><?= esc(date('d/m/Y', strtotime($hasta))) ?></b>
  &middot; IVA incluido <b><?= colones($kpi['iva']) ?></b>
  &middot; envios <b><?= colones($kpi['envios']) ?></b>
  &middot; cobrados <b><?= (int) $kpi['pagados'] ?> de <?= (int) $kpi['pedidos'] ?></b>.
  <?php if ($variacion !== null): ?>
    Contra el periodo anterior (<?= colones($comparado['total']) ?>):
    <b><?= ($variacion >= 0 ? '+' : '') . number_format($variacion, 1, ',', '.') ?> %</b>.
  <?php endif; ?>
</div>

<div class="tarjeta seccion">
  <h3>Ir a</h3>
  <div class="filtros" style="margin-bottom:0">
    <?php foreach ($catalogo as $clave => $definicion): ?>
      <a class="filtro" href="#<?= esc($clave) ?>"><?= esc($definicion['titulo']) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php foreach ($catalogo as $clave => $definicion):
    $datos    = reporte($clave, $desde, $hasta);
    $columnas = $datos['columnas'];
    $filas    = $datos['filas'];
    $visibles = array_slice($filas, 0, FILAS_EN_PANTALLA);
    ?>

  <div class="tarjeta seccion" id="<?= esc($clave) ?>">
    <div class="seccion-cabecera">
      <h3><?= esc($definicion['titulo']) ?></h3>
      <div class="acciones-descarga">
        <a class="boton boton-linea" href="admin_reportes.php?descargar=<?= esc($clave) ?>&formato=excel<?= $enlace_rango ?>">Excel</a>
        <a class="boton boton-linea" href="admin_reportes.php?descargar=<?= esc($clave) ?>&formato=csv<?= $enlace_rango ?>">CSV</a>
      </div>
    </div>

    <p class="nota" style="margin-top:0"><?= esc($definicion['descripcion']) ?></p>

    <?php if (!$filas): ?>
      <div class="vacio">No hay datos para este periodo.</div>
    <?php else: ?>
      <div class="tabla-scroll">
        <table class="tabla-admin">
          <thead>
            <tr>
              <?php foreach ($columnas as [$titulo, $tipo]): ?>
                <th><?= esc($titulo) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($visibles as $fila): ?>
              <tr>
                <?php foreach ($columnas as $i => [$titulo, $tipo]): ?>
                  <?= celda_reporte($fila[$i] ?? '', $tipo) ?>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if (count($filas) > FILAS_EN_PANTALLA): ?>
        <p class="nota">
          Se muestran las primeras <?= FILAS_EN_PANTALLA ?> de
          <b><?= count($filas) ?></b> filas. La descarga trae el reporte completo.
        </p>
      <?php endif; ?>
    <?php endif; ?>
  </div>

<?php endforeach; ?>

<p class="nota">
  Los montos son ingresos por ventas (los precios ya incluyen IVA). El sistema
  todavia no registra el costo de los productos, asi que la utilidad neta no se
  puede calcular: para eso habria que agregar el precio de compra en el menu.
</p>

<?php pagina_fin(); ?>
