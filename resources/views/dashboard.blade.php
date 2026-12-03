<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('floorCanvas', () => ({
            zoom: parseFloat(localStorage.getItem('meja_floor_zoom')) || 1,
            editMode: ({{ (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin())) ? 'true' : 'false' }})
                ? (localStorage.getItem('meja_floor_edit_mode') || 'view')
                : 'view',
            gridSections: [],
            isResizingSection: false,
            justResizedSection: false,
            resizeIdx: -1,
            startX: 0,
            startY: 0,
            startW: 0,
            startH: 0,
            newGridWidth: {{ (int) $gridWidth }},
            newGridHeight: {{ (int) $gridHeight }},
            gridSizeError: '',
            
            getMinGridWidth() {
                let maxW = 5;
                let placedTables = {!! json_encode($tables->where('grid_x', '>', 0)->map(fn($t) => ['x' => (int)$t->grid_x, 'w' => (int)$t->width])->values()) !!};
                placedTables.forEach(t => { if (t.x + t.w - 1 > maxW) maxW = t.x + t.w - 1; });
                this.gridSections.forEach(s => { if (s.x + s.w - 1 > maxW) maxW = s.x + s.w - 1; });
                return maxW;
            },
            getMinGridHeight() {
                let maxH = 5;
                let placedTables = {!! json_encode($tables->where('grid_x', '>', 0)->map(fn($t) => ['y' => (int)$t->grid_y, 'h' => (int)$t->height])->values()) !!};
                placedTables.forEach(t => { if (t.y + t.h - 1 > maxH) maxH = t.y + t.h - 1; });
                this.gridSections.forEach(s => { if (s.y + s.h - 1 > maxH) maxH = s.y + s.h - 1; });
                return maxH;
            },
            validateGridSize(e) {
                let maxW = 0;
                let maxH = 0;
                
                let placedTables = {!! json_encode(
                    $tables->where('grid_x', '>', 0)->map(fn($t) => [
                        'x' => (int) $t->grid_x,
                        'y' => (int) $t->grid_y,
                        'w' => (int) $t->width,
                        'h' => (int) $t->height
                    ])->values()
                ) !!};
                
                placedTables.forEach(t => {
                    if (t.x + t.w - 1 > maxW) maxW = t.x + t.w - 1;
                    if (t.y + t.h - 1 > maxH) maxH = t.y + t.h - 1;
                });
                
                this.gridSections.forEach(s => {
                    if (s.x + s.w - 1 > maxW) maxW = s.x + s.w - 1;
                    if (s.y + s.h - 1 > maxH) maxH = s.y + s.h - 1;
                });
                
                let requestedW = parseInt(this.newGridWidth);
                let requestedH = parseInt(this.newGridHeight);
                
                if (requestedW === 0 || requestedH === 0) {
                    if (placedTables.length > 0 || this.gridSections.length > 0) {
                        e.preventDefault();
                        this.gridSizeError = 'It is not possible to empty the 2D Floor Canvas. You need to remove all tables and sections in this outlet that have been placed. Only then you can set it to 0.';
                        return;
                    }
                } else if (requestedW < maxW || requestedH < maxH) {
                    e.preventDefault();
                    this.gridSizeError = 'Cannot reduce size. A table or section is occupying up to column ' + maxW + ' and row ' + maxH + '. Please move them first.';
                    return;
                }
                
                this.gridSizeError = '';
            },
            isResizingSection: false,
            justResizedSection: false,
            resizeIdx: -1,
            startX: 0,
            startY: 0,
            startW: 0,
            startH: 0,
            settingsModalOpen: {{ $errors->has('table_number') ? 'true' : 'false' }},
            canvasSettingsModalOpen: {{ $errors->has('floor_error') ? 'true' : 'false' }},
            gridSizeModalOpen: false,
            manageFloorsModalOpen: false,
            editingFloorId: null,
            editFloorName: '',
            editFloorNumber: 1,
            editFloorWidth: 20,
            editFloorHeight: 20,
            activeFloorId: {{ $activeFloor->id ?? 'null' }},
            modalOpen: false,
            inventoryModalOpen: false,
            activeModalTab: 'seating',
            selectedTableId: null,
            selectedInventoryTable: null,
            tableNumber: '',
            tableCapacity: 4,
            tableWidth: 2,
            tableHeight: 2,
            tableGridX: null,
            tableGridY: null,
            tableStatus: 'available',
            paxCount: '',
            paxError: '',
            initialPax: 0,
            occupiedPax: 1,
            additionalPax: 0,
            isEditingAdditionalPax: false,
            paxUpdatedSuccess: false,
            paxSuccessMsg: '',
            selectedCustomerProfile: 'Pekerja',
            currentCustomerProfile: '',
            profileSuccessMsg: '',
            bookmarkedTables: [],
            now: Date.now(),
            liveTables: {!! json_encode(
                $tables->keyBy('id')->map(
                    fn($t) => [
                        'status' => $t->status,
                        'customer_profile' => $t->customer_profile ?? null,
                        'pax' => $t->pax,
                        'initial_pax' => $t->initial_pax ?? $t->pax,
                        'additional_pax' => $t->additional_pax ?? 0,
                        'table_number' => $t->table_number ?? '',
                        'capacity' => $t->capacity ?? 0,
                        'seated_time' => $t->seated_time ? \Carbon\Carbon::parse($t->seated_time)->toIso8601String() : null,
                    ],
                ),
            ) !!},

            sectionTemplates: {!! $sectionTemplatesStr ?? '[]' !!},
            sectionModalOpen: false,
            newSecName: '', newSecColor: 'blue', newSecW: 5, newSecH: 5,
            editSecTemplateIdx: -1,
            editPlacedSecIdx: -1,
            sectionColors: [
                { id: 'blue', name: 'Blue', hex: '#3b82f6' },
                { id: 'indigo', name: 'Indigo', hex: '#6366f1' },
                { id: 'purple', name: 'Purple', hex: '#a855f7' },
                { id: 'fuchsia', name: 'Pink', hex: '#d946ef' },
                { id: 'rose', name: 'Red', hex: '#f43f5e' },
                { id: 'orange', name: 'Orange', hex: '#f97316' },
                { id: 'yellow', name: 'Yellow', hex: '#facc15' },
                { id: 'lime', name: 'Lime', hex: '#84cc16' },
                { id: 'emerald', name: 'Emerald', hex: '#10b981' },
                { id: 'teal', name: 'Teal', hex: '#14b8a6' },
                { id: 'cyan', name: 'Cyan', hex: '#06b6d4' },
                { id: 'slate', name: 'Slate', hex: '#64748b' }
            ],
            
            
            getMaxTableWidth() {
                if (!this.tableGridX || !this.tableGridY) return 10;
                let maxAllowedW = Math.min(10, this.newGridWidth - this.tableGridX + 1);
                this.placedTablesBounds.forEach(t => {
                    if (t.id === this.selectedTableId) return;
                    if (!(this.tableGridY > t.y + t.h - 1 || this.tableGridY + this.tableHeight - 1 < t.y)) {
                        if (t.x > this.tableGridX) {
                            maxAllowedW = Math.min(maxAllowedW, t.x - this.tableGridX);
                        }
                    }
                });
                return maxAllowedW;
            },
            getMaxTableHeight() {
                if (!this.tableGridX || !this.tableGridY) return 10;
                let maxAllowedH = Math.min(10, this.newGridHeight - this.tableGridY + 1);
                this.placedTablesBounds.forEach(t => {
                    if (t.id === this.selectedTableId) return;
                    if (!(this.tableGridX > t.x + t.w - 1 || this.tableGridX + this.tableWidth - 1 < t.x)) {
                        if (t.y > this.tableGridY) {
                            maxAllowedH = Math.min(maxAllowedH, t.y - this.tableGridY);
                        }
                    }
                });
                return maxAllowedH;
            },
            getMaxSectionWidth() {
                if (this.editPlacedSecIdx < 0) return this.newGridWidth;
                let sec = this.gridSections[this.editPlacedSecIdx];
                let maxAllowedW = this.newGridWidth - sec.x + 1;
                this.gridSections.forEach((s, i) => {
                    if (i === this.editPlacedSecIdx) return;
                    if (!(sec.y > s.y + s.h - 1 || sec.y + this.newSecH - 1 < s.y)) {
                        if (s.x > sec.x) {
                            maxAllowedW = Math.min(maxAllowedW, s.x - sec.x);
                        }
                    }
                });
                return maxAllowedW;
            },
            getMaxSectionHeight() {
                if (this.editPlacedSecIdx < 0) return this.newGridHeight;
                let sec = this.gridSections[this.editPlacedSecIdx];
                let maxAllowedH = this.newGridHeight - sec.y + 1;
                this.gridSections.forEach((s, i) => {
                    if (i === this.editPlacedSecIdx) return;
                    if (!(sec.x > s.x + s.w - 1 || sec.x + this.newSecW - 1 < s.x)) {
                        if (s.y > sec.y) {
                            maxAllowedH = Math.min(maxAllowedH, s.y - sec.y);
                        }
                    }
                });
                return maxAllowedH;
            },
            init() {
                // Load grid sections from blade
                this.gridSections = {!! $gridSectionsStr ?? '[]' !!};

                // Restore zoom
                let savedZoom = localStorage.getItem('meja_floor_zoom');
                if (savedZoom !== null && !isNaN(parseFloat(savedZoom))) {
                    this.zoom = parseFloat(savedZoom);
                }
                this.$watch('zoom', (val) => {
                    localStorage.setItem('meja_floor_zoom', val);
                });

                @if (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin()))
                let savedMode = localStorage.getItem('meja_floor_edit_mode');
                if (savedMode && ['view', 'table', 'section'].includes(savedMode)) {
                    this.editMode = savedMode;
                }
                this.$watch('editMode', (val) => {
                    localStorage.setItem('meja_floor_edit_mode', val);
                });
                @endif

                // Bookmarks cleanup
                let stored = JSON.parse(localStorage.getItem('meja_bookmarked_tables') || '[]').map(
                    Number);
                let validIds = @json($tables->pluck('id'));
                this.bookmarkedTables = stored.filter(id => validIds.includes(id));
                localStorage.setItem('meja_bookmarked_tables', JSON.stringify(this
                    .bookmarkedTables));

                // Local timer ticker every 1 second for elapsed seating durations
                this.now = Date.now();
                setInterval(() => {
                    this.now = Date.now();
                }, 1000);

                // Live background poll every 3 seconds
                setInterval(() => {
                    this.fetchLiveStatus();
                }, 3000);
            },

            fetchLiveStatus() {
                let outletParam = new URLSearchParams(window.location.search).get('outlet_id') || '';
                let floorParam = '{{ $activeFloor->id ?? "" }}';
                let queryParts = [];
                if (outletParam) queryParts.push('outlet_id=' + encodeURIComponent(outletParam));
                if (floorParam) queryParts.push('floor_id=' + encodeURIComponent(floorParam));
                let url = '/api/tables/status' + (queryParts.length ? '?' + queryParts.join('&') : '');

                fetch(url)
                    .then(res => {
                        if (res.status === 401 || res.status === 419) {
                            window.location.reload();
                            return null;
                        }
                        return res.json();
                    })
                    .then(data => {
                        if (!data) return;
                        data.forEach(item => {
                            if (this.liveTables[item.id]) {
                                this.liveTables[item.id].status = item.status;
                                this.liveTables[item.id].pax = item.pax;
                                if (item.initial_pax !== undefined) this.liveTables[item.id].initial_pax = item.initial_pax;
                                if (item.additional_pax !== undefined) this.liveTables[item.id].additional_pax = item.additional_pax;
                                if (item.customer_profile !== undefined) this.liveTables[item.id].customer_profile = item.customer_profile;
                                if (item.table_number !== undefined) {
                                    this.liveTables[item.id].table_number = item
                                        .table_number;
                                }
                                if (item.seated_time !== undefined) {
                                    this.liveTables[item.id].seated_time = item.seated_time;
                                }
                            } else {
                                this.liveTables[item.id] = {
                                    status: item.status,
                                    customer_profile: item.customer_profile || null,
                                    pax: item.pax,
                                    initial_pax: item.initial_pax ?? item.pax,
                                    additional_pax: item.additional_pax ?? 0,
                                    table_number: item.table_number || '',
                                    capacity: item.capacity || 0,
                                    seated_time: item.seated_time || null
                                };
                            }

                            if (this.selectedTableId === item.id) {
                                this.tableStatus = item.status;
                                if (item.customer_profile !== undefined) {
                                    this.currentCustomerProfile = item.customer_profile || '';
                                }
                                if (item.status === 'occupied') {
                                    if (!this.isEditingAdditionalPax) {
                                        let p = parseInt(item.pax);
                                        if (!isNaN(p)) this.occupiedPax = p;
                                        let initP = parseInt(item.initial_pax ?? item.pax);
                                        if (!isNaN(initP)) this.initialPax = initP;
                                        let addP = parseInt(item.additional_pax);
                                        if (!isNaN(addP)) this.additionalPax = addP;
                                    }
                                } else {
                                    this.isEditingAdditionalPax = false;
                                }
                            }
                        });
                    })
                    .catch(err => console.debug('Live poll skipped:', err));
            },

            getTableElapsedTime(tableId, defaultSeatedTime) {
                let t = this.liveTables[tableId];
                let seatedStr = (t && t.seated_time) ? t.seated_time : defaultSeatedTime;
                if (!seatedStr) return '00:00';
                let seatedMs = new Date(seatedStr).getTime();
                if (isNaN(seatedMs)) return '00:00';
                let diffSecs = Math.max(0, Math.floor((this.now - seatedMs) / 1000));
                let hrs = Math.floor(diffSecs / 3600);
                let mins = Math.floor((diffSecs % 3600) / 60);
                let pad = (n) => String(n).padStart(2, '0');
                return `${pad(hrs)}:${pad(mins)}`;
            },

            setZoom(val) {
                this.zoom = parseFloat(val.toFixed(2));
            },

            getSectionStyle(sec) {
                let left = (sec.x - 1) * 40;
                let top = (sec.y - 1) * 40;
                let width = sec.w * 40 - 2;
                let height = sec.h * 40 - 2;
                let hex = this.getSectionHex(sec.color);
                return `left: ${left}px; top: ${top}px; width: ${width}px; height: ${height}px; background-color: ${hex}26; border-color: ${hex}cc;`;
            },
            getSectionHex(color) {
                if (color === 'amber' || color === 'yellow') return '#facc15';
                let found = this.sectionColors.find(c => c.id === color);
                return found ? found.hex : '#3b82f6';
            },
            getSectionColorClass(color) {
                if (color === 'blue') return 'bg-blue-900/40 border-blue-800/80';
                if (color === 'indigo') return 'bg-indigo-900/40 border-indigo-800/80';
                if (color === 'purple') return 'bg-purple-900/40 border-purple-800/80';
                if (color === 'fuchsia') return 'bg-fuchsia-900/40 border-fuchsia-800/80';
                if (color === 'rose') return 'bg-rose-900/40 border-rose-800/80';
                if (color === 'orange') return 'bg-orange-900/40 border-orange-800/80';
                if (color === 'yellow' || color === 'amber') return 'bg-yellow-900/40 border-yellow-800/80';
                if (color === 'lime') return 'bg-lime-900/40 border-lime-800/80';
                if (color === 'emerald') return 'bg-emerald-900/40 border-emerald-800/80';
                if (color === 'teal') return 'bg-teal-900/40 border-teal-800/80';
                if (color === 'cyan') return 'bg-cyan-900/40 border-cyan-800/80';
                return 'bg-slate-900/40 border-slate-800/80';
            },
            
            getMergedSectionComponents() {
                if (!this.gridSections || this.gridSections.length === 0) return [];
                let n = this.gridSections.length;
                let parent = Array.from({length: n}, (_, i) => i);
                function find(i) { return parent[i] === i ? i : (parent[i] = find(parent[i])); }
                function union(i, j) { let ri = find(i), rj = find(j); if(ri !== rj) parent[ri] = rj; }

                for (let i = 0; i < n; i++) {
                    let a = this.gridSections[i];
                    for (let j = i + 1; j < n; j++) {
                        let b = this.gridSections[j];
                        if (a.color !== b.color) continue;
                        let touchH = (a.x + a.w === b.x || b.x + b.w === a.x) &&
                                     (Math.max(a.y, b.y) < Math.min(a.y + a.h, b.y + b.h));
                        let touchV = (a.y + a.h === b.y || b.y + b.h === a.y) &&
                                     (Math.max(a.x, b.x) < Math.min(a.x + a.w, b.x + b.w));
                        if (touchH || touchV) union(i, j);
                    }
                }

                let groups = {};
                for (let i = 0; i < n; i++) {
                    let r = find(i);
                    if (!groups[r]) groups[r] = [];
                    groups[r].push(this.gridSections[i]);
                }

                let components = [];
                for (let root in groups) {
                    let secList = groups[root];
                    let color = secList[0].color;
                    let hex = this.getSectionHex(color);

                    let cellSet = new Set();
                    secList.forEach(s => {
                        for (let c = s.x; c < s.x + s.w; c++) {
                            for (let r = s.y; r < s.y + s.h; r++) {
                                cellSet.add(c + ',' + r);
                            }
                        }
                    });

                    let edges = [];
                    cellSet.forEach(k => {
                        let [c, r] = k.split(',').map(Number);
                        let c0 = c - 1, c1 = c;
                        let r0 = r - 1, r1 = r;
                        if (!cellSet.has(c + ',' + (r - 1))) edges.push({ x1: c0, y1: r0, x2: c1, y2: r0 });
                        if (!cellSet.has((c + 1) + ',' + r)) edges.push({ x1: c1, y1: r0, x2: c1, y2: r1 });
                        if (!cellSet.has(c + ',' + (r + 1))) edges.push({ x1: c1, y1: r1, x2: c0, y2: r1 });
                        if (!cellSet.has((c - 1) + ',' + r)) edges.push({ x1: c0, y1: r1, x2: c0, y2: r0 });
                    });

                    let startMap = new Map();
                    edges.forEach(e => {
                        let key = e.x1 + ',' + e.y1;
                        if (!startMap.has(key)) startMap.set(key, []);
                        startMap.get(key).push(e);
                    });

                    let visited = new Set();
                    let loops = [];
                    edges.forEach(firstEdge => {
                        if (visited.has(firstEdge)) return;
                        let loop = [];
                        let curr = firstEdge;
                        while (curr && !visited.has(curr)) {
                            visited.add(curr);
                            loop.push({ x: curr.x1, y: curr.y1 });
                            let nextKey = curr.x2 + ',' + curr.y2;
                            let candidates = startMap.get(nextKey) || [];
                            curr = candidates.find(c => !visited.has(c));
                        }
                        if (loop.length >= 3) loops.push(loop);
                    });

                    let simplifiedLoops = loops.map(loop => {
                        let m = loop.length, res = [];
                        for (let i = 0; i < m; i++) {
                            let prev = loop[(i - 1 + m) % m], curr = loop[i], next = loop[(i + 1) % m];
                            let dx1 = curr.x - prev.x, dy1 = curr.y - prev.y;
                            let dx2 = next.x - curr.x, dy2 = next.y - curr.y;
                            if ((dx1 === 0 && dx2 === 0 && Math.sign(dy1) === Math.sign(dy2)) ||
                                (dy1 === 0 && dy2 === 0 && Math.sign(dx1) === Math.sign(dx2))) continue;
                            res.push(curr);
                        }
                        return res;
                    });

                    let fullPathD = '';
                    simplifiedLoops.forEach(verts => {
                        let m = verts.length;
                        if (m < 3) return;

                        let pixelVerts = [];
                        for (let i = 0; i < m; i++) {
                            let prev = verts[(i - 1 + m) % m];
                            let curr = verts[i];
                            let next = verts[(i + 1) % m];

                            let inDx = curr.x - prev.x, inDy = curr.y - prev.y;
                            let outDx = next.x - curr.x, outDy = next.y - curr.y;

                            let hSeg = inDy === 0 ? { dx: inDx, y: curr.y } : { dx: outDx, y: curr.y };
                            let vSeg = inDx === 0 ? { dy: inDy, x: curr.x } : { dy: outDy, x: curr.x };

                            let py = hSeg.dx > 0 ? hSeg.y * 40 : hSeg.y * 40 - 2;
                            let px = vSeg.dy > 0 ? vSeg.x * 40 - 2 : vSeg.x * 40;

                            pixelVerts.push({ x: px, y: py });
                        }

                        let corners = [];
                        for (let i = 0; i < m; i++) {
                            let prev = pixelVerts[(i - 1 + m) % m], curr = pixelVerts[i], next = pixelVerts[(i + 1) % m];
                            let inDx = curr.x - prev.x, inDy = curr.y - prev.y;
                            let inLen = Math.hypot(inDx, inDy);
                            let outDx = next.x - curr.x, outDy = next.y - curr.y;
                            let outLen = Math.hypot(outDx, outDy);
                            let r = Math.min(12, inLen / 2, outLen / 2);
                            let p1 = { x: curr.x - (inDx / inLen) * r, y: curr.y - (inDy / inLen) * r };
                            let p2 = { x: curr.x + (outDx / outLen) * r, y: curr.y + (outDy / outLen) * r };
                            corners.push({ curr, p1, p2 });
                        }
                        let d = 'M ' + corners[0].p2.x + ' ' + corners[0].p2.y;
                        for (let i = 1; i < m; i++) {
                            d += ' L ' + corners[i].p1.x + ' ' + corners[i].p1.y;
                            d += ' Q ' + corners[i].curr.x + ' ' + corners[i].curr.y + ' ' + corners[i].p2.x + ' ' + corners[i].p2.y;
                        }
                        d += ' L ' + corners[0].p1.x + ' ' + corners[0].p1.y;
                        d += ' Q ' + corners[0].curr.x + ' ' + corners[0].curr.y + ' ' + corners[0].p2.x + ' ' + corners[0].p2.y;
                        d += ' Z ';
                        fullPathD += d;
                    });

                    let labels = [];
                    let seenNames = new Set();
                    let sortedSecs = [...secList].sort((a, b) => (a.y === b.y ? a.x - b.x : a.y - b.y));
                    sortedSecs.forEach(s => {
                        let name = (s.name || '').trim();
                        if (name && !seenNames.has(name)) {
                            seenNames.add(name);
                            labels.push({
                                name: name,
                                left: (s.x - 1) * 40 + 8,
                                top: (s.y - 1) * 40 + 6
                            });
                        }
                    });

                    components.push({
                        color: color,
                        hex: hex,
                        path: fullPathD.trim(),
                        labels: labels
                    });
                }
                return components;
            },
            
            
            handleGridDrop(e) {
                let rect = e.currentTarget.getBoundingClientRect();
                let cellWidthScreen = 40 * this.zoom;
                
                // Calculate raw drop column and row
                let dropCol = Math.floor((e.clientX - rect.left) / cellWidthScreen) + 1;
                let dropRow = Math.floor((e.clientY - rect.top) / cellWidthScreen) + 1;

                if (this.editMode === 'section') {
                    let secIdx = e.dataTransfer.getData('sectionIdx');
                    let tplIdx = e.dataTransfer.getData('templateIdx');
                    let w = parseInt(e.dataTransfer.getData('w') || 1);
                    let h = parseInt(e.dataTransfer.getData('h') || 1);
                    let ox = parseInt(e.dataTransfer.getData('ox') || 0);
                    let oy = parseInt(e.dataTransfer.getData('oy') || 0);
                    
                    let targetCol = dropCol - ox;
                    let targetRow = dropRow - oy;
                    
                    if (secIdx !== '') {
                        if (!this.isValidSectionPlacement(parseInt(secIdx), targetCol, targetRow, w, h)) return;
                        this.moveSection(parseInt(secIdx), targetCol, targetRow);
                    } else if (tplIdx !== '') {
                        if (!this.isValidSectionPlacement(-1, targetCol, targetRow, w, h)) return;
                        this.placeSectionFromTemplate(parseInt(tplIdx), targetCol, targetRow);
                    }
                } else {
                    let tableId = e.dataTransfer.getData('text/plain');
                    if (!tableId) return;
                    let w = parseInt(e.dataTransfer.getData('w') || 1);
                    let h = parseInt(e.dataTransfer.getData('h') || 1);
                    let ox = parseInt(e.dataTransfer.getData('ox') || 0);
                    let oy = parseInt(e.dataTransfer.getData('oy') || 0);
                    
                    let targetCol = dropCol - ox;
                    let targetRow = dropRow - oy;
                    
                    if (!this.isValidTablePlacement(parseInt(tableId), targetCol, targetRow, w, h)) {
                        // User requested to prevent dropping if out of bounds or collides
                        // Visual feedback (optional) but for now just return
                        return;
                    }
                    
                    let bm = JSON.parse(localStorage.getItem('meja_bookmarked_tables') || '[]');
                    let isClone = bm.includes(parseInt(tableId));
                    let endpoint = isClone ? ('/tables/' + tableId + '/clone') : ('/tables/' + tableId + '/coordinates');
                    fetch(endpoint, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: JSON.stringify({
                            grid_x: targetCol,
                            grid_y: targetRow,
                            floor_id: {{ $activeFloor->id ?? 'null' }}
                        })
                    }).then(res => { if(res.ok) window.location.reload(); });
                }
            },
            isValidSectionPlacement(ignoreIdx, x, y, w, h) {
                let gw = {{ $gridWidth > 0 ? $gridWidth : 15 }};
                let gh = {{ $gridHeight > 0 ? $gridHeight : 15 }};
                if (x < 1 || y < 1 || x + w - 1 > gw || y + h - 1 > gh) return false;
                for (let i=0; i<this.gridSections.length; i++) {
                    if (i !== ignoreIdx) {
                        let s = this.gridSections[i];
                        if (!(x + w - 1 < s.x || x > s.x + s.w - 1 || y + h - 1 < s.y || y > s.y + s.h - 1)) return false;
                    }
                }
                return true;
            },
            isValidTablePlacement(id, x, y, w, h) {
                let gw = {{ $gridWidth > 0 ? $gridWidth : 15 }};
                let gh = {{ $gridHeight > 0 ? $gridHeight : 15 }};
                if (x < 1 || y < 1 || x + w - 1 > gw || y + h - 1 > gh) return false;
                for (let t of this.placedTablesBounds) {
                    if (t.id != id) {
                        if (!(x + w - 1 < t.x || x > t.x + t.w - 1 || y + h - 1 < t.y || y > t.y + t.h - 1)) return false;
                    }
                }
                return true;
            },
            moveSection(idx, col, row) {
                this.gridSections[idx].x = col;
                this.gridSections[idx].y = row;
                this.saveGridSections();
            },
            
            placedTablesBounds: {!! json_encode(
                $tables->where('grid_x', '>', 0)->map(fn($t) => [
                    'id' => $t->id,
                    'x' => (int) $t->grid_x,
                    'y' => (int) $t->grid_y,
                    'w' => (int) $t->width,
                    'h' => (int) $t->height
                ])->values()
            ) !!},
            isResizingTable: false,
            justResizedTable: false,
            resizingTableId: null,
            startTableResize(e, id, gridX, gridY, startW, startH) {
                this.gridX = gridX;
                this.gridY = gridY;
                e.preventDefault();
                this.isResizingTable = true;
                this.resizingTableId = id;
                this.startX = e.clientX;
                this.startY = e.clientY;
                this.startW = startW;
                this.startH = startH;
                
                this.resizeMoveHandler = this.onTableResizeMove.bind(this);
                this.resizeUpHandler = this.onTableResizeUp.bind(this);
                document.addEventListener('mousemove', this.resizeMoveHandler);
                document.addEventListener('mouseup', this.resizeUpHandler);
            },
            onTableResizeMove(e) {
                if(!this.isResizingTable) return;
                let dx = (e.clientX - this.startX) / this.zoom;
                let dy = (e.clientY - this.startY) / this.zoom;
                
                let proposedW = Math.max(1, Math.min(10, this.startW + Math.round(dx / 40)));
                let proposedH = Math.max(1, Math.min(10, this.startH + Math.round(dy / 40)));
                
                let maxAllowedW = Math.min(10, this.newGridWidth - this.gridX + 1);
                let maxAllowedH = Math.min(10, this.newGridHeight - this.gridY + 1);
                
                this.placedTablesBounds.forEach(t => {
                    if (t.id === this.resizingTableId) return;
                    
                    // Check if it's blocking horizontal expansion
                    if (!(this.gridY > t.y + t.h - 1 || this.gridY + proposedH - 1 < t.y)) {
                        if (t.x > this.gridX) {
                            maxAllowedW = Math.min(maxAllowedW, t.x - this.gridX);
                        }
                    }
                    
                    // Check if it's blocking vertical expansion
                    if (!(this.gridX > t.x + t.w - 1 || this.gridX + proposedW - 1 < t.x)) {
                        if (t.y > this.gridY) {
                            maxAllowedH = Math.min(maxAllowedH, t.y - this.gridY);
                        }
                    }
                });
                
                let newW = Math.min(proposedW, maxAllowedW);
                let newH = Math.min(proposedH, maxAllowedH);
                
                let el = document.getElementById('table-' + this.resizingTableId);
                if(el) {
                    el.style.width = `calc((${newW} * 38px) + ((${newW} - 1) * 2px))`;
                    el.style.height = `calc((${newH} * 38px) + ((${newH} - 1) * 2px))`;
                    el.dataset.newW = newW;
                    el.dataset.newH = newH;
                }
            },
            onTableResizeUp(e) {
                if(!this.isResizingTable) return;
                this.isResizingTable = false;
                this.justResizedTable = true;
                setTimeout(() => { this.justResizedTable = false; }, 100);
                document.removeEventListener('mousemove', this.resizeMoveHandler);
                document.removeEventListener('mouseup', this.resizeUpHandler);
                
                let el = document.getElementById('table-' + this.resizingTableId);
                if(el && el.dataset.newW && el.dataset.newH) {
                    fetch('/tables/' + this.resizingTableId + '/coordinates', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: JSON.stringify({ width: parseInt(el.dataset.newW), height: parseInt(el.dataset.newH) })
                    }).then(res => { if(res.ok) window.location.reload(); });
                }
            },
            startSectionResize(e, idx) {
                e.preventDefault();
                this.isResizingSection = true;
                this.resizeIdx = idx;
                this.startX = e.clientX;
                this.startY = e.clientY;
                this.startW = this.gridSections[idx].w;
                this.startH = this.gridSections[idx].h;
                
                this.resizeMoveHandler = this.onSectionResizeMove.bind(this);
                this.resizeUpHandler = this.onSectionResizeUp.bind(this);
                document.addEventListener('mousemove', this.resizeMoveHandler);
                document.addEventListener('mouseup', this.resizeUpHandler);
            },
            onSectionResizeMove(e) {
                if(!this.isResizingSection) return;
                let dx = (e.clientX - this.startX) / this.zoom;
                let dy = (e.clientY - this.startY) / this.zoom;
                
                let newW = Math.max(1, this.startW + Math.round(dx / 40));
                let newH = Math.max(1, this.startH + Math.round(dy / 40));
                
                let section = this.gridSections[this.resizeIdx];
                let maxAllowedW = this.newGridWidth - section.x + 1;
                let maxAllowedH = this.newGridHeight - section.y + 1;
                
                this.gridSections.forEach((s, i) => {
                    if (i === this.resizeIdx) return;
                    
                    // Check if it's blocking horizontal expansion
                    if (!(section.y > s.y + s.h - 1 || section.y + newH - 1 < s.y)) {
                        if (s.x > section.x) {
                            maxAllowedW = Math.min(maxAllowedW, s.x - section.x);
                        }
                    }
                    
                    // Check if it's blocking vertical expansion
                    if (!(section.x > s.x + s.w - 1 || section.x + newW - 1 < s.x)) {
                        if (s.y > section.y) {
                            maxAllowedH = Math.min(maxAllowedH, s.y - section.y);
                        }
                    }
                });
                
                this.gridSections[this.resizeIdx].w = Math.min(newW, maxAllowedW);
                this.gridSections[this.resizeIdx].h = Math.min(newH, maxAllowedH);
            },
            onSectionResizeUp(e) {
                document.removeEventListener('mousemove', this.resizeMoveHandler);
                document.removeEventListener('mouseup', this.resizeUpHandler);
                this.isResizingSection = false;
                this.justResizedSection = true;
                setTimeout(() => { this.justResizedSection = false; }, 100);
                this.saveGridSections();
            },
            
            saveGridSections() {
                let payload = {
                    grid_width: {{ (int) $gridWidth }},
                    grid_height: {{ (int) $gridHeight }},
                    grid_sections: JSON.stringify(this.gridSections)
                };
                @if(isset($selectedOutletId)) payload.outlet_id = '{{ $selectedOutletId }}'; @endif
                @if(isset($activeFloor)) payload.floor_id = '{{ $activeFloor->id }}'; @endif
                
                fetch('/settings/grid-size', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify(payload)
                }); // Fire and forget, UI is already updated optimistically
            },
            
            saveSectionTemplates() {
                let payload = {
                    grid_width: {{ (int) $gridWidth }},
                    grid_height: {{ (int) $gridHeight }},
                    section_templates: JSON.stringify(this.sectionTemplates)
                };
                @if(isset($selectedOutletId)) payload.outlet_id = '{{ $selectedOutletId }}'; @endif
                @if(isset($activeFloor)) payload.floor_id = '{{ $activeFloor->id }}'; @endif
                
                fetch('/settings/grid-size', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify(payload)
                });
            },
            
            openSectionTemplateModal(idx) {
                this.editSecTemplateIdx = idx;
                this.editPlacedSecIdx = -1;
                let sec = this.sectionTemplates[idx];
                this.newSecName = sec.name || '';
                this.newSecColor = sec.color || 'blue';
                this.newSecW = sec.w;
                this.newSecH = sec.h;
                this.sectionModalOpen = true;
            },
            
            openPlacedSectionModal(idx) {
                this.editPlacedSecIdx = idx;
                this.editSecTemplateIdx = -1;
                let sec = this.gridSections[idx];
                this.newSecName = sec.name || '';
                this.newSecColor = sec.color || 'blue';
                this.newSecW = sec.w;
                this.newSecH = sec.h;
                this.sectionModalOpen = true;
            },
            
            saveSection() {
                let sec = {
                    name: (this.newSecName || '').trim(),
                    color: this.newSecColor || 'blue', 
                    w: parseInt(this.newSecW) || 1,
                    h: parseInt(this.newSecH) || 1,
                    bookmarked: false
                };
                
                if (this.editSecTemplateIdx >= 0) {
                    sec.bookmarked = this.sectionTemplates[this.editSecTemplateIdx].bookmarked;
                    this.sectionTemplates[this.editSecTemplateIdx] = sec;
                    this.saveSectionTemplates();
                } else if (this.editPlacedSecIdx >= 0) {
                    sec.x = this.gridSections[this.editPlacedSecIdx].x;
                    sec.y = this.gridSections[this.editPlacedSecIdx].y;
                    this.gridSections[this.editPlacedSecIdx] = sec;
                    this.saveGridSections();
                } else {
                    this.sectionTemplates = [...this.sectionTemplates, sec];
                    this.saveSectionTemplates();
                }
                this.sectionModalOpen = false;
            },
            
            deleteSection() {
                if (this.editSecTemplateIdx >= 0) {
                    this.sectionTemplates.splice(this.editSecTemplateIdx, 1);
                    this.saveSectionTemplates();
                } else if (this.editPlacedSecIdx >= 0) {
                    this.gridSections.splice(this.editPlacedSecIdx, 1);
                    this.saveGridSections();
                }
                this.sectionModalOpen = false;
            },
            
            placeSectionFromTemplate(tplIdx, col, row) {
                let tpl = this.sectionTemplates[tplIdx];
                let newSec = {
                    name: tpl.name, color: tpl.color,
                    w: tpl.w, h: tpl.h,
                    x: col, y: row
                };
                this.gridSections = [...this.gridSections, newSec];
                if (!tpl.bookmarked) {
                    this.sectionTemplates.splice(tplIdx, 1);
                    this.saveSectionTemplates();
                }
                this.saveGridSections();
            },
            
            unplaceSection(secIdx) {
                let sec = this.gridSections[secIdx];
                this.sectionTemplates = [...this.sectionTemplates, {
                    name: sec.name, color: sec.color, w: sec.w, h: sec.h, bookmarked: false
                }];
                this.gridSections.splice(secIdx, 1);
                this.saveSectionTemplates();
                this.saveGridSections();
            },
            
            isBookmarked(id) {
                return this.bookmarkedTables.includes(Number(id));
            },

            toggleBookmark(id) {
                let numId = Number(id);
                if (this.isBookmarked(numId)) {
                    this.bookmarkedTables = this.bookmarkedTables.filter(x => x !== numId);
                } else {
                    this.bookmarkedTables.push(numId);
                }
                localStorage.setItem('meja_bookmarked_tables', JSON.stringify(this
                    .bookmarkedTables));
            },

            openInventoryModal(table) {
                this.selectedInventoryTable = table;
                this.inventoryModalOpen = true;
            },

            append{{ __('Pax') }}(num) {
                let val = (this.paxCount || '').toString() + num;
                let parsed = parseInt(val);
                if (!isNaN(parsed)) {
                    this.paxCount = parsed;
                    this.paxError = '';
                }
            },
            clear{{ __('Pax') }}() {
                this.paxCount = '';
                this.paxError = '';
            },
            decrement{{ __('Pax') }}() {
                let current = parseInt(this.paxCount) || 0;
                this.paxCount = Math.max(1, current - 1);
                this.paxError = '';
            },
            increment{{ __('Pax') }}() {
                let current = parseInt(this.paxCount) || 0;
                this.paxCount = current + 1;
                this.paxError = '';
            },
            validate{{ __('Pax') }}() {
                this.paxError = '';
            },

            saveAdditionalPax() {
                let add = parseInt(this.additionalPax);
                if (isNaN(add) || add < 0) add = 0;
                this.additionalPax = add;

                let initial = parseInt(this.liveTables[this.selectedTableId]?.initial_pax || this.liveTables[this.selectedTableId]?.pax || this.initialPax || 1);
                this.initialPax = initial;
                let newTotal = initial + add;

                this.occupiedPax = newTotal;
                if (this.liveTables[this.selectedTableId]) {
                    this.liveTables[this.selectedTableId].pax = newTotal;
                    this.liveTables[this.selectedTableId].initial_pax = initial;
                    this.liveTables[this.selectedTableId].additional_pax = add;
                }

                if (add > 0) {
                    this.paxSuccessMsg = `+${add} {{ __('Pax added! Total:') }} ${newTotal} {{ __('Pax') }}`;
                } else {
                    this.paxSuccessMsg = `{{ __('Total:') }} ${newTotal} {{ __('Pax') }}`;
                }
                this.paxUpdatedSuccess = true;
                setTimeout(() => { this.paxUpdatedSuccess = false; }, 3000);

                fetch('/tables/' + this.selectedTableId + '/update-pax', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: 'additional_pax=' + encodeURIComponent(add)
                }).then(res => {
                    if (res && (res.status === 401 || res.status === 419)) {
                        alert('Sesi login telah berakhir. Halaman akan dimuat ulang.');
                        window.location.reload();
                        return;
                    }
                    this.isEditingAdditionalPax = false;
                    this.fetchLiveStatus();
                }).catch(() => {
                    this.isEditingAdditionalPax = false;
                });
            },

            confirmAndSeatTable(profile) {
                let pNum = parseInt(this.paxCount) || 0;
                if (pNum < 1 || pNum > parseInt(this.tableCapacity || 999)) {
                    return;
                }
                let selectedProf = profile || this.selectedCustomerProfile || 'Pekerja';

                if (!this.liveTables[this.selectedTableId]) this.liveTables[this.selectedTableId] = {};
                this.liveTables[this.selectedTableId].status = 'occupied';
                this.liveTables[this.selectedTableId].pax = pNum;
                this.liveTables[this.selectedTableId].initial_pax = pNum;
                this.liveTables[this.selectedTableId].additional_pax = 0;
                this.liveTables[this.selectedTableId].customer_profile = selectedProf;
                this.liveTables[this.selectedTableId].seated_time = new Date().toISOString();

                this.tableStatus = 'occupied';
                this.occupiedPax = pNum;
                this.initialPax = pNum;
                this.additionalPax = 0;
                this.currentCustomerProfile = selectedProf;
                this.modalOpen = false;

                fetch('/tables/' + this.selectedTableId + '/seat', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: 'pax=' + encodeURIComponent(pNum) + '&customer_profile=' + encodeURIComponent(selectedProf)
                }).then(res => {
                    if (res && (res.status === 401 || res.status === 419)) {
                        alert('Sesi login telah berakhir. Halaman akan dimuat ulang.');
                        window.location.reload();
                        return;
                    }
                    this.fetchLiveStatus();
                });
            },

            saveTableProfile(profile) {
                let newProf = profile || this.selectedCustomerProfile;
                if (!newProf) return;

                if (this.liveTables[this.selectedTableId]) {
                    this.liveTables[this.selectedTableId].customer_profile = newProf;
                }
                this.currentCustomerProfile = newProf;
                this.selectedCustomerProfile = newProf;
                this.profileSuccessMsg = '{{ __('Customer profile updated!') }}';
                setTimeout(() => { this.profileSuccessMsg = ''; }, 2500);

                fetch('/tables/' + this.selectedTableId + '/update-profile', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ customer_profile: newProf })
                }).then(res => {
                    if (res && (res.status === 401 || res.status === 419)) {
                        alert('Sesi login telah berakhir. Halaman akan dimuat ulang.');
                        window.location.reload();
                        return;
                    }
                    this.fetchLiveStatus();
                });
            }
        }));
    });
</script>

<x-app-layout title="Meja-O | Interactive Floor Plan">
    <div x-data="floorCanvas">

        
<main class="max-w-[84rem] mx-auto px-3 sm:px-6 py-4 sm:py-6 space-y-4">

            <div class="flex flex-col lg:flex-row gap-6 items-start w-full max-w-full">

                <!-- ADMIN INVENTORY: Order-2 on Mobile, Fixed Width on Desktop -->
                @if (Auth::user()->hasPermission('dash_create_table') || Auth::user()->hasPermission('dash_create_section') || Auth::user()->hasPermission('dash_view_mode') || Auth::user()->hasPermission('dash_table_edit') || Auth::user()->hasPermission('dash_section_edit'))
                    <div class="order-2 lg:order-1 w-full lg:w-[320px] shrink-0 space-y-4">

                        <!-- EDIT MODE TRAY -->
                        @if (Auth::user()->hasPermission('dash_view_mode') || Auth::user()->hasPermission('dash_table_edit') || Auth::user()->hasPermission('dash_section_edit'))
                        <div class="bg-white p-1 rounded-2xl border border-slate-200/80 shadow-soft-xs flex flex-col">
                            <div class="flex bg-slate-100 p-1 rounded-xl">
                                @if (Auth::user()->hasPermission('dash_view_mode'))
                                <button type="button" @click="editMode = 'view'; localStorage.setItem('meja_floor_edit_mode', 'view')"
                                    :class="editMode === 'view' ? 'bg-white shadow text-slate-900 font-bold' : 'text-slate-500 hover:text-slate-700 font-semibold'"
                                    class="flex-1 py-1.5 text-[11px] rounded-lg transition">{{ __('View') }}</button>
                                @endif
                                @if (Auth::user()->hasPermission('dash_table_edit'))
                                    <button type="button" @click="editMode = 'table'; localStorage.setItem('meja_floor_edit_mode', 'table')"
                                        :class="editMode === 'table' ? 'bg-white shadow text-slate-900 font-bold' : 'text-slate-500 hover:text-slate-700 font-semibold'"
                                        class="flex-1 py-1.5 text-[11px] rounded-lg transition">{{ __('Table Edit') }}</button>
                                @endif
                                @if (Auth::user()->hasPermission('dash_section_edit'))
                                    <button type="button" @click="editMode = 'section'; localStorage.setItem('meja_floor_edit_mode', 'section')"
                                        :class="editMode === 'section' ? 'bg-white shadow text-slate-900 font-bold' : 'text-slate-500 hover:text-slate-700 font-semibold'"
                                        class="flex-1 py-1.5 text-[11px] rounded-lg transition">{{ __('Section Edit') }}</button>
                                @endif
                            </div>
                        </div>
                        @endif

                        @if (Auth::user()->hasPermission('dash_create_table'))
                        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-soft-xs space-y-3">

                            <button @click="settingsModalOpen = true"
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold py-2.5 sm:py-3 px-3.5 sm:px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2 active:scale-98">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 4v16m8-8H4"></path>
                                </svg>
                                <span>{{{ __('Create New Table') }}}</span>
                            </button>

                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                                <h3 class="font-bold text-slate-800 text-[11px] tracking-wider uppercase">{{ __('Table Inventory') }}</h3>
                            </div>

                            <!-- {{ __('Table Inventory') }} Tray -->
                            <div class="space-y-2 max-h-[260px] sm:max-h-[420px] overflow-y-auto p-2 sm:p-2.5 border border-dashed border-slate-200/90 rounded-xl bg-slate-50/70"
                                @dragover.prevent
                                @drop.prevent="
                                let tableId = $event.dataTransfer.getData('text/plain');
                                fetch('/tables/' + tableId + '/coordinates', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                    body: JSON.stringify({ grid_x: 0, grid_y: 0, floor_id: null })
                                }).then(res => { if(res.ok) window.location.reload(); });
                             ">
                                @forelse($tables->where('grid_x', 0) as $table)
                                    <div
                                        class="bg-white border border-slate-200/90 shadow-soft-xs hover:border-slate-400 hover:shadow-sm rounded-xl px-2.5 py-2 sm:px-3 sm:py-2.5 flex items-center justify-between gap-2 transition group select-none">

                                        <!-- Left Section: Clickable to Edit specs -->
                                        <div class="flex items-center gap-2.5 cursor-pointer min-w-0 flex-1"
                                            @click="openInventoryModal({
                                            id: {{ $table->id }},
                                            table_number: '{{ $table->table_number ?? '' }}',
                                            capacity: {{ $table->capacity ?? 0 }},
                                            width: {{ $table->width }},
                                            height: {{ $table->height }},
                                            shape: '{{ $table->shape }}'
                                        })">
                                            <div
                                                class="w-4 h-4 {{ $table->shape === 'circle' ? 'rounded-full' : ($table->shape === 'triangle' ? 'clip-triangle' : 'rounded-sm') }} bg-slate-800 shrink-0">
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-bold text-slate-900 group-hover:text-slate-800 truncate leading-snug">
                                                    {{ $table->table_number ?: '—' }}
                                                </p>
                                                <p class="text-[10px] text-slate-500 font-medium truncate leading-tight">
                                                    {{ $table->capacity ? $table->capacity . ' ' . __('Pax') : '0 ' . __('Pax') }}
                                                    ({{ $table->width }}×{{ $table->height }})
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Right Controls: Bookmark Template Button & Draggable Handle -->
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <button type="button" @click.stop="toggleBookmark({{ $table->id }})"
                                                :title="isBookmarked({{ $table->id }}) ?
                                                    'Template is active (drag will create copies)' :
                                                    'Lock as template to duplicate'"
                                                :class="isBookmarked({{ $table->id }}) ?
                                                    'text-amber-500 bg-amber-50 border-amber-300 ring-2 ring-amber-100' :
                                                    'text-slate-400 bg-slate-50 border-slate-200 hover:text-amber-500 hover:bg-amber-50'"
                                                class="w-7 h-7 flex items-center justify-center rounded-lg border transition">
                                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M17 3H7a2 2 0 00-2 2v16l7-3 7 3V5a2 2 0 00-2-2z" />
                                                </svg>
                                            </button>

                                            <div draggable="true"
                                                @dragstart="$event.dataTransfer.setData('text/plain', '{{ $table->id }}'); $event.dataTransfer.setData('w', '{{ $table->width }}'); $event.dataTransfer.setData('h', '{{ $table->height }}'); $event.dataTransfer.setData('ox', '0'); $event.dataTransfer.setData('oy', '0');"
                                                class="text-[11px] font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 border border-slate-200 px-2 py-1 rounded-lg cursor-grab active:cursor-grabbing transition flex items-center gap-1">
                                                <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M4 8h16M4 16h16" />
                                                </svg>
                                                <span>{{ __('Drag me') }}</span>
                                            </div>
                                        </div>

                                    </div>
                                @empty
                                    <div class="text-center py-6 px-2">
                                        <div
                                            class="w-7 h-7 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-1.5 text-xs font-bold">
                                            ✓</div>
                                        <p class="text-xs text-slate-500 font-medium">{{ __('No Available Tables') }}</p>
                                    </div>
                                @endforelse
                            </div>

                        </div>
                        @endif

                        <!-- SECTION INVENTORY TRAY -->
                        @if (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin()) && Auth::user()->hasPermission('dash_create_section'))
                        
                        <!-- SECTION INVENTORY TRAY CONTAINER -->
                        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-soft-xs space-y-3">
                            <!-- + {{ __('Create New Section') }} Button -->
                            <button type="button" @click="sectionModalOpen = true; editSecTemplateIdx = -1; editPlacedSecIdx = -1; newSecName = ''; newSecColor = 'blue'; newSecW = 5; newSecH = 5;"
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold py-2.5 sm:py-3 px-3.5 sm:px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2 active:scale-98">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                </svg>
                                <span>{{ __('Create New Section') }}</span>
                            </button>

                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                                <h3 class="font-bold text-slate-800 text-[11px] tracking-wider uppercase">{{ __('Section Inventory') }}</h3>
                            </div>

                            <div class="space-y-2 max-h-[260px] sm:max-h-[420px] overflow-y-auto p-2 sm:p-2.5 border border-dashed border-slate-200/90 rounded-xl bg-slate-50/70"
                                @dragover.prevent
                                @drop.prevent="
                                if (editMode === 'section') {
                                    let secIdx = $event.dataTransfer.getData('sectionIdx');
                                    if (secIdx !== '') unplaceSection(parseInt(secIdx));
                                }
                             ">
                                <template x-for="(sec, idx) in sectionTemplates" :key="idx">
                                    <div class="bg-white border border-slate-200/90 shadow-soft-xs hover:border-slate-400 hover:shadow-sm rounded-xl px-2.5 py-2 sm:px-3 sm:py-2.5 flex items-center justify-between gap-2 transition group select-none">
                                        
                                        <!-- Left Side: Color, Name, Size -->
                                        <div class="flex items-center gap-2.5 cursor-pointer min-w-0 flex-1"
                                            @click="openSectionTemplateModal(idx)">
                                            <div class="w-4 h-4 rounded-sm shrink-0 shadow-2xs" :style="{ backgroundColor: getSectionHex(sec.color) }"></div>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-bold text-slate-900 group-hover:text-slate-800 truncate leading-snug" x-text="sec.name || '—'"></p>
                                                <p class="text-[10px] text-slate-500 font-medium truncate leading-tight" x-text="sec.w + '×' + sec.h"></p>
                                            </div>
                                        </div>

                                        <!-- Right Controls: Bookmark Template Button & Draggable Handle -->
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <button type="button" @click.stop="sec.bookmarked = !sec.bookmarked; saveSectionTemplates();"
                                                :title="sec.bookmarked ? 'Template is active (drag will create copies)' : 'Lock as template to duplicate'"
                                                :class="sec.bookmarked ? 'text-amber-500 bg-amber-50 border-amber-300 ring-2 ring-amber-100' : 'text-slate-400 bg-slate-50 border-slate-200 hover:text-amber-500 hover:bg-amber-50'"
                                                class="w-7 h-7 flex items-center justify-center rounded-lg border transition">
                                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M17 3H7a2 2 0 00-2 2v16l7-3 7 3V5a2 2 0 00-2-2z" />
                                                </svg>
                                            </button>

                                            <div draggable="true"
                                                @dragstart="if(editMode === 'section') { $event.dataTransfer.setData('templateIdx', idx); $event.dataTransfer.setData('w', sec.w); $event.dataTransfer.setData('h', sec.h); $event.dataTransfer.setData('ox', '0'); $event.dataTransfer.setData('oy', '0'); }"
                                                class="text-[11px] font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 border border-slate-200 px-2 py-1 rounded-lg cursor-grab active:cursor-grabbing transition flex items-center gap-1"
                                                :class="editMode === 'section' ? '' : 'opacity-50 cursor-not-allowed pointer-events-none'">
                                                <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16" />
                                                </svg>
                                                <span>{{ __('Drag me') }}</span>
                                            </div>
                                        </div>

                                    </div>
                                </template>
                                
                                <div x-show="sectionTemplates.length === 0" class="text-center py-6 px-2">
                                    <div class="w-7 h-7 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-1.5 text-xs font-bold">✓</div>
                                    <p class="text-xs text-slate-500 font-medium">{{ __('No Available Sections') }}</p>
                                </div>
                            </div>

                        </div>
                        @endif

                    </div>
                @endif

                <!-- 2D FLOOR PLAN CANVAS -->
                @if (Auth::user()->hasPermission('dash_floor_canvas'))
                    <div class="order-1 lg:order-2 flex-1 min-w-0 w-full space-y-3">

                    <!-- Map Toolbar Bar -->
                    <div
                        class="bg-white p-3 sm:p-4 rounded-2xl border border-slate-200/80 shadow-soft-xs flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">

                        <div class="flex items-center justify-between gap-3 w-full sm:w-auto">
                            <div>
                                <h2
                                    class="text-sm sm:text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                                    <span>2D Floor Canvas</span>
                                </h2>
                                <p class="text-[11px] text-slate-500 font-medium flex items-center gap-2 mt-0.5">
                                    <span class="inline-flex items-center gap-1">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span> {{ __('Available') }}
                                    </span>
                                    <span class="text-slate-300">·</span>
                                    <span class="inline-flex items-center gap-1">
                                        <span class="w-2 h-2 rounded-full bg-rose-500"></span> {{ __('Occupied') }}
                                    </span>
                                </p>
                            </div>

                            <!-- Zoom Controls: inline with title on Mobile, kept together on desktop -->
                            <div class="flex sm:hidden items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80 shrink-0">
                                <button @click="setZoom(Math.max(0.5, zoom - 0.1))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition">-</button>
                                <span class="text-xs font-semibold text-slate-800 w-11 text-center tabular-nums"
                                    x-text="Math.round(zoom * 100) + '%'"></span>
                                <button @click="setZoom(Math.min(1.8, zoom + 0.1))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition">+</button>
                            </div>
                        </div>

                        <!-- Action Buttons & Desktop Zoom Controls -->
                        <div
                            class="flex flex-wrap items-center justify-start sm:justify-end gap-2 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100 w-full sm:w-auto">

                            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                                @if (auth()->check() && auth()->user()->isSuperAdmin())
                                    <form method="GET" action="/" class="inline-flex m-0 w-full sm:w-auto min-w-0">
                                        <select name="outlet_id" onchange="this.form.submit()"
                                            class="w-full sm:w-auto max-w-full text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-slate-900 shadow-soft-xs h-9 transition cursor-pointer truncate">
                                            @foreach ($outlets ?? [] as $outlet)
                                                <option value="{{ $outlet->id }}"
                                                    {{ ($selectedOutletId ?? '') == $outlet->id ? 'selected' : '' }}>
                                                    {{ $outlet->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </form>
                                @endif

                                <!-- Floor Switcher Dropdown -->
                                @if (Auth::user()->hasPermission('dash_floor_dropdown'))
                                <form method="GET" action="/" class="inline-flex m-0">
                                    @if(request('outlet_id'))
                                        <input type="hidden" name="outlet_id" value="{{ request('outlet_id') }}">
                                    @endif
                                    <select name="floor_id" onchange="this.form.submit()"
                                        class="text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-slate-900 shadow-soft-xs h-9 transition cursor-pointer"
                                        title="{{ __('Choose Floor') }}">
                                        @foreach ($floors ?? [] as $floorItem)
                                            <option value="{{ $floorItem->id }}"
                                                {{ ($activeFloor && $activeFloor->id == $floorItem->id) ? 'selected' : '' }}>
                                                {{ $floorItem->display_name }} ({{ __('Fl.') }} {{ $floorItem->floor_number }})
                                            </option>
                                        @endforeach
                                    </select>
                                </form>
                                @endif

                                @if (Auth::user()->hasPermission('dash_canvas_settings'))
                                    <button type="button" @click="canvasSettingsModalOpen = true"
                                        class="inline-flex items-center justify-center w-9 h-9 bg-white hover:bg-slate-50 text-slate-700 rounded-xl transition border border-slate-200 shadow-soft-xs active:scale-95 shrink-0"
                                        title="{{ __('Canvas & Floor Settings') }}">
                                        <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                    </button>
                                @endif
                            </div>

                            <!-- Desktop Zoom Controls -->
                            <div class="hidden sm:flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80">
                                <button @click="setZoom(Math.max(0.5, zoom - 0.1))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition">-</button>
                                <span class="text-xs font-semibold text-slate-800 w-12 text-center tabular-nums"
                                    x-text="Math.round(zoom * 100) + '%'"></span>
                                <button @click="setZoom(Math.min(1.8, zoom + 0.1))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition">+</button>
                            </div>

                        </div>
                    </div>
                    <!-- 2D Canvas Workspace -->
                    <div
                        class="bg-slate-950 -mx-3 sm:mx-0 rounded-none sm:rounded-2xl border-t border-b-0 border-x-0 sm:border border-slate-800 overflow-auto p-2 sm:p-4 relative max-h-[70vh] sm:max-h-[600px] h-auto shadow-soft-xl touch-scroll w-[calc(100%+1.5rem)] sm:w-full max-w-[100vw] sm:max-w-full">

                        @php
                            $width = (int) ($gridWidth ?? 0);
                            $height = (int) ($gridHeight ?? 0);

                            $placedTables = $tables
                                ->where('grid_x', '>', 0)
                                ->filter(function ($t) use ($width, $height) {
                                    return $t->grid_x <= $width && $t->grid_y <= $height;
                                });
                        @endphp

                        @if ($width == 0 || $height == 0)
                            <div
                                class="w-full py-16 flex flex-col items-center justify-center text-center p-6 space-y-3">
                                <div
                                    class="w-12 h-12 rounded-2xl bg-slate-900 border border-slate-800 flex items-center justify-center text-slate-500">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-slate-200">Canvas dimensions uninitialized</p>
                                    <p class="text-xs text-slate-400 mt-1 max-w-xs mx-auto">Set grid dimensions to begin
                                        mapping tables.</p>
                                </div>
                                @if (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin()))
                                    <button @click="canvasSettingsModalOpen = true"
                                        class="bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold px-4 py-2.5 rounded-xl shadow transition">
                                        {{ __('Set Dimensions (X × Y)') }}
                                    </button>
                                @endif
                            </div>
                        @else
                            <!-- Tightly bounded grid board with persistent CSS zoom -->
                            <div class="inline-grid border border-slate-800 relative select-none" @dragover.prevent @drop.prevent="handleGridDrop($event)"
                                :style="'zoom: ' + zoom +
                                    '; grid-template-columns: repeat({{ $width }}, 38px); grid-template-rows: repeat({{ $height }}, 38px); gap: 2px; background-color: #0f172a; width: max-content; height: max-content; min-width: max-content; min-height: max-content; grid-auto-columns: 0px; grid-auto-rows: 0px;'">

                                @for ($row = 1; $row <= $height; $row++)
                                    @for ($col = 1; $col <= $width; $col++)
                                        <div class="border border-slate-800/80 bg-slate-900 w-[38px] h-[38px]"
                                            style="grid-column: {{ $col }}; grid-row: {{ $row }};">
                                        </div>
                                    @endfor
                                @endfor
                                
                                <!-- Render interactive sections overlay -->
                                <!-- VIEW MODE / NON-SECTION MODE: Render unified merged sections -->
                                <template x-if="editMode !== 'section'">
                                    <div class="contents">
                                        <template x-for="(comp, cIdx) in getMergedSectionComponents()" :key="'comp-' + cIdx">
                                            <div class="contents">
                                                <svg class="absolute inset-0 pointer-events-none z-0 overflow-visible" style="width: 100%; height: 100%;">
                                                    <path :d="comp.path" :fill="comp.hex + '26'" :stroke="comp.hex + 'cc'" stroke-width="2" fill-rule="evenodd" />
                                                </svg>
                                                <template x-for="(lbl, lIdx) in comp.labels" :key="'lbl-' + lIdx">
                                                    <span class="absolute text-[10px] font-bold tracking-wider uppercase opacity-80 select-none pointer-events-none truncate max-w-[85%] z-0"
                                                          :style="{ left: lbl.left + 'px', top: lbl.top + 'px', color: comp.hex }"
                                                          x-text="lbl.name"></span>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                <!-- SECTION EDIT MODE: Render individual unmerged interactive section boxes -->
                                <template x-if="editMode === 'section'">
                                    <div class="contents">
                                        <template x-for="(sec, idx) in gridSections" :key="idx">
                                            <div class="absolute border-2 rounded-xl transition-all flex flex-col justify-center items-center pointer-events-auto cursor-grab active:cursor-grabbing hover:ring-2 ring-white/50 shadow-lg z-10"
                                                 :style="getSectionStyle(sec)"
                                                 :class="getSectionColorClass(sec.color)"
                                                 :draggable="true"
                                                 @dragstart="let r = $event.currentTarget.getBoundingClientRect(); let z = typeof zoom !== 'undefined' ? zoom : 1; let c = 40 * z; $event.dataTransfer.setData('ox', Math.floor(($event.clientX - r.left)/c)); $event.dataTransfer.setData('oy', Math.floor(($event.clientY - r.top)/c)); $event.dataTransfer.setData('sectionIdx', idx); $event.dataTransfer.setData('w', sec.w); $event.dataTransfer.setData('h', sec.h);"
                                                 >
                                                 <span x-show="sec.name" class="absolute top-1.5 left-2 text-[10px] font-bold tracking-wider uppercase opacity-80 select-none pointer-events-none truncate max-w-[85%]" :style="{ color: getSectionHex(sec.color) }" x-text="sec.name"></span>
                                                 <div @click.stop="if(justResizedSection) return; openPlacedSectionModal(idx)" class="w-full h-full relative group cursor-pointer">
                                                     <div class="absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition duration-200 bg-black/10 rounded-xl">
                                                         <span class="bg-white/90 text-slate-900 p-2 rounded-lg shadow-sm font-bold flex items-center justify-center">
                                                             <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                                         </span>
                                                     </div>
                                                     
                                                     <!-- Resize Handle (bottom-right) -->
                                                     <div class="absolute -bottom-[2px] -right-[2px] w-[14px] h-[14px] bg-white border-2 border-slate-900 rounded-full cursor-se-resize shadow pointer-events-auto z-20"
                                                          @mousedown.stop.prevent="startSectionResize($event, idx)" @click.stop=""></div>
                                                 </div>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                @foreach ($placedTables as $table)
                                    @php
                                        $tableSpanW = min(
                                            (int) $table->width,
                                            max(1, $width - (int) $table->grid_x + 1),
                                        );
                                        $tableSpanH = min(
                                            (int) $table->height,
                                            max(1, $height - (int) $table->grid_y + 1),
                                        );
                                    @endphp
                                    <div id="table-{{ $table->id }}" :draggable="editMode === 'table' && {{ Auth::user()->hasPermission('dash_create_table') ? 'true' : 'false' }}"
                                        @if (Auth::user()->hasPermission('dash_create_table')) @dragstart="if (editMode !== 'table') { $event.preventDefault(); return; } let r = $event.currentTarget.getBoundingClientRect(); let z = typeof zoom !== 'undefined' ? zoom : 1; let c = 40 * z; $event.dataTransfer.setData('ox', Math.floor(($event.clientX - r.left)/c)); $event.dataTransfer.setData('oy', Math.floor(($event.clientY - r.top)/c)); $event.dataTransfer.setData('text/plain', '{{ $table->id }}'); $event.dataTransfer.setData('w', '{{ $tableSpanW }}'); $event.dataTransfer.setData('h', '{{ $tableSpanH }}');" @endif
                                        @click="
                                        if (editMode === 'view' && !{{ Auth::user()->hasPermission('dash_view_mode') ? 'true' : 'false' }}) return;
                                        if (editMode === 'table' && !{{ (Auth::user()->hasPermission('dash_edit_table') || Auth::user()->hasPermission('dash_table_edit')) ? 'true' : 'false' }}) return;
                                        if (editMode === 'section') return;
                                        if (justResizedTable) return;
                                        selectedTableId = {{ $table->id }};
                                        tableNumber = liveTables[{{ $table->id }}]?.table_number ?? '{{ $table->table_number ?? '' }}';
                                        tableCapacity = liveTables[{{ $table->id }}]?.capacity ?? {{ $table->capacity ?? 0 }};
                                        tableWidth = {{ $table->width }};
                                        tableHeight = {{ $table->height }};
                                        tableGridX = {{ $table->grid_x }};
                                        tableGridY = {{ $table->grid_y }};
                                        tableStatus = liveTables[{{ $table->id }}]?.status ?? '{{ $table->status }}';
                                        paxCount = '';
                                        paxError = '';
                                        occupiedPax = parseInt(liveTables[{{ $table->id }}]?.pax ?? {{ $table->pax ?? 1 }}) || 1;
                                        initialPax = parseInt(liveTables[{{ $table->id }}]?.initial_pax ?? liveTables[{{ $table->id }}]?.pax ?? {{ $table->initial_pax ?? ($table->pax ?? 1) }}) || 1;
                                        additionalPax = parseInt(liveTables[{{ $table->id }}]?.additional_pax ?? {{ $table->additional_pax ?? 0 }}) || 0;
                                        isEditingAdditionalPax = false;
                                        paxUpdatedSuccess = false;
                                        paxSuccessMsg = '';
                                        selectedCustomerProfile = liveTables[{{ $table->id }}]?.customer_profile || 'Pekerja';
                                        currentCustomerProfile = liveTables[{{ $table->id }}]?.customer_profile || '';
                                        profileSuccessMsg = '';
                                        activeModalTab = '{{ Auth::user()->hasPermission('dash_guest_seating') ? 'seating' : (Auth::user()->hasPermission('dash_waitlist') ? 'waitlist' : 'settings') }}';
                                        modalOpen = true;
                                     "
                                        :class="[
                                            (liveTables[{{ $table->id }}]?.status || '{{ $table->status }}') === 'available'
                                                ? 'bg-emerald-950/85 border-emerald-500 text-emerald-300 ' + (editMode === 'table' ? 'hover:bg-emerald-900' : '')
                                                : 'bg-rose-950/85 border-rose-500 text-rose-200 ' + (editMode === 'table' ? 'hover:bg-rose-900' : ''),
                                            editMode === 'section' 
                                                ? 'pointer-events-none opacity-30 grayscale blur-[0.5px] z-0' 
                                                : (((editMode === 'view' && {{ Auth::user()->hasPermission('dash_view_mode') ? 'true' : 'false' }}) || (editMode === 'table' && {{ (Auth::user()->hasPermission('dash_edit_table') || Auth::user()->hasPermission('dash_table_edit')) ? 'true' : 'false' }}))
                                                    ? 'cursor-pointer hover:z-30 hover:shadow-lg z-20 active:scale-95' 
                                                    : 'cursor-default z-10')
                                        ]"
                                        class="absolute border select-none transition-all duration-300 flex flex-col items-center justify-center {{ $table->shape === 'circle' ? 'rounded-full' : ($table->shape === 'triangle' ? '' : 'rounded-xl') }}"
                                        style="
                                        grid-column: {{ $table->grid_x }} / span {{ $tableSpanW }}; 
                                        grid-row: {{ $table->grid_y }} / span {{ $tableSpanH }};
                                        width: calc(({{ $tableSpanW }} * 38px) + (({{ $tableSpanW }} - 1) * 2px));
                                        height: calc(({{ $tableSpanH }} * 38px) + (({{ $tableSpanH }} - 1) * 2px));
                                        container-type: size;
                                        @if ($table->shape === 'triangle') clip-path: polygon(50% 0%, 0% 100%, 100% 100%); padding-top: clamp(10px, 22cqmin, 36px); @endif
                                     ">

                                        <div class="text-center pointer-events-none px-1 flex flex-col items-center justify-center max-w-full"
                                            style="gap: clamp(2px, 3cqmin, 8px);">
                                            <p class="font-extrabold tracking-tight leading-none text-white drop-shadow truncate max-w-full"
                                                style="font-size: clamp(11px, 23cqmin, 38px);"
                                                x-text="liveTables[{{ $table->id }}]?.table_number || '{{ $table->table_number ?: '—' }}'">
                                            </p>
                                            <template x-if="(liveTables[{{ $table->id }}]?.status || '{{ $table->status }}') === 'occupied'">
                                                <p class="font-bold text-rose-200 tracking-tight leading-none drop-shadow tabular-nums truncate max-w-full"
                                                    style="font-size: clamp(10px, 16.5cqmin, 26px);"
                                                    x-text="getTableElapsedTime({{ $table->id }}, '{{ $table->seated_time ? \Carbon\Carbon::parse($table->seated_time)->toIso8601String() : '' }}')">
                                                </p>
                                            </template>
                                        </div>
                                        @if (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin()))
                                        <template x-if="editMode === 'table'">
                                            <div class="absolute -bottom-[2px] -right-[2px] w-[14px] h-[14px] bg-white border-2 border-slate-900 rounded-full cursor-se-resize shadow pointer-events-auto z-30"
                                                 @mousedown.stop.prevent="startTableResize($event, {{ $table->id }}, {{ $table->grid_x }}, {{ $table->grid_y }}, {{ $tableSpanW }}, {{ $tableSpanH }})" @click.stop=""></div>
                                        </template>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @endif
                </div>
            </div>
        </main>

        <!-- TABLE MANAGE POP-UP (Canvas Placed Table) -->
        <div x-show="modalOpen" x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:px-4" x-cloak>

            <div class="bg-white rounded-t-3xl sm:rounded-2xl w-full max-w-md max-h-[90vh] overflow-y-auto p-5 sm:p-6 shadow-soft-xl border border-slate-100 space-y-4 transition-all safe-pb"
                @click.away="modalOpen = false">

                <div class="w-12 h-1.5 bg-slate-300 rounded-full mx-auto sm:hidden mb-1"></div>

                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-base font-bold text-slate-900">
                            {{ __('Table Number:') }} <span x-text="tableNumber || '—'"></span>
                        </h3>
                        <span class="text-slate-300 font-bold">·</span>
                        <h3 class="text-base font-bold text-slate-900">
                            {{ __('Capacity:') }} <span x-text="tableCapacity"></span> {{ __('Pax') }}
                        </h3>
                    </div>
                    <button @click="modalOpen = false"
                        class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition shrink-0">
                        ✕
                    </button>
                </div>

                <div class="flex gap-1 bg-slate-100 p-1 rounded-xl">
                    @if (Auth::user()->hasPermission('dash_guest_seating'))
                        <button type="button" @click="activeModalTab = 'seating'"
                            :class="activeModalTab === 'seating' ? 'bg-white text-slate-900 shadow-soft-xs font-bold' :
                                'text-slate-600 font-medium hover:text-slate-900'"
                            class="flex-1 text-[11px] font-bold py-2 rounded-lg transition text-center truncate px-1">
                            {{ __('Guest Seating') }}
                        </button>
                    @endif
                    @if (Auth::user()->hasPermission('dash_profiling'))
                        <button type="button" @click="activeModalTab = 'profiling'"
                            :class="activeModalTab === 'profiling' ? 'bg-white text-slate-900 shadow-soft-xs font-bold' :
                                'text-slate-600 font-medium hover:text-slate-900'"
                            class="flex-1 text-[11px] font-bold py-2 rounded-lg transition text-center truncate px-1">
                            {{ __('Profiling') }}
                        </button>
                    @endif
                    @if (Auth::user()->hasPermission('dash_waitlist'))
                        <button type="button" @click="activeModalTab = 'waitlist'"
                            :class="activeModalTab === 'waitlist' ? 'bg-white text-slate-900 shadow-soft-xs font-bold' :
                                'text-slate-600 font-medium hover:text-slate-900'"
                            class="flex-1 text-[11px] font-bold py-2 rounded-lg transition text-center truncate px-1">
                            {{ __('Waitlist') }}
                        </button>
                    @endif
                    @if (Auth::user()->hasPermission('dash_edit_table'))
                        <button type="button" @click="activeModalTab = 'settings'"
                            :class="activeModalTab === 'settings' ? 'bg-white text-slate-900 shadow-soft-xs font-bold' :
                                'text-slate-600 font-medium hover:text-slate-900'"
                            class="flex-1 text-[11px] font-bold py-2 rounded-lg transition text-center truncate px-1">
                            {{ __('Edit Specs') }}
                        </button>
                    @endif
                </div>

                @if (Auth::user()->hasPermission('dash_guest_seating'))
                <!-- TAB 1: GUEST SEATING -->
                <div x-show="activeModalTab === 'seating'" class="space-y-4">

                    <template x-if="tableStatus === 'available'">
                        <form @submit.prevent="
                            if (!paxCount || parseInt(paxCount) < 1) {
                                paxError = '{{ __('Please enter valid number of guests') }}';
                                return;
                            }
                            if (parseInt(paxCount) > parseInt(tableCapacity)) {
                                paxError = '{{ __('Exceeds max capacity') }} (' + tableCapacity + ' {{ __('Pax') }})';
                                return;
                            }
                            paxError = '';
                            @if (Auth::user()->hasPermission('dash_profiling'))
                                activeModalTab = 'profiling';
                            @else
                                confirmAndSeatTable(selectedCustomerProfile);
                            @endif
                        ">
                            @csrf

                            <div class="w-full max-w-[270px] mx-auto space-y-3 pt-1">

                                <template x-if="paxError">
                                    <div
                                        class="bg-rose-50 border border-rose-200 text-rose-700 px-3 py-2 rounded-xl text-xs font-semibold text-center">
                                        <span x-text="paxError"></span>
                                    </div>
                                </template>

                                <div
                                    class="bg-slate-50 border-2 border-slate-200 focus-within:border-slate-800 focus-within:bg-white rounded-2xl p-2 px-3 flex items-center justify-between transition">
                                    <button type="button" @click="decrement{{ __('Pax') }}()"
                                        class="w-10 h-10 rounded-xl bg-white hover:bg-slate-100 text-slate-700 font-bold text-lg flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition shrink-0">-</button>

                                    <div class="text-center flex-1 px-2">
                                        <span
                                            class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 leading-tight">{{ __('Total Guests') }}</span>
                                        <input type="number" name="pax" min="1"
                                            @input="paxError = ''"
                                            x-model.number="paxCount" placeholder="0" required
                                            class="w-full text-2xl font-black border-none focus:ring-0 p-0 text-slate-900 bg-transparent text-center placeholder-slate-300 tabular-nums leading-tight">
                                    </div>

                                    <button type="button" @click="increment{{ __('Pax') }}()"
                                        class="w-10 h-10 rounded-xl bg-white hover:bg-slate-100 text-slate-700 font-bold text-lg flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition shrink-0">+</button>
                                </div>

                                <div class="grid grid-cols-3 gap-2 w-full">
                                    <button type="button" @click="append{{ __('Pax') }}(7)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">7</button>
                                    <button type="button" @click="append{{ __('Pax') }}(8)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">8</button>
                                    <button type="button" @click="append{{ __('Pax') }}(9)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">9</button>

                                    <button type="button" @click="append{{ __('Pax') }}(4)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">4</button>
                                    <button type="button" @click="append{{ __('Pax') }}(5)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">5</button>
                                    <button type="button" @click="append{{ __('Pax') }}(6)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">6</button>

                                    <button type="button" @click="append{{ __('Pax') }}(1)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">1</button>
                                    <button type="button" @click="append{{ __('Pax') }}(2)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">2</button>
                                    <button type="button" @click="append{{ __('Pax') }}(3)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">3</button>

                                    <button type="button" @click="clear{{ __('Pax') }}()"
                                        class="h-12 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-xs rounded-xl transition border border-rose-200/80 active:scale-95">{{ __('CLEAR') }}</button>
                                    <button type="button" @click="append{{ __('Pax') }}(0)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95">0</button>
                                    <button type="button"
                                        @click="paxCount = paxCount ? paxCount.toString().slice(0, -1) : ''; validate{{ __('Pax') }}();"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-base rounded-xl transition border border-slate-200/80 flex items-center justify-center active:scale-95">⌫</button>
                                </div>

                                <button type="submit"
                                    class="w-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold py-3.5 rounded-xl transition shadow-sm active:scale-98 flex items-center justify-center gap-1.5 cursor-pointer">
                                    <span>{{ __('Next') }}</span>
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                </button>
                            </div>
                        </form>
                    </template>

                    <template x-if="tableStatus === 'occupied'">
                        <div class="w-full max-w-[280px] mx-auto space-y-3 py-1">
                            <div class="bg-rose-50/80 border border-rose-200/90 rounded-2xl p-3 text-center">
                                <div class="inline-flex items-center justify-center gap-1.5 px-2.5 py-0.5 rounded-full bg-rose-100/80 text-rose-700 text-[11px] font-bold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                    <span>{{ __('Table is Occupied') }}</span>
                                </div>
                                <div class="mt-1 flex items-baseline justify-center gap-1.5">
                                    <span class="text-2xl font-black text-rose-950 tabular-nums" x-text="initialPax + additionalPax"></span>
                                    <span class="text-xs font-bold text-rose-700">{{ __('Pax Seated') }}</span>
                                </div>
                            </div>

                            <div x-show="paxUpdatedSuccess" x-transition.duration.200ms
                                class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-3 py-1.5 rounded-xl text-xs font-semibold text-center flex items-center justify-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                </svg>
                                <span x-text="paxSuccessMsg || '{{ __('Pax updated successfully!') }}'"></span>
                            </div>

                            <div class="bg-slate-50 border-2 border-slate-200/80 rounded-2xl p-2.5 space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 leading-tight">{{ __('Add More Person') }}</span>
                                </div>

                                <div class="flex items-center justify-between bg-white border border-slate-200 rounded-xl p-1 shadow-soft-xs">
                                    <button type="button" @click="if(additionalPax > 0) { additionalPax--; isEditingAdditionalPax = true; }"
                                        class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-base flex items-center justify-center active:scale-90 transition shrink-0 cursor-pointer">-</button>

                                    <div class="text-center flex-1 px-2">
                                        <input type="number" min="0" x-model.number="additionalPax"
                                            @input="isEditingAdditionalPax = true"
                                            @focus="isEditingAdditionalPax = true"
                                            class="w-full text-xl font-black border-none focus:ring-0 p-0 text-slate-900 bg-transparent text-center tabular-nums leading-tight">
                                    </div>

                                    <button type="button" @click="additionalPax++; isEditingAdditionalPax = true"
                                        class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-base flex items-center justify-center active:scale-90 transition shrink-0 cursor-pointer">+</button>
                                </div>

                                <button type="button" @click="saveAdditionalPax()"
                                    class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-2.5 px-3 rounded-xl transition shadow-xs active:scale-95 flex items-center justify-center cursor-pointer">
                                    <template x-if="additionalPax > 0">
                                        <span>+{{ __('Add') }} <strong x-text="additionalPax"></strong> {{ __('Pax') }} (<span x-text="initialPax + additionalPax"></span> {{ __('Pax Total') }})</span>
                                    </template>
                                    <template x-if="!additionalPax || additionalPax <= 0">
                                        <span>{{ __('Update Pax') }} (<span x-text="initialPax"></span> {{ __('Pax Total') }})</span>
                                    </template>
                                </button>
                            </div>

                            <!-- Action Buttons side-by-side to prevent misclicks -->
                            <div class="grid grid-cols-2 gap-2 pt-0.5">
                                <!-- Cancellation Button (Void Table without record) -->
                                <form :action="'/tables/' + selectedTableId + '/cancel'" method="POST" class="m-0 p-0">
                                    @csrf
                                    <button type="submit"
                                        class="w-full h-11 bg-white hover:bg-rose-50 text-rose-700 hover:text-rose-800 text-xs font-bold px-2 rounded-xl transition border border-rose-200 shadow-soft-2xs active:scale-95 flex items-center justify-center gap-1.5 cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                        <span class="truncate">{{ __('Cancellation') }}</span>
                                    </button>
                                </form>

                                <!-- Complete Session Button -->
                                <form :action="'/tables/' + selectedTableId + '/finish'" method="POST" class="m-0 p-0">
                                    @csrf
                                    <button type="submit"
                                        class="w-full h-11 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-2 rounded-xl transition shadow-soft-xs active:scale-95 flex items-center justify-center gap-1.5 cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <span class="truncate">{{ __('Checkout') }}</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </template>
                </div>
                @endif

                @if (Auth::user()->hasPermission('dash_profiling'))
                <!-- TAB: PROFILING -->
                <div x-show="activeModalTab === 'profiling'" class="space-y-4">
                    <!-- Case 1: Table is Available (Completing seating flow right after Keypad) -->
                    <template x-if="tableStatus === 'available'">
                        <div class="space-y-3.5">
                            <!-- Header Summary Card -->
                            <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-3.5 flex items-center justify-between">
                                <div>
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Customer Group') }}</span>
                                    <h4 class="text-xs font-bold text-slate-900 mt-0.5">
                                        {{ __('Table') }} <span x-text="tableNumber || '—'"></span> ·
                                        <span :class="(parseInt(paxCount) > 0 && parseInt(paxCount) <= parseInt(tableCapacity || 999)) ? 'text-slate-900' : 'text-rose-500'"
                                            class="font-extrabold"
                                            x-text="parseInt(paxCount) > 0 ? parseInt(paxCount) : 0"></span>
                                        {{ __('Guests') }}
                                    </h4>
                                </div>
                                <button type="button" @click="activeModalTab = 'seating'"
                                    class="inline-flex items-center text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-white hover:bg-slate-100 border border-slate-200 px-2.5 py-1.5 rounded-lg transition shadow-2xs cursor-pointer">
                                    <span>{{ __('Edit Pax') }}</span>
                                </button>
                            </div>

                            <div class="text-center space-y-0.5">
                                <h4 class="text-sm font-extrabold text-slate-900">{{ __('Select Customer Category') }}</h4>
                                <p class="text-[11px] text-slate-500 font-medium">{{ __('Choose category for target market analytics') }}</p>
                            </div>

                            <!-- 4 Categories Grid (Clean & Minimal) -->
                            <div class="grid grid-cols-2 gap-2.5 pt-1">
                                <!-- 1. Pekerja -->
                                <button type="button" @click="selectedCustomerProfile = 'Pekerja'"
                                    :class="selectedCustomerProfile === 'Pekerja' ? 'bg-blue-50 border-blue-500 ring-2 ring-blue-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                                    class="p-3.5 rounded-xl border text-left transition-all duration-150 flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <div class="text-xs font-bold text-slate-900 leading-tight">{{ __('Pekerja') }}</div>
                                    <div class="text-[10px] text-slate-500 font-medium">{{ __('Business / Professional') }}</div>
                                </button>

                                <!-- 2. Mahasiswa -->
                                <button type="button" @click="selectedCustomerProfile = 'Mahasiswa'"
                                    :class="selectedCustomerProfile === 'Mahasiswa' ? 'bg-purple-50 border-purple-500 ring-2 ring-purple-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                                    class="p-3.5 rounded-xl border text-left transition-all duration-150 flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <div class="text-xs font-bold text-slate-900 leading-tight">{{ __('Mahasiswa') }}</div>
                                    <div class="text-[10px] text-slate-500 font-medium">{{ __('University Student') }}</div>
                                </button>

                                <!-- 3. Siswa -->
                                <button type="button" @click="selectedCustomerProfile = 'Siswa'"
                                    :class="selectedCustomerProfile === 'Siswa' ? 'bg-emerald-50 border-emerald-500 ring-2 ring-emerald-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                                    class="p-3.5 rounded-xl border text-left transition-all duration-150 flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <div class="text-xs font-bold text-slate-900 leading-tight">{{ __('Siswa') }}</div>
                                    <div class="text-[10px] text-slate-500 font-medium">{{ __('School / Student') }}</div>
                                </button>

                                <!-- 4. Keluarga -->
                                <button type="button" @click="selectedCustomerProfile = 'Keluarga'"
                                    :class="selectedCustomerProfile === 'Keluarga' ? 'bg-amber-50 border-amber-500 ring-2 ring-amber-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                                    class="p-3.5 rounded-xl border text-left transition-all duration-150 flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <div class="text-xs font-bold text-slate-900 leading-tight">{{ __('Keluarga') }}</div>
                                    <div class="text-[10px] text-slate-500 font-medium">{{ __('Family') }}</div>
                                </button>
                            </div>

                            <!-- Confirm Button (Disabled when pax is 0 or exceeds table capacity) -->
                            <button type="button"
                                @click="confirmAndSeatTable(selectedCustomerProfile)"
                                :disabled="!(parseInt(paxCount) > 0) || parseInt(paxCount) > parseInt(tableCapacity || 999)"
                                :class="(parseInt(paxCount) > 0 && parseInt(paxCount) <= parseInt(tableCapacity || 999))
                                    ? 'bg-slate-900 hover:bg-slate-800 text-white shadow-md cursor-pointer active:scale-98'
                                    : 'bg-slate-200 text-slate-400 cursor-not-allowed shadow-none'"
                                class="w-full font-bold text-xs py-3.5 px-4 rounded-xl transition flex items-center justify-center mt-2">
                                <span>{{ __('Confirm') }}</span>
                            </button>
                        </div>
                    </template>

                    <!-- Case 2: Table is already Occupied (Can view and update profile) -->
                    <template x-if="tableStatus === 'occupied'">
                        <div class="space-y-3.5">
                            <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-3.5 flex items-center justify-between">
                                <div>
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Current Profile') }}</span>
                                    <div class="flex items-center gap-1.5 mt-0.5">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-extrabold bg-slate-900 text-white" x-text="currentCustomerProfile || '{{ __('Uncategorized') }}'"></span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Dining Duration') }}</span>
                                    <span class="text-xs font-bold text-rose-600 tabular-nums" x-text="getTableElapsedTime(selectedTableId, '')"></span>
                                </div>
                            </div>

                            <template x-if="profileSuccessMsg">
                                <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-3 py-1.5 rounded-xl text-xs font-semibold text-center">
                                    <span x-text="profileSuccessMsg"></span>
                                </div>
                            </template>

                            <div class="text-center space-y-0.5">
                                <h4 class="text-xs font-bold text-slate-800">{{ __('Change Profile Category') }}</h4>
                                <p class="text-[11px] text-slate-500 font-medium">{{ __('Update category for this ongoing dining session') }}</p>
                            </div>

                            <!-- 4 Categories Grid -->
                            <div class="grid grid-cols-2 gap-2.5 pt-1">
                                <button type="button" @click="saveTableProfile('Pekerja')"
                                    :class="currentCustomerProfile === 'Pekerja' ? 'bg-blue-50 border-blue-500 ring-2 ring-blue-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:bg-slate-50'"
                                    class="p-3.5 rounded-xl border text-left transition-all flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <span class="text-xs font-bold text-slate-900">{{ __('Pekerja') }}</span>
                                    <span class="text-[10px] text-slate-500 font-medium">{{ __('Business / Professional') }}</span>
                                </button>
                                <button type="button" @click="saveTableProfile('Mahasiswa')"
                                    :class="currentCustomerProfile === 'Mahasiswa' ? 'bg-purple-50 border-purple-500 ring-2 ring-purple-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:bg-slate-50'"
                                    class="p-3.5 rounded-xl border text-left transition-all flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <span class="text-xs font-bold text-slate-900">{{ __('Mahasiswa') }}</span>
                                    <span class="text-[10px] text-slate-500 font-medium">{{ __('University Student') }}</span>
                                </button>
                                <button type="button" @click="saveTableProfile('Siswa')"
                                    :class="currentCustomerProfile === 'Siswa' ? 'bg-emerald-50 border-emerald-500 ring-2 ring-emerald-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:bg-slate-50'"
                                    class="p-3.5 rounded-xl border text-left transition-all flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <span class="text-xs font-bold text-slate-900">{{ __('Siswa') }}</span>
                                    <span class="text-[10px] text-slate-500 font-medium">{{ __('School / Student') }}</span>
                                </button>
                                <button type="button" @click="saveTableProfile('Keluarga')"
                                    :class="currentCustomerProfile === 'Keluarga' ? 'bg-amber-50 border-amber-500 ring-2 ring-amber-500/20 shadow-soft-xs' : 'bg-white border-slate-200 hover:bg-slate-50'"
                                    class="p-3.5 rounded-xl border text-left transition-all flex flex-col justify-center gap-0.5 cursor-pointer active:scale-98">
                                    <span class="text-xs font-bold text-slate-900">{{ __('Keluarga') }}</span>
                                    <span class="text-[10px] text-slate-500 font-medium">{{ __('Family') }}</span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
                @endif

                @if (Auth::user()->hasPermission('dash_waitlist'))
                <!-- TAB 2: WAITLIST -->
                <div x-show="activeModalTab === 'waitlist'" class="space-y-3 pt-1">
                    <div class="text-[11px] font-semibold text-slate-500 mb-2">{{ __('Waitlist') }} Customers ({{ __('Pax') }} &le; <span x-text="tableCapacity"></span>)</div>
                    <div class="space-y-2 max-h-[350px] overflow-y-auto pr-1 touch-scroll">
                        @forelse ($waitlist as $w)
                            <div x-show="{{ $w->pax }} <= parseInt(tableCapacity || 99)" class="bg-slate-50 border border-slate-200 p-3 rounded-xl flex justify-between items-center">
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">{{ $w->customer_name ?: 'Walk-in' }}</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">{{ $w->phone ?: 'No Phone' }} &bull; {{ \Carbon\Carbon::parse($w->created_at)->diffForHumans() }}</div>
                                </div>
                                <div class="bg-indigo-100 text-indigo-700 px-2 py-1 rounded-md font-bold text-[10px]">
                                    {{ $w->pax }} {{ __('Pax') }}
                                </div>
                            </div>
                        @empty
                            <div class="text-xs font-semibold text-slate-400 text-center py-6 border-2 border-dashed border-slate-100 rounded-xl">{{ __('No waitlist customers.') }}</div>
                        @endforelse
                    </div>
                </div>
                @endif

                <!-- TAB 3: EDIT TABLE SPECS -->
                @if (Auth::user()->hasPermission('dash_edit_table'))
                    <div x-show="activeModalTab === 'settings'" class="space-y-3.5 pt-1">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">{{ __('Table Number') }}</label>
                                <input type="text" x-model="tableNumber" placeholder="{{ __('e.g. T-01') }}"
                                    class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Capacity
                                    ({{ __('Pax') }})</label>
                                <input type="number" min="1" x-model="tableCapacity" placeholder="e.g. 4"
                                    class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div
                                class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-300">
                                <span class="text-[11px] font-semibold text-slate-600">{{ __('Width:') }}</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="tableWidth = Math.max(1, tableWidth - 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">-</button>
                                    <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                        x-text="tableWidth"></span>
                                    <button type="button" @click="tableWidth = Math.min(getMaxTableWidth(), tableWidth + 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">+</button>
                                </div>
                            </div>
                            <div
                                class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-300">
                                <span class="text-[11px] font-semibold text-slate-600">{{ __('Height:') }}</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="tableHeight = Math.max(1, tableHeight - 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">-</button>
                                    <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                        x-text="tableHeight"></span>
                                    <button type="button" @click="tableHeight = Math.min(getMaxTableHeight(), tableHeight + 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">+</button>
                                </div>
                            </div>
                        </div>

                        <button
                            @click="
                        fetch('/tables/' + selectedTableId + '/coordinates', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({ table_number: tableNumber, capacity: tableCapacity, width: tableWidth, height: tableHeight })
                        }).then(res => { if(res.ok) window.location.reload(); });
                    "
                            class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-3 rounded-xl transition shadow-sm active:scale-98">
                            {{ __('Save Table Specifications') }}
                        </button>

                        <div class="pt-2 border-t border-slate-100">
                            <form :action="'/tables/' + selectedTableId" method="POST"
                                onsubmit="return confirm('WARNING: Are you sure you want to completely delete this table from the system?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="w-full bg-white hover:bg-rose-50 text-rose-600 text-xs font-bold py-2.5 rounded-xl transition border border-rose-200">
                                    {{ __('Delete Table Permanently') }}
                                </button>
                            </form>
                        </div>
                    </div>
                @endif

            </div>
        </div>

        <!-- INVENTORY CARD MODAL: Edit / Delete directly from Inventory Tray -->
        @if (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin()))
            <div x-show="inventoryModalOpen" x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:px-4"
                x-cloak>

                <div class="bg-white rounded-t-3xl sm:rounded-2xl w-full max-w-sm p-5 sm:p-6 shadow-soft-xl border border-slate-100 space-y-4 safe-pb"
                    @click.away="inventoryModalOpen = false" x-data="{ invWidth: 2, invHeight: 2, invNumber: '', invCapacity: '' }" x-init="$watch('selectedInventoryTable', t => {
                        if (t) {
                            invNumber = t.table_number || '';
                            invCapacity = t.capacity || '';
                            invWidth = t.width;
                            invHeight = t.height;
                        }
                    })">

                    <div class="w-10 h-1 bg-slate-300 rounded-full mx-auto sm:hidden mb-1"></div>

                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">{{ __('Edit Inventory Table') }}</h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ __('Edit table specs or delete directly from inventory.') }}</p>
                        </div>
                        <button @click="inventoryModalOpen = false"
                            class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center font-bold text-xs transition">✕</button>
                    </div>

                    <template x-if="selectedInventoryTable">
                        <div class="space-y-3.5">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Table Name /
                                        No.</label>
                                    <input type="text" x-model="invNumber" placeholder="{{ __('e.g. T-01') }}"
                                        class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Capacity
                                        ({{ __('Pax') }})</label>
                                    <input type="number" min="1" x-model="invCapacity" placeholder="e.g. 4"
                                        class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div
                                    class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-300">
                                    <span class="text-[11px] font-semibold text-slate-600">{{ __('Width:') }}</span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="invWidth = Math.max(1, invWidth - 1)"
                                            class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center border border-slate-200">-</button>
                                        <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                            x-text="invWidth"></span>
                                        <button type="button" @click="invWidth = Math.min(10, invWidth + 1)"
                                            class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center border border-slate-200">+</button>
                                    </div>
                                </div>
                                <div
                                    class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-300">
                                    <span class="text-[11px] font-semibold text-slate-600">{{ __('Height:') }}</span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="invHeight = Math.max(1, invHeight - 1)"
                                            class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center border border-slate-200">-</button>
                                        <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                            x-text="invHeight"></span>
                                        <button type="button" @click="invHeight = Math.min(10, invHeight + 1)"
                                            class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center border border-slate-200">+</button>
                                    </div>
                                </div>
                            </div>

                            <button
                                @click="
                            fetch('/tables/' + selectedInventoryTable.id + '/coordinates', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                body: JSON.stringify({ table_number: invNumber, capacity: invCapacity, width: invWidth, height: invHeight, grid_x: 0, grid_y: 0 })
                            }).then(res => { if(res.ok) { inventoryModalOpen = false; window.location.reload(); } });
                        "
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-3 rounded-xl transition shadow-sm">
                                {{ __('Save Changes') }}
                            </button>

                            <div class="pt-1 border-t border-slate-100">
                                <form :action="'/tables/' + selectedInventoryTable.id" method="POST"
                                    onsubmit="return confirm('Delete this table from inventory permanently?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="w-full bg-white hover:bg-rose-50 text-rose-600 text-xs font-bold py-2.5 rounded-xl border border-rose-200 transition">
                                        {{ __('Delete Table Permanently') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- (Grid Size Modal is now unified inside Canvas Settings Modal below) -->

            <!-- ADMIN POP-UP: CREATE NEW TABLE -->
            <div x-show="settingsModalOpen" x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:px-4"
                x-cloak>
                <div class="bg-white rounded-t-3xl sm:rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-soft-xl border border-slate-100 space-y-4 safe-pb"
                    @click.away="settingsModalOpen = false">

                    <div class="w-10 h-1 bg-slate-300 rounded-full mx-auto sm:hidden mb-1"></div>

                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 class="text-sm sm:text-base font-bold text-slate-900">{{{ __('Create New Table') }}}</h3>
                            <p class="text-[11px] text-slate-500">Define table specifications and dimensions.</p>
                        </div>
                        <button @click="settingsModalOpen = false"
                            class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition">✕</button>
                    </div>

                    @if ($errors->has('table_number'))
                        <div
                            class="bg-rose-50 border border-rose-200 text-rose-700 p-3 rounded-xl text-xs font-semibold flex items-start gap-2">
                            <svg class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                </path>
                            </svg>
                            <span>{{ $errors->first('table_number') }}</span>
                        </div>
                    @endif

                    <form action="/tables/custom" method="POST" class="space-y-3.5 pt-1" x-data="{ newWidth: 2, newHeight: 2 }">
                        @csrf
                        @if (isset($selectedOutletId))
                            <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        @endif
                        @if (isset($activeFloor))
                            <input type="hidden" name="floor_id" value="{{ $activeFloor->id }}">
                        @endif
                        <input type="hidden" name="grid_x" value="0">
                        <input type="hidden" name="grid_y" value="0">
                        <input type="hidden" name="width" x-model="newWidth">
                        <input type="hidden" name="height" x-model="newHeight">

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">{{ __('Table Number') }}
                                    (Opt.)</label>
                                <input type="text" name="table_number" value="{{ old('table_number') }}"
                                    placeholder="{{ __('e.g. T-01') }}"
                                    class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Capacity
                                    ({{ __('Pax') }})</label>
                                <input type="number" name="capacity" min="1" value="{{ old('capacity') }}"
                                    placeholder="e.g. 4"
                                    class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Geometry Shape</label>
                            <select name="shape"
                                class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-700">
                                <option value="square">Square / Rectangle</option>
                                <option value="circle">Round / Circle</option>
                                <option value="triangle">Corner / Triangle</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div
                                class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-300">
                                <span class="text-[11px] font-semibold text-slate-600">{{ __('Width:') }}</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="newWidth = Math.max(1, newWidth - 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">-</button>
                                    <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                        x-text="newWidth"></span>
                                    <button type="button" @click="newWidth = Math.min(10, newWidth + 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">+</button>
                                </div>
                            </div>
                            <div
                                class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-300">
                                <span class="text-[11px] font-semibold text-slate-600">{{ __('Height:') }}</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="newHeight = Math.max(1, newHeight - 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">-</button>
                                    <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                        x-text="newHeight"></span>
                                    <button type="button" @click="newHeight = Math.min(10, newHeight + 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200">+</button>
                                </div>
                            </div>
                        </div>

                        <button type="submit"
                            class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-3 rounded-xl transition shadow-sm mt-2 active:scale-98">
                            {{ __('Confirm & Add to Inventory') }}
                        </button>
                    </form>
                </div>
            </div>
        @endif
<!-- Section Template Modal -->
    <div x-show="sectionModalOpen" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:px-4" x-cloak>
            <div class="bg-white rounded-t-3xl sm:rounded-2xl max-w-md w-full shadow-soft-xl border border-slate-100 safe-pb overflow-hidden"
                @click.away="sectionModalOpen = false">
                <div class="p-5 sm:p-6 bg-white space-y-4 relative">
                    
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 class="text-sm sm:text-base font-bold text-slate-900" x-text="editSecTemplateIdx >= 0 ? 'Edit Section Template' : (editPlacedSecIdx >= 0 ? 'Edit Placed Section' : '{{ __('Create New Section') }}')"></h3>
                            <p class="text-[11px] text-slate-500">Configure layout section properties.</p>
                        </div>
                        <button type="button" @click="sectionModalOpen = false" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition">✕</button>
                    </div>
                    
                    <div class="space-y-4 pt-1">
                        <!-- Section Name (Optional) -->
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-xs font-bold text-slate-800">{{ __('Section Name') }}</label>
                                <span class="text-[10px] font-bold text-slate-400 bg-slate-100 px-2 py-0.5 rounded-full">{{ __('Optional') }}</span>
                            </div>
                            <input type="text" x-model="newSecName" class="w-full text-xs p-2.5 bg-slate-50 hover:bg-slate-100/60 focus:bg-white border border-slate-300 focus:border-slate-800 rounded-xl font-bold text-slate-900 outline-none transition" placeholder="e.g. VIP, Outdoor, Bar Area... (Optional)">
                        </div>

                        <!-- Section Color Visual Picker -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-xs font-bold text-slate-800">{{ __('Section Color') }}</label>
                                <div class="flex items-center gap-1.5 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0 shadow-xs" :style="{ backgroundColor: getSectionHex(newSecColor) }"></span>
                                    <span class="text-[11px] font-bold text-slate-800" x-text="sectionColors.find(c => c.id === newSecColor)?.name || newSecColor"></span>
                                </div>
                            </div>
                            
                            <!-- Color Swatches Grid (6 cols x 2 rows) -->
                            <div class="grid grid-cols-6 gap-2 p-2.5 bg-slate-50/80 rounded-xl border border-slate-200">
                                <template x-for="c in sectionColors" :key="c.id">
                                    <button type="button"
                                        @click="newSecColor = c.id"
                                        :title="c.name"
                                        class="h-8 rounded-lg transition-all transform active:scale-90 flex items-center justify-center relative shadow-xs"
                                        :style="{ backgroundColor: c.hex }"
                                        :class="newSecColor === c.id ? 'ring-2 ring-offset-2 ring-slate-900 scale-105 z-10' : 'hover:scale-105 opacity-80 hover:opacity-100'">
                                        <svg x-show="newSecColor === c.id" class="w-4 h-4" :class="['yellow', 'amber', 'lime'].includes(c.id) ? 'text-slate-900' : 'text-white drop-shadow-md'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Live Visual Preview -->
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Live Preview') }}</span>
                                <span class="text-[10px] font-bold text-slate-500" x-text="newSecW + ' × ' + newSecH + ' Grid Units'"></span>
                            </div>
                            <div class="h-16 rounded-xl border-2 border-dashed flex flex-col items-center justify-center transition-all p-2 relative overflow-hidden"
                                 :style="{
                                     backgroundColor: getSectionHex(newSecColor) + '26',
                                     borderColor: getSectionHex(newSecColor) + 'cc'
                                 }">
                                <div class="flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full" :style="{ backgroundColor: getSectionHex(newSecColor) }"></span>
                                    <span class="text-xs font-bold text-slate-800 tracking-wide" x-text="newSecName ? newSecName : '— (Untitled Section)'"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Width & Height Adjusters -->
                        <div class="grid grid-cols-2 gap-3">
                            <div class="flex items-center justify-between bg-slate-50 px-3 py-2.5 rounded-xl border border-slate-300">
                                <span class="text-[11px] font-bold text-slate-700">{{ __('Width:') }}</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="newSecW = Math.max(1, parseInt(newSecW) - 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs">-</button>
                                    <span class="text-xs font-extrabold text-slate-900 w-5 text-center tabular-nums" x-text="newSecW"></span>
                                    <button type="button" @click="newSecW = Math.min(getMaxSectionWidth(), parseInt(newSecW) + 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs">+</button>
                                </div>
                            </div>
                            <div class="flex items-center justify-between bg-slate-50 px-3 py-2.5 rounded-xl border border-slate-300">
                                <span class="text-[11px] font-bold text-slate-700">{{ __('Height:') }}</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="newSecH = Math.max(1, parseInt(newSecH) - 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs">-</button>
                                    <span class="text-xs font-extrabold text-slate-900 w-5 text-center tabular-nums" x-text="newSecH"></span>
                                    <button type="button" @click="newSecH = Math.min(getMaxSectionHeight(), parseInt(newSecH) + 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs">+</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="pt-4 border-t border-slate-100 space-y-2 mt-4">
                        <button type="button" @click="saveSection()" class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-3 rounded-xl shadow-md transition active:scale-98">Save</button>
                        <button type="button" x-show="editSecTemplateIdx >= 0 || editPlacedSecIdx >= 0" @click="deleteSection()" class="w-full bg-white hover:bg-rose-50 text-rose-600 text-xs font-bold py-2.5 rounded-xl transition border border-rose-200">Delete Section Permanently</button>
                        <button type="button" x-show="editSecTemplateIdx < 0 && editPlacedSecIdx < 0" @click="sectionModalOpen = false" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold py-2.5 rounded-xl transition border border-slate-200">{{ __('Cancel') }}</button>
                    </div>
                </div>
            </div>
        </div>

    @if (auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin()))
    <!-- ADMIN POP-UP: UNIFIED CANVAS & FLOOR SETTINGS (LEFT: MANAGE FLOORS, RIGHT: CANVAS DIMENSIONS) -->
    <div x-show="canvasSettingsModalOpen" x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:px-4"
        x-cloak>
        <div class="bg-white rounded-t-3xl sm:rounded-2xl max-w-4xl w-full max-h-[92vh] shadow-soft-xl border border-slate-100 safe-pb flex flex-col overflow-hidden"
            @click.away="canvasSettingsModalOpen = false">

            <!-- Header -->
            <div class="p-5 sm:p-6 pb-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        <span>{{ __('Canvas & Floor Settings') }}</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ __('Configure floors and adjust canvas grid dimensions in one screen.') }}
                    </p>
                </div>
                <button type="button" @click="canvasSettingsModalOpen = false" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition">✕</button>
            </div>

            @if ($errors->has('floor_error'))
                <div class="mx-5 sm:mx-6 mt-4 bg-rose-50 border border-rose-200 text-rose-700 p-3 rounded-xl text-xs font-semibold flex items-start gap-2">
                    <svg class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    <span>{{ $errors->first('floor_error') }}</span>
                </div>
            @endif

            <!-- Modal Body: Two-Column Responsive Grid (Left: Manage Floors, Right: Canvas Dimensions) -->
            <div class="p-5 sm:p-6 overflow-y-auto max-h-[calc(92vh-100px)]">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">

                    <!-- LEFT COLUMN: MANAGE FLOORS (7 cols) -->
                    <div class="md:col-span-7 space-y-6">

                        <!-- List of Existing Floors -->
                        <div class="space-y-3">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center justify-between">
                                <span>{{ __('Existing Floors') }} ({{ count($floors ?? []) }})</span>
                            </h4>

                            <div class="space-y-2.5 max-h-[260px] overflow-y-auto pr-1">
                                @foreach ($floors ?? [] as $fl)
                                    <div class="p-3 rounded-xl border {{ ($activeFloor && $activeFloor->id == $fl->id) ? 'border-slate-300 bg-slate-50' : 'border-slate-200 bg-white hover:border-slate-300' }} transition">
                                        <div class="flex items-center justify-between gap-3">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <div class="w-7 h-7 rounded-lg {{ ($activeFloor && $activeFloor->id == $fl->id) ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' }} flex items-center justify-center font-bold text-xs shrink-0">
                                                    {{ $fl->floor_number }}
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2">
                                                        <p class="text-xs font-bold text-slate-900 truncate">{{ $fl->display_name }}</p>
                                                        @if ($activeFloor && $activeFloor->id == $fl->id)
                                                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-md bg-slate-900 text-white uppercase tracking-wider">{{ __('Active') }}</span>
                                                        @endif
                                                    </div>
                                                    <p class="text-[10px] text-slate-500 font-medium">
                                                        {{ $fl->grid_width > 0 && $fl->grid_height > 0 ? $fl->grid_width . '×' . $fl->grid_height : __('Uninitialized') }} · {{ $fl->tables()->where('grid_x', '>', 0)->count() }} {{ __('placed tables') }}
                                                    </p>
                                                </div>
                                            </div>

                                            <div class="flex items-center gap-1 shrink-0">
                                                @if (!($activeFloor && $activeFloor->id == $fl->id))
                                                    <a href="{{ request()->fullUrlWithQuery(['floor_id' => $fl->id]) }}"
                                                        class="px-2 py-1 text-[11px] font-bold text-slate-700 hover:text-slate-900 hover:bg-slate-100 rounded-lg transition border border-slate-200">
                                                        {{ __('Switch') }}
                                                    </a>
                                                @endif

                                                <!-- Edit floor button -->
                                                <button type="button"
                                                    @click="editingFloorId = (editingFloorId === {{ $fl->id }} ? null : {{ $fl->id }}); editFloorName = '{{ addslashes($fl->display_name) }}'; editFloorNumber = {{ $fl->floor_number }}; editFloorWidth = {{ $fl->grid_width }}; editFloorHeight = {{ $fl->grid_height }};"
                                                    class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition"
                                                    title="{{ __('Edit Floor') }}">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                                </button>

                                                <!-- Delete floor button -->
                                                @if (count($floors ?? []) > 1)
                                                    <form method="POST" action="/floors/{{ $fl->id }}"
                                                        onsubmit="return confirm('{{ __('Are you sure you want to delete this floor? All placed tables on this floor will safely return to unplaced inventory.') }}');"
                                                        class="inline m-0">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                            class="p-1.5 text-rose-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition"
                                                            title="{{ __('Delete Floor') }}">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>

                                        <!-- Inline Edit Form -->
                                        <div x-show="editingFloorId === {{ $fl->id }}" x-cloak class="mt-2.5 pt-2.5 border-t border-slate-200">
                                            <form method="POST" action="/floors/{{ $fl->id }}" class="space-y-2.5">
                                                @csrf
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">{{ __('Floor Name') }}</label>
                                                        <input type="text" name="name" x-model="editFloorName" required
                                                            class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-slate-900">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">{{ __('Floor Number') }}</label>
                                                        <input type="number" name="floor_number" x-model="editFloorNumber" required
                                                            class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-slate-900">
                                                    </div>
                                                </div>
                                                <div class="flex items-center justify-end gap-2 pt-1">
                                                    <button type="button" @click="editingFloorId = null" class="px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-lg transition">{{ __('Cancel') }}</button>
                                                    <button type="submit" class="px-3 py-1 text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 rounded-lg transition shadow-sm">{{ __('Save Changes') }}</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <!-- Add New Floor Section -->
                        <div class="border-t border-slate-200 pt-4">
                            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5">
                                <span>{{ __('Add New Floor') }}</span>
                            </h4>

                            <form method="POST" action="/floors" class="space-y-2.5 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                                @csrf
                                @if (isset($selectedOutletId))
                                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                @endif

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Floor Name') }}</label>
                                        <input type="text" name="name" required placeholder="{{ __('e.g. Floor 2') }}"
                                            class="w-full text-xs p-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-slate-900 shadow-sm">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Floor Number') }}</label>
                                        <input type="number" name="floor_number" value="{{ (count($floors ?? []) + 1) }}" required
                                            class="w-full text-xs p-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-slate-900 shadow-sm">
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Width (Columns)') }}</label>
                                        <input type="number" name="grid_width" value="0" min="0" max="50" required
                                            class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 text-center">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Height (Rows)') }}</label>
                                        <input type="number" name="grid_height" value="0" min="0" max="50" required
                                            class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 text-center">
                                    </div>
                                </div>

                                <button type="submit"
                                    class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-2.5 rounded-xl shadow-md transition active:scale-98 flex items-center justify-center gap-1.5 mt-1">
                                    <span>{{ __('Create Floor') }}</span>
                                </button>
                            </form>
                        </div>

                    </div>

                    <!-- RIGHT COLUMN: CANVAS DIMENSIONS (5 cols) -->
                    <div class="md:col-span-5 bg-slate-50 p-4 sm:p-5 rounded-2xl border border-slate-200 space-y-4">
                        <div>
                            <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z"></path>
                                </svg>
                                <span>{{ __('Canvas Size') }}</span>
                            </h4>
                            <p class="text-[11px] text-slate-500 mt-1">
                                @if(isset($activeFloor))
                                    {{ __('Configure grid width and height for active') }} <span class="font-bold text-slate-800">{{ $activeFloor->display_name }}</span>.
                                @else
                                    {{ __('Configure floor width and height grid units.') }}
                                @endif
                            </p>
                        </div>

                        <form method="POST" action="/settings/grid-size" @submit="validateGridSize($event)" class="space-y-4">
                            @csrf
                            <input type="hidden" name="grid_sections" :value="JSON.stringify(gridSections)">
                            <input type="hidden" name="section_templates" :value="JSON.stringify(sectionTemplates)">
                            @if(isset($selectedOutletId)) <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}"> @endif
                            @if(isset($activeFloor)) <input type="hidden" name="floor_id" value="{{ $activeFloor->id }}"> @endif

                            <template x-if="gridSizeError">
                                <div class="bg-rose-50 border border-rose-200 text-rose-700 p-2.5 rounded-xl text-xs font-semibold flex items-start gap-2">
                                    <svg class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                    <span x-text="gridSizeError"></span>
                                </div>
                            </template>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">{{ __('Width (Columns)') }}</label>
                                    <input type="number" name="grid_width" min="0" max="50" x-model="newGridWidth" required
                                        class="w-full text-sm p-2.5 bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-slate-900 font-bold text-center">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">{{ __('Height (Rows)') }}</label>
                                    <input type="number" name="grid_height" min="0" max="50" x-model="newGridHeight" required
                                        class="w-full text-sm p-2.5 bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-slate-900 font-bold text-center">
                                </div>
                            </div>

                            <div class="bg-white p-3 rounded-xl border border-slate-200 text-[11px] text-slate-500 space-y-1">
                                <p class="font-semibold text-slate-700">{{ __('Current Dimensions:') }}</p>
                                <p class="font-bold text-slate-900 tabular-nums">
                                    @if ($gridWidth > 0 && $gridHeight > 0)
                                        {{ $gridWidth }} × {{ $gridHeight }} ({{ $gridWidth * $gridHeight }} {{ __('cells') }})
                                    @else
                                        <span class="text-amber-600 font-semibold">{{ __('Uninitialized (0 × 0)') }}</span>
                                    @endif
                                </p>
                                <p class="text-[10px] text-slate-400">
                                    {{ __('Set to 0 to uninitialize map. Must be large enough to contain placed tables.') }}
                                </p>
                            </div>

                            <button type="submit"
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-3 rounded-xl shadow-md transition active:scale-98">
                                {{ __('Apply Dimensions') }}
                            </button>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
    @endif

    </div>
</x-app-layout>
