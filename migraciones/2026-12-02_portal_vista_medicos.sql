-- Permiso "Ir a la vista de médicos" (medicos.acceder), 2026-12-02.
-- Quien entra al portal de enfermería (roles Enfermero / Auxiliar, o un rol con "Entrar al portal") solo puede abrir la
-- vista de médicos (Vista/index.php y las pantallas con el menú de médicos) si tiene este permiso. A quien no entra al
-- portal no le cambia nada (Permisos::puedeVistaMedicos).
--
-- Esta migración se lo da a todos los roles menos Enfermero, Auxiliar y Administrador (el administrador ya lo tiene
-- todo): así un coordinador con portal sigue pasando a la vista de médicos como hoy y los enfermeros no. A un enfermero
-- puntual se le da con una excepción en Roles y permisos > Por usuario.
--
-- Mientras no exista la marca VISTA_MEDICOS_SEMBRADA el código sigue la regla anterior (no pasan los roles de
-- enfermería ni quien solo tiene acciones del portal), así que da igual qué se sube primero. Se puede ejecutar más de
-- una vez: con la marca ya puesta no vuelve a sembrar (no deshace lo que luego se quite en Roles y permisos).

-- 1) Sembrar el permiso en los roles (solo la primera vez).
INSERT IGNORE INTO rol_accion (IdRol, CodigoAccion, Alcance)
SELECT r.IdRol, 'medicos.acceder', 'todos'
FROM rol r
WHERE COALESCE(r.CodigoRol, '') NOT IN ('ADMIN', 'ENFERMERO', 'AUXILIAR')
  AND r.TipoRol NOT IN ('Enfermero', 'Auxiliar')
  AND r.TipoRol NOT LIKE '%Administrador%'
  AND NOT EXISTS (SELECT 1 FROM enfermeria_parametro p WHERE p.Clave = 'VISTA_MEDICOS_SEMBRADA');

-- 2) Marca: desde aquí manda el permiso.
INSERT IGNORE INTO enfermeria_parametro (Clave, Valor, Descripcion)
VALUES ('VISTA_MEDICOS_SEMBRADA', '1', 'Permiso medicos.acceder sembrado en los roles (migración 2026-12-02_portal_vista_medicos).');

-- 3) Las sesiones abiertas recargan sus permisos en unos segundos.
UPDATE enfermeria_parametro SET Valor = CAST(Valor AS UNSIGNED) + 1 WHERE Clave = 'PERMISOS_VERSION';
