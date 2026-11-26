<?php
/**
 * MarcajesParser
 * Lee archivos .txt (UTF-16LE con BOM o UTF-8, separados por tabulaciones)
 * y archivos .csv (UTF-8, separados por comas), extrayendo metadatos, firmas
 * para corte inteligente y perfiles de empleados (EnNo).
 */

class MarcajesParser
{
    /**
     * Detecta si un archivo es un binario ZIP/XLSX guardado por error con extensión .csv
     */
    public static function isBinaryExcel(string $filePath): bool
    {
        $fh = @fopen($filePath, 'rb');
        if (!$fh) {
            return false;
        }
        $magic = fread($fh, 4);
        fclose($fh);
        // Archivos .xlsx comienzan con PK\x03\x04
        return is_string($magic) && strncmp($magic, "PK\x03\x04", 4) === 0;
    }

    /**
     * Lee el contenido de un archivo .txt o .csv y lo devuelve como líneas UTF-8 limpias
     */
    public static function readLinesUtf8(string $filePath): array
    {
        if (self::isBinaryExcel($filePath)) {
            throw new RuntimeException("El archivo '$filePath' tiene formato binario de Excel (.xlsx) aunque tiene extensión .csv.");
        }

        $raw = @file_get_contents($filePath);
        if ($raw === false) {
            throw new RuntimeException("No se pudo abrir el archivo (verifica que esté disponible en Google Drive): $filePath");
        }
        if ($raw === '') {
            return [];
        }

        // Detectar BOM UTF-16LE (FF FE)
        if (substr($raw, 0, 2) === "\xFF\xFE") {
            $utf8 = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        } elseif (substr($raw, 0, 2) === "\xFE\xFF") {
            // UTF-16BE
            $utf8 = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        } elseif (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
            // UTF-8 BOM
            $utf8 = substr($raw, 3);
        } else {
            // Verificar si tiene bytes nulos intercalados (UTF-16LE sin BOM)
            if (strpos($raw, "\x00") !== false) {
                $utf8 = mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
            } else {
                $utf8 = $raw;
            }
        }

        // Normalizar saltos de línea y separar
        $utf8 = str_replace(["\r\n", "\r"], "\n", $utf8);
        $lines = explode("\n", $utf8);

        $cleanLines = [];
        foreach ($lines as $line) {
            $trimmed = trim($line, "\r\n");
            if ($trimmed !== '') {
                $cleanLines[] = $trimmed;
            }
        }

        return $cleanLines;
    }

    /**
     * Parsea una línea individual de marcaje (separada por tabulador o coma)
     * Formato esperado: No, TMNo, EnNo, Name, GMNo, Mode, In/Out, Antipass, ProxyWork, DateTime
     */
    public static function parseRow(string $line, string $delimiter = "\t"): ?array
    {
        $parts = explode($delimiter, $line);
        if (count($parts) < 10) {
            // Intentar con el otro delimitador por si acaso
            $altDelimiter = ($delimiter === "\t") ? ',' : "\t";
            $parts = explode($altDelimiter, $line);
            if (count($parts) < 10) {
                return null;
            }
        }

        $no = trim($parts[0]);
        // Si es la fila de encabezado
        if (strcasecmp($no, 'No') === 0) {
            return null;
        }

        $enNo = trim($parts[2]);
        $inOut = trim($parts[6]);
        $dateTime = trim($parts[9]);

        return [
            'no'        => (int)$no,
            'no_raw'    => $no,
            'tm_no'     => trim($parts[1]),
            'en_no'     => $enNo,
            'name'      => trim($parts[3]),
            'gm_no'     => trim($parts[4]),
            'mode'      => trim($parts[5]),
            'in_out'    => $inOut,
            'antipass'  => trim($parts[7]),
            'proxy'     => trim($parts[8]),
            'datetime'  => $dateTime,
            // Firma única del evento biométrico (independiente del correlativo 'No')
            'signature' => $enNo . '|' . $dateTime . '|' . $inOut,
            // Firma secundaria (EnNo + DateTime) por si cambia algún flag
            'sig_short' => $enNo . '|' . $dateTime,
            'csv_line'  => implode(',', array_slice($parts, 0, 10))
        ];
    }

    /**
     * Analiza un archivo completo (.txt o .csv) y retorna su estructura resumida + filas
     * @param string $filePath Ruta del archivo
     * @param bool $keepAllRows Si es true, incluye todas las filas parseadas en 'rows'
     */
    public static function parseFile(string $filePath, bool $keepAllRows = true): array
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $defaultDelimiter = ($ext === 'csv') ? ',' : "\t";

        $lines = self::readLinesUtf8($filePath);
        if (empty($lines)) {
            return [
                'file_path'   => $filePath,
                'file_name'   => basename($filePath),
                'total_rows'  => 0,
                'header'      => 'No,TMNo,EnNo,Name,GMNo,Mode,In/Out,Antipass,ProxyWork,DateTime',
                'first_row'   => null,
                'last_row'    => null,
                'head_rows'   => [],
                'tail_rows'   => [],
                'en_nos'      => [],
                'rows'        => []
            ];
        }

        $headerLine = $lines[0];
        $delimiter = (strpos($headerLine, "\t") !== false) ? "\t" : ",";
        $csvHeader = str_replace("\t", ",", $headerLine);

        $rows = [];
        $headRows = [];
        $tailBuffer = [];
        $enNos = [];
        $firstRow = null;
        $lastRow = null;
        $rowIndex = 0;

        $countLines = count($lines);
        for ($i = 0; $i < $countLines; $i++) {
            $parsed = self::parseRow($lines[$i], $delimiter);
            if ($parsed === null) {
                continue;
            }
            $parsed['index'] = $rowIndex; // Índice 0-based entre las filas de datos

            if ($firstRow === null) {
                $firstRow = $parsed;
            }
            $lastRow = $parsed;

            if ($rowIndex < 10) {
                $headRows[] = $parsed;
            }

            $tailBuffer[] = $parsed;
            if (count($tailBuffer) > 15) {
                array_shift($tailBuffer);
            }

            if ($parsed['en_no'] !== '') {
                $enNos[$parsed['en_no']] = ($enNos[$parsed['en_no']] ?? 0) + 1;
            }

            if ($keepAllRows) {
                $rows[] = $parsed;
            }

            $rowIndex++;
        }

        return [
            'file_path'   => $filePath,
            'file_name'   => basename($filePath),
            'file_size'   => filesize($filePath),
            'total_rows'  => $rowIndex,
            'header'      => $csvHeader,
            'first_row'   => $firstRow,
            'last_row'    => $lastRow,
            'min_date'    => $firstRow ? $firstRow['datetime'] : null,
            'max_date'    => $lastRow ? $lastRow['datetime'] : null,
            'min_no'      => $firstRow ? $firstRow['no'] : null,
            'max_no'      => $lastRow ? $lastRow['no'] : null,
            'head_rows'   => $headRows,
            'tail_rows'   => $tailBuffer,
            'en_nos'      => $enNos,
            'rows'        => $rows
        ];
    }
}
