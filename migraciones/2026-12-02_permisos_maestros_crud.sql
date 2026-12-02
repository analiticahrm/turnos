-- Permisos por operación en los maestros de enfermería (2026-12-02).
-- Antes cada maestro tenía un solo permiso "<maestro>.gestionar" que daba ver, crear, editar y eliminar juntos. Ahora
-- son cuatro: <maestro>.ver, <maestro>.crear, <maestro>.editar y <maestro>.eliminar (Modelo/PermisosCatalogo.php).
-- Maestros: enfermeros, perfiles, excepciones, servicios, generalidades, tiposturno, esquemas, empresas.
--
-- Esta migración convierte cada "gestionar" en las cuatro operaciones, así nadie gana ni pierde acceso. El código ya
-- lee las filas viejas como las cuatro operaciones, de modo que da igual si se sube primero el código o se corre
-- primero esto. Se puede ejecutar más de una vez: INSERT IGNORE no duplica y el DELETE ya no encuentra filas.

-- 1) Permisos de los roles.
INSERT IGNORE INTO rol_accion (IdRol, CodigoAccion, Alcance)
SELECT ra.IdRol, CONCAT(SUBSTRING_INDEX(ra.CodigoAccion, '.', 1), '.', o.Operacion), 'todos'
FROM rol_accion ra
JOIN (SELECT 'ver' AS Operacion UNION ALL SELECT 'crear' UNION ALL SELECT 'editar' UNION ALL SELECT 'eliminar') o
WHERE ra.CodigoAccion IN ('enfermeros.gestionar', 'perfiles.gestionar', 'excepciones.gestionar', 'servicios.gestionar',
                          'generalidades.gestionar', 'tiposturno.gestionar', 'esquemas.gestionar', 'empresas.gestionar');

DELETE FROM rol_accion
WHERE CodigoAccion IN ('enfermeros.gestionar', 'perfiles.gestionar', 'excepciones.gestionar', 'servicios.gestionar',
                       'generalidades.gestionar', 'tiposturno.gestionar', 'esquemas.gestionar', 'empresas.gestionar');

-- 2) Excepciones por usuario (permitir o denegar): se conserva el efecto en las cuatro operaciones.
INSERT IGNORE INTO usuario_accion (IdUsuario, CodigoAccion, Efecto, Alcance)
SELECT ua.IdUsuario, CONCAT(SUBSTRING_INDEX(ua.CodigoAccion, '.', 1), '.', o.Operacion), ua.Efecto, 'todos'
FROM usuario_accion ua
JOIN (SELECT 'ver' AS Operacion UNION ALL SELECT 'crear' UNION ALL SELECT 'editar' UNION ALL SELECT 'eliminar') o
WHERE ua.CodigoAccion IN ('enfermeros.gestionar', 'perfiles.gestionar', 'excepciones.gestionar', 'servicios.gestionar',
                          'generalidades.gestionar', 'tiposturno.gestionar', 'esquemas.gestionar', 'empresas.gestionar');

DELETE FROM usuario_accion
WHERE CodigoAccion IN ('enfermeros.gestionar', 'perfiles.gestionar', 'excepciones.gestionar', 'servicios.gestionar',
                       'generalidades.gestionar', 'tiposturno.gestionar', 'esquemas.gestionar', 'empresas.gestionar');

-- 3) Las sesiones abiertas recargan sus permisos en unos segundos.
UPDATE enfermeria_parametro SET Valor = CAST(Valor AS UNSIGNED) + 1 WHERE Clave = 'PERMISOS_VERSION';
