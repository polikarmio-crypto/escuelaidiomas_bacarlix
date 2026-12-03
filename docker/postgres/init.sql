CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS "pg_trgm";
CREATE EXTENSION IF NOT EXISTS "btree_gin";

SET timezone = 'America/La_Paz';

CREATE SCHEMA IF NOT EXISTS auditoria;

COMMENT ON DATABASE escuela_idiomas IS 'Base de datos del Sistema de Gestión Académica de la Escuela de Idiomas del Ejército (EIE) - Normalizada hasta 5FN';
