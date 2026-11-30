<?php
class Cirugia{
    /**
     * Primer día del corte de la liquidación de DICIEMBRE 2026 (23-nov-2026 a 22-dic-2026). Para periodos que empiezan
     * en esta fecha o después, los honorarios se calculan con cteReglasDesdeDiciembre2026():
     *  1. Una fila repetida del mismo procedimiento, al mismo médico y en la misma cirugía (mismo OIDCirugia, o misma
     *     hora si OIDCirugia = 0) se paga una sola vez: la copia no ocupa cupo.
     *  2. Cupos por cirugía (parametrización de la especialidad, Vista/FormularioCups.php):
     *       - CantidadMaximaCups = total a pagar sumando base y alto valor (sin la columna o NULL: CantidadCupsBase).
     *       - Los CUPS de alto valor (parametrizacion_cups_detalle con EsAltoCosto = 1) se pagan primero, hasta el máximo.
     *       - Los base completan hasta CantidadCupsBase sin pasar el máximo.
     *     Ej. base 2 y máximo 4: 2 base + 2 alto -> 4; 3 alto + 1 base -> 4; 4 alto -> 4 y ningún base; 3 base -> 2.
     *     El cupo es por cirugía completa: lo facturado en cortes anteriores ya lo ocupó, así que facturar parte de la
     *     cirugía en otro mes no da cupos extra.
     *  3. Dentro de cada tipo, el orden es GrupoQX y ValorFacturacion de mayor a menor; los empates se resuelven siempre
     *     igual (mayor honorario y luego IdCirugia) para que el total liquidado y el detalle escojan las mismas filas.
     * Los periodos anteriores siguen con la consulta original sin cambios, para que se recalculen igual que antes.
     * Algunas especialidades empiezan antes: ver INICIO_REGLAS_POR_ESPECIALIDAD.
     */
    const INICIO_REGLAS_CUPS = '2026-11-23';

    /**
     * Especialidades que usan las reglas nuevas antes que las demás: IdEspecialidad => primer día del corte.
     * Ginecología y Obstetricia (53): desde la liquidación de NOVIEMBRE 2026 (corte 23-oct a 22-nov), al estrenar su
     * parametrización con máximo 4 por cirugía y CUPS de alto valor. Aplica a los médicos de esa especialidad (rol de
     * cirujano); sus anestesiólogos y las demás especialidades siguen con INICIO_REGLAS_CUPS.
     * Ej. ingreso 1187429: uretrocolpopexia (alto) + colporrafia con reparación (alto) + histeropexia (normal) -> se
     * pagan los 3; con la regla anterior solo 2 y el empate de Grupo QX 07 dejaba por fuera la colporrafia.
     */
    const INICIO_REGLAS_POR_ESPECIALIDAD = [53 => '2026-10-23'];

    private $_inicioReglasPorMedico = [];

    private $_conexion;
    private $_IdCirugia;
    private $_FechaCirugia;
    private $_FechaFactura;
    private $_OIDCirugia;
    private $_Documento;
    private $_Nombre;
    private $_EPS;
    private $_Liqudar;
    private $_OIDEPS;
    private $_Procedimiento;
    private $_OIDProcedimiento;
    private $_GrupoQX;
    private $_ClaseQxProg;
    private $_Estado;
    private $_Ingreso;
    private $_ValorFacturacion;
    private $_Medico;
    private $_DocumnetoMedico;
    private $_Anestesiologo;
    private $_DocumnetoMedicoAnes;
    private $_Especialidad;

    function __construct($_conexion, $_IdCirugia, $_FechaCirugia, $_FechaFactura, $_OIDCirugia, $_Documento, $_Nombre, $_EPS, $_Liqudar, $_OIDEPS, $_Procedimiento, $_OIDProcedimiento, $_GrupoQX, $_ClaseQxProg, $_Estado, $_Ingreso, $_ValorFacturacion, $_Medico, $_DocumnetoMedico, $_Anestesiologo, $_DocumnetoMedicoAnes, $_Especialidad){
        $this->_conexion = $_conexion;
        $this->_IdCirugia = $_IdCirugia;
        $this->_FechaCirugia = $_FechaCirugia;
        $this->_FechaFactura = $_FechaFactura;
        $this->_OIDCirugia = $_OIDCirugia;
        $this->_Documento = $_Documento;
        $this->_Nombre = $_Nombre;
        $this->_EPS = $_EPS;
        $this->_Liqudar = $_Liqudar;
        $this->_OIDEPS = $_OIDEPS;
        $this->_Procedimiento = $_Procedimiento;
        $this->_OIDProcedimiento = $_OIDProcedimiento;
        $this->_GrupoQX= $_GrupoQX;
        $this->_ClaseQxProg= $_ClaseQxProg;
        $this->_Estado= $_Estado;
        $this->_Ingreso= $_Ingreso;
        $this->_ValorFacturacion= $_ValorFacturacion;
        $this->_Medico= $_Medico;
        $this->_DocumnetoMedico= $_DocumnetoMedico;
        $this->_Anestesiologo= $_Anestesiologo;
        $this->_DocumnetoMedicoAnes= $_DocumnetoMedicoAnes;
        $this->_Especialidad= $_Especialidad;
    }
    
    function _get($k)
    {
        return $this->$k;
    }
    
    function _set($k, $v)
    {
        $this->$k = $v;
    }
    
    function DocumentoMedicos($IdMedico) {
        $stmt = $this->_conexion->prepare("SELECT DocumentoMedico FROM medico WHERE IdMedico = :IdMedico");
        $stmt->bindValue(':IdMedico', $IdMedico);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
function obtenerHonorariosPorMedico($documentoMedico, $fechaInicio, $fechaFin)
{
    if ($this->usaReglasNuevas($fechaInicio, $documentoMedico)) {
        return $this->honorariosPorMedicoDesdeDiciembre2026($documentoMedico, $fechaInicio, $fechaFin);
    }

    $fechaInicioConHora = $fechaInicio . ' 00:00:00';
    $fechaFinConHora    = $fechaFin . ' 23:59:59';

    $sql = "
    WITH cirugias_rankeadas AS (
        SELECT
            c.*,
            DATE(c.FechaCirugia) AS fecha_cirugia,

            e_med.IdEspecialidad  AS IdEspecialidadMedico,
            e_anes.IdEspecialidad AS IdEspecialidadAnes,

            ROW_NUMBER() OVER (
                PARTITION BY c.Ingreso, DATE(c.FechaCirugia), e_med.IdEspecialidad
                ORDER BY c.GrupoQX DESC, c.ValorFacturacion DESC
            ) AS rn_medico,

            ROW_NUMBER() OVER (
                PARTITION BY c.Ingreso, DATE(c.FechaCirugia), e_anes.IdEspecialidad
                ORDER BY c.GrupoQX DESC, c.ValorFacturacion DESC
            ) AS rn_anes

        FROM cirugias c
        LEFT JOIN medico m_med
            ON c.DocumentoMedico = m_med.DocumentoMedico
        LEFT JOIN especialidad e_med
            ON m_med.IdEspecialidadMedico = e_med.IdEspecialidad

        LEFT JOIN medico m_anes
            ON c.DocumentoMedicoAnes = m_anes.DocumentoMedico
        LEFT JOIN especialidad e_anes
            ON m_anes.IdEspecialidadMedico = e_anes.IdEspecialidad

        WHERE (c.DocumentoMedico = ?
            OR c.DocumentoMedicoAnes = ?)
          AND c.FechaFactura BETWEEN ? AND ?

          /* 🔥 EXCLUIR CUPS QUE SE PAGAN POR EVENTO */
          AND NOT EXISTS (
              SELECT 1
              FROM cupsevento ce
              WHERE ce.Cups = c.OIDProcedimiento
                AND ce.DocumentoMedico = ?
          )
    ),

    cirugias_con_porcentajes AS (
        SELECT
            cr.*,

            /* ===== PORCENTAJE CIRUJANO ===== */
            CASE
                WHEN pc_med.IdParametrizacion IS NULL
                    THEN 0

                WHEN pcd_med.OIDCups IS NOT NULL
                     AND cr.rn_medico <= pc_med.CantidadCupsBase
                    THEN pcd_med.PorcentajeAplicado

                WHEN pcd_med.OIDCups IS NULL
                     AND cr.rn_medico <= pc_med.CantidadCupsBase
                    THEN pc_med.PorcentajeBase

                ELSE 0
            END AS porcentaje_cirujano,

            /* ===== PORCENTAJE ANESTESIOLOGO ===== */
            CASE
                WHEN pc_anes.IdParametrizacion IS NULL
                    THEN 0

                WHEN pcd_anes.OIDCups IS NOT NULL
                     AND cr.rn_anes <= pc_anes.CantidadCupsBase
                    THEN pcd_anes.PorcentajeAplicado

                WHEN pcd_anes.OIDCups IS NULL
                     AND cr.rn_anes <= pc_anes.CantidadCupsBase
                    THEN pc_anes.PorcentajeBase

                ELSE 0
            END AS porcentaje_anestesiologo

        FROM cirugias_rankeadas cr

        /* ===== PARAMETRIZACIÓN CIRUJANO ===== */
        LEFT JOIN parametrizacion_cups pc_med
            ON pc_med.IdEspecialidad = cr.IdEspecialidadMedico
           AND pc_med.EstadoParametrizacion = 1

        LEFT JOIN parametrizacion_cups_detalle pcd_med
            ON pcd_med.IdParametrizacion = pc_med.IdParametrizacion
           AND pcd_med.OIDCups = cr.OIDProcedimiento

        /* ===== PARAMETRIZACIÓN ANESTESIÓLOGO ===== */
        LEFT JOIN parametrizacion_cups pc_anes
            ON pc_anes.IdEspecialidad = cr.IdEspecialidadAnes
           AND pc_anes.EstadoParametrizacion = 1

        LEFT JOIN parametrizacion_cups_detalle pcd_anes
            ON pcd_anes.IdParametrizacion = pc_anes.IdParametrizacion
           AND pcd_anes.OIDCups = cr.OIDProcedimiento
    )

    SELECT
        COUNT(DISTINCT CONCAT(Ingreso, '-', fecha_cirugia)) AS ingresos,

        /* ===== TOTAL CIRUJANO ===== */
        SUM(
            CASE
                WHEN DocumentoMedico = ?
                 AND porcentaje_cirujano > 0
                THEN HonorarioCirujano * (porcentaje_cirujano / 100)
                ELSE 0
            END
        ) AS cirujano,

        /* ===== TOTAL ANESTESIÓLOGO ===== */
        SUM(
            CASE
                WHEN DocumentoMedicoAnes = ?
                 AND porcentaje_anestesiologo > 0
                THEN HonorarioAnestesiologo * (porcentaje_anestesiologo / 100)
                ELSE 0
            END
        ) AS anestesiologo,

        /* ===== TOTAL GENERAL ===== */
        SUM(
            CASE
                WHEN DocumentoMedico = ?
                 AND porcentaje_cirujano > 0
                THEN HonorarioCirujano * (porcentaje_cirujano / 100)

                WHEN DocumentoMedicoAnes = ?
                 AND porcentaje_anestesiologo > 0
                THEN HonorarioAnestesiologo * (porcentaje_anestesiologo / 100)

                ELSE 0
            END
        ) AS total

    FROM cirugias_con_porcentajes
    ";

    $params = [
        // filtros
        $documentoMedico,
        $documentoMedico,
        $fechaInicioConHora,
        $fechaFinConHora,

        // 🔥 NUEVO: exclusión cupsevento
        $documentoMedico,

        // cirujano
        $documentoMedico,

        // anestesiólogo
        $documentoMedico,

        // total
        $documentoMedico,
        $documentoMedico
    ];

    $stmt = $this->_conexion->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}



public function ListarCirugiasConHonorarios($documentoMedico, $fechaInicio, $fechaFin)
{
    if ($this->usaReglasNuevas($fechaInicio, $documentoMedico)) {
        return $this->listarCirugiasDesdeDiciembre2026($documentoMedico, $fechaInicio, $fechaFin);
    }

    $sql = "
WITH cirugias_rankeadas AS (
    SELECT
        c.IdCirugia,
        c.FechaCirugia,
        c.FechaFactura,
        c.OIDCirugia,
        c.Documento,
        c.Nombre,
        c.EPS,
        c.Liquidar,
        c.OIDEPS,
        c.Procedimiento,
        c.OIDProcedimiento,
        c.GrupoQX,
        c.ClaseQxProg,
        c.Estado,
        c.Ingreso,
        c.ValorFacturacion,

        COALESCE(c.HonorarioCirujano, 0)      AS HonorarioCirujano,
        COALESCE(c.HonorarioAnestesiologo, 0) AS HonorarioAnestesiologo,

        c.Medico,
        c.DocumentoMedico,
        c.Anestesiologo,
        c.DocumentoMedicoAnes,

        e_med.IdEspecialidad      AS IdEspecialidadMedico,
        e_med.NombreEspecialidad  AS EspecialidadMedico,

        e_anes.IdEspecialidad     AS IdEspecialidadAnes,
        e_anes.NombreEspecialidad AS EspecialidadAnestesiologo,

        DATE(c.FechaCirugia) AS fecha_cirugia,

        ROW_NUMBER() OVER (
            PARTITION BY c.Ingreso, DATE(c.FechaCirugia), e_med.IdEspecialidad
            ORDER BY c.GrupoQX DESC, c.ValorFacturacion DESC
        ) AS rn_medico,

        ROW_NUMBER() OVER (
            PARTITION BY c.Ingreso, DATE(c.FechaCirugia), e_anes.IdEspecialidad
            ORDER BY c.GrupoQX DESC, c.ValorFacturacion DESC
        ) AS rn_anes

    FROM cirugias c
    LEFT JOIN medico m ON c.DocumentoMedico = m.DocumentoMedico
    LEFT JOIN especialidad e_med ON m.IdEspecialidadMedico = e_med.IdEspecialidad

    LEFT JOIN medico m_anes ON c.DocumentoMedicoAnes = m_anes.DocumentoMedico
    LEFT JOIN especialidad e_anes ON m_anes.IdEspecialidadMedico = e_anes.IdEspecialidad

    WHERE (c.DocumentoMedico = :doc OR c.DocumentoMedicoAnes = :doc)
      AND c.FechaFactura BETWEEN :fechaInicio AND :fechaFin

      /* 🔥 EXCLUSIÓN */
      AND NOT EXISTS (
          SELECT 1
          FROM cupsevento ce
          WHERE ce.Cups = c.OIDProcedimiento
            AND ce.DocumentoMedico = :doc
      )
)

SELECT
    cr.*,

    ROUND(
        cr.HonorarioCirujano *
        (
            CASE
                WHEN pc_med.IdParametrizacion IS NULL THEN 0
                WHEN pcd_med.OIDCups IS NOT NULL AND cr.rn_medico <= pc_med.CantidadCupsBase THEN pcd_med.PorcentajeAplicado
                WHEN pcd_med.OIDCups IS NULL AND cr.rn_medico <= pc_med.CantidadCupsBase THEN pc_med.PorcentajeBase
                ELSE 0
            END
        ) / 100, 2
    ) AS HonorarioCirujano,

    ROUND(
        cr.HonorarioAnestesiologo *
        (
            CASE
                WHEN pc_anes.IdParametrizacion IS NULL THEN 0
                WHEN pcd_anes.OIDCups IS NOT NULL AND cr.rn_anes <= pc_anes.CantidadCupsBase THEN pcd_anes.PorcentajeAplicado
                WHEN pcd_anes.OIDCups IS NULL AND cr.rn_anes <= pc_anes.CantidadCupsBase THEN pc_anes.PorcentajeBase
                ELSE 0
            END
        ) / 100, 2
    ) AS HonorarioAnestesiologo

FROM cirugias_rankeadas cr

LEFT JOIN parametrizacion_cups pc_med
    ON pc_med.IdEspecialidad = cr.IdEspecialidadMedico
   AND pc_med.EstadoParametrizacion = 1

LEFT JOIN parametrizacion_cups_detalle pcd_med
    ON pcd_med.IdParametrizacion = pc_med.IdParametrizacion
   AND pcd_med.OIDCups = cr.OIDProcedimiento

LEFT JOIN parametrizacion_cups pc_anes
    ON pc_anes.IdEspecialidad = cr.IdEspecialidadAnes
   AND pc_anes.EstadoParametrizacion = 1

LEFT JOIN parametrizacion_cups_detalle pcd_anes
    ON pcd_anes.IdParametrizacion = pc_anes.IdParametrizacion
   AND pcd_anes.OIDCups = cr.OIDProcedimiento

WHERE
(
    cr.DocumentoMedico = :doc
    AND pc_med.IdParametrizacion IS NOT NULL
    AND cr.rn_medico <= pc_med.CantidadCupsBase
)
OR
(
    cr.DocumentoMedicoAnes = :doc
    AND pc_anes.IdParametrizacion IS NOT NULL
    AND cr.rn_anes <= pc_anes.CantidadCupsBase
)

ORDER BY cr.Ingreso, cr.FechaCirugia, cr.GrupoQX DESC;
";

    $stmt = $this->_conexion->prepare($sql);
    $stmt->bindParam(':doc', $documentoMedico);
    $stmt->bindParam(':fechaInicio', $fechaInicio);
    $stmt->bindParam(':fechaFin', $fechaFin);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

public function obtenerHonorariosPorMes($documentoMedico)
{
    $sql = "
    WITH cirugias_rankeadas AS (
        SELECT
            c.IdCirugia,
            c.FechaFactura,
            c.FechaCirugia,
            c.Ingreso,
            c.OIDProcedimiento,

            COALESCE(c.HonorarioCirujano, 0)      AS HonorarioCirujano,
            COALESCE(c.HonorarioAnestesiologo, 0) AS HonorarioAnestesiologo,

            c.DocumentoMedico,
            c.DocumentoMedicoAnes,

            e_med.IdEspecialidad  AS IdEspecialidadMedico,
            e_anes.IdEspecialidad AS IdEspecialidadAnes,

            ROW_NUMBER() OVER (
                PARTITION BY c.Ingreso, DATE(c.FechaCirugia), e_med.IdEspecialidad
                ORDER BY c.GrupoQX DESC, c.ValorFacturacion DESC
            ) AS rn_medico,

            ROW_NUMBER() OVER (
                PARTITION BY c.Ingreso, DATE(c.FechaCirugia), e_anes.IdEspecialidad
                ORDER BY c.GrupoQX DESC, c.ValorFacturacion DESC
            ) AS rn_anes

        FROM cirugias c

        LEFT JOIN medico m
            ON c.DocumentoMedico = m.DocumentoMedico
        LEFT JOIN especialidad e_med
            ON m.IdEspecialidadMedico = e_med.IdEspecialidad

        LEFT JOIN medico m_anes
            ON c.DocumentoMedicoAnes = m_anes.DocumentoMedico
        LEFT JOIN especialidad e_anes
            ON m_anes.IdEspecialidadMedico = e_anes.IdEspecialidad

        WHERE (c.DocumentoMedico = :doc OR c.DocumentoMedicoAnes = :doc)
          AND c.FechaFactura >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)

          /* 🔥 EXCLUIR CUPS PAGADOS POR EVENTO */
          AND NOT EXISTS (
              SELECT 1
              FROM cupsevento ce
              WHERE ce.Cups = c.OIDProcedimiento
                AND ce.DocumentoMedico = :doc
          )
    ),

    cirugias_calculadas AS (
        SELECT
            YEAR(cr.FechaFactura)  AS Ano,
            MONTH(cr.FechaFactura) AS Mes,

            /* ===== HONORARIO CIRUJANO ===== */
            CASE
                WHEN cr.DocumentoMedico = :doc
                     AND cr.rn_medico <= pc_med.CantidadCupsBase
                     AND pc_med.IdParametrizacion IS NOT NULL
                THEN ROUND(
                    cr.HonorarioCirujano *
                    (
                        CASE
                            WHEN pcd_med.OIDCups IS NOT NULL
                                THEN pcd_med.PorcentajeAplicado
                            ELSE pc_med.PorcentajeBase
                        END
                    ) / 100, 2
                )
                ELSE 0
            END AS HonorarioCirujano,

            /* ===== HONORARIO ANESTESIOLOGO ===== */
            CASE
                WHEN cr.DocumentoMedicoAnes = :doc
                     AND cr.rn_anes <= pc_anes.CantidadCupsBase
                     AND pc_anes.IdParametrizacion IS NOT NULL
                THEN ROUND(
                    cr.HonorarioAnestesiologo *
                    (
                        CASE
                            WHEN pcd_anes.OIDCups IS NOT NULL
                                THEN pcd_anes.PorcentajeAplicado
                            ELSE pc_anes.PorcentajeBase
                        END
                    ) / 100, 2
                )
                ELSE 0
            END AS HonorarioAnestesiologo

        FROM cirugias_rankeadas cr

        LEFT JOIN parametrizacion_cups pc_med
            ON pc_med.IdEspecialidad = cr.IdEspecialidadMedico
           AND pc_med.EstadoParametrizacion = 1

        LEFT JOIN parametrizacion_cups_detalle pcd_med
            ON pcd_med.IdParametrizacion = pc_med.IdParametrizacion
           AND pcd_med.OIDCups = cr.OIDProcedimiento

        LEFT JOIN parametrizacion_cups pc_anes
            ON pc_anes.IdEspecialidad = cr.IdEspecialidadAnes
           AND pc_anes.EstadoParametrizacion = 1

        LEFT JOIN parametrizacion_cups_detalle pcd_anes
            ON pcd_anes.IdParametrizacion = pc_anes.IdParametrizacion
           AND pcd_anes.OIDCups = cr.OIDProcedimiento

        /* Lo facturado desde INICIO_REGLAS_CUPS se suma aparte con las reglas nuevas (ver abajo) */
        WHERE cr.FechaFactura < :inicioReglas
    )

    SELECT
        Ano,
        Mes,
        SUM(HonorarioCirujano)       AS HonorariosCirujano,
        SUM(HonorarioAnestesiologo)  AS HonorariosAnestesiologo,
        SUM(HonorarioCirujano + HonorarioAnestesiologo) AS TotalHonorarios
    FROM cirugias_calculadas
    GROUP BY Ano, Mes
    ORDER BY Ano, Mes;
    ";

    $stmt = $this->_conexion->prepare($sql);
    $stmt->bindParam(':doc', $documentoMedico, PDO::PARAM_STR);
    $inicioReglas = $this->inicioReglasPara($documentoMedico);
    $stmt->bindValue(':inicioReglas', $inicioReglas . ' 00:00:00');
    $stmt->execute();
    $meses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Lo facturado desde el inicio de las reglas nuevas de este médico (y dentro de los mismos 5 meses)
    $haceCincoMeses = $this->_conexion->query("SELECT DATE_SUB(CURDATE(), INTERVAL 5 MONTH)")->fetchColumn();
    $desde = max($inicioReglas, substr((string)$haceCincoMeses, 0, 10));
    $nuevos = $this->honorariosPorMesDesdeDiciembre2026($documentoMedico, $desde);
    if (!$nuevos) {
        return $meses;
    }

    $porMes = [];
    foreach ($meses as $fila) {
        $porMes[$fila['Ano'] . '-' . $fila['Mes']] = $fila;
    }
    foreach ($nuevos as $fila) {
        $k = $fila['Ano'] . '-' . $fila['Mes'];
        if (!isset($porMes[$k])) {
            $porMes[$k] = $fila;
            continue;
        }
        foreach (['HonorariosCirujano', 'HonorariosAnestesiologo', 'TotalHonorarios'] as $campo) {
            $porMes[$k][$campo] = number_format((float)$porMes[$k][$campo] + (float)$fila[$campo], 2, '.', '');
        }
    }
    $resultado = array_values($porMes);
    usort($resultado, fn($a, $b) => [(int)$a['Ano'], (int)$a['Mes']] <=> [(int)$b['Ano'], (int)$b['Mes']]);
    return $resultado;
}

/* ===================================================================================================
 * Reglas de honorarios desde el corte de diciembre 2026 (ver INICIO_REGLAS_CUPS)
 * =================================================================================================== */

private function usaReglasNuevas($fechaInicio, $documentoMedico)
{
    return substr(trim((string)$fechaInicio), 0, 10) >= $this->inicioReglasPara($documentoMedico);
}

/** Primer día desde el que se liquida con las reglas nuevas a este médico, según su especialidad. */
private function inicioReglasPara($documentoMedico)
{
    $doc = (string)$documentoMedico;
    if (!isset($this->_inicioReglasPorMedico[$doc])) {
        $inicio = self::INICIO_REGLAS_CUPS;
        if (self::INICIO_REGLAS_POR_ESPECIALIDAD) {
            $stmt = $this->_conexion->prepare("SELECT DISTINCT IdEspecialidadMedico FROM medico WHERE DocumentoMedico = ?");
            $stmt->execute([$doc]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $esp) {
                $propio = self::INICIO_REGLAS_POR_ESPECIALIDAD[(int)$esp] ?? null;
                if ($propio !== null && $propio < $inicio) {
                    $inicio = $propio;
                }
            }
        }
        $this->_inicioReglasPorMedico[$doc] = $inicio;
    }
    return $this->_inicioReglasPorMedico[$doc];
}

private function diaInicioCorte()
{
    $corte = $this->obtenerCorte();
    $dia = (int)($corte['DiaInicio'] ?? 23);
    return ($dia >= 1 && $dia <= 31) ? $dia : 23;
}

/** True si ya se corrió migraciones/2026-11-27_parametrizacion_cups_maximo.sql (columna CantidadMaximaCups). */
private function tieneMaximoCups()
{
    static $tiene = null;
    if ($tiene === null) {
        $tiene = (bool)$this->_conexion->query("SHOW COLUMNS FROM parametrizacion_cups LIKE 'CantidadMaximaCups'")->fetch();
    }
    return $tiene;
}

/**
 * CTE común: cirugías del médico (como cirujano o anestesiólogo) con lo facturado hasta :fechaFin de los ingresos
 * que tienen algo facturado en el periodo, si cada procedimiento cabe en el cupo y porcentaje que le toca.
 * Deja la vista cirugias_con_porcentajes solo con las filas facturadas entre :fechaInicio y :fechaFin.
 * Parámetros: :doc, :fechaInicio, :fechaFin, :diaInicio.
 */
private function cteReglasDesdeDiciembre2026()
{
    // Máximo de CUPS por cirugía (base + alto valor); sin la migración es la cantidad base, como antes
    $maxMed  = $this->tieneMaximoCups() ? "COALESCE(NULLIF(pc_med.CantidadMaximaCups, 0), pc_med.CantidadCupsBase)" : "pc_med.CantidadCupsBase";
    $maxAnes = $this->tieneMaximoCups() ? "COALESCE(NULLIF(pc_anes.CantidadMaximaCups, 0), pc_anes.CantidadCupsBase)" : "pc_anes.CantidadCupsBase";

    // Orden dentro de la cirugía: lo facturado en cortes anteriores primero (ya ocupó cupo), luego alto valor antes
    // que base y, dentro de cada tipo, GrupoQX y valor facturado de mayor a menor, con desempate fijo.
    $ordenMed  = "PARTITION BY Ingreso, fecha_cirugia, IdEspecialidadMedico, copia_medico > 1
                  ORDER BY periodo, alto_med DESC, GrupoQX DESC, ValorFacturacion DESC, HonorarioCirujano DESC, IdCirugia";
    $ordenAnes = "PARTITION BY Ingreso, fecha_cirugia, IdEspecialidadAnes, copia_anes > 1
                  ORDER BY periodo, alto_anes DESC, GrupoQX DESC, ValorFacturacion DESC, HonorarioAnestesiologo DESC, IdCirugia";
    $antes = "ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING";

    return "
    WITH filas AS (
        SELECT
            c.IdCirugia, c.FechaCirugia, c.FechaFactura, c.OIDCirugia, c.Documento, c.Nombre, c.EPS, c.Liquidar,
            c.OIDEPS, c.Procedimiento, c.OIDProcedimiento, c.GrupoQX, c.ClaseQxProg, c.Estado, c.Ingreso,
            c.ValorFacturacion,
            COALESCE(c.HonorarioCirujano, 0)      AS HonorarioCirujano,
            COALESCE(c.HonorarioAnestesiologo, 0) AS HonorarioAnestesiologo,
            c.Medico, c.DocumentoMedico, c.Anestesiologo, c.DocumentoMedicoAnes,

            /* Mes de liquidación al que pertenece la factura (corte DiaInicio..DiaFin) */
            CASE WHEN DAY(c.FechaFactura) >= :diaInicio
                 THEN EXTRACT(YEAR_MONTH FROM c.FechaFactura + INTERVAL 1 MONTH)
                 ELSE EXTRACT(YEAR_MONTH FROM c.FechaFactura)
            END AS periodo,

            /* Copia n.º del mismo procedimiento, al mismo médico, en la misma cirugía: solo la 1 se paga */
            ROW_NUMBER() OVER (
                PARTITION BY c.Ingreso, DATE(c.FechaCirugia), c.OIDProcedimiento, c.DocumentoMedico,
                             IF(c.OIDCirugia > 0, CAST(c.OIDCirugia AS CHAR), CAST(c.FechaCirugia AS CHAR))
                ORDER BY c.FechaFactura, c.IdCirugia
            ) AS copia_medico,
            ROW_NUMBER() OVER (
                PARTITION BY c.Ingreso, DATE(c.FechaCirugia), c.OIDProcedimiento, c.DocumentoMedicoAnes,
                             IF(c.OIDCirugia > 0, CAST(c.OIDCirugia AS CHAR), CAST(c.FechaCirugia AS CHAR))
                ORDER BY c.FechaFactura, c.IdCirugia
            ) AS copia_anes

        FROM cirugias c
        WHERE (c.DocumentoMedico = :doc OR c.DocumentoMedicoAnes = :doc)
          AND c.FechaFactura IS NOT NULL
          AND c.FechaFactura <= :fechaFin
          AND c.Ingreso IN (
              SELECT v.Ingreso
              FROM cirugias v
              WHERE (v.DocumentoMedico = :doc OR v.DocumentoMedicoAnes = :doc)
                AND v.FechaFactura BETWEEN :fechaInicio AND :fechaFin
          )

          /* EXCLUIR CUPS QUE SE PAGAN POR EVENTO */
          AND NOT EXISTS (
              SELECT 1
              FROM cupsevento ce
              WHERE ce.Cups = c.OIDProcedimiento
                AND ce.DocumentoMedico = :doc
          )
    ),

    /* Especialidad y parametrización de cada rol; alto valor = CUPS del detalle con EsAltoCosto = 1 */
    cirugias_tipadas AS (
        SELECT
            f.IdCirugia, f.FechaCirugia, f.FechaFactura, f.OIDCirugia, f.Documento, f.Nombre, f.EPS, f.Liquidar,
            f.OIDEPS, f.Procedimiento, f.OIDProcedimiento, f.GrupoQX, f.ClaseQxProg, f.Estado, f.Ingreso,
            f.ValorFacturacion, f.HonorarioCirujano, f.HonorarioAnestesiologo,
            f.Medico, f.DocumentoMedico, f.Anestesiologo, f.DocumentoMedicoAnes,
            f.periodo, f.copia_medico, f.copia_anes,

            e_med.IdEspecialidad      AS IdEspecialidadMedico,
            e_med.NombreEspecialidad  AS EspecialidadMedico,
            e_anes.IdEspecialidad     AS IdEspecialidadAnes,
            e_anes.NombreEspecialidad AS EspecialidadAnestesiologo,

            DATE(f.FechaCirugia) AS fecha_cirugia,

            pc_med.IdParametrizacion AS par_med,
            pc_med.CantidadCupsBase  AS base_med,
            {$maxMed}                AS max_med,
            pc_med.PorcentajeBase    AS pct_base_med,
            pcd_med.OIDCups          AS det_med,
            pcd_med.PorcentajeAplicado AS pct_det_med,
            CASE WHEN pcd_med.OIDCups IS NOT NULL AND pcd_med.EsAltoCosto = 1 THEN 1 ELSE 0 END AS alto_med,

            pc_anes.IdParametrizacion AS par_anes,
            pc_anes.CantidadCupsBase  AS base_anes,
            {$maxAnes}                AS max_anes,
            pc_anes.PorcentajeBase    AS pct_base_anes,
            pcd_anes.OIDCups          AS det_anes,
            pcd_anes.PorcentajeAplicado AS pct_det_anes,
            CASE WHEN pcd_anes.OIDCups IS NOT NULL AND pcd_anes.EsAltoCosto = 1 THEN 1 ELSE 0 END AS alto_anes

        FROM filas f
        LEFT JOIN medico m_med
            ON f.DocumentoMedico = m_med.DocumentoMedico
        LEFT JOIN especialidad e_med
            ON m_med.IdEspecialidadMedico = e_med.IdEspecialidad
        LEFT JOIN medico m_anes
            ON f.DocumentoMedicoAnes = m_anes.DocumentoMedico
        LEFT JOIN especialidad e_anes
            ON m_anes.IdEspecialidadMedico = e_anes.IdEspecialidad

        LEFT JOIN parametrizacion_cups pc_med
            ON pc_med.IdEspecialidad = e_med.IdEspecialidad
           AND pc_med.EstadoParametrizacion = 1
        LEFT JOIN parametrizacion_cups_detalle pcd_med
            ON pcd_med.IdParametrizacion = pc_med.IdParametrizacion
           AND pcd_med.OIDCups = f.OIDProcedimiento

        LEFT JOIN parametrizacion_cups pc_anes
            ON pc_anes.IdEspecialidad = e_anes.IdEspecialidad
           AND pc_anes.EstadoParametrizacion = 1
        LEFT JOIN parametrizacion_cups_detalle pcd_anes
            ON pcd_anes.IdParametrizacion = pc_anes.IdParametrizacion
           AND pcd_anes.OIDCups = f.OIDProcedimiento
    ),

    /* Cuántos de alto valor y cuántos base van antes de cada procedimiento en la misma cirugía */
    cirugias_rankeadas AS (
        SELECT
            t.*,
            CASE WHEN t.copia_medico > 1 THEN 999 ELSE ROW_NUMBER() OVER ({$ordenMed}) END AS rn_medico,
            CASE WHEN t.copia_anes > 1 THEN 999 ELSE ROW_NUMBER() OVER ({$ordenAnes}) END AS rn_anes,
            COALESCE(SUM(t.alto_med)      OVER ({$ordenMed} {$antes}), 0)  AS altos_antes_med,
            COALESCE(SUM(1 - t.alto_med)  OVER ({$ordenMed} {$antes}), 0)  AS bases_antes_med,
            COALESCE(SUM(t.alto_anes)     OVER ({$ordenAnes} {$antes}), 0) AS altos_antes_anes,
            COALESCE(SUM(1 - t.alto_anes) OVER ({$ordenAnes} {$antes}), 0) AS bases_antes_anes
        FROM cirugias_tipadas t
    ),

    /*
     * Cabe en el cupo si lo ya pagado antes (altos + base, con base hasta su cantidad) no llegó al máximo y, si es
     * base, todavía hay cupo de base. Así: alto valor primero hasta el máximo; base hasta su cantidad sin pasar el máximo.
     */
    cirugias_en_cupo AS (
        SELECT
            cr.*,
            (cr.par_med IS NOT NULL AND cr.copia_medico = 1
             AND cr.altos_antes_med + LEAST(cr.base_med, cr.bases_antes_med) < cr.max_med
             AND (cr.alto_med = 1 OR cr.bases_antes_med < cr.base_med)) AS en_cupo_cirujano,
            (cr.par_anes IS NOT NULL AND cr.copia_anes = 1
             AND cr.altos_antes_anes + LEAST(cr.base_anes, cr.bases_antes_anes) < cr.max_anes
             AND (cr.alto_anes = 1 OR cr.bases_antes_anes < cr.base_anes)) AS en_cupo_anes
        FROM cirugias_rankeadas cr
        WHERE cr.FechaFactura BETWEEN :fechaInicio AND :fechaFin
    ),

    cirugias_con_porcentajes AS (
        SELECT
            ec.*,
            /* ===== PORCENTAJE CIRUJANO ===== */
            CASE
                WHEN NOT COALESCE(ec.en_cupo_cirujano, 0) THEN 0
                WHEN ec.det_med IS NOT NULL THEN ec.pct_det_med
                ELSE ec.pct_base_med
            END AS porcentaje_cirujano,
            /* ===== PORCENTAJE ANESTESIOLOGO ===== */
            CASE
                WHEN NOT COALESCE(ec.en_cupo_anes, 0) THEN 0
                WHEN ec.det_anes IS NOT NULL THEN ec.pct_det_anes
                ELSE ec.pct_base_anes
            END AS porcentaje_anestesiologo
        FROM cirugias_en_cupo ec
    )
    ";
}

private function ejecutarReglasDesdeDiciembre2026($sql, $documentoMedico, $fechaInicio, $fechaFin)
{
    $stmt = $this->_conexion->prepare($sql);
    $stmt->bindValue(':doc', $documentoMedico);
    $stmt->bindValue(':fechaInicio', substr(trim((string)$fechaInicio), 0, 10) . ' 00:00:00');
    $stmt->bindValue(':fechaFin', substr(trim((string)$fechaFin), 0, 10) . ' 23:59:59');
    $stmt->bindValue(':diaInicio', $this->diaInicioCorte(), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt;
}

/** Igual que obtenerHonorariosPorMedico (mismas columnas), con las reglas desde diciembre 2026. */
private function honorariosPorMedicoDesdeDiciembre2026($documentoMedico, $fechaInicio, $fechaFin)
{
    $sql = $this->cteReglasDesdeDiciembre2026() . "
    SELECT
        COUNT(DISTINCT CONCAT(Ingreso, '-', fecha_cirugia)) AS ingresos,

        /* ===== TOTAL CIRUJANO ===== */
        SUM(
            CASE
                WHEN DocumentoMedico = :doc
                 AND porcentaje_cirujano > 0
                THEN HonorarioCirujano * (porcentaje_cirujano / 100)
                ELSE 0
            END
        ) AS cirujano,

        /* ===== TOTAL ANESTESIÓLOGO ===== */
        SUM(
            CASE
                WHEN DocumentoMedicoAnes = :doc
                 AND porcentaje_anestesiologo > 0
                THEN HonorarioAnestesiologo * (porcentaje_anestesiologo / 100)
                ELSE 0
            END
        ) AS anestesiologo,

        /* ===== TOTAL GENERAL ===== */
        SUM(
            CASE
                WHEN DocumentoMedico = :doc
                 AND porcentaje_cirujano > 0
                THEN HonorarioCirujano * (porcentaje_cirujano / 100)

                WHEN DocumentoMedicoAnes = :doc
                 AND porcentaje_anestesiologo > 0
                THEN HonorarioAnestesiologo * (porcentaje_anestesiologo / 100)

                ELSE 0
            END
        ) AS total

    FROM cirugias_con_porcentajes
    ";

    return $this->ejecutarReglasDesdeDiciembre2026($sql, $documentoMedico, $fechaInicio, $fechaFin)
        ->fetch(PDO::FETCH_ASSOC);
}

/** Igual que ListarCirugiasConHonorarios (mismas columnas y orden), con las reglas desde diciembre 2026. */
private function listarCirugiasDesdeDiciembre2026($documentoMedico, $fechaInicio, $fechaFin)
{
    $sql = $this->cteReglasDesdeDiciembre2026() . "
    SELECT
        IdCirugia, FechaCirugia, FechaFactura, OIDCirugia, Documento, Nombre, EPS, Liquidar, OIDEPS,
        Procedimiento, OIDProcedimiento, GrupoQX, ClaseQxProg, Estado, Ingreso, ValorFacturacion,

        ROUND(HonorarioCirujano * porcentaje_cirujano / 100, 2)           AS HonorarioCirujano,
        ROUND(HonorarioAnestesiologo * porcentaje_anestesiologo / 100, 2) AS HonorarioAnestesiologo,

        Medico, DocumentoMedico, Anestesiologo, DocumentoMedicoAnes,
        IdEspecialidadMedico, EspecialidadMedico, IdEspecialidadAnes, EspecialidadAnestesiologo,
        fecha_cirugia, rn_medico, rn_anes

    FROM cirugias_con_porcentajes
    WHERE (DocumentoMedico = :doc AND en_cupo_cirujano)
       OR (DocumentoMedicoAnes = :doc AND en_cupo_anes)
    ORDER BY Ingreso, FechaCirugia, GrupoQX DESC, IdCirugia;
    ";

    return $this->ejecutarReglasDesdeDiciembre2026($sql, $documentoMedico, $fechaInicio, $fechaFin)
        ->fetchAll(PDO::FETCH_ASSOC);
}

/** Parte de obtenerHonorariosPorMes facturada desde $desde, con las reglas desde diciembre 2026. */
private function honorariosPorMesDesdeDiciembre2026($documentoMedico, $desde)
{
    $sql = $this->cteReglasDesdeDiciembre2026() . "
    SELECT
        YEAR(FechaFactura)  AS Ano,
        MONTH(FechaFactura) AS Mes,
        SUM(CASE WHEN DocumentoMedico = :doc AND en_cupo_cirujano
                 THEN ROUND(HonorarioCirujano * porcentaje_cirujano / 100, 2) ELSE 0 END) AS HonorariosCirujano,
        SUM(CASE WHEN DocumentoMedicoAnes = :doc AND en_cupo_anes
                 THEN ROUND(HonorarioAnestesiologo * porcentaje_anestesiologo / 100, 2) ELSE 0 END) AS HonorariosAnestesiologo,
        SUM(CASE WHEN DocumentoMedico = :doc AND en_cupo_cirujano
                 THEN ROUND(HonorarioCirujano * porcentaje_cirujano / 100, 2) ELSE 0 END)
      + SUM(CASE WHEN DocumentoMedicoAnes = :doc AND en_cupo_anes
                 THEN ROUND(HonorarioAnestesiologo * porcentaje_anestesiologo / 100, 2) ELSE 0 END) AS TotalHonorarios
    FROM cirugias_con_porcentajes
    GROUP BY YEAR(FechaFactura), MONTH(FechaFactura)
    ORDER BY Ano, Mes;
    ";

    return $this->ejecutarReglasDesdeDiciembre2026($sql, $documentoMedico, $desde, '9999-12-31')
        ->fetchAll(PDO::FETCH_ASSOC);
}


    function consultarCirugiasAPI($fecha_inicio, $fecha_fin, $DocumentoMedico = null) {

    $api_url = "http://186.117.157.246:8080/ApiTurnos/Honorarios/api_honorarios.php";
    $api_key = "6xp79W#=gb";
    
    $params = [
        'fecha_inicio' => $fecha_inicio,
        'fecha_fin' => $fecha_fin
    ];
    
    if ($DocumentoMedico) {
        $params['DocumentoMedico'] = $DocumentoMedico;
    }
    
    $url = $api_url . '?' . http_build_query($params);
    
    // Configurar cURL
    $ch = curl_init();
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'X-API-Key: ' . $api_key,
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => false // Solo para testing, en producción usar true
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        return ['error' => 'Error cURL: ' . $error];
    }
    
    if ($http_code !== 200) {
        return ['error' => 'Error HTTP: ' . $http_code];
    }
    
    return json_decode($response, true);
}
    function obtenerCorte() {
        $consulta = $this->_conexion->prepare("
            SELECT * FROM corte
        ");
        $consulta->execute();
        return $consulta->fetch(PDO::FETCH_ASSOC);
    }

}