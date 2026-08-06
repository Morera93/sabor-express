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
        'inicio'      => ['index.php',       'Menu'],
        'carrito'     => ['carrito.php',     'Mi carrito'],
        'seguimiento' => ['seguimiento.php', 'Mis pedidos'],
    ];

    $cantidad = carrito_total_items();
    $usuario  = usuario_actual();
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($titulo) ?> · Sabor Express</title>
<!-- Icono en linea: evita el 404 de favicon.ico y no depende de internet -->
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='6' fill='%23ECECEA' stroke='%238C8C86' stroke-width='2'/><text x='16' y='22' font-family='sans-serif' font-size='14' font-weight='bold' fill='%23C2571B' text-anchor='middle'>SE</text></svg>">
<link rel="stylesheet" href="recursos/estilos.css">
</head>
<body>
<div class="aplicacion">

  <aside class="barra-lateral">
    <div class="marca">
      <div class="marca-logo">SE</div>
      <div>
        <div class="marca-nombre">Sabor Express</div>
        <div class="marca-lema">Pedidos de comida</div>
      </div>
    </div>

    <nav class="menu">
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
        <span class="menu-titulo">Administracion</span>
        <?php
        $seccciones_admin = [
            'administrador'   => ['administrador.php',   'Resumen'],
            'admin-pedidos'   => ['admin_pedidos.php',   'Pedidos'],
            'admin-productos' => ['admin_productos.php', 'Productos'],
            'admin-reportes'  => ['admin_reportes.php',  'Reportes'],
        ];
        foreach ($seccciones_admin as $clave => [$url, $texto]): ?>
          <a class="menu-item <?= $activo === $clave ? 'activo' : '' ?>" href="<?= $url ?>">
            <?= esc($texto) ?>
          </a>
        <?php endforeach; ?>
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
