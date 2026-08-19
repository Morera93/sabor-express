<?php
/* Plantilla compartida: barra lateral + barra superior.
   pagina_inicio() abre el HTML y pagina_fin() lo cierra.
   Requiere que configuracion.php ya este cargado. */

if (!function_exists('esc')) {
    exit('Error de programacion: hay que incluir configuracion.php antes de comunes/plantilla.php');
}

function pagina_inicio(string $titulo, string $activo = ''): void
{
    $opciones = [
        'inicio'      => ['menu.php',        'Menu'],
        'carrito'     => ['carrito.php',     'Mi carrito'],
        'seguimiento' => ['seguimiento.php', 'Mis pedidos'],
    ];

    $cantidad = carrito_total_items();
    $usuario  = usuario_actual();

    /* Las pantallas del cliente llevan la textura de fondo y las superficies
       traslucidas de la portada. El panel de administracion se deja liso: sus
       tablas son densas y cualquier dibujo detras estorba la lectura. */
    $es_cliente = !str_starts_with($activo, 'admin');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($titulo) ?> · Sabor Express</title>
<!-- El propio logo hace de icono: una sola fuente de verdad, sin depender de internet -->
<link rel="icon" type="image/svg+xml" href="recursos/logo.svg">
<link rel="stylesheet" href="recursos/estilos.css?v=3">
</head>
<body class="<?= $es_cliente ? 'cliente' : 'panel' ?>">
<div class="aplicacion">

  <aside class="barra-lateral">
    <a class="marca" href="index.html" title="Ir a la pagina principal">
      <img class="marca-logo" src="recursos/logo.svg" alt="" width="40" height="40">
      <div>
        <div class="marca-nombre">Sabor Express</div>
        <div class="marca-lema">Pedidos de comida</div>
      </div>
    </a>

    <nav class="menu">
      <a class="menu-item menu-portada" href="index.html">Pagina principal</a>
      <?php foreach ($opciones as $clave => [$url, $texto]): ?>
        <a class="menu-item <?= $activo === $clave ? 'activo' : '' ?>" href="<?= $url ?>">
          <?= esc($texto) ?>
          <?php if ($clave === 'carrito' && $cantidad > 0): ?>
            <span class="menu-globo"><?= $cantidad ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="menu-pie">
      <?php if ($usuario): ?>
        <?php /* Cada seccion aparece solo si el rol puede entrar. Mostrar una
                 opcion que va a rechazar la puerta no le sirve a nadie. */ ?>
        <?php if (puede('panel')): ?>
          <span class="menu-titulo">Administracion</span>
          <?php
          $secciones_admin = [
              'administrador'   => ['administrador.php',   'Resumen',   'panel'],
              'admin-pedidos'   => ['admin_pedidos.php',   'Pedidos',   'pedidos.ver'],
              'admin-productos' => ['admin_productos.php', 'Productos', 'productos.ver'],
              'admin-reportes'  => ['admin_reportes.php',  'Reportes',  'reportes.ver'],
              'admin-logs'      => ['admin_logs.php',      'Logs',      'logs.ver'],
              'admin-usuarios'  => ['admin_usuarios.php',  'Usuarios',  'usuarios.ver'],
          ];
          foreach ($secciones_admin as $clave => [$url, $texto, $permiso]):
              if (!puede($permiso)) {
                  continue;
              } ?>
            <a class="menu-item <?= $activo === $clave ? 'activo' : '' ?>" href="<?= $url ?>">
              <?= esc($texto) ?>
            </a>
          <?php endforeach; ?>
          <span class="menu-rol"><?= esc(ucfirst($usuario['rol'])) ?></span>
        <?php endif; ?>
        <a class="menu-item" href="salir.php">Cerrar sesion</a>
      <?php else: ?>
        <a class="menu-item" href="ingresar.php">Iniciar sesion</a>
      <?php endif; ?>
    </div>
  </aside>

  <main class="contenido">
    <header class="barra-superior">
      <div class="barra-sucursal">Sucursal <b>Centro</b> · San Jose</div>
      <a class="barra-carrito" href="carrito.php">
        Carrito
        <?php if ($cantidad > 0): ?><span class="barra-globo"><?= $cantidad ?></span><?php endif; ?>
      </a>
    </header>

    <?php
}

function pagina_fin(): void
{
    ?>
  </main>
</div>
</body>
</html>
    <?php
}

/* Foto del producto. Si el archivo todavia no esta en recursos/imagenes/,
   el espacio queda en blanco. */
function marco_imagen($producto, string $clase = 'marco-imagen'): void
{
    $imagen = imagen_producto($producto['ruta_imagen'] ?? '');

    if ($imagen !== null) {
        echo '<div class="' . esc($clase) . '">'
           . '<img src="' . esc($imagen) . '" alt="' . esc($producto['nombre'] ?? '') . '">'
           . '</div>';
        return;
    }

    echo '<div class="' . esc($clase) . ' sin-foto" aria-hidden="true"></div>';
}
