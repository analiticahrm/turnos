-- Almuerzo (descanso no pagado) dentro de un tipo de turno, 2026-12-02.
--
-- El turno "9" de enfermería es 07:00–12:00 + 13:00–17:00: la persona entra a las 7, sale a almorzar de 12 a 1 y sale a
-- las 5. Trabaja (y se le pagan) 9 horas. Como el catálogo no tenía almuerzo, el tipo estaba como 07:00–16:00 para que la
-- duración diera 9, y el cuadro y el portal mostraban salida a las 4.
--
--   1) tipoturno.DescansoInicio / DescansoFin (opcionales). Duración del tipo = de inicio a fin, menos el almuerzo.
--   2) El tipo "9" (07:00–16:00) pasa a 07:00–17:00 con almuerzo 12:00–13:00. Sigue siendo de 9 horas.
--   3) Los turnos ya programados de ese tipo (todas las fechas) pasan de las 16:00 a las 17:00, con respaldo en
--      respaldo_te_turno9_20261202. Así los cruces y el portal quedan con la hora real de salida.
--
-- La nómina (Modelo/LiquidadorNomina.php + MotorNomina::sinDescansos) descuenta el almuerzo: esos turnos siguen pagando
-- 9 horas diurnas, igual que antes.
--
-- ORDEN: primero subir los archivos y DESPUÉS correr esta migración. Si se corre con los archivos viejos, la nómina
-- contaría 10 horas en cada turno "9" (de 7 a 5 sin descontar el almuerzo). Los archivos nuevos sin la migración
-- funcionan igual que antes.
--
-- Se puede ejecutar más de una vez. Sintaxis MariaDB (ADD COLUMN IF NOT EXISTS).

-- 1) Columnas del almuerzo
ALTER TABLE tipoturno
    ADD COLUMN IF NOT EXISTS DescansoInicio TIME NULL DEFAULT NULL COMMENT 'almuerzo: inicio (no se paga)' AFTER HoraFin,
    ADD COLUMN IF NOT EXISTS DescansoFin TIME NULL DEFAULT NULL COMMENT 'almuerzo: fin' AFTER DescansoInicio;

-- 2) Tipo "9": de 07:00–16:00 a 07:00–17:00 con almuerzo de 12:00 a 13:00 (solo si sigue con el horario viejo)
UPDATE tipoturno
SET HoraFin = '17:00:00', DescansoInicio = '12:00:00', DescansoFin = '13:00:00', Horas = 9.0
WHERE Codigo = '9' AND HoraInicio = '07:00:00' AND HoraFin = '16:00:00';

-- 3) Turnos ya programados del tipo "9" que siguen en 07:00–16:00: respaldo y luego salida a las 17:00
CREATE TABLE IF NOT EXISTS respaldo_te_turno9_20261202 AS
SELECT te.IdTurnoEnfermeria, te.IdTipoTurno, te.FechaTurnoEnfermeria, te.FechaHoraInicio, te.FechaHoraFin
FROM turno_enfermeria te
INNER JOIN tipoturno tt ON tt.IdTipoTurno = te.IdTipoTurno
WHERE tt.Codigo = '9'
  AND TIME(te.FechaHoraInicio) = '07:00:00' AND TIME(te.FechaHoraFin) = '16:00:00'
  AND DATE(te.FechaHoraFin) = DATE(te.FechaHoraInicio);

UPDATE turno_enfermeria te
INNER JOIN tipoturno tt ON tt.IdTipoTurno = te.IdTipoTurno
SET te.FechaHoraFin = CONCAT(DATE(te.FechaHoraInicio), ' 17:00:00')
WHERE tt.Codigo = '9' AND tt.HoraFin = '17:00:00' AND tt.DescansoInicio = '12:00:00'
  AND TIME(te.FechaHoraInicio) = '07:00:00' AND TIME(te.FechaHoraFin) = '16:00:00'
  AND DATE(te.FechaHoraFin) = DATE(te.FechaHoraInicio);

-- Comprobación: el tipo "9" debe salir 07:00–17:00, almuerzo 12:00–13:00, 9 horas; y los turnos, todos hasta las 17:00
SELECT Codigo, Nombre, HoraInicio, HoraFin, DescansoInicio, DescansoFin, Horas FROM tipoturno WHERE Codigo = '9';
SELECT TIME(te.FechaHoraInicio) AS Entra, TIME(te.FechaHoraFin) AS Sale, COUNT(*) AS Turnos
FROM turno_enfermeria te INNER JOIN tipoturno tt ON tt.IdTipoTurno = te.IdTipoTurno
WHERE tt.Codigo = '9'
GROUP BY TIME(te.FechaHoraInicio), TIME(te.FechaHoraFin);
