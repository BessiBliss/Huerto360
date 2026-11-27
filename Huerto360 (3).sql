-- =====================================================================
--  Huerto360 · Script de base de datos con Procedimientos Almacenados (SP)
--  (MySQL / MariaDB, XAMPP)
--  Coincide con conecion.php  →  BD: Huerto360 · usuario: root · sin contraseña
--  Importar en phpMyAdmin (pestaña "Importar") o:  mysql -u root < Huerto360.sql
-- =====================================================================

CREATE DATABASE IF NOT EXISTS Huerto360
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE Huerto360;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS incidencias, entregas, pedido_items, pedidos, carrito_items, productos,
  reportes, jornadas, cosechas, tareas_jornalero, tareas_parcela, parcelas,
  inventario, eventos, tareas_huerto, zonas, cultivos, coordenadas_huerto, usuarios;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
--  USUARIOS  (index.html: registro y login)
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre         VARCHAR(100) NOT NULL,
  rol            ENUM('agricultor','cliente','jornalero','trasportista') NOT NULL,
  correo         VARCHAR(150) NOT NULL UNIQUE,
  contrasena     VARCHAR(255) NOT NULL,
  telefono       VARCHAR(20)  NULL,
  direccion      TEXT         NULL,
  fecha_registro DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  COORDENADAS DEL HUERTO  (huerto360.html: mapa y geolocalización)
-- ---------------------------------------------------------------------
CREATE TABLE coordenadas_huerto (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre         VARCHAR(100) NOT NULL DEFAULT 'Huerto360 Principal',
  direccion      VARCHAR(255) NOT NULL DEFAULT 'Valle del Mezquital, Mixquiahuala de Juárez, Hidalgo',
  latitud        DECIMAL(10,8) NOT NULL DEFAULT 20.22944000,
  longitud       DECIMAL(11,8) NOT NULL DEFAULT -99.21550000,
  radio_m        INT UNSIGNED NOT NULL DEFAULT 200,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  huerto360.html  (panel general y zonas con coordenadas)
-- ---------------------------------------------------------------------
CREATE TABLE cultivos (
  id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL,
  icono  VARCHAR(10) NOT NULL DEFAULT '🌱',
  salud  TINYINT UNSIGNED NOT NULL DEFAULT 100,           -- 0 a 100
  CONSTRAINT chk_salud CHECK (salud BETWEEN 0 AND 100)
) ENGINE=InnoDB;

CREATE TABLE zonas (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre     VARCHAR(80) NOT NULL UNIQUE,
  humedad    TINYINT UNSIGNED NOT NULL DEFAULT 50,        -- 0 a 100
  riego_auto TINYINT(1) NOT NULL DEFAULT 0,
  latitud    DECIMAL(10,8) NULL DEFAULT NULL,
  longitud   DECIMAL(11,8) NULL DEFAULT NULL,
  CONSTRAINT chk_humedad CHECK (humedad BETWEEN 0 AND 100)
) ENGINE=InnoDB;

CREATE TABLE tareas_huerto (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  texto   VARCHAR(200) NOT NULL,
  fecha   DATE NOT NULL,
  minutos SMALLINT UNSIGNED NOT NULL DEFAULT 10,          -- 10, 15, 20, 25
  hecha   TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE eventos (
  id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fecha DATE NOT NULL,
  texto VARCHAR(200) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE inventario (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre   VARCHAR(100) NOT NULL,
  cantidad DECIMAL(10,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Agricultor.html
-- ---------------------------------------------------------------------
CREATE TABLE parcelas (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id    INT UNSIGNED NULL,                        -- agricultor dueño
  nombre        VARCHAR(100) NOT NULL,
  cultivo       VARCHAR(80)  NOT NULL,
  area_m2       DECIMAL(10,2) NOT NULL,
  fecha_siembra DATE NOT NULL,
  etapa         ENUM('Siembra','Crecimiento','Floración','Cosecha','Finalizado')
                NOT NULL DEFAULT 'Siembra',
  latitud       DECIMAL(10,8) NULL DEFAULT NULL,
  longitud      DECIMAL(11,8) NULL DEFAULT NULL,
  CONSTRAINT fk_parcela_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE tareas_parcela (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parcela_id INT UNSIGNED NOT NULL,
  nombre     VARCHAR(200) NOT NULL,
  fecha      DATE NOT NULL,
  completada TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_tarea_parcela FOREIGN KEY (parcela_id)
    REFERENCES parcelas(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  COSECHAS
-- ---------------------------------------------------------------------
CREATE TABLE cosechas (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NULL,
  parcela_id INT UNSIGNED NULL,
  cultivo    VARCHAR(80) NULL,
  zona       VARCHAR(80) NULL,
  kg         DECIMAL(10,2) NOT NULL,
  fecha      DATE NOT NULL,
  notas      TEXT NULL,
  CONSTRAINT chk_kg CHECK (kg > 0),
  CONSTRAINT fk_cosecha_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT fk_cosecha_parcela FOREIGN KEY (parcela_id)
    REFERENCES parcelas(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Jornalero.html
-- ---------------------------------------------------------------------
CREATE TABLE tareas_jornalero (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NULL,
  nombre     VARCHAR(200) NOT NULL,
  zona       ENUM('Invernadero','Exterior','Huerto norte') NOT NULL,
  fecha      DATE NOT NULL,
  estado     ENUM('Pendiente','En proceso','Completada') NOT NULL DEFAULT 'Pendiente',
  CONSTRAINT fk_tj_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE jornadas (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NULL,
  inicio     DATETIME NOT NULL,
  fin        DATETIME NULL,
  CONSTRAINT fk_jornada_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reportes (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id  INT UNSIGNED NULL,
  tipo        ENUM('Plaga','Falta de agua','Herramienta dañada','Otro') NOT NULL,
  zona        ENUM('Invernadero','Exterior','Huerto norte') NOT NULL,
  descripcion TEXT NOT NULL,
  fecha       DATE NOT NULL,
  CONSTRAINT fk_reporte_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  cliente.html
-- ---------------------------------------------------------------------
CREATE TABLE productos (
  id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL UNIQUE,
  icono  VARCHAR(10) NOT NULL DEFAULT '🌱',
  precio INT UNSIGNED NOT NULL,                           -- en CENTAVOS: 2800 = $28.00 por kg
  stock  INT UNSIGNED NOT NULL DEFAULT 0                  -- kg disponibles
) ENGINE=InnoDB;

CREATE TABLE carrito_items (
  usuario_id  INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NOT NULL,
  cantidad    INT UNSIGNED NOT NULL,
  PRIMARY KEY (usuario_id, producto_id),
  CONSTRAINT chk_carrito_cantidad CHECK (cantidad > 0),
  CONSTRAINT fk_carrito_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_carrito_producto FOREIGN KEY (producto_id)
    REFERENCES productos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE pedidos (
  numero         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id     INT UNSIGNED NULL,
  cliente_nombre VARCHAR(100) NOT NULL,
  telefono       VARCHAR(20)  NOT NULL,
  direccion      TEXT NOT NULL,
  total          INT UNSIGNED NOT NULL,                   -- en centavos
  estado         ENUM('Pendiente','Cancelado') NOT NULL DEFAULT 'Pendiente',
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pedido_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE pedido_items (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pedido_numero INT UNSIGNED NOT NULL,
  producto_id   INT UNSIGNED NULL,
  nombre        VARCHAR(80) NOT NULL,
  precio        INT UNSIGNED NOT NULL,
  cantidad      INT UNSIGNED NOT NULL,
  CONSTRAINT chk_cantidad CHECK (cantidad > 0),
  CONSTRAINT fk_item_pedido FOREIGN KEY (pedido_numero)
    REFERENCES pedidos(numero) ON DELETE CASCADE,
  CONSTRAINT fk_item_producto FOREIGN KEY (producto_id)
    REFERENCES productos(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Trasportista.html  (entregas con coordenadas de mapa y orden de ruta)
-- ---------------------------------------------------------------------
CREATE TABLE entregas (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transportista_id INT UNSIGNED NULL,
  pedido_numero    INT UNSIGNED NULL,
  cliente          VARCHAR(100) NOT NULL,
  direccion        VARCHAR(255) NOT NULL,
  cultivo          VARCHAR(80)  NOT NULL,
  cantidad         DECIMAL(10,2) NOT NULL,
  fecha            DATE NOT NULL,
  estado           ENUM('Pendiente','En ruta','Entregada','No entregada')
                   NOT NULL DEFAULT 'Pendiente',
  nota             TEXT NULL,
  entregada_en     DATETIME NULL,
  latitud          DECIMAL(10,8) NULL DEFAULT NULL,
  longitud         DECIMAL(11,8) NULL DEFAULT NULL,
  orden_ruta       INT UNSIGNED NOT NULL DEFAULT 1,
  CONSTRAINT fk_entrega_usuario FOREIGN KEY (transportista_id)
    REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT fk_entrega_pedido FOREIGN KEY (pedido_numero)
    REFERENCES pedidos(numero) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE incidencias (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entrega_id INT UNSIGNED NOT NULL,
  tipo       ENUM('Retraso','Vehículo','Producto dañado','Dirección incorrecta','Otro') NOT NULL,
  detalles   TEXT NOT NULL,
  creada_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_incidencia_entrega FOREIGN KEY (entrega_id)
    REFERENCES entregas(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
--  DATOS INICIALES
-- =====================================================================
INSERT INTO coordenadas_huerto (id, nombre, direccion, latitud, longitud, radio_m) VALUES
  (1, 'Huerto360 Principal', 'Valle del Mezquital, Mixquiahuala de Juárez, Hidalgo', 20.22944000, -99.21550000, 200);

INSERT INTO cultivos (nombre, icono, salud) VALUES
  ('Tomate','🍅',85), ('Lechuga','🥬',72), ('Zanahoria','🥕',91), ('Maíz','🌽',64);

INSERT INTO zonas (nombre, humedad, riego_auto, latitud, longitud) VALUES
  ('Invernadero', 85, 0, 20.22995000, -99.21585000),
  ('Exterior', 72, 1, 20.22920000, -99.21510000),
  ('Huerto norte', 61, 0, 20.23040000, -99.21520000);

INSERT INTO tareas_huerto (texto, fecha, minutos) VALUES
  ('Revisar humedad de Zona 3', CURDATE(), 10),
  ('Cosechar lechuga madura', CURDATE(), 15),
  ('Preparar fertilizante orgánico', CURDATE(), 20);

INSERT INTO eventos (fecha, texto) VALUES (CURDATE(), 'Revisión de riego');

INSERT INTO tareas_jornalero (nombre, zona, fecha) VALUES
  ('Revisar humedad de Zona 1','Invernadero',CURDATE()),
  ('Deshierbar área de lechugas','Exterior',CURDATE()),
  ('Revisar hojas de zanahoria','Huerto norte',CURDATE());

INSERT INTO productos (nombre, icono, precio, stock) VALUES
  ('Tomate','🍅',2800,50), ('Lechuga','🥬',2200,35),
  ('Zanahoria','🥕',1800,40), ('Maíz','🌽',2500,60);

-- Entregas iniciales con coordenadas geográficas en Hidalgo y orden de ruta para el transportista
INSERT INTO entregas (cliente, direccion, cultivo, cantidad, fecha, estado, latitud, longitud, orden_ruta) VALUES
  ('Mercado Central', 'Av. Juárez 120, Centro, Mixquiahuala, Hgo', 'Lechuga', 40.00, CURDATE(), 'Pendiente', 20.23120000, -99.21280000, 1),
  ('Restaurante El Huerto', 'Calle Morelos 45, Mixquiahuala, Hgo', 'Zanahoria', 25.00, CURDATE(), 'Pendiente', 20.22410000, -99.21830000, 2),
  ('Tienda La Cosecha', 'Plaza Principal s/n, Progreso de Obregón, Hgo', 'Tomate', 30.00, CURDATE(), 'Pendiente', 20.24860000, -99.19120000, 3);


-- =====================================================================
--  PROCEDIMIENTOS ALMACENADOS (STORED PROCEDURES - SP)
-- =====================================================================

DROP PROCEDURE IF EXISTS sp_registrar_usuario;
DROP PROCEDURE IF EXISTS sp_obtener_usuario_login;
DROP PROCEDURE IF EXISTS sp_obtener_coordenadas_huerto;
DROP PROCEDURE IF EXISTS sp_guardar_coordenadas_huerto;
DROP PROCEDURE IF EXISTS sp_guardar_coordenadas_zona;
DROP PROCEDURE IF EXISTS sp_agregar_cultivo;
DROP PROCEDURE IF EXISTS sp_actualizar_salud_cultivo;
DROP PROCEDURE IF EXISTS sp_crear_tarea_huerto;
DROP PROCEDURE IF EXISTS sp_alternar_tarea_huerto;
DROP PROCEDURE IF EXISTS sp_regar_zona;
DROP PROCEDURE IF EXISTS sp_actualizar_riego_auto;
DROP PROCEDURE IF EXISTS sp_crear_pedido;
DROP PROCEDURE IF EXISTS sp_agregar_item_pedido;
DROP PROCEDURE IF EXISTS sp_crear_entrega;
DROP PROCEDURE IF EXISTS sp_asignar_entrega_transportista;
DROP PROCEDURE IF EXISTS sp_actualizar_estado_entrega;
DROP PROCEDURE IF EXISTS sp_actualizar_coordenadas_entrega;
DROP PROCEDURE IF EXISTS sp_registrar_incidencia_transporte;
DROP PROCEDURE IF EXISTS sp_obtener_entregas_transportista;
DROP PROCEDURE IF EXISTS sp_obtener_rutas_transportista;
DROP PROCEDURE IF EXISTS sp_guardar_parcela;
DROP PROCEDURE IF EXISTS sp_guardar_tarea_parcela;
DROP PROCEDURE IF EXISTS sp_registrar_cosecha;
DROP PROCEDURE IF EXISTS sp_registrar_reporte_jornalero;
DROP PROCEDURE IF EXISTS sp_marcar_jornada;

DELIMITER $$

-- 1. SP: Registrar un nuevo usuario
CREATE PROCEDURE sp_registrar_usuario(
  IN p_nombre VARCHAR(100),
  IN p_rol VARCHAR(20),
  IN p_correo VARCHAR(150),
  IN p_contrasena_hash VARCHAR(255),
  OUT p_usuario_id INT
)
BEGIN
  INSERT INTO usuarios (nombre, rol, correo, contrasena)
  VALUES (p_nombre, p_rol, p_correo, p_contrasena_hash);
  SET p_usuario_id = LAST_INSERT_ID();
END$$

-- 2. SP: Obtener usuario para login por correo
CREATE PROCEDURE sp_obtener_usuario_login(
  IN p_correo VARCHAR(150)
)
BEGIN
  SELECT id, nombre, rol, correo, contrasena, telefono, direccion
  FROM usuarios
  WHERE correo = p_correo
  LIMIT 1;
END$$

-- 3. SP: Obtener coordenadas del huerto principal
CREATE PROCEDURE sp_obtener_coordenadas_huerto()
BEGIN
  SELECT id, nombre, direccion, latitud, longitud, radio_m, actualizado_en
  FROM coordenadas_huerto
  ORDER BY id ASC
  LIMIT 1;
END$$

-- 4. SP: Guardar o actualizar coordenadas del huerto
CREATE PROCEDURE sp_guardar_coordenadas_huerto(
  IN p_nombre VARCHAR(100),
  IN p_direccion VARCHAR(255),
  IN p_latitud DECIMAL(10,8),
  IN p_longitud DECIMAL(11,8),
  IN p_radio_m INT
)
BEGIN
  IF EXISTS (SELECT 1 FROM coordenadas_huerto WHERE id = 1) THEN
    UPDATE coordenadas_huerto
    SET nombre = p_nombre,
        direccion = p_direccion,
        latitud = p_latitud,
        longitud = p_longitud,
        radio_m = p_radio_m
    WHERE id = 1;
  ELSE
    INSERT INTO coordenadas_huerto (id, nombre, direccion, latitud, longitud, radio_m)
    VALUES (1, p_nombre, p_direccion, p_latitud, p_longitud, p_radio_m);
  END IF;
  SELECT * FROM coordenadas_huerto WHERE id = 1;
END$$

-- 5. SP: Guardar coordenadas de una zona del huerto
CREATE PROCEDURE sp_guardar_coordenadas_zona(
  IN p_zona_id INT,
  IN p_latitud DECIMAL(10,8),
  IN p_longitud DECIMAL(11,8)
)
BEGIN
  UPDATE zonas
  SET latitud = p_latitud, longitud = p_longitud
  WHERE id = p_zona_id;
END$$

-- 6. SP: Agregar un cultivo al huerto
CREATE PROCEDURE sp_agregar_cultivo(
  IN p_nombre VARCHAR(80),
  IN p_icono VARCHAR(10),
  IN p_salud TINYINT
)
BEGIN
  INSERT INTO cultivos (nombre, icono, salud)
  VALUES (p_nombre, p_icono, p_salud);
END$$

-- 7. SP: Actualizar salud de cultivo
CREATE PROCEDURE sp_actualizar_salud_cultivo(
  IN p_cultivo_id INT,
  IN p_salud TINYINT
)
BEGIN
  UPDATE cultivos SET salud = p_salud WHERE id = p_cultivo_id;
END$$

-- 8. SP: Crear tarea general de huerto
CREATE PROCEDURE sp_crear_tarea_huerto(
  IN p_texto VARCHAR(200),
  IN p_fecha DATE,
  IN p_minutos SMALLINT
)
BEGIN
  INSERT INTO tareas_huerto (texto, fecha, minutos, hecha)
  VALUES (p_texto, p_fecha, p_minutos, 0);
END$$

-- 9. SP: Alternar estado de tarea huerto (hecha / no hecha)
CREATE PROCEDURE sp_alternar_tarea_huerto(
  IN p_tarea_id INT,
  IN p_hecha TINYINT
)
BEGIN
  UPDATE tareas_huerto SET hecha = p_hecha WHERE id = p_tarea_id;
END$$

-- 10. SP: Regar una zona (aumentar humedad)
CREATE PROCEDURE sp_regar_zona(
  IN p_zona_id INT,
  IN p_incremento TINYINT
)
BEGIN
  UPDATE zonas
  SET humedad = LEAST(100, humedad + p_incremento)
  WHERE id = p_zona_id;
END$$

-- 11. SP: Actualizar modo de riego automático
CREATE PROCEDURE sp_actualizar_riego_auto(
  IN p_zona_id INT,
  IN p_auto TINYINT
)
BEGIN
  UPDATE zonas SET riego_auto = p_auto WHERE id = p_zona_id;
END$$

-- 12. SP: Crear pedido de cliente
CREATE PROCEDURE sp_crear_pedido(
  IN p_usuario_id INT,
  IN p_cliente_nombre VARCHAR(100),
  IN p_telefono VARCHAR(20),
  IN p_direccion TEXT,
  IN p_total INT,
  OUT p_pedido_numero INT
)
BEGIN
  INSERT INTO pedidos (usuario_id, cliente_nombre, telefono, direccion, total, estado)
  VALUES (p_usuario_id, p_cliente_nombre, p_telefono, p_direccion, p_total, 'Pendiente');
  SET p_pedido_numero = LAST_INSERT_ID();
  SELECT p_pedido_numero AS pedido_numero;
END$$

-- 13. SP: Agregar ítem a pedido
CREATE PROCEDURE sp_agregar_item_pedido(
  IN p_pedido_numero INT,
  IN p_producto_id INT,
  IN p_nombre VARCHAR(80),
  IN p_precio INT,
  IN p_cantidad INT
)
BEGIN
  INSERT INTO pedido_items (pedido_numero, producto_id, nombre, precio, cantidad)
  VALUES (p_pedido_numero, p_producto_id, p_nombre, p_precio, p_cantidad);
END$$

-- 14. SP: Crear nueva entrega para transportista
CREATE PROCEDURE sp_crear_entrega(
  IN p_pedido_numero INT,
  IN p_cliente VARCHAR(100),
  IN p_direccion VARCHAR(255),
  IN p_cultivo VARCHAR(80),
  IN p_cantidad DECIMAL(10,2),
  IN p_fecha DATE,
  IN p_latitud DECIMAL(10,8),
  IN p_longitud DECIMAL(11,8),
  IN p_orden INT
)
BEGIN
  INSERT INTO entregas (pedido_numero, cliente, direccion, cultivo, cantidad, fecha, estado, latitud, longitud, orden_ruta)
  VALUES (p_pedido_numero, p_cliente, p_direccion, p_cultivo, p_cantidad, p_fecha, 'Pendiente', p_latitud, p_longitud, p_orden);
END$$

-- 15. SP: Asignar entrega a transportista e iniciar ruta
CREATE PROCEDURE sp_asignar_entrega_transportista(
  IN p_entrega_id INT,
  IN p_transportista_id INT
)
BEGIN
  UPDATE entregas
  SET estado = 'En ruta', transportista_id = p_transportista_id
  WHERE id = p_entrega_id
    AND estado = 'Pendiente'
    AND (transportista_id IS NULL OR transportista_id = p_transportista_id);
END$$

-- 16. SP: Actualizar estado de entrega (Entregada / No entregada / En ruta)
CREATE PROCEDURE sp_actualizar_estado_entrega(
  IN p_entrega_id INT,
  IN p_transportista_id INT,
  IN p_nuevo_estado VARCHAR(20),
  IN p_nota TEXT
)
BEGIN
  UPDATE entregas
  SET estado = p_nuevo_estado,
      nota = p_nota,
      entregada_en = NOW()
  WHERE id = p_entrega_id
    AND (transportista_id = p_transportista_id OR transportista_id IS NULL);
END$$

-- 17. SP: Actualizar coordenadas de entrega
CREATE PROCEDURE sp_actualizar_coordenadas_entrega(
  IN p_entrega_id INT,
  IN p_latitud DECIMAL(10,8),
  IN p_longitud DECIMAL(11,8)
)
BEGIN
  UPDATE entregas
  SET latitud = p_latitud, longitud = p_longitud
  WHERE id = p_entrega_id;
END$$

-- 18. SP: Registrar incidencia de transporte
CREATE PROCEDURE sp_registrar_incidencia_transporte(
  IN p_entrega_id INT,
  IN p_tipo VARCHAR(50),
  IN p_detalles TEXT
)
BEGIN
  INSERT INTO incidencias (entrega_id, tipo, detalles, creada_en)
  VALUES (p_entrega_id, p_tipo, p_detalles, NOW());
END$$

-- 19. SP: Obtener entregas para transportista (incluye coordenadas y orden)
CREATE PROCEDURE sp_obtener_entregas_transportista(
  IN p_transportista_id INT
)
BEGIN
  SELECT id, transportista_id, pedido_numero, cliente, direccion, cultivo, cantidad,
         fecha, estado, nota, entregada_en, latitud, longitud, orden_ruta
  FROM entregas
  WHERE transportista_id IS NULL OR transportista_id = p_transportista_id
  ORDER BY orden_ruta ASC, id ASC;
END$$

-- 20. SP: Obtener rutas ordenadas del transportista
CREATE PROCEDURE sp_obtener_rutas_transportista(
  IN p_transportista_id INT
)
BEGIN
  SELECT id, cliente, direccion, cultivo, cantidad, estado, latitud, longitud, orden_ruta
  FROM entregas
  WHERE (transportista_id = p_transportista_id OR transportista_id IS NULL)
    AND estado IN ('Pendiente', 'En ruta')
  ORDER BY orden_ruta ASC, id ASC;
END$$

-- 21. SP: Guardar o editar parcela del agricultor con coordenadas exactas
CREATE PROCEDURE sp_guardar_parcela(
  IN p_id INT,
  IN p_usuario_id INT,
  IN p_nombre VARCHAR(100),
  IN p_cultivo VARCHAR(80),
  IN p_area DECIMAL(10,2),
  IN p_fecha_siembra DATE,
  IN p_etapa VARCHAR(30),
  IN p_latitud DECIMAL(10,8),
  IN p_longitud DECIMAL(11,8)
)
BEGIN
  IF p_id IS NOT NULL AND p_id > 0 THEN
    UPDATE parcelas
    SET nombre = p_nombre, cultivo = p_cultivo, area_m2 = p_area,
        fecha_siembra = p_fecha_siembra, etapa = p_etapa,
        latitud = p_latitud, longitud = p_longitud
    WHERE id = p_id AND usuario_id = p_usuario_id;
  ELSE
    INSERT INTO parcelas (usuario_id, nombre, cultivo, area_m2, fecha_siembra, etapa, latitud, longitud)
    VALUES (p_usuario_id, p_nombre, p_cultivo, p_area, p_fecha_siembra, p_etapa, p_latitud, p_longitud);
  END IF;
END$$

-- 22. SP: Guardar tarea de parcela
CREATE PROCEDURE sp_guardar_tarea_parcela(
  IN p_parcela_id INT,
  IN p_nombre VARCHAR(200),
  IN p_fecha DATE
)
BEGIN
  INSERT INTO tareas_parcela (parcela_id, nombre, fecha, completada)
  VALUES (p_parcela_id, p_nombre, p_fecha, 0);
END$$

-- 23. SP: Registrar cosecha
CREATE PROCEDURE sp_registrar_cosecha(
  IN p_usuario_id INT,
  IN p_parcela_id INT,
  IN p_cultivo VARCHAR(80),
  IN p_zona VARCHAR(80),
  IN p_kg DECIMAL(10,2),
  IN p_fecha DATE,
  IN p_notas TEXT
)
BEGIN
  INSERT INTO cosechas (usuario_id, parcela_id, cultivo, zona, kg, fecha, notas)
  VALUES (p_usuario_id, p_parcela_id, p_cultivo, p_zona, p_kg, p_fecha, p_notas);
END$$

-- 24. SP: Registrar reporte del jornalero
CREATE PROCEDURE sp_registrar_reporte_jornalero(
  IN p_usuario_id INT,
  IN p_tipo VARCHAR(50),
  IN p_zona VARCHAR(50),
  IN p_descripcion TEXT,
  IN p_fecha DATE
)
BEGIN
  INSERT INTO reportes (usuario_id, tipo, zona, descripcion, fecha)
  VALUES (p_usuario_id, p_tipo, p_zona, p_descripcion, p_fecha);
END$$

-- 25. SP: Marcar jornada laboral (check-in / check-out)
CREATE PROCEDURE sp_marcar_jornada(
  IN p_usuario_id INT,
  IN p_tipo VARCHAR(10)
)
BEGIN
  IF p_tipo = 'checkIn' THEN
    INSERT INTO jornadas (usuario_id, inicio) VALUES (p_usuario_id, NOW());
  ELSEIF p_tipo = 'checkOut' THEN
    UPDATE jornadas
    SET fin = NOW()
    WHERE usuario_id = p_usuario_id AND fin IS NULL
    ORDER BY id DESC LIMIT 1;
  END IF;
END$$

DELIMITER ;
