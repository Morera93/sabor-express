-- =====================================================
-- SABOR EXPRESS - Base de datos (8 tablas)
-- Proyecto: Analisis y Diseno I
-- Importar en phpMyAdmin (XAMPP) o:  mysql -u root < base_datos.sql
--
-- IMPORTANTE: este script NO BORRA NADA.
--   * Crea la base y las tablas solo si no existen todavia.
--   * Los datos de ejemplo se insertan una sola vez: si ya estan, los deja
--     como estan (por eso llevan id fijo y ON DUPLICATE KEY UPDATE).
--   * Se puede volver a importar las veces que haga falta sin perder
--     pedidos, clientes ni los productos que hayas agregado.
--
-- Si de verdad queres empezar de cero, usa reiniciar_base.sql (ese SI borra).
--
-- Nomenclatura: la llave primaria de cada tabla lleva el nombre de la entidad
-- (restaurante_id, usuario_id, ...) para que coincida con el nombre de la
-- llave foranea que la referencia. Tablas y columnas en espanol, sin acentos ni enies
-- (los identificadores con acento dan problemas al exportar/importar).
-- =====================================================

CREATE DATABASE IF NOT EXISTS sabor_express
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sabor_express;

-- 1. Restaurantes (raiz del sistema)
CREATE TABLE IF NOT EXISTS restaurantes (
  restaurante_id INT AUTO_INCREMENT PRIMARY KEY,
  nombre        VARCHAR(120)   NOT NULL,
  telefono      VARCHAR(30),
  direccion     VARCHAR(255),
  moneda        CHAR(3)        NOT NULL DEFAULT 'CRC',
  tasa_iva      DECIMAL(5,2)   NOT NULL DEFAULT 13.00,    -- IVA YA INCLUIDO en los precios
  costo_envio   DECIMAL(10,2)  NOT NULL DEFAULT 1500.00,
  activo        TINYINT(1)     NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- 2. Usuarios del sistema (personal: administrador, cajero)
CREATE TABLE IF NOT EXISTS usuarios (
  usuario_id     INT AUTO_INCREMENT PRIMARY KEY,
  restaurante_id INT           NOT NULL,
  nombre         VARCHAR(120)  NOT NULL,
  correo         VARCHAR(160)  NOT NULL UNIQUE,
  contrasena     VARCHAR(255)  NOT NULL,                  -- hash bcrypt (password_hash)
  rol            ENUM('admin','cajero') NOT NULL DEFAULT 'cajero',
  activo         TINYINT(1)    NOT NULL DEFAULT 1,
  CONSTRAINT fk_usuarios_restaurante
    FOREIGN KEY (restaurante_id) REFERENCES restaurantes(restaurante_id)
) ENGINE=InnoDB;

-- 3. Categorias del menu
CREATE TABLE IF NOT EXISTS categorias (
  categoria_id   INT AUTO_INCREMENT PRIMARY KEY,
  restaurante_id INT          NOT NULL,
  nombre         VARCHAR(80)  NOT NULL,
  orden          INT          NOT NULL DEFAULT 0,
  activo         TINYINT(1)   NOT NULL DEFAULT 1,
  CONSTRAINT fk_categorias_restaurante
    FOREIGN KEY (restaurante_id) REFERENCES restaurantes(restaurante_id),
  KEY idx_categorias_listado (restaurante_id, activo, orden)
) ENGINE=InnoDB;

-- 4. Productos
CREATE TABLE IF NOT EXISTS productos (
  producto_id    INT AUTO_INCREMENT PRIMARY KEY,
  restaurante_id INT           NOT NULL,
  categoria_id   INT           NOT NULL,
  nombre         VARCHAR(120)  NOT NULL,
  descripcion    VARCHAR(255),
  precio         DECIMAL(10,2) NOT NULL,
  ruta_imagen    VARCHAR(255),                            -- ruta al archivo dentro de recursos/imagenes/
  disponible     TINYINT(1)    NOT NULL DEFAULT 1,
  CONSTRAINT fk_productos_restaurante
    FOREIGN KEY (restaurante_id) REFERENCES restaurantes(restaurante_id),
  CONSTRAINT fk_productos_categoria
    FOREIGN KEY (categoria_id) REFERENCES categorias(categoria_id),
  CONSTRAINT ck_productos_precio CHECK (precio >= 0),
  KEY idx_productos_listado (restaurante_id, disponible, categoria_id)
) ENGINE=InnoDB;

-- 5. Clientes (piden sin cuenta; se identifican por telefono)
CREATE TABLE IF NOT EXISTS clientes (
  cliente_id     INT AUTO_INCREMENT PRIMARY KEY,
  restaurante_id INT           NOT NULL,
  nombre         VARCHAR(120)  NOT NULL,
  telefono       VARCHAR(30)   NOT NULL,
  correo         VARCHAR(160),
  UNIQUE KEY uq_clientes_telefono (restaurante_id, telefono),
  CONSTRAINT fk_clientes_restaurante
    FOREIGN KEY (restaurante_id) REFERENCES restaurantes(restaurante_id)
) ENGINE=InnoDB;

-- 6. Pedidos
CREATE TABLE IF NOT EXISTS pedidos (
  pedido_id         INT AUTO_INCREMENT PRIMARY KEY,
  restaurante_id    INT           NOT NULL,
  cliente_id        INT           NULL,
  codigo            VARCHAR(12)   NOT NULL UNIQUE,
  tipo              ENUM('llevar','delivery') NOT NULL,
  direccion_entrega VARCHAR(255),                         -- copia (snapshot) de la direccion
  subtotal          DECIMAL(10,2) NOT NULL,
  iva               DECIMAL(10,2) NOT NULL,               -- desglose: YA viene incluido en el subtotal
  costo_envio       DECIMAL(10,2) NOT NULL DEFAULT 0,
  total             DECIMAL(10,2) NOT NULL,
  metodo_pago       ENUM('efectivo','tarjeta','sinpe') NOT NULL,
  referencia_pago   VARCHAR(30),                          -- numero de comprobante del SINPE
  pagado            TINYINT(1)    NOT NULL DEFAULT 0,     -- lo confirma el personal contra el banco
  notas             VARCHAR(255),
  fecha_pedido      DATETIME      NOT NULL,
  CONSTRAINT fk_pedidos_restaurante
    FOREIGN KEY (restaurante_id) REFERENCES restaurantes(restaurante_id),
  CONSTRAINT fk_pedidos_cliente
    FOREIGN KEY (cliente_id) REFERENCES clientes(cliente_id) ON DELETE SET NULL,
  -- Regla de negocio: si es delivery, la direccion es obligatoria
  CONSTRAINT ck_pedidos_direccion
    CHECK (tipo <> 'delivery' OR direccion_entrega IS NOT NULL),
  -- Regla de negocio: solo el delivery puede cobrar envio
  CONSTRAINT ck_pedidos_envio
    CHECK (tipo = 'delivery' OR costo_envio = 0),
  KEY idx_pedidos_listado (restaurante_id, fecha_pedido)
) ENGINE=InnoDB;

-- 7. Detalle del pedido (con COPIA de nombre y precio)
CREATE TABLE IF NOT EXISTS detalle_pedido (
  detalle_pedido_id INT AUTO_INCREMENT PRIMARY KEY,
  pedido_id        INT           NOT NULL,
  producto_id      INT           NULL,                    -- nullable: no romper el historico
  nombre_producto  VARCHAR(120)  NOT NULL,                -- copia
  precio_unitario  DECIMAL(10,2) NOT NULL,                -- copia
  cantidad         INT           NOT NULL,
  subtotal         DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_detalle_pedido
    FOREIGN KEY (pedido_id) REFERENCES pedidos(pedido_id) ON DELETE CASCADE,
  CONSTRAINT fk_detalle_producto
    FOREIGN KEY (producto_id) REFERENCES productos(producto_id) ON DELETE SET NULL,
  CONSTRAINT ck_detalle_cantidad CHECK (cantidad > 0),
  KEY idx_detalle_pedido (pedido_id)
) ENGINE=InnoDB;

-- 8. Bitacora de movimientos (que hizo el personal y cuando)
CREATE TABLE IF NOT EXISTS movimientos (
  movimiento_id  INT AUTO_INCREMENT PRIMARY KEY,
  restaurante_id INT          NOT NULL,
  usuario_id     INT          NULL,                       -- nullable: no perder el historico
  entidad        ENUM('pedido','producto','categoria') NOT NULL,
  accion         ENUM('creacion','actualizacion','eliminacion') NOT NULL,
  descripcion    VARCHAR(255) NOT NULL,
  fecha          DATETIME     NOT NULL,
  CONSTRAINT fk_movimientos_restaurante
    FOREIGN KEY (restaurante_id) REFERENCES restaurantes(restaurante_id),
  CONSTRAINT fk_movimientos_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios(usuario_id) ON DELETE SET NULL,
  KEY idx_movimientos_fecha (restaurante_id, fecha)
) ENGINE=InnoDB;

-- ================= DATOS DE EJEMPLO =================
-- Cada bloque se inserta UNA SOLA VEZ: el WHERE NOT EXISTS del final hace que
-- si la tabla ya tiene aunque sea una fila, no se inserte nada.
--
-- Consecuencia practica: podes reimportar este archivo las veces que quieras.
--   * No se duplican los productos de ejemplo.
--   * No se pisan los precios que hayas cambiado.
--   * Un producto que hayas borrado a proposito NO vuelve a aparecer.
--   * Si le cambiaste la contrasena al administrador, sigue siendo la tuya.

INSERT INTO restaurantes (restaurante_id, nombre, telefono, direccion)
SELECT * FROM (
  SELECT 1 AS restaurante_id, 'Sabor Express' AS nombre, '2653-0000' AS telefono,
         'Sucursal Centro, San Jose, Costa Rica' AS direccion
) AS semilla
WHERE NOT EXISTS (SELECT 1 FROM restaurantes);

-- Personal del sistema (las contrasenas van con hash bcrypt, nunca en claro)
--   admin@saborexpress.cr      | admin123  | administrador
--   ana.solis@saborexpress.cr  | cajero123 | cajero
--   bryan.mora@saborexpress.cr | cajero123 | cajero
INSERT INTO usuarios (usuario_id, restaurante_id, nombre, correo, contrasena, rol)
SELECT * FROM (
            SELECT 1 AS usuario_id, 1 AS restaurante_id, 'Administrador' AS nombre,
                   'admin@saborexpress.cr' AS correo,
                   '$2y$10$XgCkpcocZFPdBPOEZ2YfcufGK6hnyelfn5K1CzA.zxJ6YGRnq/X0y' AS contrasena,
                   'admin' AS rol
  UNION ALL SELECT 2, 1, 'Ana Solis Vargas',
                   'ana.solis@saborexpress.cr',
                   '$2y$10$2ly.oUHucshRGNvcSTk5l.jnDgQdpENiT6H.NopHY.ZupKnO550/O',
                   'cajero'
  UNION ALL SELECT 3, 1, 'Bryan Mora Jimenez',
                   'bryan.mora@saborexpress.cr',
                   '$2y$10$HHWLkj3rgxrz1YNOIp80pOCYOOkkNIrm8ON0TA6ZHzAr8//DQwIiS',
                   'cajero'
) AS semilla
WHERE NOT EXISTS (SELECT 1 FROM usuarios);

INSERT INTO categorias (categoria_id, restaurante_id, nombre, orden)
SELECT * FROM (
            SELECT 1 AS categoria_id, 1 AS restaurante_id, 'Hamburguesas' AS nombre, 1 AS orden
  UNION ALL SELECT 2, 1, 'Pizzas',  2
  UNION ALL SELECT 3, 1, 'Bebidas', 3
  UNION ALL SELECT 4, 1, 'Postres', 4
  UNION ALL SELECT 5, 1, 'Combos',  5
) AS semilla
WHERE NOT EXISTS (SELECT 1 FROM categorias);

-- ruta_imagen apunta a recursos/imagenes/. Mientras el archivo no exista,
-- el espacio de la foto se muestra en blanco.
INSERT INTO productos (producto_id, restaurante_id, categoria_id, nombre, descripcion, precio, ruta_imagen)
SELECT * FROM (
            SELECT  1 AS producto_id, 1 AS restaurante_id, 1 AS categoria_id,
                    'Hamburguesa Clasica' AS nombre,
                    'Carne 150g, queso, lechuga y tomate' AS descripcion,
                    4500 AS precio,
                    'recursos/imagenes/hamburguesa-clasica-11185a36.png' AS ruta_imagen
  UNION ALL SELECT  2, 1, 1, 'Hamburguesa Doble', 'Doble carne, doble queso, salsa de la casa', 6200, 'recursos/imagenes/hamburguesa-doble-263c7bda.webp'
  UNION ALL SELECT  3, 1, 1, 'Papas Fritas',      'Porcion grande con sal de ajo',              1800, 'recursos/imagenes/papas-fritas-beaa07c6.jpg'
  UNION ALL SELECT  4, 1, 2, 'Pizza Pepperoni',   'Mediana, 8 porciones, extra pepperoni',      7800, 'recursos/imagenes/pizza-pepperoni-f44ac8c6.webp'
  UNION ALL SELECT  5, 1, 2, 'Pizza Hawaiana',    'Mediana, jamon y pina',                      7500, 'recursos/imagenes/pizza-hawaiana-b1381da6.webp'
  UNION ALL SELECT  6, 1, 3, 'Coca Cola 600 ml',  'Bien fria',                                  1200, 'recursos/imagenes/coca-cola-600-ml-fb3a52b7.webp'
  UNION ALL SELECT  7, 1, 3, 'Fresco Natural',    'Cas, mora o maracuya',                       1500, 'recursos/imagenes/fresco-natural-cc47489f.png'
  UNION ALL SELECT  8, 1, 3, 'Cafe Chorreado',    'Cafe del Valle Central',                     1300, 'recursos/imagenes/cafe-08ab548e.jpg'
  UNION ALL SELECT  9, 1, 4, 'Helado de Vainilla','Copa con sirope de chocolate',               1600, 'recursos/imagenes/helado-de-vainilla-d96f85d1.png'
  UNION ALL SELECT 10, 1, 4, 'Tres Leches',       'Porcion de la abuela',                       2200, 'recursos/imagenes/tres-leches-03ffb4d7.png'
  UNION ALL SELECT 11, 1, 5, 'Combo Burger',      'Hamburguesa clasica + papas + refresco',     6900, 'recursos/imagenes/combo-burger-2d68376c.jpg'
  UNION ALL SELECT 12, 1, 5, 'Combo Pizza',       'Pizza mediana + 2 refrescos',                9500, 'recursos/imagenes/combo-pizza-06c36f32.png'
) AS semilla
WHERE NOT EXISTS (SELECT 1 FROM productos);

-- ================= ACTUALIZACIONES =================
-- Cambios de estructura posteriores a la primera version. Van con
-- "IF NOT EXISTS" para que este archivo se pueda reimportar siempre: en una
-- base nueva no hacen nada (la columna ya viene en el CREATE TABLE de arriba)
-- y en una que ya existia la agregan sin tocar ninguna fila.

-- Numero de comprobante del SINPE que escribe el cliente al confirmar.
-- Es lo que el personal compara contra el banco antes de dar por cobrado el
-- pedido. Mientras no haya pasarela de pagos, esa verificacion es manual.
ALTER TABLE pedidos
  ADD COLUMN IF NOT EXISTS referencia_pago VARCHAR(30) NULL AFTER metodo_pago;
