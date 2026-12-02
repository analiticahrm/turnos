-- =====================================================================
-- Alcance por EMPRESA de cada usuario (nómina y personal de enfermería).
-- Sirve para que, por ejemplo, Talento Humano de S&A vea solo la nómina de su personal, mientras Talento Humano del
-- Hospital sigue viendo la de todas las empresas.
--
-- Regla: un usuario SIN filas en usuario_empresa ve todas las empresas (como hasta ahora). Con filas, solo ve las
-- empresas marcadas. Se asigna en Coordinación de enfermería > Roles y permisos > Usuarios > "Empresas que puede ver".
-- El administrador ve siempre todo.
--
-- Subir primero los archivos PHP/JS nuevos (funcionan con y sin esta tabla: sin ella nadie queda limitado) y después
-- correr este script. Se puede correr más de una vez. MariaDB 10.4+. Importar como UTF-8.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS usuario_empresa (
    IdUsuario INT(11) NOT NULL,
    IdEmpresa INT(11) NOT NULL,
    FechaAsignacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    AsignadoPor VARCHAR(100) DEFAULT NULL,
    PRIMARY KEY (IdUsuario, IdEmpresa),
    KEY idx_usuario_empresa_empresa (IdEmpresa),
    CONSTRAINT usuario_empresa_ibfk_usuario FOREIGN KEY (IdUsuario) REFERENCES usuario (IdUsuario) ON DELETE CASCADE ON UPDATE CASCADE,
    -- RESTRICT a propósito: si se pudiera borrar la empresa en cascada, un usuario limitado solo a ella quedaría sin
    -- filas y pasaría a ver TODAS las empresas.
    CONSTRAINT usuario_empresa_ibfk_empresa FOREIGN KEY (IdEmpresa) REFERENCES empresa (IdEmpresa) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci
  COMMENT='Empresas que puede ver cada usuario en nómina y personal; sin filas = todas';

-- Las sesiones abiertas recargan sus permisos en unos segundos.
UPDATE enfermeria_parametro SET Valor = CAST(Valor AS UNSIGNED) + 1 WHERE Clave = 'PERMISOS_VERSION';
