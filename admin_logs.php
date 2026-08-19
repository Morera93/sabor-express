<?php
/* Logs del sistema: consulta, resumen, descarga y baja de la bitacora.

   La fuente es la tabla "movimientos", que ya llevaba el registro de lo que
   hace el personal (altas, cambios y bajas de pedidos y productos, con el
   usuario responsable y la fecha). Esta pantalla la deja consultar en serio:
   con filtros, un resumen del periodo, descarga en Excel o CSV, y la
   posibilidad de depurar registros viejos. */

require 'configuracion.php';
require 'comunes/plantilla.php';
require 'comunes/excel.php';
requiere_permiso('logs.ver');

const TOPE_LOGS = 100;   // filas en pantalla; la descarga las trae todas

/* Valores que acepta la tabla. Se validan contra estas listas para no dejar
   activo un filtro que la base no entiende. */
const ENTIDADES_LOG = ['pedido', 'producto', 'categoria'];
const ACCIONES_LOG  = ['creacion', 'actualizacion', 'eliminacion'];

/* Arma el WHERE a partir de un origen de datos ($_GET al listar, $_POST al
   depurar). Devuelve el fragmento SQL, sus parametros y los valores ya
   limpios para volver a pintarlos en el formulario.
   Que la construya una sola funcion es lo que garantiza que el resumen, el
   listado, la descarga y la purga miren exactamente el mismo conjunto. */
function filtro_logs(array $origen): array
{
    $fecha = '/^\d{4}-\d{2}-\d{2}$/';

    $valores = [
        'desde'    => preg_match($fecha, (string) ($origen['desde'] ?? '')) ? $origen['desde'] : '',
        'hasta'    => preg_match($fecha, (string) ($origen['hasta'] ?? '')) ? $origen['hasta'] : '',
        'entidad'  => in_array($origen['entidad'] ?? '', ENTIDADES_LOG, true) ? $origen['entidad'] : '',
        'accion'   => in_array($origen['accion']  ?? '', ACCIONES_LOG,  true) ? $origen['accion']  : '',
        'usuario'  => (int) ($origen['usuario'] ?? 0),
        'busqueda' => trim((string) ($origen['busqueda'] ?? '')),
    ];

    $donde      = ' WHERE m.restaurante_id = ?';
    $parametros = [ID_RESTAURANTE];

    if ($valores['desde'] !== '') {
        $donde .= ' AND DATE(m.fecha) >= ?';
        $parametros[] = $valores['desde'];
    }
    if ($valores['hasta'] !== '') {
        $donde .= ' AND DATE(m.fecha) <= ?';
        $parametros[] = $valores['hasta'];
    }
    if ($valores['entidad'] !== '') {
        $donde .= ' AND m.entidad = ?';
        $parametros[] = $valores['entidad'];
    }
    if ($valores['accion'] !== '') {
        $donde .= ' AND m.accion = ?';
        $parametros[] = $valores['accion'];
    }
    if ($valores['usuario'] > 0) {
        $donde .= ' AND m.usuario_id = ?';
        $parametros[] = $valores['usuario'];
    }
    if ($valores['busqueda'] !== '') {
        $donde .= ' AND m.descripcion LIKE ?';
        $parametros[] = '%' . $valores['busqueda'] . '%';
    }

    return [$donde, $parametros, $valores];
}

$origen = ' FROM movimientos m LEFT JOIN usuarios u ON u.usuario_id = m.usuario_id';
$orden  = ' ORDER BY m.fecha DESC, m.movimiento_id DESC';

/* ---------- Bajas (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!token_valido()) {
        redirigir('admin_logs.php?aviso=expirado');
    }

    /* Consultar los logs es una cosa; borrarlos, otra muy distinta.
       Esconder el boton no alcanza: el POST se puede mandar igual. */
    requiere_permiso('logs.depurar');

    $accion = $_POST['accion'] ?? '';
    $bd     = bd();

    /* Un registro suelto */
    if ($accion === 'eliminar') {
        $id = (int) ($_POST['id'] ?? 0);

        $consulta = $bd->prepare('SELECT movimiento_id FROM movimientos WHERE movimiento_id = ? AND restaurante_id = ?');
        $consulta->execute([$id, ID_RESTAURANTE]);

        if (!$consulta->fetch()) {
            redirigir('admin_logs.php?aviso=noexiste');
        }

        $bd->prepare('DELETE FROM movimientos WHERE movimiento_id = ? AND restaurante_id = ?')
           ->execute([$id, ID_RESTAURANTE]);

        redirigir('admin_logs.php?aviso=eliminado');
    }

    /* Todos los que cumplen el filtro que se ve en pantalla */
    if ($accion === 'purgar') {
        [$donde, $parametros] = filtro_logs($_POST);

        /* El DELETE no admite el JOIN con usuarios que arma filtro_logs, asi
           que se resuelve por los id que devuelve el SELECT. */
        $consulta = $bd->prepare('SELECT m.movimiento_id' . $origen . $donde);
        $consulta->execute($parametros);
        $ids = array_column($consulta->fetchAll(), 'movimiento_id');

        if (!$ids) {
            redirigir('admin_logs.php?aviso=nadaquepurgar');
        }

        try {
            $bd->beginTransaction();

            /* Por tandas, para no armar una consulta con miles de marcadores */
            foreach (array_chunk($ids, 500) as $tanda) {
                $marcas = implode(',', array_fill(0, count($tanda), '?'));
                $bd->prepare("DELETE FROM movimientos WHERE restaurante_id = ? AND movimiento_id IN ($marcas)")
                   ->execute([ID_RESTAURANTE, ...$tanda]);
            }

            $bd->commit();
        } catch (Throwable $ex) {
            deshacer($bd);
            redirigir('admin_logs.php?aviso=nosepudo');
        }

        redirigir('admin_logs.php?aviso=purgado&cuantos=' . count($ids));
    }

    redirigir('admin_logs.php');
}

/* ---------- Filtros de la vista ---------- */
[$donde, $parametros, $filtro] = filtro_logs($_GET);

/* Personal que aparece en la bitacora, para el desplegable */
$consulta = bd()->prepare(
    'SELECT DISTINCT u.usuario_id, u.nombre
     FROM movimientos m JOIN usuarios u ON u.usuario_id = m.usuario_id
     WHERE m.restaurante_id = ? ORDER BY u.nombre'
);
$consulta->execute([ID_RESTAURANTE]);
$usuarios = $consulta->fetchAll();

/* ---------- Resumen del periodo ---------- */
$consulta = bd()->prepare(
    'SELECT COUNT(*) AS registros,
            COUNT(DISTINCT m.usuario_id)   AS usuarios,
            COUNT(DISTINCT DATE(m.fecha))  AS dias,
            MIN(m.fecha) AS primero,
            MAX(m.fecha) AS ultimo,
            SUM(m.accion = "creacion")      AS altas,
            SUM(m.accion = "actualizacion") AS cambios,
            SUM(m.accion = "eliminacion")   AS bajas'
    . $origen . $donde
);
$consulta->execute($parametros);
$resumen = $consulta->fetch();

$total_registros = (int) $resumen['registros'];

/* Desglose por entidad y por usuario: el "reporte" de esta pantalla */
$consulta = bd()->prepare(
    'SELECT m.entidad,
            COUNT(*) AS registros,
            SUM(m.accion = "creacion")      AS altas,
            SUM(m.accion = "actualizacion") AS cambios,
            SUM(m.accion = "eliminacion")   AS bajas'
    . $origen . $donde . ' GROUP BY m.entidad ORDER BY registros DESC'
);
$consulta->execute($parametros);
$por_entidad = $consulta->fetchAll();

$consulta = bd()->prepare(
    'SELECT COALESCE(u.nombre, "Usuario eliminado") AS usuario,
            COUNT(*) AS registros,
            MAX(m.fecha) AS ultimo'
    . $origen . $donde . ' GROUP BY COALESCE(u.nombre, "Usuario eliminado") ORDER BY registros DESC'
);
$consulta->execute($parametros);
$por_usuario = $consulta->fetchAll();

/* ---------- Descargas (antes de imprimir nada) ---------- */
$descarga = (string) ($_GET['descargar'] ?? '');

if ($descarga === 'excel' || $descarga === 'csv') {
    $consulta = bd()->prepare(
        'SELECT m.fecha, m.entidad, m.accion, m.descripcion,
                COALESCE(u.nombre, "Usuario eliminado") AS usuario'
        . $origen . $donde . $orden
    );
    $consulta->execute($parametros);

    $columnas = [
        ['Fecha', 'texto'], ['Hora', 'texto'], ['Entidad', 'texto'],
        ['Accion', 'texto'], ['Que paso', 'texto'], ['Usuario', 'texto'],
    ];

    $filas = [];
    foreach ($consulta->fetchAll() as $fila) {
        $momento = strtotime($fila['fecha']);
        $filas[] = [
            date('d/m/Y', $momento),
            date('g:i A', $momento),
            ucfirst($fila['entidad']),
            etiqueta_accion($fila['accion']),
            $fila['descripcion'],
            $fila['usuario'],
        ];
    }

    $archivo = 'logs_sabor_express_' . date('Y-m-d');

    if ($descarga === 'csv') {
        descargar_csv($archivo . '.csv', array_column($columnas, 0), $filas);
    }

    /* Dos hojas: el resumen del periodo y el detalle completo */
    $hoja_resumen = [
        'nombre'   => 'Resumen',
        'columnas' => [['Indicador', 'texto'], ['Valor', 'texto']],
        'filas'    => [
            ['Generado',           date('d/m/Y g:i A')],
            ['Registros',          (string) $total_registros],
            ['Altas',              (string) (int) $resumen['altas']],
            ['Cambios',            (string) (int) $resumen['cambios']],
            ['Bajas',              (string) (int) $resumen['bajas']],
            ['Usuarios distintos', (string) (int) $resumen['usuarios']],
            ['Dias con actividad', (string) (int) $resumen['dias']],
            ['Primer registro',    $resumen['primero'] ? fecha_larga($resumen['primero']) : 'Sin datos'],
            ['Ultimo registro',    $resumen['ultimo']  ? fecha_larga($resumen['ultimo'])  : 'Sin datos'],
        ],
    ];

    descargar_excel($archivo . '.xlsx', [
        $hoja_resumen,
        ['nombre' => 'Logs', 'columnas' => $columnas, 'filas' => $filas],
    ]);
}

/* ---------- Listado de pantalla ---------- */
$consulta = bd()->prepare(
    'SELECT m.*, COALESCE(u.nombre, "Usuario eliminado") AS usuario'
    . $origen . $donde . $orden . ' LIMIT ' . TOPE_LOGS
);
$consulta->execute($parametros);
$logs = $consulta->fetchAll();

/* El filtro actual, para los enlaces de descarga y para el formulario de purga */
$filtro_activo = array_filter($filtro, static fn($valor) => $valor !== '' && $valor !== 0);
$enlace_filtro = $filtro_activo ? '&amp;' . http_build_query($filtro_activo, '', '&amp;') : '';
$hay_filtro    = (bool) $filtro_activo;

pagina_inicio('Logs del sistema', 'admin-logs');

$avisos = [
    'eliminado'     => ['ok',    'Registro eliminado de la bitacora.'],
    'purgado'       => ['ok',    'Se eliminaron ' . (int) ($_GET['cuantos'] ?? 0) . ' registros.'],
    'noexiste'      => ['error', 'Ese registro ya no existe.'],
    'expirado'      => ['error', 'La sesion expiro y no se aplico el cambio.'],
    'nosepudo'      => ['error', 'No se pudieron eliminar los registros. Intentalo de nuevo.'],
    'nadaquepurgar' => ['info',  'No hay registros que cumplan ese filtro.'],
];
?>

<div class="titulo-fila">
  <h1 class="titulo">Logs del sistema</h1>
  <div class="acciones-descarga">
    <a class="boton boton-linea" href="admin_logs.php?descargar=excel<?= $enlace_filtro ?>">Descargar Excel</a>
    <a class="boton boton-linea" href="admin_logs.php?descargar=csv<?= $enlace_filtro ?>">Descargar CSV</a>
  </div>
</div>

<?php if (isset($_GET['aviso'], $avisos[$_GET['aviso']])):
    [$clase, $texto] = $avisos[$_GET['aviso']]; ?>
  <div class="aviso <?= $clase ?>"><?= esc($texto) ?></div>
<?php endif; ?>

<div class="aviso info">
  Aca queda registrado lo que hace el personal en el sistema: cada alta, cambio
  o baja de pedidos y productos, con quien la hizo y cuando. Los registros los
  escribe el propio sistema; no se pueden editar, solo consultar o eliminar.
</div>

<form class="tarjeta filtros-caja" method="get">
  <label class="campo">Buscar en la descripcion
    <input type="text" name="busqueda" value="<?= esc($filtro['busqueda']) ?>" placeholder="Codigo, producto...">
  </label>
  <label class="campo">Entidad
    <select name="entidad">
      <option value="">Todas</option>
      <?php foreach (ENTIDADES_LOG as $entidad): ?>
        <option value="<?= $entidad ?>" <?= $filtro['entidad'] === $entidad ? 'selected' : '' ?>>
          <?= esc(ucfirst($entidad)) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="campo">Accion
    <select name="accion">
      <option value="">Todas</option>
      <?php foreach (ACCIONES_LOG as $accion): ?>
        <option value="<?= $accion ?>" <?= $filtro['accion'] === $accion ? 'selected' : '' ?>>
          <?= esc(etiqueta_accion($accion)) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="campo">Usuario
    <select name="usuario">
      <option value="">Todos</option>
      <?php foreach ($usuarios as $usuario): ?>
        <option value="<?= (int) $usuario['usuario_id'] ?>"
          <?= $filtro['usuario'] === (int) $usuario['usuario_id'] ? 'selected' : '' ?>>
          <?= esc($usuario['nombre']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="campo">Desde
    <input type="date" name="desde" value="<?= esc($filtro['desde']) ?>">
  </label>
  <label class="campo">Hasta
    <input type="date" name="hasta" value="<?= esc($filtro['hasta']) ?>">
  </label>
  <div class="acciones-formulario">
    <button class="boton boton-principal" type="submit">Filtrar</button>
    <a class="boton" href="admin_logs.php">Limpiar</a>
  </div>
</form>

<div class="indicadores">
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= $total_registros ?></div>
    <div class="indicador-texto">Registros</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $resumen['altas'] ?></div>
    <div class="indicador-texto">Altas</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $resumen['cambios'] ?></div>
    <div class="indicador-texto">Cambios</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $resumen['bajas'] ?></div>
    <div class="indicador-texto">Bajas</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $resumen['usuarios'] ?></div>
    <div class="indicador-texto">Usuarios distintos</div>
  </div>
  <div class="tarjeta indicador">
    <div class="indicador-numero num"><?= (int) $resumen['dias'] ?></div>
    <div class="indicador-texto">Dias con actividad</div>
  </div>
</div>

<?php if ($resumen['primero']): ?>
  <div class="aviso info">
    Del <b><?= esc(fecha_larga($resumen['primero'])) ?></b>
    al <b><?= esc(fecha_larga($resumen['ultimo'])) ?></b>.
  </div>
<?php endif; ?>

<div class="admin-columnas">

  <div class="tarjeta seccion">
    <h3>Por entidad</h3>
    <?php if (!$por_entidad): ?>
      <div class="vacio">Sin datos.</div>
    <?php else: ?>
      <div class="tabla-scroll">
        <table class="tabla-admin">
          <thead>
            <tr><th>Entidad</th><th>Registros</th><th>Altas</th><th>Cambios</th><th>Bajas</th></tr>
          </thead>
          <tbody>
            <?php foreach ($por_entidad as $fila): ?>
              <tr>
                <td><b><?= esc(ucfirst($fila['entidad'])) ?></b></td>
                <td class="num"><?= (int) $fila['registros'] ?></td>
                <td class="num"><?= (int) $fila['altas'] ?></td>
                <td class="num"><?= (int) $fila['cambios'] ?></td>
                <td class="num"><?= (int) $fila['bajas'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="tarjeta seccion">
    <h3>Por usuario</h3>
    <?php if (!$por_usuario): ?>
      <div class="vacio">Sin datos.</div>
    <?php else: ?>
      <div class="tabla-scroll">
        <table class="tabla-admin">
          <thead>
            <tr><th>Usuario</th><th>Registros</th><th>Ultimo movimiento</th></tr>
          </thead>
          <tbody>
            <?php foreach ($por_usuario as $fila): ?>
              <tr>
                <td><b><?= esc($fila['usuario']) ?></b></td>
                <td class="num"><?= (int) $fila['registros'] ?></td>
                <td class="suave"><?= esc(fecha_corta($fila['ultimo'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

</div>

<div class="tarjeta seccion">
  <div class="seccion-cabecera">
    <h3>Detalle</h3>
    <?php if ($total_registros > 0 && puede('logs.depurar')): ?>
      <form method="post" onsubmit="return confirm(<?= esc_js(
          'Se van a eliminar ' . $total_registros . ' registros de la bitacora'
          . ($hay_filtro ? ' que cumplen el filtro actual' : ' (TODOS)')
          . '. Esta accion no se puede deshacer. Continuar?'
      ) ?>)">
        <?= campo_token() ?>
        <input type="hidden" name="accion" value="purgar">
        <?php /* El filtro viaja con el formulario para que la purga borre
                 exactamente lo que se esta viendo, ni mas ni menos. */ ?>
        <?php foreach ($filtro as $campo => $valor): ?>
          <input type="hidden" name="<?= esc($campo) ?>" value="<?= esc($valor) ?>">
        <?php endforeach; ?>
        <button class="boton boton-linea boton-plano" type="submit">
          <?= $hay_filtro ? 'Eliminar los ' . $total_registros . ' del filtro' : 'Vaciar la bitacora' ?>
        </button>
      </form>
    <?php endif; ?>
  </div>

  <?php if (!$logs): ?>
    <div class="vacio">No hay registros que coincidan con el filtro.</div>
  <?php else: ?>
    <div class="tabla-scroll">
      <table class="tabla-admin">
        <thead>
          <tr>
            <th>Fecha</th><th>Accion</th><th>Entidad</th>
            <th>Que paso</th><th>Usuario</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $log): ?>
            <tr>
              <td class="suave"><?= esc(fecha_corta($log['fecha'])) ?></td>
              <td>
                <span class="movimiento-accion <?= esc($log['accion']) ?>">
                  <?= esc(etiqueta_accion($log['accion'])) ?>
                </span>
              </td>
              <td><?= esc(ucfirst($log['entidad'])) ?></td>
              <td><?= esc($log['descripcion']) ?></td>
              <td class="suave"><?= esc($log['usuario']) ?></td>
              <td>
                <?php if (puede('logs.depurar')): ?>
                <form method="post" onsubmit="return confirm('Eliminar este registro de la bitacora?')">
                  <?= campo_token() ?>
                  <input type="hidden" name="accion" value="eliminar">
                  <input type="hidden" name="id" value="<?= (int) $log['movimiento_id'] ?>">
                  <button class="boton boton-linea boton-plano" type="submit">Eliminar</button>
                </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($total_registros > count($logs)): ?>
      <p class="nota">
        Se muestran los <?= count($logs) ?> mas recientes de
        <b><?= $total_registros ?></b>. La descarga los trae todos.
      </p>
    <?php endif; ?>
  <?php endif; ?>
</div>

<p class="nota">
  La bitacora es el respaldo de lo que paso en el sistema: conviene descargarla
  antes de depurarla. Eliminar registros no deshace nada de lo que ya se hizo,
  solo borra la constancia.
</p>

<?php pagina_fin(); ?>
