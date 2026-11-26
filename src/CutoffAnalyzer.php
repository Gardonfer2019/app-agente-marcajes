<?php
/**
 * CutoffAnalyzer
 * Explora la estructura de carpetas en G:\Mi unidad\Documentos\marcajes_reloj,
 * localiza los archivos del mes anterior de una sede, identifica automáticamente
 * a qué reloj pertenece cada archivo .txt (mediante huella digital de cierre o
 * afinidad de códigos de empleado EnNo) y calcula el punto exacto de corte.
 */

require_once __DIR__ . '/MarcajesParser.php';

class CutoffAnalyzer
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Extrae el número de mes (1-12) y nombre normalizado a partir del nombre de carpeta (ej. "10 OCTUBRE", "01-ENERO", "agosto")
     */
    public function parseMonthFolder(string $folderName): ?array
    {
        $upper = strtoupper(trim($folderName));

        // 1. Intentar por número prefijo (01..12)
        if (preg_match('/^0?([1-9]|1[0-2])\b/', $upper, $m)) {
            $num = (int)$m[1];
            return [
                'number' => $num,
                'name'   => $this->config['months'][$num],
                'folder' => $folderName
            ];
        }

        // 2. Intentar buscando el nombre del mes en español
        foreach ($this->config['months'] as $num => $monthName) {
            if (strpos($upper, $monthName) !== false) {
                return [
                    'number' => $num,
                    'name'   => $monthName,
                    'folder' => $folderName
                ];
            }
        }

        return null;
    }

    /**
     * Escanea toda la estructura de G:\Mi unidad\Documentos\marcajes_reloj
     * y devuelve las sedes, años y carpetas de meses/backups disponibles.
     */
    public function scanDirectoryTree(): array
    {
        $baseDir = $this->config['base_dir'];
        $result = [];

        if (!is_dir($baseDir)) {
            return $result;
        }

        foreach ($this->config['sedes'] as $sedeFolder => $sedeMeta) {
            $sedePath = $baseDir . DIRECTORY_SEPARATOR . $sedeFolder;
            if (!is_dir($sedePath)) {
                continue;
            }

            $years = [];
            $entries = scandir($sedePath);
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $yearPath = $sedePath . DIRECTORY_SEPARATOR . $entry;
                if (is_dir($yearPath) && preg_match('/^20\d{2}$/', $entry)) {
                    $monthsList = [];
                    $subEntries = scandir($yearPath);
                    foreach ($subEntries as $sub) {
                        if ($sub === '.' || $sub === '..') {
                            continue;
                        }
                        $subPath = $yearPath . DIRECTORY_SEPARATOR . $sub;
                        if (!is_dir($subPath)) {
                            continue;
                        }

                        $parsedMonth = $this->parseMonthFolder($sub);
                        $txtFiles = $this->findTxtFilesInFolder($subPath);
                        $csvFiles = $this->findCsvFilesInFolder($subPath);

                        $monthsList[] = [
                            'folder'       => $sub,
                            'path'         => $subPath,
                            'month_number' => $parsedMonth ? $parsedMonth['number'] : 99,
                            'month_name'   => $parsedMonth ? $parsedMonth['name'] : strtoupper($sub),
                            'is_special'   => ($parsedMonth === null),
                            'txt_count'    => count($txtFiles),
                            'csv_count'    => count($csvFiles),
                            'status'       => (count($txtFiles) > 0 && count($csvFiles) >= count($txtFiles))
                                ? 'completado'
                                : (count($txtFiles) > 0 ? 'pendiente' : (count($csvFiles) > 0 ? 'solo_csv' : 'vacio'))
                        ];
                    }

                    // Ordenar meses cronológicamente
                    usort($monthsList, function ($a, $b) {
                        return $a['month_number'] <=> $b['month_number'];
                    });

                    $years[$entry] = $monthsList;
                }
            }

            krsort($years); // Años más recientes primero

            $result[$sedeFolder] = [
                'folder'      => $sedeFolder,
                'code'        => $sedeMeta['code'],
                'label'       => $sedeMeta['label'],
                'multi_clock' => $sedeMeta['multi_clock'],
                'clocks'      => $sedeMeta['clocks'],
                'years'       => $years
            ];
        }

        return $result;
    }

    /**
     * Busca archivos .txt en el nivel raíz de una carpeta de mes
     * Nota: En Google Drive Virtual Drive (G:\), is_file() en PHP 7.4 puede devolver false para archivos > 4MB,
     * por lo que verificamos !is_dir($full) y extensión .txt
     */
    public function findTxtFilesInFolder(string $folderPath): array
    {
        if (!is_dir($folderPath)) {
            return [];
        }
        $files = [];
        foreach (@scandir($folderPath) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $folderPath . DIRECTORY_SEPARATOR . $entry;
            if (!is_dir($full) && strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === 'txt') {
                $files[] = $full;
            }
        }
        return $files;
    }

    /**
     * Busca archivos .csv en subcarpetas CSV / csv / cv de una carpeta de mes
     */
    public function findCsvFilesInFolder(string $folderPath): array
    {
        if (!is_dir($folderPath)) {
            return [];
        }
        $files = [];
        foreach (@scandir($folderPath) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $subDir = $folderPath . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($subDir) && in_array(strtolower($entry), ['csv', 'cv'], true)) {
                foreach (@scandir($subDir) ?: [] as $f) {
                    if ($f === '.' || $f === '..') {
                        continue;
                    }
                    $full = $subDir . DIRECTORY_SEPARATOR . $f;
                    if (!is_dir($full) && strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'csv') {
                        if (!MarcajesParser::isBinaryExcel($full)) {
                            $files[] = $full;
                        }
                    }
                }
            }
        }
        return $files;
    }

    /**
     * Intenta adivinar el código de reloj a partir del nombre del archivo
     */
    public function guessClockFromFilename(string $fileName, string $sedeFolder): ?string
    {
        $sedeMeta = $this->config['sedes'][$sedeFolder] ?? null;
        if (!$sedeMeta) {
            return null;
        }
        if (!$sedeMeta['multi_clock']) {
            return array_key_first($sedeMeta['clocks']);
        }

        $upper = strtoupper(pathinfo($fileName, PATHINFO_FILENAME));

        // Búsqueda por palabras clave definidas en config.php
        foreach ($sedeMeta['clocks'] as $clockCode => $clockInfo) {
            foreach ($clockInfo['keywords'] as $kw) {
                // Si es código corto de 2 letras (CB, CL, CV, HV, QP), exigir límite de palabra
                if (strlen($kw) <= 2) {
                    if (preg_match('/(?:^|[\s_\-\(])' . preg_quote($kw, '/') . '(?:$|[\s_\-\)\.])/', $upper)) {
                        return $clockCode;
                    }
                } else {
                    if (strpos($upper, $kw) !== false) {
                        return $clockCode;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Localiza la carpeta del mes anterior para una sede, año y mes dados.
     */
    public function findPreviousMonthFolder(string $sedeFolder, int $year, int $monthNumber): ?array
    {
        $tree = $this->scanDirectoryTree();
        if (!isset($tree[$sedeFolder])) {
            return null;
        }

        $yearsData = $tree[$sedeFolder]['years'];

        // Construir lista plana ordenada cronológicamente de todos los meses válidos (1..12)
        $allMonths = [];
        foreach ($yearsData as $yStr => $mList) {
            $yInt = (int)$yStr;
            foreach ($mList as $mItem) {
                if (!$mItem['is_special'] && ($mItem['txt_count'] > 0 || $mItem['csv_count'] > 0)) {
                    $allMonths[] = [
                        'year'         => $yInt,
                        'month_number' => $mItem['month_number'],
                        'month_name'   => $mItem['month_name'],
                        'folder'       => $mItem['folder'],
                        'path'         => $mItem['path'],
                        'sort_key'     => $yInt * 100 + $mItem['month_number']
                    ];
                }
            }
        }

        usort($allMonths, function ($a, $b) {
            return $a['sort_key'] <=> $b['sort_key'];
        });

        $targetKey = $year * 100 + $monthNumber;
        $prev = null;
        foreach ($allMonths as $item) {
            if ($item['sort_key'] < $targetKey) {
                $prev = $item;
            } else {
                break;
            }
        }

        return $prev;
    }

    /**
     * Carga las referencias de los relojes del mes anterior (sus últimos registros y su perfil de empleados EnNo)
     */
    public function loadPreviousMonthReferences(string $sedeFolder, array $prevMonthInfo): array
    {
        $folderPath = $prevMonthInfo['path'];
        // Preferimos leer los .csv ya procesados del mes anterior; si no hay, usamos los .txt
        $csvFiles = $this->findCsvFilesInFolder($folderPath);
        $txtFiles = $this->findTxtFilesInFolder($folderPath);

        $sourceFiles = !empty($csvFiles) ? $csvFiles : $txtFiles;
        $references = [];

        foreach ($sourceFiles as $file) {
            try {
                $parsed = MarcajesParser::parseFile($file, false);
                if ($parsed['total_rows'] === 0) {
                    continue;
                }
                $clockGuess = $this->guessClockFromFilename(basename($file), $sedeFolder);
                $refKey = $clockGuess ?: basename($file);

                $references[$refKey] = [
                    'clock_code'  => $clockGuess,
                    'source_file' => basename($file),
                    'source_path' => $file,
                    'total_rows'  => $parsed['total_rows'],
                    'min_date'    => $parsed['min_date'],
                    'max_date'    => $parsed['max_date'],
                    'min_no'      => $parsed['min_no'],
                    'max_no'      => $parsed['max_no'],
                    'last_row'    => $parsed['last_row'],
                    'tail_rows'   => $parsed['tail_rows'],
                    'en_nos'      => $parsed['en_nos']
                ];
            } catch (Throwable $e) {
                continue;
            }
        }

        return $references;
    }

    /**
     * Calcula la similitud de empleados (Jaccard / Overlap ponderado) entre un archivo y una referencia
     */
    private function calculateEnNoSimilarity(array $enNosA, array $enNosB): float
    {
        if (empty($enNosA) || empty($enNosB)) {
            return 0.0;
        }
        $intersection = 0;
        $totalWeightA = 0;
        foreach ($enNosA as $enNo => $countA) {
            $totalWeightA += $countA;
            if (isset($enNosB[$enNo])) {
                $intersection += $countA;
            }
        }
        return $totalWeightA > 0 ? round(($intersection / $totalWeightA) * 100, 1) : 0.0;
    }

    /**
     * Genera el nombre estándar del archivo CSV de salida
     * Ejemplo: MARCAJES_RELOJ_CATACAMAS_CB_2026_OCTUBRE.csv
     *          MARCAJES_RELOJ_MISTRUK_2026_OCTUBRE.csv
     */
    public function buildSuggestedCsvName(string $sedeFolder, ?string $clockCode, int $year, string $monthName): string
    {
        $sedeMeta = $this->config['sedes'][$sedeFolder] ?? null;
        $sedeCode = $sedeMeta ? $sedeMeta['code'] : 'UNAG';
        $cleanMonth = preg_replace('/[^A-Z]/', '', strtoupper($monthName));

        if ($sedeMeta && $sedeMeta['multi_clock'] && $clockCode) {
            return sprintf('MARCAJES_RELOJ_%s_%s_%d_%s.csv', $sedeCode, strtoupper($clockCode), $year, $cleanMonth);
        }

        return sprintf('MARCAJES_RELOJ_%s_%d_%s.csv', $sedeCode, $year, $cleanMonth);
    }

    /**
     * Analiza un archivo .txt individual frente a las referencias del mes anterior
     * Determina:
     * 1. A qué reloj pertenece (por huella de cierre exacto, por nombre o por empleados EnNo)
     * 2. Si es un corte limpio (empieza en índice 0) o un acumulado/backup (requiere corte en índice k+1)
     * 3. El contexto visual de filas alrededor del punto de corte para mostrar al usuario
     */
    public function analyzeTxtFile(
        string $txtFilePath,
        string $sedeFolder,
        int $targetYear,
        int $targetMonthNumber,
        string $targetMonthName,
        array $prevReferences,
        ?array $prevMonthInfo
    ): array {
        $parsed = MarcajesParser::parseFile($txtFilePath, true);
        $rows = $parsed['rows'];
        $totalRows = $parsed['total_rows'];
        $sedeMeta = $this->config['sedes'][$sedeFolder] ?? null;

        // 1. Índice rápido de firmas en el archivo actual: signature -> rowIndex
        $sigMap = [];
        $shortSigMap = [];
        foreach ($rows as $idx => $r) {
            $sigMap[$r['signature']] = $idx;
            $shortSigMap[$r['sig_short']] = $idx;
        }

        $matchedRef = null;
        $cutoffIndex = 0; // Por defecto inicia desde el primer registro (índice 0)
        $detectionMethod = 'ninguno';
        $cutoffType = 'CORTE_LIMPIO'; // o 'ACUMULADO_BACKUP'
        $confidence = 85;
        $notes = [];

        // PASO A: ¿Contiene este archivo la secuencia final de cierre de alguno de los relojes del mes anterior?
        // Esto ocurre siempre en Comayagua y en cualquier Backup completo de reloj biométrico (como QP en backup caballerizas).
        foreach ($prevReferences as $refKey => $ref) {
            $lastRow = $ref['last_row'];
            if (!$lastRow) {
                continue;
            }

            $foundIdx = null;
            if (isset($sigMap[$lastRow['signature']])) {
                $foundIdx = $sigMap[$lastRow['signature']];
            } elseif (isset($shortSigMap[$lastRow['sig_short']])) {
                $foundIdx = $shortSigMap[$lastRow['sig_short']];
            } else {
                // Por si la última fila del mes anterior tuviera alguna diferencia mínima, revisar las penúltimas 3 filas de tail_rows
                $tailCount = count($ref['tail_rows']);
                for ($t = $tailCount - 1; $t >= max(0, $tailCount - 4); $t--) {
                    $candidateRow = $ref['tail_rows'][$t];
                    if (isset($sigMap[$candidateRow['signature']])) {
                        $foundIdx = $sigMap[$candidateRow['signature']];
                        break;
                    }
                }
            }

            if ($foundIdx !== null) {
                // ¡Encontramos el punto exacto donde se quedó el mes anterior dentro de este archivo!
                $matchedRef = $ref;
                $cutoffIndex = min($foundIdx + 1, max(0, $totalRows - 1));
                $cutoffType = 'ACUMULADO_BACKUP';
                $detectionMethod = 'huella_cierre_exacta';
                $confidence = 100;

                $prevLastRow = $rows[$foundIdx];
                $newFirstRow = $rows[$cutoffIndex] ?? null;

                $notes[] = sprintf(
                    "Se encontró el último marcaje del mes anterior (%s) dentro de este archivo en la fila No=%d (%s, EnNo %s).",
                    $ref['source_file'],
                    $prevLastRow['no'],
                    $prevLastRow['datetime'],
                    $prevLastRow['en_no']
                );
                if ($newFirstRow && $cutoffIndex > $foundIdx) {
                    $notes[] = sprintf(
                        "Corte automático sugerido a partir del siguiente registro: No=%d (%s, EnNo %s).",
                        $newFirstRow['no'],
                        $newFirstRow['datetime'],
                        $newFirstRow['en_no']
                    );
                }
                break;
            }
        }

        // PASO B: Si no contiene registros del mes anterior (porque ya viene cortado desde la fecha nueva),
        // identificamos el reloj por nombre de archivo + afinidad de empleados (EnNo)
        $filenameGuess = $this->guessClockFromFilename(basename($txtFilePath), $sedeFolder);

        // Calcular similitud de empleados contra todos los relojes del mes anterior
        $affinityScores = [];
        $bestAffinityClock = null;
        $bestAffinityScore = -1.0;

        foreach ($prevReferences as $refKey => $ref) {
            $score = $this->calculateEnNoSimilarity($parsed['en_nos'], $ref['en_nos']);
            $clockKey = $ref['clock_code'] ?: $refKey;
            $affinityScores[$clockKey] = $score;
            if ($score > $bestAffinityScore) {
                $bestAffinityScore = $score;
                $bestAffinityClock = $ref;
            }
        }

        if ($matchedRef === null) {
            if ($filenameGuess && isset($prevReferences[$filenameGuess])) {
                $matchedRef = $prevReferences[$filenameGuess];
                $detectionMethod = 'nombre_y_afinidad';
                $confidence = ($bestAffinityClock && $bestAffinityClock['clock_code'] === $filenameGuess) ? 98 : 90;
            } elseif ($bestAffinityClock && $bestAffinityScore >= 40.0) {
                $matchedRef = $bestAffinityClock;
                $detectionMethod = 'afinidad_empleados';
                $confidence = (int)min(95, round($bestAffinityScore));
            } elseif ($filenameGuess) {
                $detectionMethod = 'nombre_archivo';
                $confidence = 85;
            }

            if ($matchedRef && $matchedRef['last_row'] && $parsed['first_row']) {
                $prevMaxDate = $matchedRef['last_row']['datetime'];
                $currMinDate = $parsed['first_row']['datetime'];

                if ($currMinDate >= $prevMaxDate) {
                    $notes[] = sprintf(
                        "El archivo ya viene cortado: inicia en %s (No=%d), justo después del cierre del mes anterior (%s).",
                        $currMinDate,
                        $parsed['first_row']['no'],
                        $prevMaxDate
                    );
                } else {
                    // Empieza antes de la fecha de cierre del mes anterior pero no coincidió la firma exacta:
                    // buscar la primera fila con DateTime estrictamente mayor al cierre del mes anterior
                    $dateCutIdx = 0;
                    foreach ($rows as $idx => $r) {
                        if ($r['datetime'] > $prevMaxDate) {
                            $dateCutIdx = $idx;
                            break;
                        }
                    }
                    if ($dateCutIdx > 0) {
                        $cutoffIndex = $dateCutIdx;
                        $cutoffType = 'ACUMULADO_POR_FECHA';
                        $notes[] = sprintf(
                            "El archivo inicia en %s (anterior al cierre pasado %s). Se sugiere cortar por fecha en No=%d (%s).",
                            $currMinDate,
                            $prevMaxDate,
                            $rows[$cutoffIndex]['no'],
                            $rows[$cutoffIndex]['datetime']
                        );
                    }
                }
            } else {
                $notes[] = "Archivo listo para conversión completa (inicia en fila No=" . ($parsed['min_no'] ?? 1) . ").";
            }
        }

        // Determinar el código de reloj final detectado
        $detectedClockCode = null;
        if ($matchedRef && $matchedRef['clock_code']) {
            $detectedClockCode = $matchedRef['clock_code'];
        } elseif ($filenameGuess) {
            $detectedClockCode = $filenameGuess;
        } elseif ($sedeMeta && !$sedeMeta['multi_clock']) {
            $detectedClockCode = array_key_first($sedeMeta['clocks']);
        }

        // Verificar si hubo discrepancia entre la carpeta/nombre y el reloj real detectado por huella
        if ($filenameGuess && $detectedClockCode && $filenameGuess !== $detectedClockCode && $detectionMethod === 'huella_cierre_exacta') {
            $notes[] = sprintf(
                "¡Atención! Aunque el nombre sugería '%s', la huella de marcajes confirma al 100%% que este archivo pertenece al reloj '%s'.",
                $filenameGuess,
                $detectedClockCode
            );
        }

        $clockInfo = ($detectedClockCode && isset($sedeMeta['clocks'][$detectedClockCode]))
            ? $sedeMeta['clocks'][$detectedClockCode]
            : ['code' => $detectedClockCode ?? 'DESCONOCIDO', 'name' => $detectedClockCode ?? 'Reloj No Identificado'];

        // Construir ventana de contexto alrededor del punto de corte (5 filas antes y 8 filas desde el corte)
        $contextStart = max(0, $cutoffIndex - 5);
        $contextEnd = min($totalRows - 1, $cutoffIndex + 7);
        $contextRows = [];
        for ($i = $contextStart; $i <= $contextEnd; $i++) {
            if (!isset($rows[$i])) {
                continue;
            }
            $r = $rows[$i];
            $contextRows[] = [
                'index'         => $i,
                'no'            => $r['no'],
                'en_no'         => $r['en_no'],
                'mode'          => $r['mode'],
                'in_out'        => $r['in_out'],
                'datetime'      => $r['datetime'],
                'status'        => ($i < $cutoffIndex) ? 'excluido_mes_anterior' : ($i === $cutoffIndex ? 'inicio_corte' : 'incluido'),
                'matches_prev'  => ($matchedRef && $matchedRef['last_row'] && $r['signature'] === $matchedRef['last_row']['signature'])
            ];
        }

        $rowsAfterCut = max(0, $totalRows - $cutoffIndex);
        $firstIncludedRow = $rows[$cutoffIndex] ?? null;
        $lastIncludedRow = $parsed['last_row'];

        $suggestedCsvName = $this->buildSuggestedCsvName(
            $sedeFolder,
            $detectedClockCode,
            $targetYear,
            $targetMonthName
        );

        return [
            'file_path'           => $txtFilePath,
            'file_name'           => basename($txtFilePath),
            'file_size_kb'        => round(($parsed['file_size'] ?? 0) / 1024, 1),
            'total_rows_raw'      => $totalRows,
            'raw_min_no'          => $parsed['min_no'],
            'raw_max_no'          => $parsed['max_no'],
            'raw_min_date'        => $parsed['min_date'],
            'raw_max_date'        => $parsed['max_date'],
            'detected_clock_code' => $detectedClockCode,
            'detected_clock_name' => $clockInfo['name'],
            'detection_method'    => $detectionMethod,
            'confidence'          => $confidence,
            'affinity_scores'     => $affinityScores,
            'cutoff_type'         => $cutoffType,
            'cutoff_index'        => $cutoffIndex,
            'cutoff_no'           => $firstIncludedRow ? $firstIncludedRow['no'] : 1,
            'cutoff_datetime'     => $firstIncludedRow ? $firstIncludedRow['datetime'] : null,
            'end_index'           => max(0, $totalRows - 1),
            'end_no'              => $lastIncludedRow ? $lastIncludedRow['no'] : null,
            'end_datetime'        => $lastIncludedRow ? $lastIncludedRow['datetime'] : null,
            'rows_to_export'      => $rowsAfterCut,
            'rows_excluded'       => $cutoffIndex,
            'notes'               => $notes,
            'suggested_csv_name'  => $suggestedCsvName,
            'prev_month_info'     => $prevMonthInfo,
            'prev_reference'      => $matchedRef ? [
                'source_file' => $matchedRef['source_file'],
                'total_rows'  => $matchedRef['total_rows'],
                'min_date'    => $matchedRef['min_date'],
                'max_date'    => $matchedRef['max_date'],
                'max_no'      => $matchedRef['max_no'],
                'tail_rows'   => array_slice($matchedRef['tail_rows'], -4)
            ] : null,
            'context_rows'        => $contextRows,
            'tail_preview'        => array_slice($parsed['tail_rows'], -4)
        ];
    }

    /**
     * Exporta un archivo .txt a .csv aplicando el corte indicado (start_index .. end_index)
     * en codificación UTF-8 estándar y separado por comas.
     */
    public function exportToCsv(
        string $txtFilePath,
        string $outputCsvPath,
        int $startIndex = 0,
        ?int $endIndex = null
    ): array {
        $parsed = MarcajesParser::parseFile($txtFilePath, true);
        $rows = $parsed['rows'];
        $totalRows = $parsed['total_rows'];

        if ($totalRows === 0) {
            throw new RuntimeException("El archivo origen no contiene registros válidos: $txtFilePath");
        }

        $startIndex = max(0, min($startIndex, $totalRows - 1));
        $finalEndIndex = ($endIndex !== null && $endIndex >= $startIndex)
            ? min($endIndex, $totalRows - 1)
            : ($totalRows - 1);

        $outDir = dirname($outputCsvPath);
        if (!is_dir($outDir)) {
            if (!mkdir($outDir, 0777, true) && !is_dir($outDir)) {
                throw new RuntimeException("No se pudo crear la carpeta de salida: $outDir");
            }
        }

        $fh = fopen($outputCsvPath, 'wb');
        if (!$fh) {
            throw new RuntimeException("No se pudo abrir para escritura el archivo CSV: $outputCsvPath");
        }

        // Escribir cabecera exactamente como la requiere el sistema UNAG
        fwrite($fh, $parsed['header'] . "\r\n");

        $exportedCount = 0;
        $firstExported = null;
        $lastExported = null;

        for ($i = $startIndex; $i <= $finalEndIndex; $i++) {
            $row = $rows[$i];
            fwrite($fh, $row['csv_line'] . "\r\n");
            if ($firstExported === null) {
                $firstExported = $row;
            }
            $lastExported = $row;
            $exportedCount++;
        }

        fclose($fh);

        return [
            'output_path'    => $outputCsvPath,
            'output_name'    => basename($outputCsvPath),
            'file_size'      => filesize($outputCsvPath),
            'exported_rows'  => $exportedCount,
            'excluded_rows'  => $totalRows - $exportedCount,
            'first_no'       => $firstExported ? $firstExported['no'] : null,
            'first_datetime' => $firstExported ? $firstExported['datetime'] : null,
            'last_no'        => $lastExported ? $lastExported['no'] : null,
            'last_datetime'  => $lastExported ? $lastExported['datetime'] : null,
        ];
    }
}
