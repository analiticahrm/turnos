-- =====================================================================
-- Parametrización de CUPS (Vista/FormularioCups.php): máximo de CUPS a pagar por cirugía.
-- Antes CantidadCupsBase era el tope TOTAL por cirugía y los CUPS de alto valor solo cambiaban el porcentaje.
-- Ahora cada especialidad tiene dos cifras:
--   CantidadCupsBase   = cuántos CUPS normales (base) se pagan como máximo, p. ej. 2
--   CantidadMaximaCups = cuántos CUPS se pagan en total por cirugía (base + alto valor), p. ej. 4
-- Los de alto valor se pagan primero (hasta el máximo) y los base completan hasta CantidadCupsBase sin pasar el máximo:
--   2 base + 2 alto valor -> 4  ·  3 alto valor + 1 base -> 4  ·  4 alto valor -> 4, ninguno base
--   3 base -> 2  ·  1 CUPS -> 1
-- La regla nueva aplica desde la liquidación de diciembre 2026 (Cirugia::INICIO_REGLAS_CUPS); los meses anteriores
-- se recalculan igual que antes.
--
-- Qué hace: agrega la columna y la llena con CantidadCupsBase (el tope de hoy), así nada cambia hasta que alguien
-- suba el máximo desde el formulario.
-- Los archivos PHP funcionan con y sin esta migración (sin la columna, el máximo es CantidadCupsBase).
-- Se puede volver a correr sin problema. MariaDB 10.4+. Importar como UTF-8.
-- =====================================================================
SET NAMES utf8mb4;

-- Respaldo de la tabla tal como está (sirve para volver atrás). Si ya existe de una corrida anterior, se conserva.
CREATE TABLE IF NOT EXISTS respaldo_parametrizacion_cups_20261127 AS SELECT * FROM parametrizacion_cups;

ALTER TABLE parametrizacion_cups
    ADD COLUMN IF NOT EXISTS CantidadMaximaCups INT NULL DEFAULT NULL
        COMMENT 'Máximo de CUPS a pagar por cirugía (base + alto valor). NULL = igual a CantidadCupsBase'
        AFTER CantidadCupsBase;

UPDATE parametrizacion_cups
   SET CantidadMaximaCups = CantidadCupsBase
 WHERE CantidadMaximaCups IS NULL;

-- Para dejar una especialidad con 2 base y hasta 4 en total, desde el formulario o así:
--   UPDATE parametrizacion_cups SET CantidadMaximaCups = 4 WHERE IdEspecialidad = <id> AND EstadoParametrizacion = 1;
