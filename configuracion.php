<?php
/* =====================================================
   SABOR EXPRESS - Configuracion y funciones comunes
   XAMPP por defecto: usuario root sin contrasena
   ===================================================== */

/* La hora de PHP y la de MySQL deben coincidir, si no el panel de
   administracion contaria mal los "pedidos de hoy". */
date_default_timezone_set('America/Costa_Rica');

/* En XAMPP conviene ver el detalle del error cuando la base no responde.
   En un servidor de verdad se pone en false: ahi el detalle solo le sirve
   a quien quiera averiguar como esta armada la base. */
define('MODO_DESARROLLO', true);

/* La cookie de sesion no la necesita ningun script del navegador (httponly)
   y no tiene por que viajar en peticiones que vengan de otro sitio (samesite).
   Hay que configurarla ANTES de session_start(). */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

define('BD_SERVIDOR', 'localhost');
define('BD_NOMBRE',   'sabor_express');
define('BD_USUARIO',  'root');
define('BD_CLAVE',    '');

define('ID_RESTAURANTE',    1);   // Sucursal que atiende el sitio
define('MAX_POR_PRODUCTO', 20);   // Tope de unidades por producto en el carrito

/* Opciones validas: una sola fuente de verdad para todo el sitio */
const TIPOS_PEDIDO = ['llevar', 'delivery'];
const METODOS_PAGO = ['efectivo', 'tarjeta', 'sinpe'];

/* Roles del personal, en el mismo orden que el ENUM de la tabla usuarios */
const ROLES = ['admin', 'cajero'];

/* Lo que puede elegir el CLIENTE en la tienda: solo SINPE.
   - Efectivo no aplica: nadie esta cobrando del otro lado de la pantalla.
   - Tarjeta necesita una pasarela de pagos, que todavia no existe. Se deja en
     METODOS_PAGO y en el ENUM de la base (hay pedidos viejos que la usan) pero
     no se ofrece: en el formulario aparece desactivada, como proximamente.
   El personal si puede usar los tres, porque cobra en el local. */
const METODOS_PAGO_CLIENTE = ['sinpe'];

/* Numero de SINPE Movil del restaurante, al que transfiere el cliente.
   Ficticio, igual que el resto de los datos de contacto del proyecto. */
const SINPE_NUMERO = '8712-4455';

/* Comprobante del SINPE: el numero de documento que devuelve la transferencia.
   Se aceptan espacios y guiones al escribirlo y se guarda solo con digitos.
   Devuelve el numero normalizado, o null si no es valido.

   Ojo con lo que este dato significa: es lo que el cliente DICE que pago. El
   sistema no puede comprobarlo, porque solo el banco sabe si la plata entro.
   Por eso el pedido nace sin cobrar y alguien del personal lo verifica. */
function normalizar_comprobante(string $comprobante): ?string
{
    $digitos = preg_replace('/\D+/', '', $comprobante);

    if (strlen($digitos) < 6 || strlen($digitos) > 25) {
        return null;
    }

    return $digitos;
}

/* ---------- Conexion a la base de datos ---------- */
function bd(): PDO
{
    static $conexion = null;

    if ($conexion === null) {
        try {
            $conexion = new PDO(
                'mysql:host=' . BD_SERVIDOR . ';dbname=' . BD_NOMBRE . ';charset=utf8mb4',
                BD_USUARIO,
                BD_CLAVE,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $ex) {
            http_response_code(500);
            exit('<!DOCTYPE html><meta charset="UTF-8">
                  <div style="font:15px system-ui;max-width:560px;margin:60px auto;padding:24px;border:1px solid #ccc">
                    <h2 style="margin:0 0 10px">No hay conexion a la base de datos</h2>
                    <p>Revisa que <b>MySQL</b> este corriendo en el panel de XAMPP y que
                       hayas importado <b>base_datos.sql</b> desde phpMyAdmin.</p>
                    ' . (MODO_DESARROLLO
                        ? '<p style="color:#666;font-size:13px">Detalle: '
                          . htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
                        : '') . '
                  </div>');
        }
    }

    return $conexion;
}

/* Deshace la transaccion en curso sin arriesgar un error fatal.
   Si MySQL se cayo en medio del pedido, rollBack() tambien falla (error 2006:
   "el servidor se ha desconectado") y esa segunda excepcion, lanzada ya dentro
   del catch, tumbaba la pagina con un error fatal en vez de mostrarle al
   cliente el aviso normal. Se ignora a proposito: al perderse la conexion
   MySQL revierte solo lo que no llego a confirmarse, asi que no queda nada
   a medias en la base. */
function deshacer(PDO $bd): void
{
    try {
        if ($bd->inTransaction()) {
            $bd->rollBack();
        }
    } catch (Throwable $ignorado) {
        /* Sin conexion no hay nada que deshacer desde aqui */
    }
}

/* ---------- Utilidades de presentacion ---------- */

/* Escapar salida HTML */
function esc($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/* Escapar texto que va DENTRO de JavaScript, por ejemplo en un confirm().
   esc() no sirve ahi: convierte la comilla en &#039;, pero el navegador
   decodifica esa entidad ANTES de que JavaScript lea el codigo, asi que un
   producto llamado "Pollo a lo O'Brien" rompia el confirm() y el formulario
   terminaba enviandose sin preguntar nada.
   json_encode devuelve el texto ya entrecomillado y con todo escapado. */
function esc_js($texto): string
{
    return htmlspecialchars(
        json_encode((string) $texto, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT),
        ENT_QUOTES,
        'UTF-8'
    );
}

/* Formato de colones: 4500 -> 4.500 */
function colones($monto): string
{
    return '₡' . number_format((float) $monto, 0, ',', '.');
}

/* Fecha legible: 2026-07-28 19:05:00 -> 28/07/2026 - 7:05 PM */
function fecha_larga($fecha): string
{
    return date('d/m/Y - g:i A', strtotime((string) $fecha));
}

function fecha_corta($fecha): string
{
    return date('d/m g:i A', strtotime((string) $fecha));
}

/* ---------- Etiquetas legibles ---------- */

function etiqueta_tipo($tipo): string
{
    return $tipo === 'delivery' ? 'Delivery' : 'Para llevar';
}

function etiqueta_pago($metodo): string
{
    $mapa = [
        'efectivo' => 'Efectivo',
        'tarjeta'  => 'Tarjeta de debito / credito',
        'sinpe'    => 'Sinpe Movil',
    ];
    return $mapa[$metodo] ?? (string) $metodo;
}

function etiqueta_rol($rol): string
{
    return $rol === 'admin' ? 'Administrador' : 'Cajero';
}

function etiqueta_pagado($pagado): string
{
    return (int) $pagado === 1 ? 'Pagado' : 'Pendiente';
}

/* ---------- Validacion de los datos del cliente ----------
   Todas estas funciones validan en el servidor. Los atributos del formulario
   (required, pattern, maxlength) son solo una ayuda para el usuario: nunca
   se confia en ellos porque se pueden saltar desde el navegador. */

/* Nombre completo: nombre y al menos un apellido, solo letras.
   Se aceptan tildes, ñ, apostrofes y guiones (Ma. Jose, O'Brien, Jimenez-Mora). */
function nombre_valido(string $nombre): bool
{
    $largo = mb_strlen($nombre);
    if ($largo < 5 || $largo > 120) {
        return false;
    }

    /* Ni numeros ni simbolos raros */
    if (!preg_match("/^[\p{L}][\p{L}'’.\- ]*[\p{L}.]$/u", $nombre)) {
        return false;
    }

    /* Al menos dos palabras (nombre + apellido), cada una de 2 letras o mas */
    $partes = preg_split('/\s+/u', $nombre);
    if (count($partes) < 2) {
        return false;
    }
    foreach ($partes as $parte) {
        if (mb_strlen($parte) < 2) {
            return false;
        }
    }

    return true;
}

/* Telefono de Costa Rica: 8 digitos que empiezan en 2-8.
   Acepta 88888888, 8888-8888, 8888 8888 y el prefijo +506.
   Devuelve el numero normalizado a 8888-8888, o null si no es valido.
   Normalizar importa: clientes tiene UNIQUE(restaurante_id, telefono), asi
   que sin esto el mismo cliente se duplicaria por escribir el guion o no. */
function normalizar_telefono(string $telefono): ?string
{
    $digitos = preg_replace('/\D+/', '', $telefono);

    /* Quitar el codigo de pais si viene */
    if (strlen($digitos) === 11 && str_starts_with($digitos, '506')) {
        $digitos = substr($digitos, 3);
    }

    if (!preg_match('/^[2-8]\d{7}$/', $digitos)) {
        return null;
    }

    return substr($digitos, 0, 4) . '-' . substr($digitos, 4);
}

/* Correo: formato valido y con un dominio real (algo.algo) */
function correo_valido(string $correo): bool
{
    if (mb_strlen($correo) > 160) {
        return false;
    }
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    /* FILTER_VALIDATE_EMAIL da por bueno "kevin@correo": se exige el punto
       y una extension de al menos dos letras. */
    $dominio = substr(strrchr($correo, '@') ?: '', 1);

    return (bool) preg_match('/^[\w-]+(\.[\w-]+)*\.[a-z]{2,}$/i', $dominio);
}

/* Direccion de entrega: lo bastante larga para que el repartidor la ubique */
function direccion_valida(string $direccion): bool
{
    $largo = mb_strlen($direccion);
    return $largo >= 10 && $largo <= 255;
}

/* Codigo de pedido: SE-1234 */
function normalizar_codigo(string $codigo): ?string
{
    $codigo = strtoupper(trim($codigo));
    return preg_match('/^SE-\d{4}$/', $codigo) ? $codigo : null;
}

/* ---------- Datos del restaurante ---------- */
function restaurante(): array
{
    static $datos = null;

    if ($datos === null) {
        $consulta = bd()->prepare('SELECT * FROM restaurantes WHERE restaurante_id = ?');
        $consulta->execute([ID_RESTAURANTE]);
        $datos = $consulta->fetch() ?: [];
    }

    return $datos;
}

/* ---------- Carrito (en sesion: [producto_id => cantidad]) ---------- */

function carrito(): array
{
    return $_SESSION['carrito'] ?? [];
}

/* Lee el carrito contra la base de datos y de paso limpia de la sesion los
   productos borrados o marcados como no disponibles. Es la unica funcion que
   arma el carrito, para que el carrito y la confirmacion nunca den totales
   distintos. Devuelve: [ ['producto'=>[], 'cantidad'=>int, 'subtotal'=>float], ... ] */
function articulos_carrito(): array
{
    static $articulos = null;

    if ($articulos !== null) {
        return $articulos;
    }

    $guardado = carrito();
    if (!$guardado) {
        return $articulos = [];
    }

    $ids     = array_map('intval', array_keys($guardado));
    $marcas  = implode(',', array_fill(0, count($ids), '?'));
    $consulta = bd()->prepare(
        "SELECT p.*, c.nombre AS categoria
         FROM productos p
         JOIN categorias c ON c.categoria_id = p.categoria_id
         WHERE p.producto_id IN ($marcas) AND p.restaurante_id = ? AND p.disponible = 1
         ORDER BY c.orden, p.nombre"
    );
    $consulta->execute([...$ids, ID_RESTAURANTE]);

    $articulos = [];
    $vigentes  = [];

    foreach ($consulta->fetchAll() as $producto) {
        $id       = (int) $producto['producto_id'];
        $cantidad = min((int) $guardado[$id], MAX_POR_PRODUCTO);
        if ($cantidad < 1) {
            continue;
        }
        $vigentes[$id] = $cantidad;
        $articulos[]   = [
            'producto' => $producto,
            'cantidad' => $cantidad,
            'subtotal' => (float) $producto['precio'] * $cantidad,
        ];
    }

    /* Podar lo que ya no existe o no esta disponible */
    if ($vigentes != $guardado) {
        $_SESSION['carrito'] = $vigentes;
    }

    return $articulos;
}

function carrito_subtotal(): float
{
    return array_sum(array_column(articulos_carrito(), 'subtotal'));
}

function carrito_total_items(): int
{
    return (int) array_sum(array_column(articulos_carrito(), 'cantidad'));
}

/* ---------- Calculo de totales (misma formula en todas las pantallas) ---------- */
/* Los precios YA incluyen IVA: el impuesto se desglosa, nunca se suma aparte. */
function totales_pedido(float $subtotal, string $tipo): array
{
    $restaurante = restaurante();
    $envio       = $tipo === 'delivery' ? (float) $restaurante['costo_envio'] : 0.0;
    $tasa        = (float) $restaurante['tasa_iva'];

    return [
        'subtotal' => round($subtotal, 2),
        'iva'      => round($subtotal * $tasa / (100 + $tasa), 2),
        'envio'    => $envio,
        'total'    => round($subtotal + $envio, 2),
    ];
}

/* ---------- Imagenes de productos ---------- */
/* Si el archivo de la foto todavia no esta subido, el espacio queda en blanco. */
function imagen_producto($ruta): ?string
{
    $ruta = trim((string) $ruta);
    if ($ruta === '') {
        return null;
    }
    return is_file(__DIR__ . '/' . $ruta) ? $ruta : null;
}

/* ---------- Sesion del personal ---------- */

function usuario_actual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

/* ---------- Permisos por rol ----------
   En vez de preguntar en cada pantalla "sos admin?", se pregunta por la accion
   concreta. Asi el dia que haga falta otro rol se cambia esta tabla y nada mas,
   y no hay que ir a buscar comprobaciones repartidas por todo el proyecto.

   La idea de fondo: el cajero opera el dia a dia (toma pedidos, los edita y
   cobra) pero no borra nada, no toca el catalogo y no administra cuentas:
   dar de alta un usuario es dar llaves del panel. */
const PERMISOS = [
    'admin' => [
        'panel',
        'pedidos.ver', 'pedidos.editar', 'pedidos.cobrar', 'pedidos.eliminar',
        'productos.ver', 'productos.editar', 'productos.eliminar',
        'reportes.ver',
        'logs.ver', 'logs.depurar',
        'usuarios.ver', 'usuarios.editar', 'usuarios.eliminar',
    ],
    'cajero' => [
        'panel',
        'pedidos.ver', 'pedidos.editar', 'pedidos.cobrar',
        'productos.ver',
        'reportes.ver',
        'logs.ver',
    ],
];

/* Para preguntar antes de dibujar un boton */
function puede(string $permiso): bool
{
    $usuario = usuario_actual();
    if (!$usuario) {
        return false;
    }
    return in_array($permiso, PERMISOS[$usuario['rol']] ?? [], true);
}

/* Para cerrarle la puerta a quien no deberia estar.
   Esconder el boton no alcanza: el POST se puede mandar igual desde fuera,
   asi que cada accion que cambia datos vuelve a comprobar el permiso. */
function requiere_permiso(string $permiso): void
{
    $usuario = usuario_actual();

    /* Nadie con sesion: al formulario de ingreso */
    if (!$usuario) {
        redirigir('ingresar.php?requerido=1');
    }

    /* Hay sesion, pero el rol no alcanza.
       Antes tambien se lo mandaba a ingresar.php y eso lo dejaba dando vueltas:
       esa pantalla ve que YA hay sesion iniciada y lo devuelve al panel, el
       panel lo vuelve a rechazar, y el navegador termina cortando con
       ERR_TOO_MANY_REDIRECTS sin dejarlo ni cerrar sesion. Se lo manda a una
       pagina que si puede ver. */
    if (!puede($permiso)) {
        redirigir(puede('panel') ? 'administrador.php?permiso=1' : 'menu.php?permiso=1');
    }
}

/* ---------- Proteccion CSRF de los formularios ---------- */

function token(): string
{
    if (empty($_SESSION['token'])) {
        $_SESSION['token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['token'];
}

function campo_token(): string
{
    return '<input type="hidden" name="token" value="' . esc(token()) . '">';
}

function token_valido(): bool
{
    return !empty($_SESSION['token'])
        && is_string($_POST['token'] ?? null)
        && hash_equals($_SESSION['token'], $_POST['token']);
}

/* ---------- Navegacion ---------- */

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ---------- Bitacora de movimientos ---------- */
/* Deja constancia de quien hizo que y cuando. Se llama despues de cada
   alta, cambio o baja para que el panel pueda mostrar el historial. */
function registrar_movimiento(string $entidad, string $accion, string $descripcion): void
{
    $usuario = usuario_actual();

    bd()->prepare(
        'INSERT INTO movimientos
         (restaurante_id, usuario_id, entidad, accion, descripcion, fecha)
         VALUES (?,?,?,?,?,?)'
    )->execute([
        ID_RESTAURANTE,
        $usuario['usuario_id'] ?? null,
        $entidad,
        $accion,
        mb_substr($descripcion, 0, 255),
        date('Y-m-d H:i:s'),
    ]);
}

function etiqueta_accion(string $accion): string
{
    $mapa = [
        'creacion'       => 'Alta',
        'actualizacion'  => 'Cambio',
        'eliminacion'    => 'Baja',
    ];
    return $mapa[$accion] ?? $accion;
}

/* ---------- Pedidos: piezas compartidas ----------
   La tienda (confirmar.php) y el panel (admin_pedido.php) crean pedidos de la
   misma forma. Estas dos funciones estaban copiadas en los dos archivos; aqui
   viven una sola vez para que no se desfasen. */

/* Busca al cliente por telefono y actualiza sus datos, o lo crea si es nuevo.
   El telefono ya debe venir normalizado (clientes tiene UNIQUE por telefono).
   Devuelve el cliente_id. */
function cliente_por_telefono(PDO $bd, string $nombre, string $telefono, string $correo): int
{
    $consulta = $bd->prepare(
        'SELECT cliente_id FROM clientes WHERE restaurante_id = ? AND telefono = ?'
    );
    $consulta->execute([ID_RESTAURANTE, $telefono]);
    $cliente = $consulta->fetch();

    if ($cliente) {
        $bd->prepare('UPDATE clientes SET nombre = ?, correo = ? WHERE cliente_id = ?')
           ->execute([$nombre, $correo, (int) $cliente['cliente_id']]);
        return (int) $cliente['cliente_id'];
    }

    $bd->prepare('INSERT INTO clientes (restaurante_id, nombre, telefono, correo) VALUES (?,?,?,?)')
       ->execute([ID_RESTAURANTE, $nombre, $telefono, $correo]);

    return (int) $bd->lastInsertId();
}

/* Codigo corto y libre, tipo SE-1548.
   Antes esto era un do/while sin salida: con el formato SE- + 4 digitos solo
   existen 9000 codigos, asi que al llegar a ese numero el bucle no terminaba
   nunca y la pagina se quedaba colgada. Ahora se intenta un numero acotado de
   veces y, si no aparece ninguno libre, se avisa con una excepcion que el
   catch de quien llama convierte en un mensaje normal. */
function codigo_pedido_libre(PDO $bd): string
{
    $verificar = $bd->prepare('SELECT 1 FROM pedidos WHERE codigo = ?');

    for ($intento = 0; $intento < 60; $intento++) {
        $codigo = 'SE-' . random_int(1000, 9999);
        $verificar->execute([$codigo]);
        if (!$verificar->fetch()) {
            return $codigo;
        }
    }

    throw new RuntimeException('No hay codigos de pedido libres.');
}

/* ---------- Subida de imagenes de productos ---------- */

const CARPETA_IMAGENES  = 'recursos/imagenes/';
const IMAGEN_MAX_BYTES  = 3145728;   // 3 MB
const IMAGEN_TIPOS      = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];

/* Convierte "Pizza Hawaiana" en "pizza-hawaiana" */
function texto_a_slug(string $texto): string
{
    $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto) ?: $texto;
    $texto = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $texto));
    return trim($texto, '-') ?: 'producto';
}

/* Valida y guarda la imagen que sube el administrador.
   Devuelve la ruta relativa lista para guardar en productos.ruta_imagen,
   o null si no se subio nada / si hubo error (se explica en $error). */
function guardar_imagen_producto(array $archivo, string $nombre_producto, ?string &$error): ?string
{
    $error = null;

    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;   // no subio imagen: no es un error
    }

    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        $error = $archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE
            ? 'La imagen es demasiado grande.'
            : 'No se pudo subir la imagen. Intentalo de nuevo.';
        return null;
    }

    if ($archivo['size'] > IMAGEN_MAX_BYTES) {
        $error = 'La imagen no puede pasar de 3 MB.';
        return null;
    }

    if (!is_uploaded_file($archivo['tmp_name'])) {
        $error = 'Archivo invalido.';
        return null;
    }

    /* Que sea una imagen de verdad, no un archivo renombrado */
    $medidas = @getimagesize($archivo['tmp_name']);
    if ($medidas === false) {
        $error = 'El archivo no es una imagen valida.';
        return null;
    }

    $informacion = finfo_open(FILEINFO_MIME_TYPE);
    $tipo        = finfo_file($informacion, $archivo['tmp_name']);
    finfo_close($informacion);

    if (!isset(IMAGEN_TIPOS[$tipo])) {
        $error = 'Formato no permitido. Usa JPG, PNG, WEBP o GIF.';
        return null;
    }

    /* El nombre lo generamos nosotros: nunca se confia en el del navegador */
    $archivo_destino = texto_a_slug($nombre_producto) . '-' . bin2hex(random_bytes(4))
                     . '.' . IMAGEN_TIPOS[$tipo];
    $ruta_relativa   = CARPETA_IMAGENES . $archivo_destino;

    if (!move_uploaded_file($archivo['tmp_name'], __DIR__ . '/' . $ruta_relativa)) {
        $error = 'No se pudo guardar la imagen en el servidor.';
        return null;
    }

    return $ruta_relativa;
}

/* Borra del disco una imagen subida. Solo toca archivos dentro de
   recursos/imagenes/, nunca una ruta arbitraria. */
function borrar_imagen_producto(?string $ruta): void
{
    $ruta = trim((string) $ruta);
    if ($ruta === '' || !str_starts_with($ruta, CARPETA_IMAGENES)) {
        return;
    }
    if (str_contains($ruta, '..')) {
        return;
    }

    $completa = __DIR__ . '/' . $ruta;
    if (is_file($completa)) {
        @unlink($completa);
    }
}

/* ---------- Exportacion a CSV ---------- */
/* Envia el archivo al navegador y termina la ejecucion.
   El BOM inicial hace que Excel abra bien las tildes. */
function descargar_csv(string $nombre_archivo, array $encabezados, array $filas): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
    header('Cache-Control: no-store');

    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");             // BOM UTF-8

    fputcsv($salida, $encabezados, ';');
    foreach ($filas as $fila) {
        fputcsv($salida, $fila, ';');
    }

    fclose($salida);
    exit;
}
