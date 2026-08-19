<?php
/* Administracion del personal: alta, cambio, baja y activar/desactivar.
   Solo el administrador entra aca: dar de alta usuarios es dar llaves del
   panel, y esa no es tarea del cajero. */

require 'configuracion.php';
require 'comunes/plantilla.php';
requiere_permiso('usuarios.ver');

const LARGO_MINIMO_CONTRASENA = 8;

$errores = [];
$yo      = (int) (usuario_actual()['usuario_id'] ?? 0);

function buscar_usuario(int $id): ?array
{
    $consulta = bd()->prepare('SELECT * FROM usuarios WHERE usuario_id = ? AND restaurante_id = ?');
    $consulta->execute([$id, ID_RESTAURANTE]);
    return $consulta->fetch() ?: null;
}

/* El correo es UNIQUE en toda la tabla, asi que se busca sin filtrar por
   sucursal. Al editar se excluye al propio usuario: si no, nadie podria
   guardar sus cambios sin cambiarse tambien el correo. */
function correo_ocupado(string $correo, int $excepto = 0): bool
{
    $consulta = bd()->prepare('SELECT 1 FROM usuarios WHERE correo = ? AND usuario_id <> ?');
    $consulta->execute([$correo, $excepto]);
    return (bool) $consulta->fetchColumn();
}

/* Cuantos administradores activos quedarian si se descuenta a uno.
   Sirve para no dejar el sistema sin nadie que pueda entrar al panel: sin
   esto, el ultimo admin podia borrarse, desactivarse o pasarse a cajero y
   el panel quedaba cerrado para todos, sin forma de volver a abrirlo desde
   la aplicacion. */
function admins_activos_sin(int $excepto = 0): int
{
    $consulta = bd()->prepare(
        "SELECT COUNT(*) FROM usuarios
         WHERE restaurante_id = ? AND rol = 'admin' AND activo = 1 AND usuario_id <> ?"
    );
    $consulta->execute([ID_RESTAURANTE, $excepto]);
    return (int) $consulta->fetchColumn();
}

/* ---------- Acciones ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!token_valido()) {
        redirigir('admin_usuarios.php?aviso=expirado');
    }

    $accion = $_POST['accion'] ?? '';

    /* ----- Baja ----- */
    if ($accion === 'eliminar') {
        /* Esconder el boton no alcanza: el POST se puede mandar igual */
        requiere_permiso('usuarios.eliminar');

        $id      = (int) ($_POST['id'] ?? 0);
        $usuario = buscar_usuario($id);

        if (!$usuario) {
            redirigir('admin_usuarios.php?aviso=noexiste');
        }
        if ($id === $yo) {
            redirigir('admin_usuarios.php?aviso=yomismo');
        }
        if ($usuario['rol'] === 'admin' && admins_activos_sin($id) === 0) {
            redirigir('admin_usuarios.php?aviso=ultimoadmin');
        }

        /* La bitacora guarda usuario_id con ON DELETE SET NULL: borrar a
           alguien no borra lo que hizo, solo deja el registro sin dueño. */
        try {
            bd()->prepare('DELETE FROM usuarios WHERE usuario_id = ? AND restaurante_id = ?')
                ->execute([$id, ID_RESTAURANTE]);
        } catch (Throwable $ex) {
            redirigir('admin_usuarios.php?aviso=nosepudo');
        }

        redirigir('admin_usuarios.php?aviso=eliminado');
    }

    /* ----- Activar / desactivar -----
       Desactivar es la baja suave: ingresar.php exige activo = 1, asi que la
       persona deja de entrar pero su nombre sigue en la bitacora. Es lo que
       conviene cuando alguien se va de vacaciones o deja el puesto. */
    if ($accion === 'estado') {
        requiere_permiso('usuarios.editar');

        $id      = (int) ($_POST['id'] ?? 0);
        $usuario = buscar_usuario($id);

        if (!$usuario) {
            redirigir('admin_usuarios.php?aviso=noexiste');
        }

        $activo = (int) $usuario['activo'] === 1 ? 0 : 1;

        if ($activo === 0) {
            if ($id === $yo) {
                redirigir('admin_usuarios.php?aviso=yomismo');
            }
            if ($usuario['rol'] === 'admin' && admins_activos_sin($id) === 0) {
                redirigir('admin_usuarios.php?aviso=ultimoadmin');
            }
        }

        bd()->prepare('UPDATE usuarios SET activo = ? WHERE usuario_id = ? AND restaurante_id = ?')
            ->execute([$activo, $id, ID_RESTAURANTE]);

        redirigir('admin_usuarios.php?aviso=' . ($activo ? 'activado' : 'desactivado'));
    }

    /* ----- Alta y cambio ----- */
    if ($accion === 'guardar') {
        requiere_permiso('usuarios.editar');

        $id         = (int) ($_POST['id'] ?? 0);
        $nombre     = trim((string) ($_POST['nombre'] ?? ''));
        $correo     = mb_strtolower(trim((string) ($_POST['correo'] ?? '')));
        $rol        = (string) ($_POST['rol'] ?? '');
        $contrasena = (string) ($_POST['contrasena'] ?? '');
        $repetida   = (string) ($_POST['repetida'] ?? '');
        $activo     = isset($_POST['activo']) ? 1 : 0;

        $usuario = $id > 0 ? buscar_usuario($id) : null;
        if ($id > 0 && !$usuario) {
            redirigir('admin_usuarios.php?aviso=noexiste');
        }

        if (!nombre_valido($nombre)) {
            $errores[] = 'Escribi el nombre y al menos un apellido, solo letras. Ejemplo: Ana Solis Vargas';
        }
        if (!correo_valido($correo)) {
            $errores[] = 'Escribi un correo valido. Ejemplo: ana.solis@saborexpress.cr';
        } elseif (correo_ocupado($correo, $id)) {
            $errores[] = 'Ya hay una cuenta con ese correo.';
        }
        if (!in_array($rol, ROLES, true)) {
            $errores[] = 'Elegi un rol valido.';
        }

        /* Al crear, la contrasena es obligatoria. Al editar, dejarla en blanco
           significa "no la toques": asi se puede corregir un nombre mal escrito
           sin tener que inventarle una contrasena nueva a la persona. */
        $cambia_contrasena = $contrasena !== '' || $repetida !== '';

        if ($id === 0 && !$cambia_contrasena) {
            $errores[] = 'La contrasena es obligatoria para una cuenta nueva.';
        } elseif ($cambia_contrasena) {
            if (mb_strlen($contrasena) < LARGO_MINIMO_CONTRASENA) {
                $errores[] = 'La contrasena debe tener al menos ' . LARGO_MINIMO_CONTRASENA . ' caracteres.';
            } elseif ($contrasena !== $repetida) {
                $errores[] = 'Las dos contrasenas no coinciden.';
            }
        }

        /* Candados sobre la propia cuenta: cambiarse el rol o desactivarse deja
           la sesion en curso sin permisos, y si ademas era el ultimo admin no
           queda nadie que pueda volver a entrar al panel. */
        if ($id === $yo && $rol !== 'admin') {
            $errores[] = 'No podes cambiarte el rol a vos mismo. Pedile a otro administrador que lo haga.';
        }
        if ($id === $yo && !$activo) {
            $errores[] = 'No podes quitarle el acceso a tu propia cuenta.';
        }
        if ($usuario && $usuario['rol'] === 'admin' && ($rol !== 'admin' || !$activo)
            && admins_activos_sin($id) === 0) {
            $errores[] = 'Es el unico administrador activo: dejalo como admin o crea otro antes.';
        }

        if (!$errores) {
            try {
                if ($usuario) {
                    /* La contrasena va en su propia sentencia para no arrastrar
                       el hash viejo cuando el campo viene vacio. */
                    bd()->prepare(
                        'UPDATE usuarios SET nombre = ?, correo = ?, rol = ?, activo = ?
                         WHERE usuario_id = ? AND restaurante_id = ?'
                    )->execute([$nombre, $correo, $rol, $activo, $id, ID_RESTAURANTE]);

                    if ($cambia_contrasena) {
                        bd()->prepare('UPDATE usuarios SET contrasena = ? WHERE usuario_id = ?')
                            ->execute([password_hash($contrasena, PASSWORD_DEFAULT), $id]);
                    }

                    /* La sesion guarda una copia del nombre y del rol: si el
                       admin se edita a si mismo hay que refrescarla, si no la
                       barra lateral sigue mostrando los datos viejos. */
                    if ($id === $yo) {
                        $_SESSION['usuario']['nombre'] = $nombre;
                        $_SESSION['usuario']['rol']    = $rol;
                    }
                } else {
                    bd()->prepare(
                        'INSERT INTO usuarios (restaurante_id, nombre, correo, contrasena, rol, activo)
                         VALUES (?,?,?,?,?,?)'
                    )->execute([
                        ID_RESTAURANTE, $nombre, $correo,
                        password_hash($contrasena, PASSWORD_DEFAULT), $rol, $activo,
                    ]);
                }

                redirigir('admin_usuarios.php?aviso=' . ($usuario ? 'guardado' : 'creado'));
            } catch (Throwable $ex) {
                /* Ultimo filtro por si dos altas con el mismo correo entran a la
                   vez y el UNIQUE de la base es el que termina cortando. */
                $errores[] = 'No se pudo guardar la cuenta. Revisa que el correo no este repetido.';
            }
        }

        /* Si hubo errores se vuelve a mostrar el formulario con lo escrito.
           Las contrasenas nunca se devuelven: se escriben de nuevo. */
        $formulario = [
            'id'     => $id,
            'nombre' => $nombre,
            'correo' => $correo,
            'rol'    => $rol,
            'activo' => $activo,
        ];
    }
}

/* ---------- Que se muestra ---------- */
$vista    = $_GET['accion'] ?? 'lista';
$editando = null;

if (!isset($formulario)) {
    if ($vista === 'editar') {
        $editando = buscar_usuario((int) ($_GET['id'] ?? 0));
        if (!$editando) {
            redirigir('admin_usuarios.php?aviso=noexiste');
        }
        $formulario = [
            'id'     => (int) $editando['usuario_id'],
            'nombre' => $editando['nombre'],
            'correo' => $editando['correo'],
            'rol'    => $editando['rol'],
            'activo' => (int) $editando['activo'],
        ];
    } elseif ($vista === 'nuevo') {
        $formulario = ['id' => 0, 'nombre' => '', 'correo' => '', 'rol' => 'cajero', 'activo' => 1];
    }
}

$mostrar_formulario = isset($formulario) && puede('usuarios.editar');

/* Listado: primero los que tienen acceso, y dentro de cada grupo los admin */
$consulta = bd()->prepare(
    "SELECT * FROM usuarios
     WHERE restaurante_id = ?
     ORDER BY activo DESC, rol = 'admin' DESC, nombre"
);
$consulta->execute([ID_RESTAURANTE]);
$usuarios = $consulta->fetchAll();

pagina_inicio('Usuarios', 'admin-usuarios');

$avisos = [
    'creado'      => ['ok',    'Cuenta creada.'],
    'guardado'    => ['ok',    'Cambios guardados.'],
    'eliminado'   => ['ok',    'Cuenta eliminada.'],
    'activado'    => ['ok',    'La cuenta ya puede iniciar sesion.'],
    'desactivado' => ['ok',    'La cuenta quedo sin acceso.'],
    'noexiste'    => ['error', 'Esa cuenta ya no existe.'],
    'expirado'    => ['error', 'La sesion expiro y no se guardo el cambio.'],
    'nosepudo'    => ['error', 'No se pudo completar la accion. Intentalo de nuevo.'],
    'yomismo'     => ['error', 'No podes eliminar ni dejar sin acceso tu propia cuenta.'],
    'ultimoadmin' => ['error', 'Es el unico administrador activo: crea otro antes de darlo de baja.'],
];
?>

<div class="titulo-fila">
  <h1 class="titulo">Usuarios</h1>
  <?php if (!$mostrar_formulario && puede('usuarios.editar')): ?>
    <a class="boton boton-principal" href="admin_usuarios.php?accion=nuevo">Agregar usuario</a>
  <?php endif; ?>
</div>

<?php if (isset($_GET['aviso'], $avisos[$_GET['aviso']])):
    [$clase, $texto] = $avisos[$_GET['aviso']]; ?>
  <div class="aviso <?= $clase ?>"><?= esc($texto) ?></div>
<?php endif; ?>

<?php foreach ($errores as $error): ?>
  <div class="aviso error"><?= esc($error) ?></div>
<?php endforeach; ?>

<?php if ($mostrar_formulario): ?>

  <form class="tarjeta seccion" method="post">
    <?= campo_token() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= (int) $formulario['id'] ?>">

    <h3><?= $formulario['id'] > 0 ? 'Editar usuario' : 'Nuevo usuario' ?></h3>

    <div class="campos-2">
      <label class="campo">Nombre completo
        <input type="text" name="nombre" required maxlength="120"
               value="<?= esc($formulario['nombre']) ?>" placeholder="Ana Solis Vargas">
      </label>

      <label class="campo">Correo
        <input type="email" name="correo" required maxlength="160"
               value="<?= esc($formulario['correo']) ?>" placeholder="ana.solis@saborexpress.cr">
        <small class="ayuda">Con este correo inicia sesion.</small>
      </label>
    </div>

    <div class="campos-2">
      <label class="campo">Contrasena<?= $formulario['id'] > 0 ? ' <small>(opcional)</small>' : '' ?>
        <input type="password" name="contrasena" autocomplete="new-password"
               minlength="<?= LARGO_MINIMO_CONTRASENA ?>"
               <?= $formulario['id'] > 0 ? '' : 'required' ?>>
        <small class="ayuda">
          <?= $formulario['id'] > 0
              ? 'Dejala en blanco para no cambiarla.'
              : 'Minimo ' . LARGO_MINIMO_CONTRASENA . ' caracteres.' ?>
        </small>
      </label>

      <label class="campo">Repetir contrasena
        <input type="password" name="repetida" autocomplete="new-password"
               minlength="<?= LARGO_MINIMO_CONTRASENA ?>"
               <?= $formulario['id'] > 0 ? '' : 'required' ?>>
      </label>
    </div>

    <label class="campo">Rol
      <select name="rol" required>
        <?php foreach (ROLES as $rol): ?>
          <option value="<?= esc($rol) ?>" <?= $formulario['rol'] === $rol ? 'selected' : '' ?>>
            <?= esc(etiqueta_rol($rol)) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <small class="ayuda">
        El cajero toma pedidos, los edita y cobra. El administrador ademas
        elimina pedidos, maneja el catalogo, depura la bitacora y administra
        estas cuentas.
      </small>
    </label>

    <label class="casilla">
      <input type="checkbox" name="activo" value="1" <?= $formulario['activo'] ? 'checked' : '' ?>>
      Puede iniciar sesion
    </label>

    <div class="acciones-formulario">
      <button class="boton boton-principal" type="submit">
        <?= $formulario['id'] > 0 ? 'Guardar cambios' : 'Crear cuenta' ?>
      </button>
      <a class="boton" href="admin_usuarios.php">Cancelar</a>
    </div>
  </form>

<?php endif; ?>

<div class="tarjeta seccion">
  <h3>Personal registrado (<?= count($usuarios) ?>)</h3>

  <?php if (!$usuarios): ?>
    <div class="vacio">No hay usuarios todavia.</div>
  <?php else: ?>
    <div class="tabla-scroll">
      <table class="tabla-admin">
        <thead>
          <tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Acceso</th><th>Acciones</th></tr>
        </thead>
        <tbody>
          <?php foreach ($usuarios as $usuario):
              $id     = (int) $usuario['usuario_id'];
              $soy_yo = $id === $yo; ?>
            <tr>
              <td>
                <b><?= esc($usuario['nombre']) ?></b>
                <?php if ($soy_yo): ?>
                  <div class="suave" style="font-size:11.5px">Tu cuenta</div>
                <?php endif; ?>
              </td>
              <td><?= esc($usuario['correo']) ?></td>
              <td><?= esc(etiqueta_rol($usuario['rol'])) ?></td>
              <td>
                <span class="marca-pago <?= $usuario['activo'] ? 'si' : '' ?>">
                  <?= $usuario['activo'] ? 'Activo' : 'Sin acceso' ?>
                </span>
              </td>
              <td>
                <div class="fila-accion">
                  <?php if (puede('usuarios.editar')): ?>
                    <a class="boton boton-linea" href="admin_usuarios.php?accion=editar&id=<?= $id ?>">Editar</a>

                    <?php /* Sobre la propia cuenta no se ofrece: el candado del
                              POST lo rechaza igual y el boton solo confunde. */ ?>
                    <?php if (!$soy_yo): ?>
                      <form method="post">
                        <?= campo_token() ?>
                        <input type="hidden" name="accion" value="estado">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button class="boton boton-linea boton-plano" type="submit">
                          <?= $usuario['activo'] ? 'Quitar acceso' : 'Dar acceso' ?>
                        </button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>

                  <?php if (puede('usuarios.eliminar') && !$soy_yo): ?>
                    <form method="post" onsubmit="return confirm('Eliminar la cuenta de ' + <?= esc_js($usuario['nombre']) ?> + '? Esta accion no se puede deshacer.')">
                      <?= campo_token() ?>
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id" value="<?= $id ?>">
                      <button class="boton boton-linea boton-plano" type="submit">Eliminar</button>
                    </form>
                  <?php endif; ?>

                  <?php if (!puede('usuarios.editar')): ?>
                    <span class="suave" style="font-size:12px">Solo lectura</span>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php pagina_fin(); ?>
