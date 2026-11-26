<?php
/**
 * API Backend para el Agente de Marcajes UNAG
 */

header('Content-Type: application/json; charset=utf-8');
ini_set('memory_limit', '512M');
set_time_limit(120);

$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/src/MarcajesParser.php';
require_once __DIR__ . '/src/CutoffAnalyzer.php';

$analyzer = new CutoffAnalyzer($config);
$action = $_GET['action'] ?? $_POST['action'] ?? 'list_tree';

try {
    switch ($action) {
        case 'list_tree':
            $tree = $analyzer->scanDirectoryTree();
            echo json_encode([
                'ok'       => true,
                'base_dir' => $config['base_dir'],
                'sedes'    => $tree,
                'months'   => $config['months']
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'analyze_folder':
            $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $sedeFolder = $input['sede'] ?? '';
            $year = (int)($input['year'] ?? date('Y'));
            $monthFolder = $input['month_folder'] ?? '';
            $overridePrevMonth = isset($input['compare_month_number']) ? (int)$input['compare_month_number'] : null;

            if (!isset($config['sedes'][$sedeFolder])) {
                throw new InvalidArgumentException("Sede no válida: $sedeFolder");
            }

            $targetPath = $config['base_dir']
                . DIRECTORY_SEPARATOR . $sedeFolder
                . DIRECTORY_SEPARATOR . $year
                . DIRECTORY_SEPARATOR . $monthFolder;

            if (!is_dir($targetPath)) {
                throw new RuntimeException("No existe la carpeta seleccionada: $targetPath");
            }

            $parsedMonth = $analyzer->parseMonthFolder($monthFolder);
            // Si es una carpeta especial como "backup caballerizas", permitir comparar contra el mes indicado o el último mes disponible
            $effectiveMonthNum = $overridePrevMonth
                ? ($overridePrevMonth + 1)
                : ($parsedMonth ? $parsedMonth['number'] : 11);
            $effectiveMonthName = $parsedMonth
                ? $parsedMonth['name']
                : ($config['months'][min(12, $effectiveMonthNum)] ?? 'NOVIEMBRE');

            $prevMonthInfo = $analyzer->findPreviousMonthFolder($sedeFolder, $year, $effectiveMonthNum);
            $prevReferences = $prevMonthInfo
                ? $analyzer->loadPreviousMonthReferences($sedeFolder, $prevMonthInfo)
                : [];

            $txtFiles = $analyzer->findTxtFilesInFolder($targetPath);
            $existingCsvs = $analyzer->findCsvFilesInFolder($targetPath);

            $analyses = [];
            foreach ($txtFiles as $txtFile) {
                $analyses[] = $analyzer->analyzeTxtFile(
                    $txtFile,
                    $sedeFolder,
                    $year,
                    $effectiveMonthNum,
                    $effectiveMonthName,
                    $prevReferences,
                    $prevMonthInfo
                );
            }

            echo json_encode([
                'ok'                  => true,
                'sede'                => $sedeFolder,
                'sede_meta'           => $config['sedes'][$sedeFolder],
                'year'                => $year,
                'month_folder'        => $monthFolder,
                'target_path'         => $targetPath,
                'output_csv_dir'      => $targetPath . DIRECTORY_SEPARATOR . 'CSV',
                'effective_month_num' => $effectiveMonthNum,
                'effective_month_name'=> $effectiveMonthName,
                'prev_month_info'     => $prevMonthInfo,
                'prev_clocks_loaded'  => array_keys($prevReferences),
                'existing_csv_files'  => array_map('basename', $existingCsvs),
                'files'               => $analyses
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'seek_cutoff':
            // Permite al usuario buscar una fila por número 'No' o ajustar el índice de corte y devolver la ventana visual actualizada
            $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $filePath = $input['file_path'] ?? '';
            $newCutoffIndex = isset($input['cutoff_index']) ? (int)$input['cutoff_index'] : null;
            $searchNo = isset($input['search_no']) ? (int)$input['search_no'] : null;
            $searchDate = isset($input['search_date']) ? trim($input['search_date']) : null;

            if (is_dir($filePath)) {
                throw new RuntimeException("Ruta de archivo no válida: $filePath");
            }

            $parsed = MarcajesParser::parseFile($filePath, true);
            $rows = $parsed['rows'];
            $totalRows = $parsed['total_rows'];

            if ($searchNo !== null) {
                foreach ($rows as $idx => $r) {
                    if ($r['no'] === $searchNo) {
                        $newCutoffIndex = $idx;
                        break;
                    }
                }
            } elseif ($searchDate !== null && $searchDate !== '') {
                foreach ($rows as $idx => $r) {
                    if (strpos($r['datetime'], $searchDate) === 0 || $r['datetime'] >= $searchDate) {
                        $newCutoffIndex = $idx;
                        break;
                    }
                }
            }

            $cutoffIndex = max(0, min((int)$newCutoffIndex, max(0, $totalRows - 1)));
            $contextStart = max(0, $cutoffIndex - 5);
            $contextEnd = min($totalRows - 1, $cutoffIndex + 7);
            $contextRows = [];

            for ($i = $contextStart; $i <= $contextEnd; $i++) {
                if (!isset($rows[$i])) {
                    continue;
                }
                $r = $rows[$i];
                $contextRows[] = [
                    'index'        => $i,
                    'no'           => $r['no'],
                    'en_no'        => $r['en_no'],
                    'mode'         => $r['mode'],
                    'in_out'       => $r['in_out'],
                    'datetime'     => $r['datetime'],
                    'status'       => ($i < $cutoffIndex) ? 'excluido_mes_anterior' : ($i === $cutoffIndex ? 'inicio_corte' : 'incluido'),
                    'matches_prev' => false
                ];
            }

            $firstIncluded = $rows[$cutoffIndex] ?? null;

            echo json_encode([
                'ok'              => true,
                'cutoff_index'    => $cutoffIndex,
                'cutoff_no'       => $firstIncluded ? $firstIncluded['no'] : 1,
                'cutoff_datetime' => $firstIncluded ? $firstIncluded['datetime'] : null,
                'rows_to_export'  => max(0, $totalRows - $cutoffIndex),
                'rows_excluded'   => $cutoffIndex,
                'context_rows'    => $contextRows
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'export_batch':
            // Exporta uno o varios archivos .txt a la carpeta CSV/ destino con los puntos de corte confirmados
            $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $items = $input['items'] ?? [];
            $outputDir = $input['output_dir'] ?? '';

            if (empty($items)) {
                throw new InvalidArgumentException("No se recibieron archivos para exportar.");
            }

            $results = [];
            foreach ($items as $item) {
                $txtPath = $item['file_path'] ?? '';
                $csvName = trim($item['csv_name'] ?? '');
                $startIndex = (int)($item['cutoff_index'] ?? 0);
                $endIndex = isset($item['end_index']) && $item['end_index'] !== '' ? (int)$item['end_index'] : null;

                if ($csvName === '') {
                    $csvName = pathinfo($txtPath, PATHINFO_FILENAME) . '.csv';
                }
                if (strtolower(pathinfo($csvName, PATHINFO_EXTENSION)) !== 'csv') {
                    $csvName .= '.csv';
                }

                $targetDir = !empty($item['custom_output_dir'])
                    ? $item['custom_output_dir']
                    : ($outputDir ?: (dirname($txtPath) . DIRECTORY_SEPARATOR . 'CSV'));

                $outputCsvPath = rtrim($targetDir, '\\/') . DIRECTORY_SEPARATOR . $csvName;

                $exportInfo = $analyzer->exportToCsv($txtPath, $outputCsvPath, $startIndex, $endIndex);
                $results[] = $exportInfo;
            }

            echo json_encode([
                'ok'      => true,
                'results' => $results
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'upload_and_analyze':
            // Recibe archivos .txt arrastrados desde el navegador, los guarda en la carpeta del mes seleccionada (o temporal) y los analiza
            $sedeFolder = $_POST['sede'] ?? '';
            $year = (int)($_POST['year'] ?? date('Y'));
            $monthFolder = $_POST['month_folder'] ?? '';
            $saveToDrive = ($_POST['save_to_drive'] ?? '1') === '1';

            if (!isset($config['sedes'][$sedeFolder])) {
                throw new InvalidArgumentException("Selecciona primero una Sede válida para analizar los archivos arrastrados.");
            }

            if ($saveToDrive && $monthFolder !== '') {
                $targetPath = $config['base_dir']
                    . DIRECTORY_SEPARATOR . $sedeFolder
                    . DIRECTORY_SEPARATOR . $year
                    . DIRECTORY_SEPARATOR . $monthFolder;
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0777, true);
                }
            } else {
                $targetPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'unag_marcajes_uploads';
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0777, true);
                }
            }

            $parsedMonth = $analyzer->parseMonthFolder($monthFolder);
            $effectiveMonthNum = $parsedMonth ? $parsedMonth['number'] : (int)date('n');
            $effectiveMonthName = $parsedMonth ? $parsedMonth['name'] : ($config['months'][$effectiveMonthNum] ?? 'MES');

            $prevMonthInfo = $analyzer->findPreviousMonthFolder($sedeFolder, $year, $effectiveMonthNum);
            $prevReferences = $prevMonthInfo
                ? $analyzer->loadPreviousMonthReferences($sedeFolder, $prevMonthInfo)
                : [];

            $uploadedAnalyses = [];
            if (!empty($_FILES['files']['name'])) {
                $count = count($_FILES['files']['name']);
                for ($i = 0; $i < $count; $i++) {
                    if ($_FILES['files']['error'][$i] !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    $origName = basename($_FILES['files']['name'][$i]);
                    $destFile = $targetPath . DIRECTORY_SEPARATOR . $origName;
                    move_uploaded_file($_FILES['files']['tmp_name'][$i], $destFile);

                    $uploadedAnalyses[] = $analyzer->analyzeTxtFile(
                        $destFile,
                        $sedeFolder,
                        $year,
                        $effectiveMonthNum,
                        $effectiveMonthName,
                        $prevReferences,
                        $prevMonthInfo
                    );
                }
            }

            echo json_encode([
                'ok'             => true,
                'target_path'    => $targetPath,
                'output_csv_dir' => $targetPath . DIRECTORY_SEPARATOR . 'CSV',
                'files'          => $uploadedAnalyses
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'preview_csv':
            // Devuelve las primeras y últimas líneas del archivo CSV plano tal cual está guardado en disco (sin pasar por Excel)
            $csvPath = $_GET['path'] ?? $_POST['path'] ?? '';
            if ($csvPath === '' || is_dir($csvPath)) {
                throw new InvalidArgumentException("Ruta de archivo CSV no válida.");
            }
            $lines = MarcajesParser::readLinesUtf8($csvPath);
            $totalLines = count($lines);
            $headLines = array_slice($lines, 0, 12);
            $tailLines = $totalLines > 12 ? array_slice($lines, -10) : [];

            echo json_encode([
                'ok'          => true,
                'path'        => $csvPath,
                'name'        => basename($csvPath),
                'total_lines' => $totalLines,
                'head_lines'  => $headLines,
                'tail_lines'  => $tailLines
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            throw new InvalidArgumentException("Acción desconocida: $action");
    }
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'ok'    => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
