CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS "pg_trgm";
CREATE EXTENSION IF NOT EXISTS "btree_gin";

SET timezone = 'America/La_Paz';

CREATE SCHEMA IF NOT EXISTS auditoria;

COMMENT ON DATABASE escuela_idiomas IS 'Base de datos del Sistema de Gestión Académica de la Escuela de Idiomas del Ejército (EIE) - Normalizada hasta 5FN';

-- Tablas base requeridas por Laravel (CACHE_STORE=database) y Auditoría antes de triggers PL/pgSQL
CREATE TABLE IF NOT EXISTS cache (
    "key" VARCHAR(255) PRIMARY KEY,
    "value" TEXT NOT NULL,
    "expiration" INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS cache_locks (
    "key" VARCHAR(255) PRIMARY KEY,
    "owner" VARCHAR(255) NOT NULL,
    "expiration" INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS log_auditoria (
    id_log BIGSERIAL PRIMARY KEY,
    id_usuario BIGINT NULL,
    accion_log VARCHAR(100) NOT NULL,
    tabla_afectada_log VARCHAR(80) NULL,
    registro_id_log BIGINT NULL,
    datos_anteriores_log JSON NULL,
    datos_nuevos_log JSON NULL,
    modulo_log VARCHAR(50) NULL,
    nivel_log VARCHAR(20) NOT NULL DEFAULT 'INFO',
    ip_origen_log VARCHAR(45) NULL,
    detalles_log JSONB NULL,
    created_at TIMESTAMP(0) WITHOUT TIME ZONE NULL,
    updated_at TIMESTAMP(0) WITHOUT TIME ZONE NULL
);

CREATE INDEX IF NOT EXISTS idx_log_auditoria_modulo_nivel ON log_auditoria (modulo_log, nivel_log);
CREATE INDEX IF NOT EXISTS idx_log_auditoria_created_at ON log_auditoria (created_at);

