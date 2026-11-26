<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agente de Marcajes Biométricos - UNAG</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #f1f5f9;
        }
        .row-excluded {
            background-color: #fef2f2;
            color: #991b1b;
            opacity: 0.78;
        }
        .row-cutoff-start {
            background-color: #dcfce7;
            color: #14532d;
            font-weight: 700;
            border-top: 2px solid #16a34a;
            border-bottom: 1px solid #86efac;
        }
        .row-included {
            background-color: #f0fdf4;
            color: #166534;
        }
        .drop-zone-active {
            border-color: #16a34a !important;
            background-color: #f0fdf4 !important;
        }
    </style>
</head>
<body class="min-h-screen text-slate-800">

    <!-- Barra Superior -->
    <header class="bg-emerald-900 text-white shadow-md">
        <div class="max-w-7xl mx-auto px-4 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-emerald-700 flex items-center justify-center font-bold text-lg shadow-inner border border-emerald-500">
                    UNAG
                </div>
                <div>
                    <h1 class="text-lg font-bold tracking-tight">Agente de Preparación de Marcajes Biométricos</h1>
                    <p class="text-xs text-emerald-200" id="baseDirBadge">Cargando ruta de Google Drive...</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <button onclick="app.reloadTree()" class="px-3 py-1.5 rounded-md bg-emerald-800 hover:bg-emerald-700 text-xs font-medium border border-emerald-600 transition flex items-center gap-1.5">
                    <span>↻</span> Actualizar Carpetas
                </button>
            </div>
        </div>
    </header>

    <!-- Contenedor Principal -->
    <main class="max-w-7xl mx-auto px-4 py-6 space-y-6">

        <!-- Panel 1: Selección de Sede / Año / Mes y Zona Drag & Drop -->
        <section class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                <!-- Selectores de Carpeta en Google Drive -->
                <div class="lg:col-span-8 space-y-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">1. Seleccionar Carpeta de Marcajes</h2>
                        <span id="folderStatusBadge" class="text-xs px-2.5 py-0.5 rounded-full font-medium bg-slate-100 text-slate-600">
                            Selecciona una carpeta
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Sede / Centro</label>
                            <select id="selectSede" onchange="app.onSedeChange()" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Año</label>
                            <select id="selectYear" onchange="app.onYearChange()" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Carpeta del Mes / Backup</label>
                            <select id="selectMonth" onchange="app.analyzeCurrentSelection()" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
                            </select>
                        </div>
                    </div>

                    <!-- Opciones avanzadas para carpetas especiales (ej. backup caballerizas) -->
                    <div id="specialFolderBar" class="hidden bg-amber-50 border border-amber-200 rounded-lg p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="text-xs text-amber-900">
                            <span class="font-bold">Carpeta especial o Backup detectada:</span>
                            Puedes elegir contra qué mes anterior comparar para calcular el corte automático.
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="text-xs font-semibold text-amber-900 whitespace-nowrap">Cortar después de:</label>
                            <select id="selectCompareMonth" onchange="app.analyzeCurrentSelection()" class="rounded border-amber-300 border px-2 py-1 text-xs bg-white font-medium">
                                <option value="">Automático (Último mes previo)</option>
                                <option value="1">01 - ENERO</option>
                                <option value="2">02 - FEBRERO</option>
                                <option value="3">03 - MARZO</option>
                                <option value="4">04 - ABRIL</option>
                                <option value="5">05 - MAYO</option>
                                <option value="6">06 - JUNIO</option>
                                <option value="7">07 - JULIO</option>
                                <option value="8">08 - AGOSTO</option>
                                <option value="9">09 - SEPTIEMBRE</option>
                                <option value="10">10 - OCTUBRE</option>
                                <option value="11">11 - NOVIEMBRE</option>
                            </select>
                        </div>
                    </div>

                    <!-- Resumen de Ruta y Mes Anterior -->
                    <div id="contextSummaryBar" class="bg-slate-50 rounded-lg p-3 border border-slate-200 text-xs text-slate-600 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <span class="font-semibold text-slate-700">Carpeta actual:</span>
                            <code id="currentPathText" class="text-slate-800 bg-white px-1.5 py-0.5 rounded border border-slate-200 ml-1">-</code>
                        </div>
                        <div>
                            <span class="font-semibold text-slate-700">Referencia mes anterior:</span>
                            <span id="prevMonthText" class="ml-1 font-medium text-emerald-700">-</span>
                        </div>
                    </div>
                </div>

                <!-- Zona Drag & Drop para subir archivos .txt directo a la carpeta -->
                <div class="lg:col-span-4">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500 mb-2">O Arrastrar Archivos .TXT</h2>
                    <div id="dropZone"
                         class="border-2 border-dashed border-slate-300 rounded-xl p-4 text-center hover:border-emerald-500 transition cursor-pointer bg-slate-50 flex flex-col items-center justify-center min-h-[140px]"
                         onclick="document.getElementById('fileInput').click()">
                        <input type="file" id="fileInput" multiple accept=".txt" class="hidden" onchange="app.handleFileSelect(event)">
                        <div class="text-2xl mb-1">📂</div>
                        <p class="text-xs font-semibold text-slate-700">Arrastra aquí los archivos <code class="text-emerald-700">.txt</code> descargados del correo</p>
                        <p class="text-[11px] text-slate-500 mt-1">Se guardarán en la carpeta seleccionada y el agente detectará el reloj y el corte automáticamente</p>
                    </div>
                </div>

            </div>
        </section>

        <!-- Barra de Acción Global de Exportación -->
        <section id="batchActionBar" class="hidden bg-white rounded-xl shadow-sm border border-emerald-200 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 font-bold text-xs" id="totalFilesCount">0</span>
                    <h3 class="text-sm font-bold text-slate-800">Archivos .TXT analizados y listos para generar CSV</h3>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    Destino de salida: <code id="outputCsvDirText" class="bg-slate-100 px-1.5 py-0.5 rounded text-slate-700 font-mono"></code>
                </p>
            </div>
            <div class="flex items-center gap-3">
                <button onclick="app.exportAllCsv()" id="btnExportAll" class="px-5 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm shadow-sm transition flex items-center gap-2">
                    <span>⚡</span> Generar Todos los CSV en Carpeta CSV/
                </button>
            </div>
        </section>

        <!-- Notificación de Resultado de Exportación -->
        <div id="exportResultAlert" class="hidden rounded-xl border p-4"></div>

        <!-- Contenedor de Tarjetas de Archivos Analizados -->
        <section id="filesContainer" class="space-y-5">
        </section>

    </main>

    <script src="assets/app.js"></script>
</body>
</html>
