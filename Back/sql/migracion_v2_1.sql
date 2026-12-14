-- ============================================================================
-- AVLA Autosgestor · Migración v2.0.0 -> v2.1.0
-- Haz copia de seguridad antes de ejecutar. No es reversible automáticamente.
-- ============================================================================

ALTER TABLE administrador
  ADD COLUMN cambio_contrasena_pendiente tinyint(1) NOT NULL DEFAULT 1;

ALTER TABLE cliente
  ADD COLUMN email_verificado tinyint(1) NOT NULL DEFAULT 0;

-- Las cuentas existentes se mantienen activas; las nuevas requieren verificar email.
UPDATE cliente SET email_verificado = 1;

CREATE TABLE sesion (
  id            varchar(128) NOT NULL,
  datos         mediumblob   NOT NULL,
  actualizado   int unsigned NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sesion_actualizado (actualizado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE registro_actividad (
  id               bigint unsigned NOT NULL AUTO_INCREMENT,
  administrador_id int DEFAULT NULL,
  accion           varchar(60) NOT NULL,
  entidad          varchar(60) NOT NULL,
  entidad_id       bigint DEFAULT NULL,
  fecha            timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip               varchar(45) DEFAULT NULL,
  detalles         text DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_actividad_fecha (fecha),
  KEY idx_actividad_admin_fecha (administrador_id, fecha),
  KEY idx_actividad_entidad (entidad, entidad_id),
  CONSTRAINT fk_actividad_administrador
    FOREIGN KEY (administrador_id) REFERENCES administrador (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE token_cliente (
  id          bigint unsigned NOT NULL AUTO_INCREMENT,
  cliente_id  int NOT NULL,
  tipo        varchar(30) NOT NULL,
  token_hash  char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  creado_en   timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira_en   datetime NOT NULL,
  usado_en    datetime DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_token_cliente_hash (token_hash),
  KEY idx_token_cliente_tipo (cliente_id, tipo, expira_en),
  CONSTRAINT chk_token_cliente_tipo
    CHECK (tipo IN ('verificacion_email', 'recuperacion_contrasena')),
  CONSTRAINT fk_token_cliente_cliente
    FOREIGN KEY (cliente_id) REFERENCES cliente (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE limite_api (
  ip_hash       char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ventana_inicio datetime NOT NULL,
  peticiones    smallint unsigned NOT NULL,
  PRIMARY KEY (ip_hash),
  KEY idx_limite_api_ventana (ventana_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO schema_version (version) VALUES ('2.1.0');
