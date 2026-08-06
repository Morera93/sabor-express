<?php
/* Inicio de sesion del personal del restaurante */

require 'configuracion.php';

/* Si ya hay sesion iniciada no tiene sentido volver a mostrar el formulario */
if (usuario_actual()) {
    redirigir('administrador.php');
}

$error  = '';
$correo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $correo     = trim((string) ($_POST['correo'] ?? ''));
    $contrasena = (string) ($_POST['contrasena'] ?? '');

    if (!token_valido()) {
        $error = 'La sesion expiro. Intentalo de nuevo.';
    } elseif (!correo_valido($correo)) {
        $error = 'Escribi un correo valido. Ejemplo: admin@saborexpress.cr';
    } elseif ($contrasena === '') {
        $error = 'La contrasena es obligatoria.';
    } else {
        $consulta = bd()->prepare(
            'SELECT * FROM usuarios WHERE correo = ? AND restaurante_id = ? AND activo = 1'
        );
        $consulta->execute([$correo, ID_RESTAURANTE]);
        $usuario = $consulta->fetch();

        if ($usuario && password_verify($contrasena, $usuario['contrasena'])) {
            session_regenerate_id(true);
            $_SESSION['usuario'] = [
                'usuario_id' => (int) $usuario['usuario_id'],
                'nombre'     => $usuario['nombre'],
                'rol'        => $usuario['rol'],
            ];
            redirigir($usuario['rol'] === 'admin' ? 'administrador.php' : 'index.php');
        }

        /* Mismo mensaje para correo inexistente y contrasena mala:
           asi no se puede averiguar que correos estan registrados. */
        $error = 'Correo o contrasena incorrectos.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Iniciar sesion · Sabor Express</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='6' fill='%23ECECEA' stroke='%238C8C86' stroke-width='2'/><text x='16' y='22' font-family='sans-serif' font-size='14' font-weight='bold' fill='%23C2571B' text-anchor='middle'>SE</text></svg>">
<link rel="stylesheet" href="recursos/estilos.css">
</head>
<body class="ingreso-fondo">

  <div class="ingreso-tarjeta">

    <div class="ingreso-marca">
      <div class="marca-logo grande">SE</div>
      <h1>Sabor Express</h1>
      <p>Sistema de pedidos</p>
    </div>

    <h2>Iniciar sesion</h2>
    <p class="ingreso-sub">Acceso para el personal del restaurante.</p>

    <?php if (isset($_GET['requerido'])): ?>
      <div class="aviso info">Para entrar al panel de administracion hay que iniciar sesion.</div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <div class="aviso error"><?= esc($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <?= campo_token() ?>

      <label class="campo">Correo
        <input type="email" name="correo" required autofocus maxlength="160"
               value="<?= esc($correo) ?>" placeholder="admin@saborexpress.cr">
      </label>

      <label class="campo">Contrasena
        <input type="password" name="contrasena" required placeholder="Ingresa tu contrasena">
      </label>

      <button class="boton boton-principal boton-bloque" type="submit">Iniciar sesion</button>
    </form>

    <div class="ingreso-demo">
      <b>Cuenta de demostracion</b><br>
      admin@saborexpress.cr &nbsp;·&nbsp; admin123
    </div>

    <a class="enlace-centro" href="index.php">Volver al menu</a>
  </div>

</body>
</html>
