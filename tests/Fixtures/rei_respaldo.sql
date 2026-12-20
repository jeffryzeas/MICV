-- Respaldo de prueba de REI (mysqldump)
DROP TABLE IF EXISTS `boletas`;
CREATE TABLE `boletas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `numero` varchar(255) NOT NULL,
  `nombre` varchar(255) DEFAULT NULL,
  `nombre_tipo` varchar(20) DEFAULT NULL,
  `nombre_referencia_id` bigint(20) unsigned DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `fecha` date NOT NULL,
  `responsable` varchar(255) DEFAULT NULL,
  `movimiento` enum('entrada','salida') NOT NULL DEFAULT 'entrada',
  `detalles` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`detalles`)),
  `firma_reciclaje_nombre` varchar(255) DEFAULT NULL,
  `firma_reciclaje_cedula` varchar(255) DEFAULT NULL,
  `firma_cliente_nombre` varchar(255) DEFAULT NULL,
  `firma_cliente_cedula` varchar(255) DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `boletas_numero_unique` (`numero`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `boletas` VALUES
(1,'0457','Recolector Norte','proveedor',1,NULL,'2026-08-10',NULL,'entrada','[{\"item\":\"Estañones de Metal Primera\",\"cant\":\"10\",\"recoleccion\":true,\"peso\":\"120\"}]',NULL,NULL,NULL,NULL,'línea1\nlínea2 \'citada\'','2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `certificados`;
CREATE TABLE `certificados` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(255) DEFAULT NULL,
  `consecutivo` varchar(255) NOT NULL,
  `secuencia` int(10) unsigned DEFAULT NULL,
  `orden_trabajo_id` bigint(20) unsigned DEFAULT NULL,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `cliente` varchar(255) DEFAULT NULL,
  `lote` varchar(255) DEFAULT NULL,
  `fecha_entrega` date DEFAULT NULL,
  `tipo_envase` varchar(255) NOT NULL DEFAULT 'Tambor metálico',
  `capacidad` varchar(255) NOT NULL DEFAULT '200 L',
  `cantidad` int(10) unsigned DEFAULT NULL,
  `cantidad_comentario` varchar(255) DEFAULT NULL,
  `declaracion` text DEFAULT NULL,
  `inspector` varchar(255) DEFAULT NULL,
  `gerente` varchar(255) DEFAULT NULL,
  `recibido_cliente` varchar(255) DEFAULT NULL,
  `recibido_cliente_contacto_id` bigint(20) unsigned DEFAULT NULL,
  `estado` enum('pendiente','emitido') NOT NULL DEFAULT 'pendiente',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificados_consecutivo_unique` (`consecutivo`),
  KEY `certificados_orden_trabajo_id_foreign` (`orden_trabajo_id`),
  KEY `certificados_cliente_id_foreign` (`cliente_id`),
  KEY `certificados_recibido_cliente_contacto_id_foreign` (`recibido_cliente_contacto_id`),
  CONSTRAINT `certificados_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificados_orden_trabajo_id_foreign` FOREIGN KEY (`orden_trabajo_id`) REFERENCES `ordenes_trabajo` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificados_recibido_cliente_contacto_id_foreign` FOREIGN KEY (`recibido_cliente_contacto_id`) REFERENCES `cliente_contactos` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `certificados` VALUES
(1,NULL,'CRI-001',NULL,1,2,NULL,NULL,NULL,'Tambor metálico','200 L',NULL,NULL,NULL,NULL,NULL,NULL,1,'emitido','2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `cliente_contactos`;
CREATE TABLE `cliente_contactos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cliente_id` bigint(20) unsigned NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `cargo` varchar(255) DEFAULT NULL,
  `telefono` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `es_principal` tinyint(1) NOT NULL DEFAULT 0,
  `puede_recibir` tinyint(1) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cliente_contactos_cliente_id_activo_puede_recibir_index` (`cliente_id`,`activo`,`puede_recibir`),
  CONSTRAINT `cliente_contactos_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `cliente_contactos` VALUES
(1,2,'Luis',NULL,NULL,NULL,1,1,1,'2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `clientes`;
CREATE TABLE `clientes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `contacto` varchar(255) DEFAULT NULL,
  `telefono` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `clientes` VALUES
(1,'Cliente 1',NULL,NULL,NULL,NULL,NULL,1,'2026-12-20 21:47:47','2026-12-20 21:47:47'),
(2,'Cliente 2',NULL,NULL,NULL,NULL,NULL,1,'2026-12-20 21:47:47','2026-12-20 21:47:47'),
(3,'Cliente 3',NULL,NULL,NULL,NULL,NULL,1,'2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `despachos`;
CREATE TABLE `despachos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(255) DEFAULT NULL,
  `numero` varchar(255) NOT NULL,
  `secuencia` int(10) unsigned DEFAULT NULL,
  `numero_viaje` int(10) unsigned DEFAULT NULL,
  `orden_compra` varchar(255) DEFAULT NULL,
  `orden_trabajo_id` bigint(20) unsigned DEFAULT NULL,
  `fecha` date DEFAULT NULL,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `hora_salida` time DEFAULT NULL,
  `factura` varchar(255) DEFAULT NULL,
  `cliente` varchar(255) DEFAULT NULL,
  `contacto` varchar(255) DEFAULT NULL,
  `telefono` varchar(255) DEFAULT NULL,
  `direccion_entrega` varchar(255) DEFAULT NULL,
  `cliente_contacto_id` bigint(20) unsigned DEFAULT NULL,
  `transporte_id` bigint(20) unsigned DEFAULT NULL,
  `transportista` varchar(255) DEFAULT NULL,
  `placa` varchar(255) DEFAULT NULL,
  `conductor` varchar(255) DEFAULT NULL,
  `verificacion` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`verificacion`)),
  `doc_certificado` tinyint(1) DEFAULT NULL,
  `firma_reciclaje` varchar(255) DEFAULT NULL,
  `firma_adicional_1_personal_id` bigint(20) unsigned DEFAULT NULL,
  `firma_adicional_1_nombre` varchar(255) DEFAULT NULL,
  `firma_adicional_1_cargo` varchar(255) DEFAULT NULL,
  `firma_adicional_2_personal_id` bigint(20) unsigned DEFAULT NULL,
  `firma_adicional_2_nombre` varchar(255) DEFAULT NULL,
  `firma_adicional_2_cargo` varchar(255) DEFAULT NULL,
  `firma_cliente` varchar(255) DEFAULT NULL,
  `firma_chofer` varchar(255) DEFAULT NULL,
  `estado` enum('parcial','completo') NOT NULL DEFAULT 'parcial',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `despachos_numero_unique` (`numero`),
  KEY `despachos_orden_trabajo_id_foreign` (`orden_trabajo_id`),
  KEY `despachos_cliente_id_foreign` (`cliente_id`),
  KEY `despachos_cliente_contacto_id_foreign` (`cliente_contacto_id`),
  KEY `despachos_transporte_id_foreign` (`transporte_id`),
  KEY `despachos_firma_adicional_1_personal_id_foreign` (`firma_adicional_1_personal_id`),
  KEY `despachos_firma_adicional_2_personal_id_foreign` (`firma_adicional_2_personal_id`),
  CONSTRAINT `despachos_cliente_contacto_id_foreign` FOREIGN KEY (`cliente_contacto_id`) REFERENCES `cliente_contactos` (`id`) ON DELETE SET NULL,
  CONSTRAINT `despachos_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `despachos_firma_adicional_1_personal_id_foreign` FOREIGN KEY (`firma_adicional_1_personal_id`) REFERENCES `personal` (`id`) ON DELETE SET NULL,
  CONSTRAINT `despachos_firma_adicional_2_personal_id_foreign` FOREIGN KEY (`firma_adicional_2_personal_id`) REFERENCES `personal` (`id`) ON DELETE SET NULL,
  CONSTRAINT `despachos_orden_trabajo_id_foreign` FOREIGN KEY (`orden_trabajo_id`) REFERENCES `ordenes_trabajo` (`id`) ON DELETE SET NULL,
  CONSTRAINT `despachos_transporte_id_foreign` FOREIGN KEY (`transporte_id`) REFERENCES `transportes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `despachos` VALUES
(1,NULL,'F001-2026-001',NULL,NULL,NULL,1,NULL,2,NULL,NULL,'Cliente 2',NULL,NULL,NULL,1,1,NULL,NULL,NULL,'{\"1\":1}',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'completo','2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `etiquetas`;
CREATE TABLE `etiquetas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `orden_trabajo_id` bigint(20) unsigned DEFAULT NULL,
  `fecha_entrega` date DEFAULT NULL,
  `proveedor` varchar(255) NOT NULL DEFAULT 'Berny Rodriguez',
  `empresa` varchar(255) NOT NULL DEFAULT 'RECICLAJE DE ENVASES INDUSTRIALES',
  `codigo_ot` varchar(255) DEFAULT NULL,
  `calibre` varchar(255) DEFAULT NULL,
  `numero_lote` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `etiquetas_orden_trabajo_id_foreign` (`orden_trabajo_id`),
  CONSTRAINT `etiquetas_orden_trabajo_id_foreign` FOREIGN KEY (`orden_trabajo_id`) REFERENCES `ordenes_trabajo` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `etiquetas` VALUES
(1,1,NULL,'Berny Rodriguez','RECICLAJE DE ENVASES INDUSTRIALES',NULL,NULL,'REI-20260815-001-001','2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `informe_estanon_lineas`;
CREATE TABLE `informe_estanon_lineas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `informe_estanon_id` bigint(20) unsigned NOT NULL,
  `boleta_id` bigint(20) unsigned DEFAULT NULL,
  `detalle_indice` int(10) unsigned NOT NULL DEFAULT 0,
  `boleta_numero` varchar(40) NOT NULL,
  `boleta_fecha` date NOT NULL,
  `tipo_envase` varchar(255) NOT NULL,
  `cantidad` int(10) unsigned NOT NULL DEFAULT 0,
  `peso` decimal(12,2) DEFAULT NULL,
  `comentario_origen` text DEFAULT NULL,
  `comentario_manual` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `informe_estanon_linea_fuente_unique` (`informe_estanon_id`,`boleta_id`,`detalle_indice`),
  KEY `informe_estanon_lineas_informe_estanon_id_boleta_numero_index` (`informe_estanon_id`,`boleta_numero`),
  CONSTRAINT `informe_estanon_lineas_informe_estanon_id_foreign` FOREIGN KEY (`informe_estanon_id`) REFERENCES `informes_estanones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `informe_estanon_lineas` VALUES
(1,1,1,0,'0457','2026-08-10','Estañones de Metal Primera',10,120.00,NULL,NULL,'2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `informes_estanones`;
CREATE TABLE `informes_estanones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `numero` bigint(20) unsigned NOT NULL,
  `codigo` varchar(40) NOT NULL,
  `periodo` date NOT NULL,
  `fecha_informe` date NOT NULL,
  `proveedor_id` bigint(20) unsigned NOT NULL,
  `proveedor_nombre` varchar(255) NOT NULL,
  `gerente_nombre` varchar(255) DEFAULT NULL,
  `aprobado_nombre` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `informes_estanones_periodo_proveedor_unique` (`periodo`,`proveedor_id`),
  UNIQUE KEY `informes_estanones_numero_unique` (`numero`),
  UNIQUE KEY `informes_estanones_codigo_unique` (`codigo`),
  KEY `informes_estanones_proveedor_id_periodo_index` (`proveedor_id`,`periodo`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `informes_estanones` VALUES
(1,1,'IE-202608-0001','2026-08-01','2026-08-31',1,'Recolector Norte',NULL,NULL,'2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `ordenes_trabajo`;
CREATE TABLE `ordenes_trabajo` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `numero` varchar(255) NOT NULL,
  `codigo` varchar(255) DEFAULT NULL,
  `numero_viaje` int(10) unsigned DEFAULT NULL,
  `secuencia` int(10) unsigned DEFAULT NULL,
  `fecha` date DEFAULT NULL,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `cliente` varchar(255) NOT NULL,
  `contacto` varchar(255) DEFAULT NULL,
  `orden_compra` varchar(255) DEFAULT NULL,
  `responsable` varchar(255) DEFAULT NULL,
  `supervisor` varchar(255) DEFAULT NULL,
  `prioridad` enum('alta','media','baja') NOT NULL DEFAULT 'media',
  `codigo_lote` varchar(255) DEFAULT NULL,
  `tipo_envase` enum('metalico','plastico','ibc') NOT NULL DEFAULT 'metalico',
  `capacidad` varchar(255) DEFAULT NULL,
  `cant_procedencia` int(10) unsigned DEFAULT NULL,
  `cant_procedencia_comentario` varchar(255) DEFAULT NULL,
  `cant_procesar` int(10) unsigned DEFAULT NULL,
  `cant_procesar_comentario` varchar(255) DEFAULT NULL,
  `cantidad` int(10) unsigned DEFAULT NULL,
  `cantidad_comentario` varchar(255) DEFAULT NULL,
  `cliente_entregar` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`cliente_entregar`)),
  `servicios` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`servicios`)),
  `observacion_servicios` text DEFAULT NULL,
  `equipos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`equipos`)),
  `hora_inicio` time DEFAULT NULL,
  `hora_fin` time DEFAULT NULL,
  `presion_aire` varchar(255) DEFAULT NULL,
  `pintura` varchar(255) DEFAULT NULL,
  `thinner` varchar(255) DEFAULT NULL,
  `desechos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`desechos`)),
  `epp` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`epp`)),
  `elaboro` varchar(255) DEFAULT NULL,
  `reviso` varchar(255) DEFAULT NULL,
  `aprobo` varchar(255) DEFAULT NULL,
  `estado` enum('pendiente','finalizada','archivada') NOT NULL DEFAULT 'pendiente',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ordenes_trabajo_numero_unique` (`numero`),
  KEY `ordenes_trabajo_cliente_id_foreign` (`cliente_id`),
  CONSTRAINT `ordenes_trabajo_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `ordenes_trabajo` VALUES
(1,'OT-2026-08-15001','OT-001',NULL,NULL,NULL,2,'Cliente 2',NULL,NULL,NULL,NULL,'media','REI-20260815-001-001','metalico',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'{\"a\":true}',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'finalizada','2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `perfil_negocio`;
CREATE TABLE `perfil_negocio` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL DEFAULT 'RECICLAJE DE ENVASES INDUSTRIALES',
  `id_pyme` varchar(255) DEFAULT '32442',
  `direccion` varchar(255) DEFAULT NULL,
  `telefono` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `frase_pdf` text DEFAULT NULL,
  `color_primario` varchar(255) NOT NULL DEFAULT '#0B3C74',
  `color_secundario` varchar(255) NOT NULL DEFAULT '#c9971f',
  `logo` varchar(255) DEFAULT NULL,
  `logo_pyme` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `recaptcha_site` varchar(255) DEFAULT NULL,
  `recaptcha_secret` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `perfil_negocio` VALUES
(1,'RECICLAJE DE ENVASES INDUSTRIALES','32442',NULL,NULL,NULL,'Frase \"con comillas\" y \\ barra','#0B3C74','#c9971f',NULL,NULL,'2026-12-20 21:47:47','2026-12-20 21:47:47',NULL,NULL);
DROP TABLE IF EXISTS `proveedores`;
CREATE TABLE `proveedores` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `cedula` varchar(255) DEFAULT NULL,
  `telefono` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `tipo` varchar(255) DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `proveedores` VALUES
(1,'Recolector Norte',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `transportes`;
CREATE TABLE `transportes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `transportista` varchar(255) NOT NULL,
  `conductor` varchar(255) DEFAULT NULL,
  `placa` varchar(255) DEFAULT NULL,
  `vehiculo` varchar(255) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `transportes` VALUES
(1,'Transportes Mora',NULL,NULL,NULL,1,'2026-12-20 21:47:47','2026-12-20 21:47:47');
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `username` varchar(255) DEFAULT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'user',
  `permisos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`permisos`)),
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `email` varchar(255) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_username_unique` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `users` VALUES
(1,'Berny Rodríguez','berny','admin','[]',1,'berny@rei.test',NULL,'$2y$12$SzWJOcUlf.XJzgL5YrIK5.iNXQOLrTPhHf1MoNYl399St0cMLYtBe',NULL,'2026-12-20 21:47:46','2026-12-20 21:47:46'),
(2,'Ana O\'Neil','ana','user','[\"boletas\",\"despachos\"]',1,'ana@rei.test',NULL,'$2y$12$atHIy8IZ5FQkIvaD7bnJ4e/AWl8eD76LNJ2KhrJ6l7paal.1tKT1W',NULL,'2026-12-20 21:47:47','2026-12-20 21:47:47');
