-- Permiso "Ir a la vista de médicos" (medicos.acceder), 2026-12-02.
-- El único camino a la vista de médicos (Vista/index.php y las pantallas con el menú de médicos) es el logo de la
-- Coordinación (CoordinacionEnfermeria.php), y este permiso decide si el logo lleva allá, para cualquier rol
-- (Permisos::logoLlevaAMedicos). Quien entra al portal de enfermería (roles Enfermero / Auxiliar, o un rol con "Entrar
-- al portal") además necesita acceso a la Coordinación; sin ella nunca pasa (Permisos::puedeVistaMedicos).
--
-- Esta migración se lo da a todos los roles menos Administrador (el administrador ya lo tiene todo). Así:
--   - Coordinadores, Talento Humano, Nómina y Subgerencia: el logo de la Coordinación los lleva a la vista de médicos.
--   - Un enfermero o auxiliar sigue sin ir a la vista de médicos mientras no tenga acceso a la Coordinación; si se le da
--     (por ejemplo con una excepción en Roles y permisos > Por usuario), el logo de la Coordinación ya lo lleva.
--   - Para impedírselo a alguien que sí tiene Coordinación: quitar el permiso al rol o "Denegar" al usuario.
--
-- Mientras no exista la marca VISTA_MEDICOS_SEMBRADA el código sigue la regla anterior, así que da igual qué se sube
-- primero. Se puede ejecutar más de una vez, también si ya se había corrido la versión anterior de este archivo (que no
-- incluía a Enfermero ni Auxiliar): cada paso se hace una sola vez y no vuelve a dar lo que luego se quite.

-- 1) Primera vez: todos los roles menos Administrador.
INSERT IGNORE INTO rol_accion (IdRol, CodigoAccion, Alcance)
SELECT r.IdRol, 'medicos.acceder', 'todos'
FROM rol r
WHERE COALESCE(r.CodigoRol, '') <> 'ADMIN'
  AND r.TipoRol NOT LIKE '%Administrador%'
  AND NOT EXISTS (SELECT 1 FROM enfermeria_parametro p WHERE p.Clave = 'VISTA_MEDICOS_SEMBRADA');

-- 2) Si ya se había corrido la versión anterior (sin Enfermero ni Auxiliar): se les agrega una sola vez.
INSERT IGNORE INTO rol_accion (IdRol, CodigoAccion, Alcance)
SELECT r.IdRol, 'medicos.acceder', 'todos'
FROM rol r
WHERE (r.CodigoRol IN ('ENFERMERO', 'AUXILIAR') OR r.TipoRol IN ('Enfermero', 'Auxiliar'))
  AND NOT EXISTS (SELECT 1 FROM enfermeria_parametro p WHERE p.Clave = 'VISTA_MEDICOS_ENFERMERIA');

-- 3) Marcas: desde aquí manda el permiso.
INSERT IGNORE INTO enfermeria_parametro (Clave, Valor, Descripcion)
VALUES ('VISTA_MEDICOS_SEMBRADA', '1', 'Permiso medicos.acceder sembrado en los roles (migración 2026-12-02_portal_vista_medicos).');
INSERT IGNORE INTO enfermeria_parametro (Clave, Valor, Descripcion)
VALUES ('VISTA_MEDICOS_ENFERMERIA', '1', 'Permiso medicos.acceder agregado a Enfermero y Auxiliar (migración 2026-12-02_portal_vista_medicos).');

-- 4) Las sesiones abiertas recargan sus permisos en unos segundos.
UPDATE enfermeria_parametro SET Valor = CAST(Valor AS UNSIGNED) + 1 WHERE Clave = 'PERMISOS_VERSION';
