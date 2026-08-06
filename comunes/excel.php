<?php
/* =====================================================
   SABOR EXPRESS - Generador de archivos Excel (.xlsx)

   El .xlsx es un ZIP con varios XML adentro. Aqui se arma a mano
   para no depender de librerias externas (PhpSpreadsheet, Composer)
   ni de la extension "zip" de PHP, que en XAMPP viene desactivada.
   Solo se usan gzdeflate() y crc32(), que son parte del nucleo.

   Asi el proyecto se copia a cualquier XAMPP y las descargas funcionan
   sin instalar nada.

   Uso:
     descargar_excel('ventas.xlsx', [
       [
         'nombre'   => 'Ventas por dia',
         'columnas' => [['Dia', 'texto'], ['Pedidos', 'entero'], ['Total', 'dinero']],
         'filas'    => [['2026-08-01', 12, 31700], ...],
       ],
     ]);

   Tipos de columna: texto | entero | dinero | porcentaje
   ===================================================== */

/* Estilos definidos en xl/styles.xml (indice dentro de <cellXfs>) */
const XLSX_ESTILOS = [
    'texto'      => 0,
    'encabezado' => 1,
    'dinero'     => 2,
    'entero'     => 3,
    'porcentaje' => 4,
];

const XLSX_ANCHO_MIN = 10;
const XLSX_ANCHO_MAX = 42;

/* ---------- Utilidades ---------- */

/* 0 -> A, 1 -> B, 26 -> AA */
function xlsx_columna(int $indice): string
{
    $letras = '';
    for ($n = $indice + 1; $n > 0; $n = intdiv($n - 1, 26)) {
        $letras = chr(65 + (($n - 1) % 26)) . $letras;
    }
    return $letras;
}

/* Texto seguro para XML: sin caracteres de control y con las entidades escapadas */
function xlsx_texto($valor): string
{
    $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $valor);
    return htmlspecialchars($texto, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/* Excel no acepta : \ / ? * [ ] en el nombre de la hoja, ni mas de 31 caracteres */
function xlsx_nombre_hoja(string $nombre, array $usados): string
{
    $limpio = str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $nombre);
    $limpio = trim(mb_substr($limpio, 0, 31)) ?: 'Hoja';

    /* Si dos reportes quedan con el mismo nombre, se numeran */
    $final = $limpio;
    $numero = 2;
    while (in_array(mb_strtolower($final), $usados, true)) {
        $final = mb_substr($limpio, 0, 28) . ' ' . $numero++;
    }

    return $final;
}

/* ---------- Armado del ZIP (sin la extension zip) ---------- */

/* $archivos: [ruta dentro del zip => contenido] */
function xlsx_zip(array $archivos): string
{
    $momento = getdate();
    $hora_dos  = ($momento['hours'] << 11) | ($momento['minutes'] << 5) | intdiv($momento['seconds'], 2);
    $fecha_dos = (($momento['year'] - 1980) << 9) | ($momento['mon'] << 5) | $momento['mday'];

    $locales        = '';
    $directorio     = '';
    $desplazamiento = 0;

    foreach ($archivos as $ruta => $contenido) {
        $comprimido = gzdeflate($contenido, 9);
        $metodo     = 8;                       // deflate

        if ($comprimido === false) {           // sin zlib: se guarda sin comprimir
            $comprimido = $contenido;
            $metodo     = 0;
        }

        /* Los 26 bytes que comparten la cabecera local y la del directorio */
        $comun = pack(
            'vvvvvVVVvv',
            20, 0, $metodo, $hora_dos, $fecha_dos,
            crc32($contenido), strlen($comprimido), strlen($contenido),
            strlen($ruta), 0
        );

        $locales .= "PK\x03\x04" . $comun . $ruta . $comprimido;

        $directorio .= "PK\x01\x02" . pack('v', 20) . $comun
                     . pack('vvvVV', 0, 0, 0, 0, $desplazamiento) . $ruta;

        $desplazamiento += 4 + strlen($comun) + strlen($ruta) + strlen($comprimido);
    }

    $cantidad = count($archivos);

    return $locales . $directorio . "PK\x05\x06"
         . pack('vvvvVVv', 0, 0, $cantidad, $cantidad,
                strlen($directorio), strlen($locales), 0);
}

/* ---------- Partes fijas del libro ---------- */

function xlsx_estilos(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
      . '<numFmts count="3">'
        . '<numFmt numFmtId="164" formatCode="&quot;₡&quot;#,##0"/>'
        . '<numFmt numFmtId="165" formatCode="#,##0"/>'
        . '<numFmt numFmtId="166" formatCode="0.0&quot;%&quot;"/>'
      . '</numFmts>'
      . '<fonts count="2">'
        . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
      . '</fonts>'
      . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFC2571B"/><bgColor indexed="64"/></patternFill></fill>'
      . '</fills>'
      . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
      . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
      . '<cellXfs count="5">'
        . '<xf numFmtId="0"   fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0"   fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
      . '</cellXfs>'
      . '</styleSheet>';
}

/* Tipos que entran a la hoja como numero. Todo lo demas (texto, encabezado)
   entra como cadena: si se colara aqui, (float) lo convertiria en 0. */
const XLSX_TIPOS_NUMERICOS = ['dinero', 'entero', 'porcentaje'];

/* Una celda: los numeros van como numero (para que Excel pueda sumarlos)
   y el resto como texto en linea (asi no hace falta sharedStrings.xml). */
function xlsx_celda(string $referencia, $valor, string $tipo): string
{
    $estilo = XLSX_ESTILOS[$tipo] ?? XLSX_ESTILOS['texto'];

    if (!in_array($tipo, XLSX_TIPOS_NUMERICOS, true)) {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return '';                          // celda vacia: no se escribe
        }
        return '<c r="' . $referencia . '" s="' . $estilo . '" t="inlineStr">'
             . '<is><t xml:space="preserve">' . xlsx_texto($texto) . '</t></is></c>';
    }

    $numero = round((float) $valor, 2);

    return '<c r="' . $referencia . '" s="' . $estilo . '"><v>' . $numero . '</v></c>';
}

function xlsx_hoja(array $columnas, array $filas): string
{
    $ultima = xlsx_columna(count($columnas) - 1);

    /* Ancho de cada columna: el del encabezado o el del dato mas largo */
    $anchos = '';
    foreach ($columnas as $i => [$titulo, $tipo]) {
        $largo = mb_strlen((string) $titulo);
        foreach ($filas as $fila) {
            $largo = max($largo, mb_strlen((string) ($fila[$i] ?? '')));
        }
        $ancho = min(XLSX_ANCHO_MAX, max(XLSX_ANCHO_MIN, $largo + 3));
        $anchos .= '<col min="' . ($i + 1) . '" max="' . ($i + 1)
                 . '" width="' . $ancho . '" customWidth="1"/>';
    }

    /* Fila 1: encabezados */
    $cuerpo = '<row r="1" ht="20" customHeight="1">';
    foreach ($columnas as $i => [$titulo, $tipo]) {
        $cuerpo .= xlsx_celda(xlsx_columna($i) . '1', $titulo, 'encabezado')
                ?: '<c r="' . xlsx_columna($i) . '1" s="1"/>';
    }
    $cuerpo .= '</row>';

    /* Filas de datos */
    $numero_fila = 1;
    foreach ($filas as $fila) {
        $numero_fila++;
        $cuerpo .= '<row r="' . $numero_fila . '">';
        foreach ($columnas as $i => [$titulo, $tipo]) {
            $cuerpo .= xlsx_celda(xlsx_columna($i) . $numero_fila, $fila[$i] ?? '', $tipo);
        }
        $cuerpo .= '</row>';
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
      . '<dimension ref="A1:' . $ultima . $numero_fila . '"/>'
      /* La fila de encabezados queda congelada al hacer scroll */
      . '<sheetViews><sheetView workbookViewId="0">'
        . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
      . '</sheetView></sheetViews>'
      . '<sheetFormatPr defaultRowHeight="15"/>'
      . '<cols>' . $anchos . '</cols>'
      . '<sheetData>' . $cuerpo . '</sheetData>'
      /* Filtros automaticos: el gerente puede ordenar y filtrar en Excel */
      . '<autoFilter ref="A1:' . $ultima . $numero_fila . '"/>'
      . '</worksheet>';
}

/* ---------- Libro completo ---------- */

/* Devuelve el contenido binario del .xlsx. $hojas es una lista de:
   ['nombre' => string, 'columnas' => [[titulo, tipo], ...], 'filas' => [[...], ...]] */
function generar_excel(array $hojas): string
{
    if (!$hojas) {
        $hojas = [['nombre' => 'Sin datos', 'columnas' => [['Sin datos', 'texto']], 'filas' => []]];
    }

    $archivos    = [];
    $tipos       = '';
    $relaciones  = '';
    $lista_hojas = '';
    $usados      = [];

    foreach (array_values($hojas) as $indice => $hoja) {
        $numero = $indice + 1;
        $nombre = xlsx_nombre_hoja($hoja['nombre'] ?? "Hoja $numero", $usados);
        $usados[] = mb_strtolower($nombre);

        $archivos["xl/worksheets/sheet$numero.xml"] =
            xlsx_hoja($hoja['columnas'] ?? [], $hoja['filas'] ?? []);

        $tipos .= '<Override PartName="/xl/worksheets/sheet' . $numero . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';

        $relaciones .= '<Relationship Id="rId' . $numero . '" '
                     . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                     . 'Target="worksheets/sheet' . $numero . '.xml"/>';

        $lista_hojas .= '<sheet name="' . xlsx_texto($nombre) . '" sheetId="' . $numero
                      . '" r:id="rId' . $numero . '"/>';
    }

    $archivos['[Content_Types].xml'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
      . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
      . '<Default Extension="xml" ContentType="application/xml"/>'
      . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
      . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
      . $tipos
      . '</Types>';

    $archivos['_rels/.rels'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
      . '<Relationship Id="rIdLibro" '
      . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" '
      . 'Target="xl/workbook.xml"/>'
      . '</Relationships>';

    $archivos['xl/workbook.xml'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
      . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
      . '<sheets>' . $lista_hojas . '</sheets>'
      . '</workbook>';

    $archivos['xl/_rels/workbook.xml.rels'] =
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
      . $relaciones
      . '<Relationship Id="rIdEstilos" '
      . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" '
      . 'Target="styles.xml"/>'
      . '</Relationships>';

    $archivos['xl/styles.xml'] = xlsx_estilos();

    return xlsx_zip($archivos);
}

/* Manda el .xlsx al navegador y termina la ejecucion */
function descargar_excel(string $nombre_archivo, array $hojas): never
{
    $contenido = generar_excel($hojas);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
    header('Content-Length: ' . strlen($contenido));
    header('Cache-Control: no-store');

    echo $contenido;
    exit;
}
