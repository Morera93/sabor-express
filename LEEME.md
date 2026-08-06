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

## Cuenta de demostración (panel de administrador)

| Correo                  | Contraseña |
|-------------------------|------------|
| admin@saborexpress.cr   | admin123   |

## Pantallas

**Lado del cliente**

| Pantalla                | Archivo              |
|-------------------------|----------------------|
| Inicio de sesión        | `ingresar.php`       |
| Catálogo de productos   | `index.php`          |
| Carrito de compras      | `carrito.php`        |
| Confirmación del pedido | `confirmar.php`      |
| Seguimiento del pedido  | `seguimiento.php`    |

**Panel de administración**

| Pantalla                       | Archivo                | Qué permite |
|--------------------------------|------------------------|-------------|
| Resumen                        | `administrador.php`    | Indicadores del día, últimos pedidos y bitácora |
| Pedidos                        | `admin_pedidos.php`    | Buscar, filtrar y eliminar pedidos |
| Ficha del pedido               | `admin_pedido.php`     | Ver, editar o registrar un pedido nuevo |
| Productos                      | `admin_productos.php`  | Alta, cambio y baja de productos, con imagen |
| Reportes                       | `admin_reportes.php`   | 10 reportes gerenciales, descarga en Excel y CSV |

Archivos de apoyo: `configuracion.php` (conexión y funciones comunes),
`comunes/plantilla.php` (barra lateral y barra superior), `salir.php`
(cierre de sesión), `recursos/estilos.css`, `base_datos.sql` (instala o
actualiza sin borrar) y `reiniciar_base.sql` (borra todo, solo si lo
pedís).

## Qué puede hacer el administrador

- **Ver movimientos.** Toda alta, cambio o baja queda registrada en la tabla
  `movimientos`, con quién la hizo y cuándo. Se ve en el resumen y completa en
  Reportes.
- **Gestionar productos.** Agregar uno nuevo con nombre, descripción,
  categoría, precio e imagen; editarlo; ocultarlo del menú o eliminarlo.
  Al eliminar un producto también se borra su imagen del disco, pero el
  histórico de ventas no se altera porque `detalle_pedido` guarda copia del
  nombre y del precio.
- **Gestionar pedidos.** Buscar por código, cliente o teléfono; filtrar por
  tipo y por rango de fechas; abrir la ficha completa; cambiar los datos del
  cliente, el tipo de entrega, la dirección, el método de pago, las notas y las
  cantidades de cada línea; agregar productos al pedido o quitarlos; eliminar
  el pedido entero. Los totales se recalculan solos.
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

1. En el menú, agregá productos al carrito.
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

Cada producto tiene en `ruta_imagen` el archivo que le corresponde dentro de
`recursos/imagenes/`. Mientras el archivo no exista, ese espacio se muestra en
blanco. Guardá la imagen con el nombre esperado y aparece sola al recargar;
la lista de nombres está en `recursos/imagenes/LEEME.txt`.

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
