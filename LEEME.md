# Sabor Express — Sistema de Pedidos de Comida

Aplicación web en PHP + MySQL para tomar pedidos de un restaurante: catálogo,
carrito, confirmación del pedido, seguimiento por código y panel de
administración. Proyecto de **Análisis y Diseño I**, construido sobre un modelo
entidad-relación de 8 tablas.

Todo el código está en español: nombres de archivo, variables, funciones,
tablas y columnas de la base de datos.

## Requisitos

- XAMPP (Apache + MySQL/MariaDB + PHP 8.1 o superior)

## Instalación en XAMPP

1. Copiá la carpeta completa `sabor-express` dentro de `C:\xampp\htdocs\`
   (queda como `C:\xampp\htdocs\sabor-express`).

2. Abrí el **XAMPP Control Panel** y arrancá **Apache** y **MySQL**.

3. Importá la base de datos:
   - Entrá a `http://localhost/phpmyadmin`
   - Pestaña **Importar** → seleccioná `base_datos.sql` → **Continuar**.
   - Esto crea la base `sabor_express` con las 8 tablas y datos de ejemplo.

4. Abrí el sitio: `http://localhost/sabor-express`

No hace falta conexión a internet: no se cargan fuentes ni librerías externas.

## Tus datos no se borran

**Apagar XAMPP no borra la base de datos.** Los datos viven en archivos dentro
de `C:\xampp\mysql\data\` y siguen ahí cuando volvés a encender la computadora.
Podés cerrar todo con confianza.

`base_datos.sql` **no destruye nada**: crea la base y las tablas solo si no
existen, y los datos de ejemplo se insertan una única vez. Podés reimportarlo
las veces que haga falta sin perder pedidos, clientes ni los productos que
hayas agregado; tampoco te pisa los precios que cambiaste ni te devuelve un
producto que borraste.

Si alguna vez querés volver de verdad al estado de fábrica (por ejemplo para
ensayar la demostración desde cero), importá primero `reiniciar_base.sql` —
**ese sí borra todo y no se puede deshacer** — y después `base_datos.sql`.

### Para que nunca se corrompa

Apagá **MySQL desde el botón Stop del XAMPP Control Panel** y esperá a que
diga que se detuvo, antes de apagar la computadora. Cerrar la ventana negra a
la fuerza o apagar la máquina con MySQL encendido puede dejar los archivos
internos inconsistentes. Tampoco arranques MySQL dos veces a la vez: si el
panel ya dice *Running*, no lo abras por otro lado.

### Respaldo antes de la entrega

Es buena costumbre guardar una copia: phpMyAdmin → base `sabor_express` →
pestaña **Exportar** → **Continuar**. Te baja un `.sql` con todo. Si algo
saliera mal, se restaura importando ese archivo.

## Cuentas de demostración (panel)

| Correo                     | Contraseña | Rol           |
|----------------------------|------------|---------------|
| admin@saborexpress.cr      | admin123   | administrador |
| ana.solis@saborexpress.cr  | cajero123  | cajero        |
| bryan.mora@saborexpress.cr | cajero123  | cajero        |

El cajero opera el día a día —toma pedidos, los edita y cobra— pero no borra
pedidos, no toca el catálogo ni depura la bitácora. La tabla de permisos por
rol está en `configuracion.php` (`PERMISOS`).

## Pantallas

**Lado del cliente**

| Pantalla                | Archivo              |
|-------------------------|----------------------|
| Portada                 | `index.html`         |
| Catálogo de productos   | `menu.php`           |
| Carrito de compras      | `carrito.php`        |
| Confirmación del pedido | `confirmar.php`      |
| Seguimiento del pedido  | `seguimiento.php`    |
| Inicio de sesión        | `ingresar.php`       |

**La portada** (`index.html`) es lo primero que se ve al entrar a
`http://localhost/sabor-express`. Es HTML puro, sin PHP: no consulta la base,
así que se muestra aunque MySQL esté apagado. Desde ahí se entra al menú, al
seguimiento y al acceso del personal.

Por eso el catálogo pasó a llamarse `menu.php`: si siguiera siendo `index.php`,
Apache lo serviría a él en vez de a la portada.

**Panel de administración**

| Pantalla                       | Archivo                | Qué permite |
|--------------------------------|------------------------|-------------|
| Resumen                        | `administrador.php`    | Indicadores del día, últimos pedidos y bitácora |
| Pedidos                        | `admin_pedidos.php`    | Buscar, filtrar y eliminar pedidos |
| Ficha del pedido               | `admin_pedido.php`     | Ver, editar o registrar un pedido nuevo |
| Productos                      | `admin_productos.php`  | Alta, cambio y baja de productos, con imagen |
| Reportes                       | `admin_reportes.php`   | 10 reportes gerenciales, descarga en Excel y CSV |
| Logs del sistema               | `admin_logs.php`       | Consultar, filtrar, resumir, descargar y depurar la bitácora |
| Usuarios                       | `admin_usuarios.php`   | Alta, cambio, baja y acceso del personal (solo administrador) |

Archivos de apoyo: `configuracion.php` (conexión y funciones comunes),
`comunes/plantilla.php` (barra lateral y barra superior), `salir.php`
(cierre de sesión), `recursos/estilos.css`, `recursos/fondos/` (las cuatro
fotos de fondo de la portada y del login), `base_datos.sql` (instala o
actualiza sin borrar) y `reiniciar_base.sql` (borra todo, solo si lo
pedís).

## Qué puede hacer el administrador

- **Ver los logs del sistema.** Toda alta, cambio o baja queda registrada en la
  tabla `movimientos`, con quién la hizo y cuándo. Los últimos se ven en el
  resumen, y la pantalla **Logs** los deja consultar en serio: filtrar por
  texto, entidad, acción, usuario y rango de fechas; ver el resumen del período
  (registros, altas, cambios, bajas, usuarios distintos y días con actividad)
  con el desglose por entidad y por usuario; descargar todo en Excel —con una
  hoja de resumen y otra de detalle— o en CSV; y depurar la bitácora, sea un
  registro suelto o todos los que cumplan el filtro que se esté viendo.
  Los registros los escribe el sistema: no se pueden editar, solo consultar o
  eliminar. Conviene descargarlos antes de depurarlos, porque borrarlos no
  deshace nada de lo que ya pasó, solo borra la constancia.
- **Administrar el personal.** La pantalla **Usuarios** da de alta cuentas
  nuevas, corrige las que ya existen, les cambia el rol, les quita el acceso o
  las elimina. La contraseña se guarda con `password_hash`: al editar se puede
  dejar en blanco para no tocarla, y nunca se muestra la actual porque no hay
  forma de recuperarla desde el hash, solo de reemplazarla. Quitar el acceso
  (`activo = 0`) es la baja recomendada: la persona deja de entrar pero su
  nombre sigue apareciendo en la bitácora. Eliminar la cuenta tampoco borra su
  historial —`movimientos.usuario_id` está declarado `ON DELETE SET NULL`— pero
  esos registros quedan sin dueño. La pantalla no deja que un administrador se
  elimine, se quite el acceso ni se baje a cajero a sí mismo, y tampoco que el
  último administrador activo quede fuera: sin ese candado el panel se podía
  cerrar para todos, sin forma de volver a abrirlo desde la aplicación.
- **Gestionar productos.** Agregar uno nuevo con nombre, descripción,
  categoría, precio e imagen; editarlo; ocultarlo del menú o eliminarlo.
  Al eliminar un producto también se borra su imagen del disco, pero el
  histórico de ventas no se altera porque `detalle_pedido` guarda copia del
  nombre y del precio.
- **Gestionar pedidos.** Buscar por código, cliente o teléfono; filtrar por
  tipo y por rango de fechas; abrir la ficha completa; cambiar los datos del
  cliente, el tipo de entrega, la dirección, el método de pago, las notas y las
  cantidades de cada línea; agregar productos al pedido o quitarlos; eliminar
  el pedido entero. Los totales se recalculan solos. Los botones **Excel** y
  **CSV** de esa pantalla bajan exactamente lo que muestra el filtro puesto,
  y traen todos los pedidos aunque en pantalla solo quepan los 200 más
  recientes.
- **Registrar pedidos a mano**, por ejemplo los que entran por teléfono.
- **Descargar reportes** en Excel (`.xlsx`) o CSV. Son diez, todos con filtro por
  período (hoy, esta semana, este mes, últimos 3 meses, este año o un rango
  propio): ventas por día, ventas por mes, productos vendidos, detalle de
  productos por pedido, ventas por categoría, clientes frecuentes, horas pico,
  entrega y forma de pago, listado de pedidos y bitácora de movimientos.
  El botón **Descargar todo en Excel** baja un libro con una hoja de resumen más
  una hoja por reporte. Arriba de todo se ven los indicadores del período
  (ventas, pedidos, ticket promedio, promedio por día, artículos y clientes) con
  la variación contra el período anterior.

### Sobre las imágenes de productos

Se suben desde **Productos → Agregar/Editar → campo Imagen**. **El nombre del
archivo no importa**: el servidor lo genera solo a partir del nombre del
producto, y nunca usa el que manda el navegador.

```
subiste ....... IMG-WhatsApp 2026 (1).JPG
quedó como .... recursos/imagenes/pizza-hawaiana-8d52c043.jpg
```

Acepta JPG, PNG, WEBP y GIF de hasta 3 MB. Lo ideal es horizontal en
proporción 4:3 (por ejemplo 800 × 600 px); si tiene otra forma, el marco
recorta y centra. Al reemplazar una foto, la anterior se borra del disco.

El servidor comprueba que el archivo sea realmente una imagen — no basta con
cambiarle la extensión — y la carpeta `recursos/imagenes/` lleva un `.htaccess`
que impide ejecutar código dentro de ella.

También podés copiar las fotos a mano en `recursos/imagenes/`, pero entonces
tienen que llamarse exactamente como espera cada producto. Los nombres están en
`recursos/imagenes/LEEME.txt`.

## Flujo de prueba sugerido

1. Entrá a `http://localhost/sabor-express`: se abre la portada. Tocá
   **Ver el menú** y agregá productos al carrito.
2. En el carrito ajustá cantidades y seguí a la confirmación.
3. Completá los datos. Probá con tipo **Delivery**: se pide la dirección y el
   total se recalcula solo con el costo de envío.
4. Al confirmar se genera un código tipo `SE-1548` y se abre el seguimiento.
5. Iniciá sesión como admin: el pedido aparece en el resumen y en **Pedidos**.
6. Abrí su ficha, cambiá una cantidad y guardá: los totales se recalculan.
7. En **Productos**, agregá uno nuevo con su imagen y vas a verlo en el menú.
8. En **Reportes**, elegí un período y descargá cualquier reporte en Excel o CSV.
9. Volvé al resumen: la bitácora muestra todo lo que hiciste.

## Fotos de los platillos

Las 12 fotos de ejemplo **ya vienen** en `recursos/imagenes/` y `base_datos.sql`
apunta a ellas, así que el menú se ve con fotos desde la primera importación.

Cada producto guarda en `ruta_imagen` el archivo que le corresponde dentro de
esa carpeta. Si alguna vez falta el archivo, ese espacio se muestra en blanco y
la página sigue funcionando igual; la lista de nombres está en
`recursos/imagenes/LEEME.txt`.

## Base de datos

Ocho tablas, todas en español y sin acentos en los identificadores:

La llave primaria de cada tabla lleva el nombre de la entidad
(`restaurante_id`, `usuario_id`, `categoria_id`, `producto_id`, `cliente_id`,
`pedido_id`, `detalle_pedido_id`, `movimiento_id`) para que coincida con el
nombre de la llave foránea que la referencia: `productos.categoria_id` apunta a
`categorias.categoria_id`, y no hay que adivinar a qué `id` se refiere cada
`JOIN`.

- `restaurantes` — datos y tarifas del negocio (IVA, costo de envío).
- `usuarios` — personal con acceso al panel (bcrypt en `contrasena`).
- `categorias` / `productos` — catálogo que se muestra en el menú.
- `clientes` — se crean o actualizan al confirmar el pedido, identificados por
  teléfono (`UNIQUE(restaurante_id, telefono)`).
- `pedidos` — totales, tipo y método de pago, más el indicador `pagado` que
  marca el personal desde el panel. La dirección de entrega se guarda como
  **copia** en `direccion_entrega`.
- `detalle_pedido` — líneas del pedido con **copia** de `nombre_producto` y
  `precio_unitario`: si un precio cambia mañana, el histórico no se altera.
- `movimientos` — bitácora de lo que hace el personal (alta, cambio o baja de
  pedidos y productos), con el usuario responsable y la fecha.

### Reglas del modelo

- Los precios **ya incluyen IVA**. La columna `pedidos.iva` es el desglose
  (`subtotal × tasa / (100 + tasa)`), no un monto que se suma aparte.
  El total es `subtotal + costo_envio`.
- `CHECK (tipo <> 'delivery' OR direccion_entrega IS NOT NULL)`: un delivery no
  puede quedar sin dirección.
- `CHECK (tipo = 'delivery' OR costo_envio = 0)`: solo el delivery cobra envío.
- `CHECK (cantidad > 0)` en el detalle y `CHECK (precio >= 0)` en productos.
- `detalle_pedido` se borra en cascada con su pedido; `producto_id` y
  `cliente_id` quedan en `NULL` si se borra el catálogo o el cliente, para no
  perder el histórico.

## Validación de los datos del cliente

Todo se valida **en el servidor** (`configuracion.php`). Los atributos del
formulario (`required`, `pattern`, `maxlength`) son solo una ayuda visual: se
pueden saltar desde el navegador, así que nunca se confía en ellos.

| Dato | Regla | Ejemplo válido |
|---|---|---|
| Nombre | Obligatorio. Nombre y **al menos un apellido**, solo letras (acepta tildes, ñ, apóstrofes y guiones). Sin números ni símbolos. 5 a 120 caracteres. | `María José Peña Nuñez` |
| Teléfono | Obligatorio. 8 dígitos de Costa Rica que empiezan entre 2 y 8. Acepta `+506`, espacios y guion. | `8888-8888`, `+506 8888 8888` |
| Correo | **Obligatorio**. Formato válido y con dominio real (`algo.algo`). Se guarda en minúsculas. | `kevin@correo.co.cr` |
| Dirección | Obligatoria si el pedido es delivery. Mínimo 10 caracteres. | `Avenida 5, Calle 3, San José` |
| Notas | Opcional. Máximo 255 caracteres. | `Sin cebolla` |
| Código de pedido | Formato `SE-` + 4 dígitos. Acepta minúsculas. | `SE-1548` |
| Comprobante SINPE | **Obligatorio** en la tienda. Entre 6 y 25 dígitos; se guarda solo con números. | `4471028355` |

## Cómo se cobra

El método de pago depende de **quién toma el pedido**, porque solo en un caso hay alguien cobrando de verdad:

| Canal | Métodos | Cómo nace el pedido |
|---|---|---|
| **Tienda** (el cliente, en la web) | Solo **SINPE** | Sin cobrar. El cliente transfiere y escribe el número de comprobante; sin ese dato el pedido no se genera. |
| **Panel** (cajero o administrador) | Efectivo, tarjeta o SINPE | **Cobrado**, porque quien lo registra tiene al cliente enfrente o al teléfono. |

**Tarjeta no se ofrece en la tienda**: aparece en el formulario desactivada, como *próximamente*, porque necesita una pasarela de pagos. El valor sigue en `METODOS_PAGO` y en el ENUM de la base —hay pedidos antiguos que lo usan— y el personal sí puede elegirlo, porque cobra con datáfono en el local.

### Por qué el pedido de la web nace sin cobrar

El número de comprobante es **lo que el cliente dice que pagó**, no una prueba: el sistema no puede consultarle al banco si la plata entró. Por eso el pedido queda en `pagado = 0` y alguien del personal coteja el comprobante contra la notificación del SINPE antes de darlo por cobrado. El filtro **Cobro → Pendientes** de la pantalla de Pedidos es esa lista de trabajo.

Cuando se agregue la pasarela de pagos, esa verificación manual la hará ella: el pedido pasará a cobrado solo cuando el banco lo confirme. La estructura ya está lista para eso.

El teléfono se **normaliza** a `8888-8888` antes de guardarlo. Esto importa
porque `clientes` tiene `UNIQUE(restaurante_id, telefono)`: sin normalizar, el
mismo cliente se duplicaría solo por escribir el guion o no, o por usar `+506`.

## Notas técnicas

- Consultas con *prepared statements* (PDO) y `ATTR_EMULATE_PREPARES => false`.
- La creación del pedido va dentro de una **transacción**.
- Los precios se releen siempre desde la base de datos, nunca llegan del
  navegador.
- Contraseñas con `password_hash` / `password_verify`.
- Todos los formularios POST llevan **token CSRF**.
- El carrito se arma en un solo lugar (`articulos_carrito()`), así el carrito y
  la confirmación nunca pueden mostrar totales distintos. Esa función también
  limpia de la sesión los productos borrados o marcados como no disponibles.
- PHP y MySQL usan la misma zona horaria (`America/Costa_Rica`) y las fechas se
  escriben desde PHP, para que el conteo de "pedidos de hoy" sea correcto.
- La cookie de sesión va con `HttpOnly` y `SameSite=Lax`.
- El seguimiento pide **código y teléfono**. Los pedidos hechos desde ese mismo
  navegador se abren solo con el código, porque quedan guardados en la sesión.
  Sin esa regla alcanzaba con probar los 9.000 códigos posibles para leer la
  dirección de entrega y las notas de cualquier cliente.
- El texto que va dentro de un `confirm()` de JavaScript se escapa con
  `esc_js()`, no con `esc()`. El navegador decodifica las entidades HTML antes
  de que JavaScript lea el código, así que un producto con apóstrofo rompía el
  aviso y el formulario se enviaba sin preguntar nada.
- Crear el cliente por teléfono y sacar un código de pedido libre viven una
  sola vez en `configuracion.php` (`cliente_por_telefono()` y
  `codigo_pedido_libre()`), y los usan igual la tienda y el panel.
- El guardado y la baja de productos, y la baja de pedidos, van dentro de una
  transacción; las fotos se borran del disco solo después de que la base
  confirma.
- `MODO_DESARROLLO` en `configuracion.php` decide si la pantalla de "no hay
  conexión" muestra el detalle técnico del error. En XAMPP conviene dejarlo en
  `true`; en un servidor de verdad, en `false`.
- La portada lleva su CSS dentro del propio `index.html`: es una sola página
  con una estructura distinta a la del resto (no tiene barra lateral), así que
  no ensucia `recursos/estilos.css` ni obliga al resto del sitio a cargar
  estilos que no usa. Usa la misma paleta: grises y un único acento.
- El logo vive una sola vez, en `recursos/logo.svg`, y ese mismo archivo hace
  de icono del navegador en todas las pantallas. Al ser SVG se ve nítido a
  cualquier tamaño y pesa menos de 1 KB.
- Las pantallas del cliente (menú, carrito, mis pedidos y confirmación) llevan
  la textura de fondo y las superficies translúcidas de la portada. Se activan
  con la clase `cliente` que `comunes/plantilla.php` pone en el `<body>`. El
  panel de administración queda liso a propósito: sus tablas son densas y
  cualquier dibujo detrás estorba la lectura.
- Las fotos de `recursos/fondos/` son decorativas y ninguna pantalla del panel
  las administra. No confundirlas con `recursos/imagenes/`, que sí la maneja
  el código de subida y donde borrar un producto borra su archivo.
