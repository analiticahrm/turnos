<?php
// Excel del detalle de Nómina de Recargos (botón "Exportar a Excel" de la consola).
//  - Hoja "Novedades": el mismo formato de la planilla de novedades que usa nómina (horas por concepto con su código:
//    RN 2000, RNF 2002, RDF 2009, HED 2003, HEN 2004, HEDF 2005, HENF 2006 y TOTAL NOVEDAD = suma de esos conceptos).
//  - Hoja "Valores": los pesos de cada concepto, totales, devengado, deducciones/neto, coberturas y estado de la nómina.
//  - Hoja "Información": filtros, fecha, quién la generó y cómo leer los códigos.
// Recibe las filas tal como las arma NominaRecargos::calcular (ya filtradas por empresa del usuario y por lo que se ve).
require_once __DIR__ . '/../Vista/excel/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class ExcelNominaRecargos {

    // [clave de horas, encabezado, código de nómina, clave de valor, nombre largo]
    private static function conceptos($conHabitual) {
        $c = [
            ['horasRecargoNocturno', 'RN', '2000', 'valorRecargoNocturno', 'Recargo nocturno'],
            ['horasRecargoFestivoNocturno', 'RNF', '2002', 'valorRecargoFestivoNocturno', 'Recargo nocturno festivo'],
            ['horasRecargoFestivoDiurno', 'RDF', '2009', 'valorRecargoFestivoDiurno', 'Recargo diurno festivo'],
        ];
        if ($conHabitual) {
            // La planilla no trae código para el festivo habitual: van en columnas aparte, sin código.
            $c[] = ['horasFestivoDiurnoHabitual', 'RDF HAB', '', 'valorFestivoDiurnoHabitual', 'Festivo diurno habitual'];
            $c[] = ['horasFestivoNocturnoHabitual', 'RNF HAB', '', 'valorFestivoNocturnoHabitual', 'Festivo nocturno habitual'];
        }
        return array_merge($c, [
            ['horasExtraDiurna', 'HED', '2003', 'valorExtraDiurna', 'Hora extra diurna'],
            ['horasExtraNocturna', 'HEN', '2004', 'valorExtraNocturna', 'Hora extra nocturna'],
            ['horasExtraFestivaDiurna', 'HEDF', '2005', 'valorExtraFestivaDiurna', 'Hora extra diurna festiva'],
            ['horasExtraFestivaNocturna', 'HENF', '2006', 'valorExtraFestivaNocturna', 'Hora extra nocturna festiva'],
        ]);
    }

    private static function num($f, $k) {
        return round((float)($f[$k] ?? 0), 2);
    }

    private static function col($i) {
        return Coordinate::stringFromColumnIndex($i);
    }

    /**
     * Genera el archivo y lo envía al navegador.
     * $meta: fuente ('enfermeria'|'medico'), anio, mes, empresa (nombre o ''), areaServicio (nombre o ''), usuario,
     *        estados [IdMedico => situación del flujo de aprobación].
     */
    public static function descargar(array $detalle, array $meta) {
        $meses = ['', 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];
        $esEnf = ($meta['fuente'] ?? 'enfermeria') === 'enfermeria';
        $mesTxt = $meses[(int)$meta['mes']] . ' ' . (int)$meta['anio'];
        $conHab = false;
        foreach ($detalle as $f) {
            if (self::num($f, 'horasFestivoDiurnoHabitual') > 0 || self::num($f, 'horasFestivoNocturnoHabitual') > 0) { $conHab = true; break; }
        }
        $conceptos = self::conceptos($conHab);
        // Orden de la planilla: por cargo y luego por nombre.
        usort($detalle, function ($a, $b) {
            $c = strcmp(mb_strtoupper((string)($a['Perfil'] ?? '')), mb_strtoupper((string)($b['Perfil'] ?? '')));
            return $c !== 0 ? $c : strcmp((string)$a['NombreMedico'], (string)$b['NombreMedico']);
        });

        $libro = new Spreadsheet();
        $libro->getProperties()->setCreator('Turnos HRM')->setTitle('Novedades de nómina ' . $mesTxt);
        $borde = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]]];

        // ------------------------------------------------------------ hoja 1: Novedades
        $h = $libro->getActiveSheet();
        $h->setTitle('Novedades');
        $titulo = 'NOVEDADES ' . ($esEnf ? 'ENFERMERÍA' : 'MÉDICOS Y OTRAS ESPECIALIDADES') . ' MES DE ' . $mesTxt
            . ($meta['empresa'] !== '' ? ' · ' . mb_strtoupper($meta['empresa']) : '');
        $enc = array_merge(['Tipo contrato', 'Cédula', 'Nombre colaborador', $esEnf ? 'Cargo' : 'Especialidad', 'TOTAL HORAS'],
            array_map(function ($c) { return $c[1]; }, $conceptos), ['TOTAL NOVEDAD', 'Empresa', $esEnf ? 'Servicio' : 'Área']);
        $nCol = count($enc);
        $ultCol = self::col($nCol);
        $h->setCellValue('A1', $titulo);
        $h->mergeCells('A1:' . self::col(5) . '1');
        $h->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $h->getStyle('A1:' . self::col(5) . '1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('8FE3EC');
        // Fila 2: código de cada concepto, sobre su columna.
        foreach ($conceptos as $i => $c) {
            $h->setCellValue(self::col(6 + $i) . '2', $c[2]);
        }
        $h->getStyle('F2:' . self::col(5 + count($conceptos)) . '2')->getFont()->setBold(true)->getColor()->setRGB('C00000');
        $h->getStyle('F2:' . self::col(5 + count($conceptos)) . '2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        // Fila 3: encabezados.
        foreach ($enc as $i => $t) {
            $h->setCellValue(self::col($i + 1) . '3', $t);
        }
        $h->getStyle('A3:' . $ultCol . '3')->getFont()->setBold(true);
        $h->getStyle('A3:' . $ultCol . '3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $h->getStyle('A3:' . $ultCol . '3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E7E6E6');
        $h->getRowDimension(3)->setRowHeight(30);

        $fila = 4;
        $totales = array_fill(0, count($conceptos) + 2, 0.0);
        foreach ($detalle as $f) {
            if (!empty($f['SeLiquidaAparte'])) continue; // sin recargos ni extras: no es novedad de nómina
            $h->setCellValueExplicit('A' . $fila, (string)($f['Contrato'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $h->setCellValueExplicit('B' . $fila, (string)($f['DocumentoMedico'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $h->setCellValue('C' . $fila, mb_strtoupper((string)$f['NombreMedico']));
            $h->setCellValue('D' . $fila, mb_strtoupper((string)($f['Perfil'] ?? '')));
            $total = self::num($f, 'totalHoras');
            $h->setCellValue('E' . $fila, $total);
            $totales[0] += $total;
            $suma = 0.0;
            foreach ($conceptos as $i => $c) {
                $v = self::num($f, $c[0]);
                $h->setCellValue(self::col(6 + $i) . $fila, $v);
                $totales[1 + $i] += $v;
                $suma += $v;
            }
            $colTot = 6 + count($conceptos);
            $h->setCellValue(self::col($colTot) . $fila, round($suma, 2));
            $totales[count($conceptos) + 1] += $suma;
            $h->setCellValue(self::col($colTot + 1) . $fila, (string)($f['Empresa'] ?? ''));
            $h->setCellValue(self::col($colTot + 2) . $fila, (string)($f['AreaServicio'] ?? ''));
            $fila++;
        }
        $ultFila = max(3, $fila - 1);
        if ($fila > 4) {
            $h->setCellValue('C' . $fila, 'TOTAL');
            $h->setCellValue('E' . $fila, round($totales[0], 2));
            foreach ($conceptos as $i => $c) {
                $h->setCellValue(self::col(6 + $i) . $fila, round($totales[1 + $i], 2));
            }
            $h->setCellValue(self::col(6 + count($conceptos)) . $fila, round($totales[count($conceptos) + 1], 2));
            $h->getStyle('A' . $fila . ':' . $ultCol . $fila)->getFont()->setBold(true);
            $h->getStyle('A' . $fila . ':' . $ultCol . $fila)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');
        }
        $h->getStyle('A3:' . $ultCol . max(3, $fila))->applyFromArray($borde);
        // Columna TOTAL NOVEDAD resaltada como en la planilla.
        $colTotTxt = self::col(6 + count($conceptos));
        $h->getStyle($colTotTxt . '3:' . $colTotTxt . max(3, $fila))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDEBF7');
        $h->setAutoFilter('A3:' . $ultCol . $ultFila);
        $h->freezePane('D4');
        $anchos = [16, 14, 38, 30, 10];
        foreach ($anchos as $i => $w) $h->getColumnDimension(self::col($i + 1))->setWidth($w);
        for ($i = 6; $i <= 6 + count($conceptos); $i++) $h->getColumnDimension(self::col($i))->setWidth(9);
        $h->getColumnDimension(self::col(7 + count($conceptos)))->setWidth(28);
        $h->getColumnDimension(self::col(8 + count($conceptos)))->setWidth(30);

        // ------------------------------------------------------------ hoja 2: Valores
        $v = $libro->createSheet();
        $v->setTitle('Valores');
        $conNeto = false;
        foreach ($detalle as $f) { if (($f['alcance'] ?? '') !== 'recargos' && empty($f['SeLiquidaAparte'])) { $conNeto = true; break; } }
        $encV = array_merge(['Cédula', 'Nombre', $esEnf ? 'Cargo' : 'Especialidad', 'Empresa', 'Tipo contrato', $esEnf ? 'Servicio' : 'Área', 'Sueldo base', 'Valor hora'],
            array_map(function ($c) { return $c[1] . ' $'; }, $conceptos),
            ['Total recargos', 'Total extras', 'Devengado'], $conNeto ? ['Deducciones', 'Neto'] : [],
            ['Horas de coberturas', 'De ellas extra', $esEnf ? 'Estado nómina' : null, 'Observaciones']);
        $encV = array_values(array_filter($encV, function ($x) { return $x !== null; }));
        foreach ($encV as $i => $t) $v->setCellValue(self::col($i + 1) . '1', $t);
        $ultV = self::col(count($encV));
        $v->getStyle('A1:' . $ultV . '1')->getFont()->setBold(true);
        $v->getStyle('A1:' . $ultV . '1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E7E6E6');
        $v->getStyle('A1:' . $ultV . '1')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $v->getRowDimension(1)->setRowHeight(30);
        $etqEstado = ['guardada' => 'Guardada', 'aprobada' => 'Aprobada', 'revisada' => 'Revisada', 'devuelta' => 'Devuelta'];
        $r = 2;
        foreach ($detalle as $f) {
            $c = 1;
            $put = function ($valor, $texto = false) use ($v, &$c, $r) {
                $celda = self::col($c++) . $r;
                if ($texto) $v->setCellValueExplicit($celda, (string)$valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                else $v->setCellValue($celda, $valor);
            };
            $aparte = !empty($f['SeLiquidaAparte']);
            $sinValores = $aparte || !empty($f['SinParametrizar']);
            $put($f['DocumentoMedico'] ?? '', true);
            $put($f['NombreMedico']);
            $put($f['Perfil'] ?? '');
            $put($f['Empresa'] ?? '');
            $put($f['Contrato'] ?? '');
            $put($f['AreaServicio'] ?? '');
            $put($sinValores ? null : self::num($f, 'SalarioBase'));
            $put($sinValores ? null : self::num($f, 'valorHora'));
            $tRec = 0.0; $tExt = 0.0;
            foreach ($conceptos as $cc) {
                $val = $sinValores ? null : self::num($f, $cc[3]);
                if (!$sinValores) { if (strpos($cc[1], 'HE') === 0) $tExt += $val; else $tRec += $val; } // HED, HEN, HEDF, HENF = extras
                $put($val);
            }
            $put($sinValores ? null : round($tRec, 2));
            $put($sinValores ? null : round($tExt, 2));
            $put($sinValores ? null : self::num($f, 'totalDevengado'));
            if ($conNeto) {
                $soloRec = ($f['alcance'] ?? '') === 'recargos';
                $put($sinValores || $soloRec ? null : self::num($f, 'totalDeducciones'));
                $put($sinValores || $soloRec ? null : self::num($f, 'totalNeto'));
            }
            $put(self::num($f, 'horasCobertura'));
            $put(self::num($f, 'horasCoberturaExtra'));
            if ($esEnf) $put($etqEstado[$meta['estados'][(int)$f['IdMedico']] ?? ''] ?? 'Sin guardar');
            $obs = $aparte ? 'Especialidad que requiere liquidación: se liquida aparte (sin recargos ni extras).' : implode(' ', $f['Pendiente'] ?? []);
            $put($obs);
            $r++;
        }
        // Formato de pesos en las columnas de valores (desde "Sueldo base" hasta "Neto"/"Devengado").
        $primeraPesos = 7;
        $ultimaPesos = 8 + count($conceptos) + 3 + ($conNeto ? 2 : 0);
        if ($r > 2) {
            $v->getStyle(self::col($primeraPesos) . '2:' . self::col($ultimaPesos) . ($r - 1))->getNumberFormat()->setFormatCode('"$"#,##0.00');
            $v->getStyle('A1:' . $ultV . ($r - 1))->applyFromArray($borde);
            $v->setAutoFilter('A1:' . $ultV . ($r - 1));
        }
        $v->freezePane('C2');
        for ($i = 1; $i <= count($encV); $i++) $v->getColumnDimension(self::col($i))->setWidth($i === 2 ? 36 : ($i === count($encV) ? 60 : 15));

        // ------------------------------------------------------------ hoja 3: Información
        $inf = $libro->createSheet();
        $inf->setTitle('Información');
        $filasInf = [
            ['Reporte', 'Novedades de recargos y horas extra'],
            ['Fuente', $esEnf ? 'Enfermería' : 'Médicos y otras especialidades'],
            ['Mes', ucfirst(mb_strtolower($mesTxt))],
            ['Empresa', $meta['empresa'] !== '' ? $meta['empresa'] : ($esEnf ? 'Todas' : '')],
            [$esEnf ? 'Servicio' : 'Área', $meta['areaServicio'] !== '' ? $meta['areaServicio'] : 'Todos'],
            ['Personas', count($detalle)],
            ['Generado por', $meta['usuario']],
            ['Fecha', date('Y-m-d H:i')],
            ['', ''],
            ['Códigos', 'RN 2000 recargo nocturno · RNF 2002 recargo nocturno festivo · RDF 2009 recargo diurno festivo · HED 2003 extra diurna · HEN 2004 extra nocturna · HEDF 2005 extra diurna festiva · HENF 2006 extra nocturna festiva.'],
            ['Recargo', 'Hora dentro de la jornada en horario nocturno, domingo o festivo: se paga solo el porcentaje adicional.'],
            ['Hora extra', 'Hora por fuera de la jornada: se paga la hora completa más su porcentaje. Las coberturas de novedades se pagan como extra según la empresa (por semana siempre; por mes, lo que pase del cupo).'],
        ];
        if (!$esEnf) $filasInf[] = ['Parametrización', 'Calculado con la parametrización de nómina de la empresa elegida en el filtro.'];
        foreach ($filasInf as $i => $p) {
            $inf->setCellValue('A' . ($i + 1), $p[0]);
            $inf->setCellValue('B' . ($i + 1), $p[1]);
        }
        $inf->getStyle('A1:A' . count($filasInf))->getFont()->setBold(true);
        $inf->getColumnDimension('A')->setWidth(18);
        $inf->getColumnDimension('B')->setWidth(110);
        $inf->getStyle('B1:B' . count($filasInf))->getAlignment()->setWrapText(true);

        $libro->setActiveSheetIndex(0);
        $nombre = 'Novedades_' . ($esEnf ? 'Enfermeria' : 'Medicos') . '_' . sprintf('%04d-%02d', (int)$meta['anio'], (int)$meta['mes']) . '.xlsx';
        if (!headers_sent()) {
            header_remove('Content-Type');
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $nombre . '"');
            header('Cache-Control: max-age=0');
        }
        (new Xlsx($libro))->save('php://output');
    }
}
