<?php
class TipoTurno {
    private $_conexion;
    private $_IdTipoTurno;
    private $_Codigo;
    private $_Nombre;
    private $_HoraInicio;
    private $_HoraFin;
    private $_Horas;
    private $_Descripcion;
    // Almuerzo (descanso no pagado) dentro del turno, 'HH:MM' o null. Columnas de la migración
    // 2026-12-02_almuerzo_tipoturno.sql: sin ella no se leen ni se guardan y todo sigue como antes.
    private $_DescansoInicio = null;
    private $_DescansoFin = null;

    function __construct($conexion, $IdTipoTurno, $Codigo, $Nombre, $HoraInicio, $HoraFin, $Horas, $Descripcion) {
        $this->_conexion = $conexion;
        $this->_IdTipoTurno = $IdTipoTurno;
        $this->_Codigo = $Codigo;
        $this->_Nombre = $Nombre;
        $this->_HoraInicio = $HoraInicio;
        $this->_HoraFin = $HoraFin;
        $this->_Horas = $Horas;
        $this->_Descripcion = $Descripcion;
    }

    function _get($k) { return $this->$k; }
    function _set($k, $v) { $this->$k = $v; }

    // ¿Ya corrió la migración del almuerzo?
    public static function descansoDisponible($pdo) {
        static $disponible = null;
        if ($disponible === null) {
            try {
                $r = $pdo->query("SHOW COLUMNS FROM tipoturno LIKE 'DescansoInicio'");
                $disponible = $r && $r->fetchColumn() !== false;
            } catch (PDOException $e) {
                $disponible = false;
            }
        }
        return $disponible;
    }

    private static function minutos($hora) {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', (string)$hora, $m)) return null;
        return (int)$m[1] * 60 + (int)$m[2];
    }

    // Revisa el almuerzo contra el horario del turno: null si está bien (o si no hay almuerzo), si no, el motivo.
    // El almuerzo va dentro del turno y el mismo día en que empieza (en un turno de noche, antes de la medianoche): así la
    // nómina lo descuenta del día correcto (MotorNomina::sinDescansos).
    public static function errorDescanso($horaInicio, $horaFin, $descansoInicio, $descansoFin) {
        $vacioI = trim((string)$descansoInicio) === '';
        $vacioF = trim((string)$descansoFin) === '';
        if ($vacioI && $vacioF) return null;
        if ($vacioI || $vacioF) return 'Indique a qué hora sale a almorzar y a qué hora regresa, o deje las dos vacías.';
        $ini = self::minutos($horaInicio); $fin = self::minutos($horaFin);
        $dIni = self::minutos($descansoInicio); $dFin = self::minutos($descansoFin);
        if ($ini === null || $fin === null || $dIni === null || $dFin === null) return 'Las horas del almuerzo no son válidas.';
        if ($fin <= $ini) $fin += 1440; // turno que pasa la medianoche
        if ($dFin <= $dIni) return 'El almuerzo debe terminar después de empezar.';
        if ($dIni <= $ini || $dFin >= $fin) {
            return 'El almuerzo debe quedar dentro del turno: después de la entrada, antes de la salida y antes de la medianoche.';
        }
        return null;
    }

    // Horas trabajadas del tipo: de la entrada a la salida (un día más si pasa la medianoche) menos el almuerzo.
    public static function horasTrabajadas($horaInicio, $horaFin, $descansoInicio = null, $descansoFin = null) {
        $ini = self::minutos($horaInicio); $fin = self::minutos($horaFin);
        if ($ini === null || $fin === null) return 0.0;
        if ($fin <= $ini) $fin += 1440;
        $total = $fin - $ini;
        $dIni = self::minutos($descansoInicio); $dFin = self::minutos($descansoFin);
        if ($dIni !== null && $dFin !== null && $dFin > $dIni) $total -= $dFin - $dIni;
        return round($total / 60, 1);
    }

    function insertar() {
        try {
            $conDescanso = self::descansoDisponible($this->_conexion);
            $insercion = $this->_conexion->prepare("INSERT INTO tipoturno (Codigo, Nombre, HoraInicio, HoraFin, Horas, Descripcion"
                . ($conDescanso ? ", DescansoInicio, DescansoFin" : "") . ")
                VALUES (:Codigo, :Nombre, :HoraInicio, :HoraFin, :Horas, :Descripcion" . ($conDescanso ? ", :DescansoInicio, :DescansoFin" : "") . ")");
            if ($conDescanso) {
                $insercion->bindValue(':DescansoInicio', $this->_DescansoInicio);
                $insercion->bindValue(':DescansoFin', $this->_DescansoFin);
            }
            $insercion->bindValue(':Codigo', $this->_Codigo);
            $insercion->bindValue(':Nombre', $this->_Nombre);
            $insercion->bindValue(':HoraInicio', $this->_HoraInicio);
            $insercion->bindValue(':HoraFin', $this->_HoraFin);
            $insercion->bindValue(':Horas', $this->_Horas);
            $insercion->bindValue(':Descripcion', $this->_Descripcion);
            $exito = $insercion->execute();

            return [
                "success" => $exito,
                "message" => $exito ? "Tipo de turno insertado correctamente" : "No se pudo insertar el tipo de turno",
                "id" => $exito ? $this->_conexion->lastInsertId() : null
            ];
        } catch (PDOException $e) {
            return ["success" => false, "message" => "Error en la inserción: " . $e->getMessage()];
        }
    }

    function modificar() {
        try {
            $conDescanso = self::descansoDisponible($this->_conexion);
            $modificacion = $this->_conexion->prepare("UPDATE tipoturno SET
                Codigo = :Codigo,
                Nombre = :Nombre,
                HoraInicio = :HoraInicio,
                HoraFin = :HoraFin,
                Horas = :Horas,
                Descripcion = :Descripcion" . ($conDescanso ? ",
                DescansoInicio = :DescansoInicio,
                DescansoFin = :DescansoFin" : "") . "
                WHERE IdTipoTurno = :IdTipoTurno");
            if ($conDescanso) {
                $modificacion->bindValue(':DescansoInicio', $this->_DescansoInicio);
                $modificacion->bindValue(':DescansoFin', $this->_DescansoFin);
            }
            $modificacion->bindValue(':IdTipoTurno', $this->_IdTipoTurno);
            $modificacion->bindValue(':Codigo', $this->_Codigo);
            $modificacion->bindValue(':Nombre', $this->_Nombre);
            $modificacion->bindValue(':HoraInicio', $this->_HoraInicio);
            $modificacion->bindValue(':HoraFin', $this->_HoraFin);
            $modificacion->bindValue(':Horas', $this->_Horas);
            $modificacion->bindValue(':Descripcion', $this->_Descripcion);
            $exito = $modificacion->execute();

            return [
                "success" => $exito,
                "message" => $exito ? "Tipo de turno modificado correctamente" : "No se pudo modificar el tipo de turno"
            ];
        } catch (PDOException $e) {
            return ["success" => false, "message" => "Error en la modificación: " . $e->getMessage()];
        }
    }

    function eliminar() {
        try {
            $eliminacion = $this->_conexion->prepare("DELETE FROM tipoturno WHERE IdTipoTurno = :IdTipoTurno");
            $eliminacion->bindValue(':IdTipoTurno', $this->_IdTipoTurno);
            $exito = $eliminacion->execute();

            return [
                "success" => $exito,
                "message" => $exito ? "Tipo de turno eliminado correctamente" : "No se pudo eliminar el tipo de turno"
            ];
        } catch (PDOException $e) {
            return ["success" => false, "message" => "Error en la eliminación: " . $e->getMessage()];
        }
    }

    function listar() {
        $listado = $this->_conexion->prepare("SELECT * FROM tipoturno ORDER BY Nombre");
        $listado->execute();
        return $listado;
    }

    function listarPorId() {
        $listado = $this->_conexion->prepare("SELECT * FROM tipoturno WHERE IdTipoTurno = :IdTipoTurno");
        $listado->bindValue(':IdTipoTurno', $this->_IdTipoTurno);
        $listado->execute();
        return $listado->fetch(PDO::FETCH_ASSOC);
    }

    function listarPorCodigo($codigo) {
        $listado = $this->_conexion->prepare("SELECT * FROM tipoturno WHERE Codigo = :Codigo");
        $listado->bindValue(':Codigo', $codigo);
        $listado->execute();
        return $listado->fetch(PDO::FETCH_ASSOC);
    }
}
