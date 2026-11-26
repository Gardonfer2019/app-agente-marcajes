/**
 * Frontend del Agente de Marcajes Biométricos UNAG
 */

const app = {
    tree: {},
    monthsMap: {},
    currentAnalysis: null,

    async init() {
        this.setupDragAndDrop();
        await this.reloadTree();
    },

    setupDragAndDrop() {
        const dz = document.getElementById('dropZone');
        if (!dz) return;

        ['dragenter', 'dragover'].forEach(evt => {
            dz.addEventListener(evt, e => {
                e.preventDefault();
                e.stopPropagation();
                dz.classList.add('drop-zone-active');
            });
        });

        ['dragleave', 'drop'].forEach(evt => {
            dz.addEventListener(evt, e => {
                e.preventDefault();
                e.stopPropagation();
                dz.classList.remove('drop-zone-active');
            });
        });

        dz.addEventListener('drop', e => {
            const files = e.dataTransfer?.files;
            if (files && files.length > 0) {
                this.uploadFiles(files);
            }
        });
    },

    handleFileSelect(event) {
        const files = event.target.files;
        if (files && files.length > 0) {
            this.uploadFiles(files);
        }
        event.target.value = '';
    },

    async reloadTree() {
        try {
            const res = await fetch('api.php?action=list_tree');
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'Error cargando árbol de carpetas');

            this.tree = data.sedes || {};
            this.monthsMap = data.months || {};
            document.getElementById('baseDirBadge').textContent = `Raíz: ${data.base_dir}`;

            this.populateSedeSelect();
        } catch (err) {
            alert('Error al cargar estructura de carpetas: ' + err.message);
        }
    },

    populateSedeSelect() {
        const sel = document.getElementById('selectSede');
        const prevVal = sel.value;
        sel.innerHTML = '';

        Object.keys(this.tree).forEach(sedeKey => {
            const item = this.tree[sedeKey];
            const opt = document.createElement('option');
            opt.value = sedeKey;
            opt.textContent = `${item.label} (${sedeKey})`;
            sel.appendChild(opt);
        });

        if (prevVal && this.tree[prevVal]) {
            sel.value = prevVal;
        }
        this.onSedeChange();
    },

    onSedeChange() {
        const sedeKey = document.getElementById('selectSede').value;
        const sedeData = this.tree[sedeKey];
        const selYear = document.getElementById('selectYear');
        selYear.innerHTML = '';

        if (!sedeData || !sedeData.years) return;

        const years = Object.keys(sedeData.years).sort((a, b) => Number(b) - Number(a));
        years.forEach(y => {
            const opt = document.createElement('option');
            opt.value = y;
            opt.textContent = y;
            selYear.appendChild(opt);
        });

        this.onYearChange();
    },

    onYearChange() {
        const sedeKey = document.getElementById('selectSede').value;
        const yearKey = document.getElementById('selectYear').value;
        const sedeData = this.tree[sedeKey];
        const selMonth = document.getElementById('selectMonth');
        selMonth.innerHTML = '';

        if (!sedeData || !sedeData.years || !sedeData.years[yearKey]) return;

        const monthsList = sedeData.years[yearKey];
        let defaultFolder = null;

        monthsList.forEach(m => {
            const opt = document.createElement('option');
            opt.value = m.folder;
            let statusIcon = '⚪';
            if (m.status === 'completado') statusIcon = '✅';
            else if (m.status === 'pendiente') statusIcon = '🟡';
            else if (m.status === 'solo_csv') statusIcon = '📄';

            opt.textContent = `${statusIcon} ${m.folder} (${m.txt_count} TXT / ${m.csv_count} CSV)`;
            selMonth.appendChild(opt);

            // Preferir por defecto el último mes que tenga archivos TXT
            if (m.txt_count > 0 && !m.is_special) {
                defaultFolder = m.folder;
            }
        });

        if (!defaultFolder && monthsList.length > 0) {
            defaultFolder = monthsList[monthsList.length - 1].folder;
        }
        if (defaultFolder) {
            selMonth.value = defaultFolder;
        }

        this.analyzeCurrentSelection();
    },

    async analyzeCurrentSelection() {
        const sede = document.getElementById('selectSede').value;
        const year = document.getElementById('selectYear').value;
        const monthFolder = document.getElementById('selectMonth').value;
        if (!sede || !year || !monthFolder) return;

        // Mostrar u ocultar barra de carpeta especial (ej. backup caballerizas)
        const monthMeta = (this.tree[sede]?.years?.[year] || []).find(m => m.folder === monthFolder);
        const specialBar = document.getElementById('specialFolderBar');
        const compareMonthSelect = document.getElementById('selectCompareMonth');

        if (monthMeta && monthMeta.is_special) {
            specialBar.classList.remove('hidden');
        } else {
            specialBar.classList.add('hidden');
            compareMonthSelect.value = '';
        }

        const container = document.getElementById('filesContainer');
        document.getElementById('exportResultAlert').classList.add('hidden');
        container.innerHTML = `
            <div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">
                <div class="animate-spin inline-block w-6 h-6 border-2 border-emerald-600 border-t-transparent rounded-full mb-2"></div>
                <p class="text-sm font-medium">Analizando archivos .txt y comparando contra el mes anterior...</p>
            </div>
        `;

        try {
            const payload = {
                sede,
                year,
                month_folder: monthFolder
            };
            if (monthMeta && monthMeta.is_special && compareMonthSelect.value !== '') {
                payload.compare_month_number = Number(compareMonthSelect.value);
            }

            const res = await fetch('api.php?action=analyze_folder', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'Error analizando carpeta');

            this.currentAnalysis = data;
            this.renderAnalysis(data);
        } catch (err) {
            container.innerHTML = `
                <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl p-4 text-sm">
                    <strong>Error:</strong> ${this.escapeHtml(err.message)}
                </div>
            `;
        }
    },

    async uploadFiles(fileList) {
        const sede = document.getElementById('selectSede').value;
        const year = document.getElementById('selectYear').value;
        const monthFolder = document.getElementById('selectMonth').value;

        const formData = new FormData();
        formData.append('sede', sede);
        formData.append('year', year);
        formData.append('month_folder', monthFolder);
        formData.append('save_to_drive', '1');

        for (let i = 0; i < fileList.length; i++) {
            formData.append('files[]', fileList[i]);
        }

        const container = document.getElementById('filesContainer');
        container.innerHTML = `
            <div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">
                <div class="animate-spin inline-block w-6 h-6 border-2 border-emerald-600 border-t-transparent rounded-full mb-2"></div>
                <p class="text-sm font-medium">Copiando archivos .txt a la carpeta y calculando cortes...</p>
            </div>
        `;

        try {
            const res = await fetch('api.php?action=upload_and_analyze', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'Error al subir archivos');

            await this.reloadTree();
        } catch (err) {
            alert('Error subiendo archivos: ' + err.message);
        }
    },

    renderAnalysis(data) {
        document.getElementById('currentPathText').textContent = data.target_path;
        document.getElementById('outputCsvDirText').textContent = data.output_csv_dir;

        const prevText = document.getElementById('prevMonthText');
        if (data.prev_month_info) {
            const clocksStr = (data.prev_clocks_loaded && data.prev_clocks_loaded.length > 0)
                ? ` [Relojes: ${data.prev_clocks_loaded.join(', ')}]`
                : '';
            prevText.textContent = `${data.prev_month_info.year} / ${data.prev_month_info.folder}${clocksStr}`;
        } else {
            prevText.textContent = 'Sin mes anterior registrado';
        }

        const badge = document.getElementById('folderStatusBadge');
        const files = data.files || [];
        const batchBar = document.getElementById('batchActionBar');
        const container = document.getElementById('filesContainer');

        if (files.length === 0) {
            badge.textContent = '0 archivos .TXT en esta carpeta';
            badge.className = 'text-xs px-2.5 py-0.5 rounded-full font-medium bg-amber-100 text-amber-800';
            batchBar.classList.add('hidden');

            const existingHtml = (data.existing_csv_files && data.existing_csv_files.length > 0)
                ? `<div class="mt-3 text-xs text-slate-600">Archivos CSV ya existentes en <code>CSV/</code>: <strong>${data.existing_csv_files.join(', ')}</strong></div>`
                : '';

            container.innerHTML = `
                <div class="bg-white rounded-xl border border-slate-200 p-8 text-center">
                    <div class="text-3xl mb-2">📭</div>
                    <h3 class="text-sm font-bold text-slate-700">No hay archivos .TXT en la raíz de esta carpeta</h3>
                    <p class="text-xs text-slate-500 mt-1">Puedes arrastrar tus archivos .txt en el recuadro de arriba o seleccionar otro mes.</p>
                    ${existingHtml}
                </div>
            `;
            return;
        }

        badge.textContent = `${files.length} archivo(s) .TXT listos`;
        badge.className = 'text-xs px-2.5 py-0.5 rounded-full font-medium bg-emerald-100 text-emerald-800';
        document.getElementById('totalFilesCount').textContent = files.length;
        batchBar.classList.remove('hidden');

        container.innerHTML = files.map((file, idx) => this.renderFileCard(file, idx, data)).join('');
    },

    renderFileCard(file, idx, data) {
        const isCutoffNeeded = file.cutoff_type !== 'CORTE_LIMPIO' || file.cutoff_index > 0;
        const statusBadge = isCutoffNeeded
            ? `<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300">
                 ✂️ Acumulado / Backup — Corte Automático en Fila No=${file.cutoff_no}
               </span>`
            : `<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                 ✓ Corte Limpio — Inicia desde Fila No=${file.cutoff_no}
               </span>`;

        const methodLabels = {
            'huella_cierre_exacta': '100% Huella Exacta del Cierre Anterior',
            'nombre_y_afinidad': 'Nombre de Archivo + Afinidad de Empleados',
            'afinidad_empleados': 'Afinidad de Empleados (EnNo)',
            'nombre_archivo': 'Nombre de Archivo',
            'ninguno': 'Estándar'
        };

        // Selector de Reloj (por si el usuario desea cambiarlo manualmente)
        const clocks = data.sede_meta?.clocks || {};
        const clockOptions = Object.keys(clocks).map(code => {
            const c = clocks[code];
            const selected = (code === file.detected_clock_code) ? 'selected' : '';
            return `<option value="${code}" ${selected}>${code} — ${this.escapeHtml(c.name)}</option>`;
        }).join('');

        // Notas explicativas del agente
        const notesHtml = (file.notes || []).map(n => `
            <li class="flex items-start gap-1.5">
                <span class="text-emerald-600 font-bold">•</span>
                <span>${this.escapeHtml(n)}</span>
            </li>
        `).join('');

        // Tabla de últimos registros del mes anterior (si existe referencia)
        let prevTableHtml = '';
        if (file.prev_reference && file.prev_reference.tail_rows) {
            const prevRowsHtml = file.prev_reference.tail_rows.map((r, rIdx, arr) => {
                const isLast = (rIdx === arr.length - 1);
                return `
                    <tr class="${isLast ? 'bg-amber-50 font-bold text-amber-950' : 'text-slate-600'} border-b border-slate-100">
                        <td class="px-2 py-1 font-mono">${r.no}</td>
                        <td class="px-2 py-1 font-mono">${r.en_no}</td>
                        <td class="px-2 py-1">${r.in_out}</td>
                        <td class="px-2 py-1 font-mono">${r.datetime}</td>
                        <td class="px-2 py-1 text-right">${isLast ? '<span class="text-[10px] bg-amber-200 text-amber-900 px-1.5 py-0.5 rounded font-bold">ÚLTIMO MES ANTERIOR</span>' : ''}</td>
                    </tr>
                `;
            }).join('');

            prevTableHtml = `
                <div class="bg-slate-50 rounded-lg border border-slate-200 p-3">
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-bold text-slate-700 uppercase">
                            📌 Fin del Mes Anterior: <span class="text-emerald-700">${this.escapeHtml(file.prev_reference.source_file)}</span>
                        </h4>
                        <span class="text-[11px] text-slate-500">Total: ${file.prev_reference.total_rows.toLocaleString()} filas</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="text-[11px] text-slate-500 border-b border-slate-200">
                                <tr>
                                    <th class="px-2 py-1">No</th>
                                    <th class="px-2 py-1">EnNo</th>
                                    <th class="px-2 py-1">In/Out</th>
                                    <th class="px-2 py-1">DateTime</th>
                                    <th class="px-2 py-1 text-right">Referencia</th>
                                </tr>
                            </thead>
                            <tbody>${prevRowsHtml}</tbody>
                        </table>
                    </div>
                </div>
            `;
        }

        // Tabla interactiva del punto de corte en el archivo actual
        const contextTableHtml = this.renderContextRowsTable(file.context_rows, idx);

        return `
            <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden" id="fileCard_${idx}">
                <!-- Cabecera de la Tarjeta -->
                <div class="bg-slate-50 border-b border-slate-200 px-5 py-3.5 flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-sm">
                            #${idx + 1}
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="font-bold text-slate-900 text-base">${this.escapeHtml(file.file_name)}</h3>
                                <span class="text-xs text-slate-500">(${file.file_size_kb} KB • ${file.total_rows_raw.toLocaleString()} registros totales)</span>
                            </div>
                            <p class="text-xs text-slate-500">
                                Rango del TXT: <code class="text-slate-700">${file.raw_min_date || '-'}</code> → <code class="text-slate-700">${file.raw_max_date || '-'}</code>
                                (No=${file.raw_min_no} al ${file.raw_max_no})
                            </p>
                        </div>
                    </div>
                    <div>${statusBadge}</div>
                </div>

                <!-- Cuerpo de la Tarjeta -->
                <div class="p-5 space-y-4">

                    <!-- Fila de Configuración: Reloj Detectado, Resumen de Filas y Nombre CSV de Salida -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 bg-slate-50/70 p-3.5 rounded-lg border border-slate-200">
                        <div class="md:col-span-4">
                            <label class="block text-xs font-bold text-slate-600 mb-1">
                                Reloj Biométrico Detectado
                                <span class="font-normal text-emerald-700">(${methodLabels[file.detection_method] || file.detection_method})</span>
                            </label>
                            <select id="clockSelect_${idx}" onchange="app.onClockOverride(${idx})" class="w-full rounded-lg border-slate-300 border px-2.5 py-1.5 text-xs font-semibold bg-white">
                                ${clockOptions}
                            </select>
                        </div>

                        <div class="md:col-span-5">
                            <label class="block text-xs font-bold text-slate-600 mb-1">Nombre del Archivo CSV a Generar</label>
                            <input type="text" id="csvNameInput_${idx}" value="${this.escapeHtml(file.suggested_csv_name)}"
                                   class="w-full rounded-lg border-slate-300 border px-3 py-1.5 text-xs font-mono font-semibold text-emerald-900 bg-white focus:ring-2 focus:ring-emerald-600 focus:outline-none">
                        </div>

                        <div class="md:col-span-3 flex flex-col justify-between">
                            <div class="text-xs">
                                <span class="text-slate-500">Filas a exportar:</span>
                                <strong id="rowsToExport_${idx}" class="text-emerald-700 text-sm ml-1">${file.rows_to_export.toLocaleString()}</strong>
                                <span class="text-slate-400 text-[11px] block" id="rowsExcluded_${idx}">
                                    (${file.rows_excluded.toLocaleString()} filas previas omitidas)
                                </span>
                            </div>
                            <button onclick="app.exportSingleCsv(${idx})" id="btnExportSingle_${idx}"
                                    class="mt-1 w-full px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs transition text-center">
                                Guardar este CSV
                            </button>
                        </div>
                    </div>

                    <!-- Diagnóstico del Agente -->
                    <div class="bg-emerald-50/60 border border-emerald-200 rounded-lg p-3">
                        <h4 class="text-xs font-bold text-emerald-900 uppercase mb-1">🤖 Diagnóstico del Agente</h4>
                        <ul class="text-xs text-emerald-950 space-y-1">${notesHtml}</ul>
                    </div>

                    <!-- Comparativa Visual: Mes Anterior vs Punto de Corte en Archivo Actual -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                        ${prevTableHtml ? `<div class="lg:col-span-5">${prevTableHtml}</div>` : ''}
                        <div class="${prevTableHtml ? 'lg:col-span-7' : 'lg:col-span-12'} bg-white rounded-lg border border-slate-200 p-3">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                <h4 class="text-xs font-bold text-slate-700 uppercase">
                                    ✂️ Inspector de Corte en <span class="text-emerald-700">${this.escapeHtml(file.file_name)}</span>
                                </h4>
                                <div class="flex items-center gap-1.5">
                                    <input type="number" id="seekNoInput_${idx}" placeholder="Ir a No..."
                                           class="w-24 rounded border border-slate-300 px-2 py-1 text-xs font-mono"
                                           onkeydown="if(event.key==='Enter') app.seekByNo(${idx})">
                                    <button onclick="app.seekByNo(${idx})" class="px-2 py-1 rounded bg-slate-200 hover:bg-slate-300 text-xs font-medium">
                                        Buscar No
                                    </button>
                                    <button onclick="app.setCutoffIndex(${idx}, 0)" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-xs text-slate-700 border border-slate-300" title="Incluir todo el archivo desde la fila 1">
                                        Todo (Fila 1)
                                    </button>
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-500 mb-2">
                                Haz clic en cualquier fila para establecerla como el <strong>inicio del corte</strong> (las filas en rojo arriba del corte no se incluirán en el CSV).
                            </p>
                            <div id="contextTableContainer_${idx}" class="overflow-x-auto">
                                ${contextTableHtml}
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        `;
    },

    renderContextRowsTable(contextRows, fileIdx) {
        if (!contextRows || contextRows.length === 0) {
            return `<div class="text-xs text-slate-400 p-2">Sin filas para mostrar</div>`;
        }

        const rowsHtml = contextRows.map(r => {
            let rowClass = 'row-included';
            let badgeHtml = `<span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-medium">Incluido</span>`;

            if (r.status === 'excluido_mes_anterior') {
                rowClass = 'row-excluded';
                badgeHtml = r.matches_prev
                    ? `<span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-200 text-amber-950 font-bold">★ Cierre Mes Anterior (Excluido)</span>`
                    : `<span class="text-[10px] px-1.5 py-0.5 rounded bg-red-100 text-red-800">Mes Anterior (Excluido)</span>`;
            } else if (r.status === 'inicio_corte') {
                rowClass = 'row-cutoff-start';
                badgeHtml = `<span class="text-[10px] px-2 py-0.5 rounded bg-emerald-700 text-white font-bold">▶ INICIA CORTE AQUÍ</span>`;
            }

            return `
                <tr class="${rowClass} cursor-pointer hover:brightness-95 transition border-b border-slate-200/60"
                    onclick="app.setCutoffIndex(${fileIdx}, ${r.index})"
                    title="Haz clic para iniciar el corte en No=${r.no} (${r.datetime})">
                    <td class="px-2.5 py-1.5 font-mono text-xs">${r.no}</td>
                    <td class="px-2.5 py-1.5 font-mono text-xs">${r.en_no}</td>
                    <td class="px-2.5 py-1.5 text-xs">${r.mode}</td>
                    <td class="px-2.5 py-1.5 text-xs">${r.in_out}</td>
                    <td class="px-2.5 py-1.5 font-mono text-xs">${r.datetime}</td>
                    <td class="px-2.5 py-1.5 text-right">${badgeHtml}</td>
                </tr>
            `;
        }).join('');

        return `
            <table class="w-full text-left border-collapse">
                <thead class="text-[11px] text-slate-500 bg-slate-100 border-b border-slate-200">
                    <tr>
                        <th class="px-2.5 py-1.5">No</th>
                        <th class="px-2.5 py-1.5">EnNo</th>
                        <th class="px-2.5 py-1.5">Modo</th>
                        <th class="px-2.5 py-1.5">In/Out</th>
                        <th class="px-2.5 py-1.5">DateTime</th>
                        <th class="px-2.5 py-1.5 text-right">Estado en CSV</th>
                    </tr>
                </thead>
                <tbody>${rowsHtml}</tbody>
            </table>
        `;
    },

    onClockOverride(fileIdx) {
        if (!this.currentAnalysis || !this.currentAnalysis.files[fileIdx]) return;
        const file = this.currentAnalysis.files[fileIdx];
        const newClock = document.getElementById(`clockSelect_${fileIdx}`).value;
        file.detected_clock_code = newClock;

        const sedeCode = this.currentAnalysis.sede_meta?.code || 'UNAG';
        const multiClock = this.currentAnalysis.sede_meta?.multi_clock;
        const year = this.currentAnalysis.year;
        const monthName = this.currentAnalysis.effective_month_name;

        const newName = (multiClock && newClock)
            ? `MARCAJES_RELOJ_${sedeCode}_${newClock}_${year}_${monthName}.csv`
            : `MARCAJES_RELOJ_${sedeCode}_${year}_${monthName}.csv`;

        file.suggested_csv_name = newName;
        document.getElementById(`csvNameInput_${fileIdx}`).value = newName;
    },

    async seekByNo(fileIdx) {
        const input = document.getElementById(`seekNoInput_${fileIdx}`);
        const val = parseInt(input.value, 10);
        if (isNaN(val)) return;

        const file = this.currentAnalysis?.files?.[fileIdx];
        if (!file) return;

        const res = await fetch('api.php?action=seek_cutoff', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                file_path: file.file_path,
                search_no: val
            })
        });
        const data = await res.json();
        if (data.ok) {
            this.applyCutoffUpdate(fileIdx, data);
        }
    },

    async setCutoffIndex(fileIdx, newCutoffIndex) {
        const file = this.currentAnalysis?.files?.[fileIdx];
        if (!file) return;

        const res = await fetch('api.php?action=seek_cutoff', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                file_path: file.file_path,
                cutoff_index: newCutoffIndex
            })
        });
        const data = await res.json();
        if (data.ok) {
            this.applyCutoffUpdate(fileIdx, data);
        }
    },

    applyCutoffUpdate(fileIdx, data) {
        const file = this.currentAnalysis.files[fileIdx];
        file.cutoff_index = data.cutoff_index;
        file.cutoff_no = data.cutoff_no;
        file.cutoff_datetime = data.cutoff_datetime;
        file.rows_to_export = data.rows_to_export;
        file.rows_excluded = data.rows_excluded;
        file.context_rows = data.context_rows;

        document.getElementById(`rowsToExport_${fileIdx}`).textContent = data.rows_to_export.toLocaleString();
        document.getElementById(`rowsExcluded_${fileIdx}`).textContent = `(${data.rows_excluded.toLocaleString()} filas previas omitidas)`;
        document.getElementById(`contextTableContainer_${fileIdx}`).innerHTML = this.renderContextRowsTable(data.context_rows, fileIdx);
    },

    async exportSingleCsv(fileIdx) {
        const file = this.currentAnalysis?.files?.[fileIdx];
        if (!file) return;

        const csvName = document.getElementById(`csvNameInput_${fileIdx}`).value.trim();
        await this.runExportBatch([{
            file_path: file.file_path,
            csv_name: csvName,
            cutoff_index: file.cutoff_index
        }]);
    },

    async exportAllCsv() {
        if (!this.currentAnalysis || !this.currentAnalysis.files) return;

        const items = this.currentAnalysis.files.map((file, idx) => ({
            file_path: file.file_path,
            csv_name: document.getElementById(`csvNameInput_${idx}`).value.trim(),
            cutoff_index: file.cutoff_index
        }));

        await this.runExportBatch(items);
    },

    async runExportBatch(items) {
        const btnAll = document.getElementById('btnExportAll');
        const origText = btnAll ? btnAll.innerHTML : '';
        if (btnAll) {
            btnAll.disabled = true;
            btnAll.innerHTML = '<span>⏳</span> Generando archivos CSV...';
        }

        try {
            const res = await fetch('api.php?action=export_batch', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    output_dir: this.currentAnalysis.output_csv_dir,
                    items
                })
            });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'Error al exportar CSV');

            const alertBox = document.getElementById('exportResultAlert');
            const listHtml = data.results.map((r, rIdx) => `
                <li class="flex flex-col gap-2 py-2 border-b border-emerald-200/60 last:border-0">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <strong class="font-mono text-emerald-950">${this.escapeHtml(r.output_name)}</strong>
                            <span class="text-xs text-emerald-800 ml-2">(${r.exported_rows.toLocaleString()} filas exportadas • No=${r.first_no} [${r.first_datetime}] al No=${r.last_no} [${r.last_datetime}])</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button onclick="app.previewRawCsv('${this.escapeHtml(r.output_path.replace(/\\/g, '\\\\'))}', 'rawPreview_${rIdx}')"
                                    class="px-2.5 py-1 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-semibold transition">
                                🔍 Ver Contenido Plano del CSV
                            </button>
                            <code class="text-[11px] bg-white px-2 py-0.5 rounded border border-emerald-200 text-slate-600">${this.escapeHtml(r.output_path)}</code>
                        </div>
                    </div>
                    <div id="rawPreview_${rIdx}" class="hidden"></div>
                </li>
            `).join('');

            alertBox.className = 'rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-emerald-900 shadow-sm space-y-2';
            alertBox.innerHTML = `
                <div class="flex items-center justify-between">
                    <h4 class="text-sm font-bold flex items-center gap-2">
                        <span>✅</span> ¡Archivos CSV generados exitosamente en formato UTF-8 (DateTime intacto: YYYY-MM-DD HH:MM:SS)!
                    </h4>
                </div>
                <div class="bg-amber-50 border border-amber-300 rounded-lg p-2.5 text-xs text-amber-950">
                    <strong>⚠️ ¡Importante sobre Excel!:</strong> El archivo CSV generado tiene el <code>DateTime</code> exacto (ej. <code>2026-10-02 12:03:23</code>).
                    <strong>No lo abras ni guardes con doble clic en Excel</strong>, porque Excel muestra las fechas como <code>02/10/2026 12:03</code> (ocultando los segundos) y si das "Guardar" en Excel le cambiará el formato. Súbelo directamente al sistema de la UNAG o ábrelo con el botón <em>"Ver Contenido Plano del CSV"</em> / Bloc de Notas.
                </div>
                <ul class="text-xs space-y-1">${listHtml}</ul>
            `;
            alertBox.classList.remove('hidden');
            alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch (err) {
            alert('Error al generar CSV: ' + err.message);
        } finally {
            if (btnAll) {
                btnAll.disabled = false;
                btnAll.innerHTML = origText;
            }
        }
    },

    async previewRawCsv(csvPath, containerId) {
        const box = document.getElementById(containerId);
        if (!box) return;
        if (!box.classList.contains('hidden')) {
            box.classList.add('hidden');
            return;
        }

        box.classList.remove('hidden');
        box.innerHTML = `<div class="text-xs text-slate-500 p-2">Cargando texto plano del CSV...</div>`;

        try {
            const res = await fetch('api.php?action=preview_csv&path=' + encodeURIComponent(csvPath));
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'Error leyendo CSV');

            const headText = (data.head_lines || []).join('\n');
            const tailText = (data.tail_lines || []).length > 0
                ? `\n... (${(data.total_lines - data.head_lines.length - data.tail_lines.length).toLocaleString()} líneas intermedias) ...\n` + data.tail_lines.join('\n')
                : '';

            box.innerHTML = `
                <div class="bg-slate-900 text-emerald-300 rounded-lg p-3 font-mono text-[11px] overflow-x-auto leading-relaxed">
                    <div class="text-slate-400 text-[10px] mb-1 uppercase font-sans font-bold">
                        Contenido real en texto plano (Bloc de Notas / Sistema UNAG) — ${data.total_lines.toLocaleString()} líneas:
                    </div>
                    <pre>${this.escapeHtml(headText + tailText)}</pre>
                </div>
            `;
        } catch (err) {
            box.innerHTML = `<div class="text-xs text-red-700 p-2">Error: ${this.escapeHtml(err.message)}</div>`;
        }
    },

    escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
};

document.addEventListener('DOMContentLoaded', () => app.init());
