<?php
/* Cierre de sesion del personal.
   Se conserva el carrito del cliente: cerrar sesion no es vaciar el pedido. */

require 'configuracion.php';

unset($_SESSION['usuario']);
session_regenerate_id(true);

redirigir('index.php');
