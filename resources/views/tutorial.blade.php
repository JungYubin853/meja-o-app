<x-app-layout title="Meja-O | Tutorial & Guidelines">
    @php
        $canAdminGuide = Auth::user()->hasPermission('tut_admin_guide');
        $canStaffGuide = Auth::user()->hasPermission('tut_staff_guide');
        
        $defaultTab = 'staff';
        if ($canAdminGuide && $canStaffGuide) {
            $defaultTab = (Auth::user()->isAdmin() || Auth::user()->isSuperAdmin()) ? 'admin' : 'staff';
        } elseif ($canAdminGuide) {
            $defaultTab = 'admin';
        } elseif ($canStaffGuide) {
            $defaultTab = 'staff';
        } else {
            $defaultTab = 'none';
        }

        $width = (int) ($gridWidth ?? 0);
        $height = (int) ($gridHeight ?? 0);

        // All tables for the simulation strictly start fresh as AVAILABLE (GREEN)
        $simTablesData = [];
        if (isset($placedTables)) {
            foreach ($placedTables as $t) {
                $simTablesData[$t->id] = [
                    'id'           => $t->id,
                    'table_number' => $t->table_number ?: 'T' . $t->id,
                    'capacity'     => (int) ($t->capacity ?: 4),
                    'status'       => 'available', // ALL TABLES START AVAILABLE
                    'shape'        => $t->shape ?: 'square',
                    'grid_x'       => (int) $t->grid_x,
                    'grid_y'       => (int) $t->grid_y,
                    'width'        => (int) ($t->width ?: 2),
                    'height'       => (int) ($t->height ?: 2),
                    'seated_time'  => null,
                    'pax'          => null,
                    'initial_pax'  => null,
                    'additional_pax' => 0,
                ];
            }
        }
    @endphp

    <script>
        (function() {
            function registerTutorialComponent() {
                Alpine.data('tutorialGuide', () => ({
                    userRole: '{{ Auth::user()->role }}',
                    selectedRole: '{{ $defaultTab }}',
                    canAdminGuide: {{ $canAdminGuide ? 'true' : 'false' }},
                    canStaffGuide: {{ $canStaffGuide ? 'true' : 'false' }},
                    staffStep: 1,
                    adminStep: 1,

                    // Interactive Simulation State
                    simulationMode: false,
                    simStep: 1, // 1: Pick green table, 2: Keypad input pax, 3: Active timer running, 4: Occupied modal, 5: Finished
                    simZoom: 1,
                    simTables: {},
                    initialTables: {!! json_encode($simTablesData) !!},
                    gridSections: {!! json_encode($gridSections ?? []) !!},
                    
                    // Modal state
                    simModalOpen: false,
                    selectedTableId: null,
                    tableNumber: '',
                    tableCapacity: 0,
                    tableStatus: 'available',
                    paxCount: '',
                    paxError: '',
                    occupiedPax: 1,
                    initialPax: 1,
                    additionalPax: 0,
                    paxUpdatedSuccess: false,
                    simNow: Date.now(),

                    init() {
                        this.resetSimulation();
                        setInterval(() => {
                            this.simNow = Date.now();
                        }, 1000);
                    },

                    toggleSimulation() {
                        this.simulationMode = !this.simulationMode;
                        if (this.simulationMode) {
                            this.$nextTick(() => {
                                const el = document.getElementById('sim-canvas-section');
                                if (el) {
                                    const navHeight = 90;
                                    const topPos = el.getBoundingClientRect().top + window.pageYOffset - navHeight;
                                    window.scrollTo({ top: Math.max(0, topPos), behavior: 'smooth' });
                                }
                            });
                        }
                    },

                    resetSimulation() {
                        this.simTables = JSON.parse(JSON.stringify(this.initialTables));
                        if (this.simTables[1]) {
                            this.simTables[1].status = 'available';
                            this.simTables[1].pax = null;
                            this.simTables[1].seated_time = null;
                            this.simTables[1].initial_pax = null;
                            this.simTables[1].additional_pax = 0;
                        }

                        this.simStep = 1;
                        this.bubbleMinimized = false;
                        this.simModalOpen = false;
                        this.selectedTableId = 1;
                        this.tableNumber = '01';
                        this.tableCapacity = 4;
                        this.tableStatus = 'available';
                        this.paxCount = '';
                        this.paxError = '';
                        this.occupiedPax = 1;
                        this.initialPax = 1;
                        this.additionalPax = 0;
                        this.paxUpdatedSuccess = false;
                    },

                    prevSimStep() {
                        if (this.simModalOpen) return;
                        if (this.simStep > 1) {
                            this.simStep--;
                        }
                    },

                    nextSimStep() {
                        if (this.simModalOpen) return;
                        if (this.simStep < 5) {
                            this.simStep++;
                        }
                    },

                    openSimTableModal(id) {
                        let t = this.simTables[id];
                        if (!t) return;
                        this.bubbleMinimized = false;
                        this.selectedTableId = id;
                        this.tableNumber = t.table_number || '—';
                        this.tableCapacity = t.capacity || 4;
                        this.tableStatus = t.status || 'available';
                        this.paxError = '';
                        this.paxUpdatedSuccess = false;

                        if (this.tableStatus === 'available') {
                            this.paxCount = '';
                            if (this.simStep === 1) this.simStep = 2;
                        } else {
                            this.occupiedPax = t.pax || 1;
                            this.initialPax = t.initial_pax || (t.pax || 1);
                            this.additionalPax = t.additional_pax || 0;
                            if (this.simStep === 3) this.simStep = 4;
                        }
                        this.simModalOpen = true;
                    },

                    // Keypad Controls (identical to dashboard.blade.php)
                    appendPax(num) {
                        let val = (this.paxCount || '').toString() + num;
                        let parsed = parseInt(val);
                        if (!isNaN(parsed)) {
                            this.paxCount = parsed;
                        }
                        this.paxError = '';
                    },
                    clearPax() {
                        this.paxCount = '';
                        this.paxError = '';
                    },
                    backspacePax() {
                        let str = this.paxCount ? this.paxCount.toString().slice(0, -1) : '';
                        this.paxCount = str ? parseInt(str) : '';
                        this.paxError = '';
                    },
                    decrementPax() {
                        let current = parseInt(this.paxCount) || 0;
                        this.paxCount = Math.max(1, current - 1);
                        this.paxError = '';
                    },
                    incrementPax() {
                        let current = parseInt(this.paxCount) || 0;
                        this.paxCount = current + 1;
                        this.paxError = '';
                    },

                    confirmSimSeat() {
                        if (!this.paxCount || parseInt(this.paxCount) < 1) {
                            this.paxError = '{{ __('Please enter valid number of guests') }}';
                            return;
                        }
                        if (parseInt(this.paxCount) > parseInt(this.tableCapacity)) {
                            this.paxError = '{{ __('Exceeds max capacity') }} (' + this.tableCapacity + ' {{ __('Pax') }})';
                            return;
                        }

                        let p = parseInt(this.paxCount);
                        this.simTables[this.selectedTableId].status = 'occupied';
                        this.simTables[this.selectedTableId].pax = p;
                        this.simTables[this.selectedTableId].initial_pax = p;
                        this.simTables[this.selectedTableId].additional_pax = 0;
                        this.simTables[this.selectedTableId].seated_time = new Date().toISOString();
                        
                        this.tableStatus = 'occupied';
                        this.occupiedPax = p;
                        this.initialPax = p;
                        this.additionalPax = 0;
                        this.simModalOpen = false;
                        this.simStep = 3;
                    },

                    saveAdditionalPax() {
                        let add = parseInt(this.additionalPax) || 0;
                        let total = this.initialPax + add;
                        this.occupiedPax = total;
                        this.simTables[this.selectedTableId].pax = total;
                        this.simTables[this.selectedTableId].additional_pax = add;
                        this.paxUpdatedSuccess = true;
                        setTimeout(() => { this.paxUpdatedSuccess = false; }, 2000);
                    },

                    simCancelSession() {
                        this.simTables[this.selectedTableId].status = 'available';
                        this.simTables[this.selectedTableId].pax = null;
                        this.simTables[this.selectedTableId].seated_time = null;
                        this.simTables[this.selectedTableId].initial_pax = null;
                        this.simTables[this.selectedTableId].additional_pax = 0;
                        this.tableStatus = 'available';
                        this.simModalOpen = false;
                        this.simStep = 5;
                    },

                    simFinishSession() {
                        this.simTables[this.selectedTableId].status = 'available';
                        this.simTables[this.selectedTableId].pax = null;
                        this.simTables[this.selectedTableId].seated_time = null;
                        this.simTables[this.selectedTableId].initial_pax = null;
                        this.simTables[this.selectedTableId].additional_pax = 0;
                        this.tableStatus = 'available';
                        this.simModalOpen = false;
                        this.simStep = 5;
                    },

                    getSimTableElapsedTime(id) {
                        let t = this.simTables[id];
                        if (!t || !t.seated_time) return '00:00';
                        let seatedMs = new Date(t.seated_time).getTime();
                        if (isNaN(seatedMs)) return '00:00';
                        let diffSecs = Math.max(0, Math.floor((this.simNow - seatedMs) / 1000));
                        let hrs = Math.floor(diffSecs / 3600);
                        let mins = Math.floor((diffSecs % 3600) / 60);
                        let pad = (n) => String(n).padStart(2, '0');
                        return `${pad(hrs)}:${pad(mins)}`;
                    },

                    getSectionHex(color) {
                        if (color === 'amber' || color === 'yellow') return '#facc15';
                        if (color === 'blue') return '#3b82f6';
                        if (color === 'indigo') return '#6366f1';
                        if (color === 'purple') return '#a855f7';
                        if (color === 'fuchsia') return '#d946ef';
                        if (color === 'rose' || color === 'red') return '#f43f5e';
                        if (color === 'orange') return '#f97316';
                        if (color === 'lime') return '#84cc16';
                        if (color === 'emerald' || color === 'green') return '#10b981';
                        if (color === 'teal') return '#14b8a6';
                        if (color === 'cyan') return '#06b6d4';
                        return '#64748b';
                    },

                    // Merged connected section algorithm (Identical to dashboard.blade.php View mode)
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

                    getStepBadge() {
                        if (this.simStep === 1) return '{{ __('STEP 1 OF 4') }}';
                        if (this.simStep === 2) return '{{ __('STEP 2 OF 4') }}';
                        if (this.simStep === 3) return '{{ __('STEP 3 OF 4') }}';
                        if (this.simStep === 4) return '{{ __('STEP 4 OF 4') }}';
                        return '{{ __('COMPLETE!') }}';
                    },

                    getStepTitle() {
                        if (this.simStep === 1) return {!! json_encode(__('The Green Table is Available')) !!};
                        if (this.simStep === 2) return {!! json_encode(__('Input Pax & Mind the Capacity Limit')) !!};
                        if (this.simStep === 3) return {!! json_encode(__('Table is Now Occupied (Red) with Active Timer')) !!};
                        if (this.simStep === 4) return {!! json_encode(__('Update Pax, Cancellation & Checkout')) !!};
                        return {!! json_encode(__('Great Job! You Have Mastered Table Operations')) !!};
                    },

                    getStepDescription() {
                        if (this.simStep === 1) {
                            return '{{ __('The Green Table is Available in the center of the 8×8 floor. Please click on the green table to start seating guests.') }}';
                        }
                        if (this.simStep === 2) {
                            return '{{ __('Please input the Pax Number using the keypad and remember there is a limit for the Pax amount (Capacity: ') }}' + (this.tableCapacity || 4) + ' {{ __('Pax). Press Confirm to start the session!') }}';
                        }
                        if (this.simStep === 3) {
                            return '{{ __('The table is now occupied (red) with a live timer counting from 00:00 (Hour and Min)! Click on this red table to see active dining options (Adjust Pax or Checkout).') }}';
                        }
                        if (this.simStep === 4) {
                            return '{{ __('In this modal, you can adjust guest count if more friends join, or click "Checkout / Finish" when guests have finished their meal.') }}';
                        }
                        return '{{ __('You successfully completed the table seating, active dining, and checkout cycle! The table is now available (green) again. Feel free to continue exploring or reset the practice.') }}';
                    }
                }));
            }

            if (window.Alpine) {
                registerTutorialComponent();
            } else {
                document.addEventListener('alpine:init', registerTutorialComponent);
            }
        })();
    </script>

    <main class="w-full max-w-[84rem] mx-auto px-3 sm:px-6 py-4 sm:py-6 space-y-4" :class="simModalOpen ? 'relative z-50' : ''" x-data="tutorialGuide()">

        <!-- Page Header & Mode Switcher (Compact, same height as Password Request container in profile) -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-3 sm:p-4 shadow-soft-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 min-h-[64px] sm:h-[64px] w-full max-w-full">
            <div class="flex items-center gap-2.5">
                <h1 class="text-sm sm:text-base font-bold text-slate-900 tracking-tight">{{ __('Tutorial & Operational Guidelines') }}</h1>
            </div>

            <!-- Role View Switcher -->
            @if ($canAdminGuide && $canStaffGuide)
                <div class="flex items-center gap-1.5 p-1 bg-slate-100 rounded-xl border border-slate-200/80 self-start sm:self-auto shrink-0 text-xs font-bold">
                    <button type="button" @click="selectedRole = 'admin'"
                        :class="selectedRole === 'admin' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                        class="px-3 py-1.5 rounded-lg transition flex items-center gap-2 cursor-pointer">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        <span>{{ __('Admin Guide') }}</span>
                    </button>
                    <button type="button" @click="selectedRole = 'staff'"
                        :class="selectedRole === 'staff' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                        class="px-3 py-1.5 rounded-lg transition flex items-center gap-2 cursor-pointer">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        <span>{{ __('Staff Guide') }}</span>
                    </button>
                </div>
            @endif
        </div>

        <!-- ========================================================================= -->
        <!-- STAFF OPERATIONAL TUTORIAL -->
        <!-- ========================================================================= -->
        <div x-show="canStaffGuide && selectedRole === 'staff'" x-transition class="space-y-6">

            <!-- Interactive Table Simulation Launcher Bar -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3 sm:p-4 shadow-soft-xs flex flex-row items-center justify-between gap-3 min-h-[64px] sm:h-[64px] w-full max-w-full">
                <h2 class="text-sm sm:text-base font-bold text-slate-900 tracking-tight">{{ __('Floor Plan Table Simulation') }}</h2>

                <button type="button" @click="toggleSimulation()"
                    :class="simulationMode ? 'bg-amber-600 hover:bg-amber-700 text-white shadow-soft-xs' : 'bg-slate-900 hover:bg-slate-800 text-white shadow-soft-xs'"
                    class="px-4 py-2 text-xs font-bold rounded-xl transition flex items-center gap-2 shrink-0 cursor-pointer">
                    <span x-text="simulationMode ? '{{ __('Hide Simulation') }}' : '{{ __('Simulation') }}'"></span>
                    <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="simulationMode ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
            </div>

            <!-- SIMULATION INTERACTIVE CANVAS (Visible when simulationMode is true) -->
            <div x-show="simulationMode" x-cloak x-transition id="sim-canvas-section" class="space-y-4 w-full max-w-full">
                
                <!-- Floor Plan Board Container with Popping Speech Bubble and Clean Centered 10x10 Grid -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-soft-xs overflow-hidden">
                    <!-- Map Toolbar Bar -->
                    <div class="p-3 sm:p-4 border-b border-slate-100 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 bg-slate-50/70">
                        <div class="flex items-center justify-between gap-3 w-full sm:w-auto">
                            <div>
                                <h2 class="text-sm sm:text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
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

                            <!-- Mobile Zoom Controls -->
                            <div class="flex sm:hidden items-center bg-white p-1 rounded-xl border border-slate-200 shrink-0">
                                <button type="button" @click="simZoom = Math.max(0.5, parseFloat((simZoom - 0.1).toFixed(1)))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">-</button>
                                <span class="text-xs font-semibold text-slate-800 w-11 text-center tabular-nums" x-text="Math.round(simZoom * 100) + '%'">100%</span>
                                <button type="button" @click="simZoom = Math.min(1.8, parseFloat((simZoom + 0.1).toFixed(1)))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">+</button>
                            </div>
                        </div>

                        <!-- Desktop Zoom Controls & Reset Button -->
                        <div class="hidden sm:flex items-center gap-2 shrink-0">
                            <div class="flex items-center bg-white p-1 rounded-xl border border-slate-200 shrink-0">
                                <button type="button" @click="simZoom = Math.max(0.5, parseFloat((simZoom - 0.1).toFixed(1)))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">-</button>
                                <span class="text-xs font-semibold text-slate-800 w-12 text-center tabular-nums" x-text="Math.round(simZoom * 100) + '%'">100%</span>
                                <button type="button" @click="simZoom = Math.min(1.8, parseFloat((simZoom + 0.1).toFixed(1)))"
                                    class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">+</button>
                            </div>
                            <button type="button" @click="resetSimulation()" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 shadow-2xs transition flex items-center gap-1.5 cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                <span>{{ __('Reset Practice') }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Clean Canvas Area with Top Speech Bubble pointing to Center 8x8 Grid -->
                    <div class="bg-slate-950 p-3 sm:p-6 space-y-3 sm:space-y-4">

                        <!-- POPPING SPEECH BUBBLE (Cleanly positioned on top pointing down to center table or modal keypad) -->
                        <div class="w-full max-w-md mx-auto">
                            <!-- Minimized State -->
                            <div x-show="bubbleMinimized" x-transition
                                :class="simModalOpen ? 'fixed top-1.5 sm:top-3.5 left-1/2 -translate-x-1/2 z-[60]' : 'flex justify-center'">
                                <button type="button" @click="bubbleMinimized = false"
                                    class="bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold px-4 py-1.5 rounded-xl shadow-md border border-slate-800 transition active:scale-95 cursor-pointer">
                                    {{ __('Open Guide') }}
                                </button>
                            </div>

                            <!-- Expanded Speech Bubble (Floats above modal when open so instructions are never blocked) -->
                            <div x-show="!bubbleMinimized" x-transition
                                :class="simModalOpen 
                                    ? 'fixed top-1.5 sm:top-3.5 left-1/2 -translate-x-1/2 w-[calc(100%-2rem)] max-w-md z-[60] drop-shadow-xl' 
                                    : 'relative w-full drop-shadow-xl'">
                                <div class="bg-white rounded-2xl sm:rounded-3xl border-2 p-3.5 sm:p-4 text-slate-900 transition-colors duration-200"
                                    :class="{
                                        'border-emerald-500 shadow-emerald-500/10': simStep === 1 || simStep === 5,
                                        'border-amber-500 shadow-amber-500/10': simStep === 2,
                                        'border-rose-500 shadow-rose-500/10': simStep === 3,
                                        'border-indigo-500 shadow-indigo-500/10': simStep === 4
                                    }">

                                    <!-- Bubble Top Bar: Step Badge, < and >, Counter, Reset, Minimize -->
                                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2 mb-2">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <span class="text-[10px] sm:text-[11px] font-black uppercase tracking-wider px-2.5 py-0.5 rounded-full shrink-0"
                                                :class="{
                                                    'bg-emerald-100 text-emerald-800': simStep === 1,
                                                    'bg-amber-100 text-amber-800': simStep === 2,
                                                    'bg-rose-100 text-rose-800': simStep === 3,
                                                    'bg-indigo-100 text-indigo-800': simStep === 4,
                                                    'bg-emerald-500 text-white': simStep === 5
                                                }"
                                                x-text="getStepBadge()">
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <!-- < Back Button -->
                                            <button type="button" @click="prevSimStep()" :disabled="simStep <= 1 || simModalOpen"
                                                title="{{ __('Previous Step') }}"
                                                class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs transition border cursor-pointer"
                                                :class="(simStep <= 1 || simModalOpen) ? 'opacity-30 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-slate-900 hover:bg-slate-800 text-white border-slate-900 shadow-2xs active:scale-95'">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                                            </button>

                                            <!-- Step Indicator -->
                                            <span class="text-xs font-black text-slate-700 px-1 tabular-nums" x-text="simStep > 4 ? '✓' : simStep + '/4'"></span>

                                            <!-- > Next Button -->
                                            <button type="button" @click="nextSimStep()" :disabled="simStep >= 5 || simModalOpen"
                                                title="{{ __('Next Step') }}"
                                                class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs transition border cursor-pointer"
                                                :class="(simStep >= 5 || simModalOpen) ? 'opacity-30 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-slate-900 hover:bg-slate-800 text-white border-slate-900 shadow-2xs active:scale-95'">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                            </button>

                                            <div class="w-px h-4 bg-slate-200 mx-0.5"></div>

                                            <!-- Reset Button -->
                                            <button type="button" @click="resetSimulation()" title="{{ __('Reset Tutorial') }}"
                                                class="w-7 h-7 rounded-lg flex items-center justify-center bg-slate-900 hover:bg-slate-800 text-white border border-slate-900 shadow-2xs transition active:scale-95 cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            </button>

                                            <!-- Minimize Button -->
                                            <button type="button" x-show="!simModalOpen" @click="bubbleMinimized = true" title="{{ __('Minimize bubble') }}"
                                                class="w-7 h-7 rounded-lg flex items-center justify-center bg-slate-900 hover:bg-slate-800 text-white border border-slate-900 shadow-2xs transition active:scale-95 cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Clean 3 Sentences (No bullet points, black text, uniform font & size) -->
                                    <div class="space-y-1 text-xs sm:text-sm font-semibold text-slate-900 py-0.5">
                                        <template x-if="simStep === 1">
                                            <div class="space-y-1">
                                                <p class="text-slate-900 leading-snug">{{ __('The Green Table is Available') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('The number in the center represents the Table Number') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Tap the green table in the center of the grid map') }}</p>
                                            </div>
                                        </template>

                                        <template x-if="simStep === 2">
                                            <div class="space-y-1">
                                                <p class="text-slate-900 leading-snug">{{ __('Look at the Pax Capacity Limit of the current table') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Input the Pax Number using the Keypad') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Press Confirm to start the session') }}</p>
                                            </div>
                                        </template>

                                        <template x-if="simStep === 3">
                                            <div class="space-y-1">
                                                <p class="text-slate-900 leading-snug">{{ __('Table is now Occupied turned Red') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Live Timer counting from 00:00 (Hour & Min)') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Tap the red table to see active dining option control') }}</p>
                                            </div>
                                        </template>

                                        <template x-if="simStep === 4">
                                            <div class="space-y-1">
                                                <p class="text-slate-900 leading-snug">{{ __('Update Pax, Cancellation & Checkout') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Adjustable guest count if more customer came') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Click Checkout if guest has finished their meals') }}</p>
                                            </div>
                                        </template>

                                        <template x-if="simStep === 5">
                                            <div class="space-y-1">
                                                <p class="text-slate-900 leading-snug">{{ __('Great Job! You have mastered table operations') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('The table is now available (Green) again') }}</p>
                                                <p class="text-slate-900 leading-snug">{{ __('Click Reset to practice again') }}</p>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <!-- Comic Speech Bubble Tail pointing down towards the center table -->
                                <div class="flex justify-center -mt-[1px]">
                                    <div class="w-4 h-4 bg-white border-b-2 border-r-2 transform rotate-45 -translate-y-2 origin-center shadow-xs"
                                        :class="{
                                            'border-emerald-500': simStep === 1 || simStep === 5,
                                            'border-amber-500': simStep === 2,
                                            'border-rose-500': simStep === 3,
                                            'border-indigo-500': simStep === 4
                                        }"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Centered 8x8 Grid Viewport (Clean, Uncluttered, Center 2x2 Table) -->
                        <div class="flex items-center justify-center overflow-auto p-2 sm:p-4 w-full">
                            <div class="inline-grid border border-slate-800 relative select-none shadow-2xl rounded-xl p-1 bg-slate-900/60"
                                :style="'zoom: ' + simZoom +
                                    '; grid-template-columns: repeat(8, 38px); grid-template-rows: repeat(8, 38px); gap: 2px; background-color: #0f172a; width: max-content; height: max-content; min-width: max-content; min-height: max-content; grid-auto-columns: 0px; grid-auto-rows: 0px;'">

                                @for ($row = 1; $row <= 8; $row++)
                                    @for ($col = 1; $col <= 8; $col++)
                                        <div class="border border-slate-800/80 bg-slate-900 w-[38px] h-[38px]"
                                            style="grid-column: {{ $col }}; grid-row: {{ $row }};">
                                        </div>
                                    @endfor
                                @endfor

                                <!-- CENTER 2x2 TABLE (Col 4-5, Row 4-5) - Styled Identical to Dashboard -->
                                <div id="sim-table-1"
                                    @click="openSimTableModal(1)"
                                    :class="[
                                        (simTables[1]?.status || 'available') === 'available'
                                            ? 'bg-emerald-950/85 border-emerald-500 text-emerald-300'
                                            : 'bg-rose-950/85 border-rose-500 text-rose-200',
                                        'cursor-pointer hover:z-30 hover:shadow-lg z-20 active:scale-95'
                                    ]"
                                    class="relative border select-none transition-all duration-300 flex flex-col items-center justify-center rounded-xl"
                                    style="
                                        grid-column: 4 / span 2; 
                                        grid-row: 4 / span 2;
                                        width: calc((2 * 38px) + 2px);
                                        height: calc((2 * 38px) + 2px);
                                        container-type: size;
                                    ">

                                    <div class="text-center pointer-events-none px-1 flex flex-col items-center justify-center max-w-full"
                                        style="gap: clamp(2px, 3cqmin, 8px);">
                                        <p class="font-extrabold tracking-tight leading-none text-white drop-shadow truncate max-w-full"
                                            style="font-size: clamp(11px, 23cqmin, 38px);"
                                            x-text="simTables[1]?.table_number || '01'">
                                        </p>
                                        <template x-if="simTables[1]?.status === 'occupied'">
                                            <p class="font-bold text-rose-200 tracking-tight leading-none drop-shadow tabular-nums truncate max-w-full"
                                                style="font-size: clamp(10px, 16.5cqmin, 26px);"
                                                x-text="getSimTableElapsedTime(1)">
                                            </p>
                                        </template>
                                    </div>
                                </div>

                            </div>
                        </div>

                    </div>
                </div>

            </div>

            <!-- SIMULATED TABLE INTERACTION MODAL (Keypad Seating & Occupied Controls) -->
            <div x-show="simModalOpen" x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click.self="simModalOpen = false"
                class="fixed inset-0 z-50 flex flex-col items-center justify-end sm:justify-end sm:pb-8 bg-slate-950/80 backdrop-blur-xs p-0 sm:px-4 overflow-y-auto" x-cloak>

                <div class="bg-white rounded-t-3xl sm:rounded-2xl w-full max-w-md max-h-[calc(100vh-140px)] sm:max-h-[75vh] overflow-y-auto p-4 sm:p-5 shadow-soft-xl border border-slate-100 space-y-3 sm:space-y-4 transition-all safe-pb">

                    <div class="w-12 h-1.5 bg-slate-300 rounded-full mx-auto sm:hidden mb-1"></div>

                    <!-- Modal Header -->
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
                        <button type="button" @click="simModalOpen = false"
                            class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition shrink-0 cursor-pointer">
                            ✕
                        </button>
                    </div>

                    <!-- Tab Header: Guest Seating Only -->
                    <div class="flex items-center gap-1.5 p-1 bg-slate-100 rounded-xl border border-slate-200/80">
                        <button type="button"
                            class="flex-1 text-[11px] font-bold py-2 rounded-lg transition text-center truncate px-1 bg-white text-slate-900 shadow-soft-xs">
                            {{ __('Guest Seating') }}
                        </button>
                    </div>

                    <!-- TAB 1: GUEST SEATING KEYPAD (When Table is Available) -->
                    <template x-if="tableStatus === 'available'">
                        <div class="space-y-4">
                            <div class="w-full max-w-[270px] mx-auto space-y-3 pt-1">

                                <template x-if="paxError">
                                    <div class="bg-rose-50 border border-rose-200 text-rose-700 px-3 py-2 rounded-xl text-xs font-semibold text-center">
                                        <span x-text="paxError"></span>
                                    </div>
                                </template>

                                <div class="bg-slate-50 border-2 border-slate-200 focus-within:border-slate-800 focus-within:bg-white rounded-2xl p-2 px-3 flex items-center justify-between transition">
                                    <button type="button" @click="decrementPax()"
                                        class="w-10 h-10 rounded-xl bg-white hover:bg-slate-100 text-slate-700 font-bold text-lg flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition shrink-0 cursor-pointer">-</button>

                                    <div class="text-center flex-1 px-2">
                                        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 leading-tight">{{ __('Total Guests') }}</span>
                                        <input type="number" name="pax" min="1"
                                            @input="paxError = ''"
                                            x-model.number="paxCount" placeholder="0" required
                                            class="w-full text-2xl font-black border-none focus:ring-0 p-0 text-slate-900 bg-transparent text-center placeholder-slate-300 tabular-nums leading-tight">
                                    </div>

                                    <button type="button" @click="incrementPax()"
                                        class="w-10 h-10 rounded-xl bg-white hover:bg-slate-100 text-slate-700 font-bold text-lg flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition shrink-0 cursor-pointer">+</button>
                                </div>

                                <!-- Standard Keypad Grid -->
                                <div class="grid grid-cols-3 gap-2 w-full">
                                    <button type="button" @click="appendPax(7)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">7</button>
                                    <button type="button" @click="appendPax(8)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">8</button>
                                    <button type="button" @click="appendPax(9)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">9</button>

                                    <button type="button" @click="appendPax(4)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">4</button>
                                    <button type="button" @click="appendPax(5)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">5</button>
                                    <button type="button" @click="appendPax(6)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">6</button>

                                    <button type="button" @click="appendPax(1)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">1</button>
                                    <button type="button" @click="appendPax(2)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">2</button>
                                    <button type="button" @click="appendPax(3)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">3</button>

                                    <button type="button" @click="clearPax()"
                                        class="h-12 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-xs rounded-xl transition border border-rose-200/80 active:scale-95 cursor-pointer">{{ __('CLEAR') }}</button>
                                    <button type="button" @click="appendPax(0)"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold text-base rounded-xl transition border border-slate-200/80 active:scale-95 cursor-pointer">0</button>
                                    <button type="button" @click="backspacePax()"
                                        class="h-12 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-base rounded-xl transition border border-slate-200/80 flex items-center justify-center active:scale-95 cursor-pointer">⌫</button>
                                </div>

                                <button type="button" @click="confirmSimSeat()"
                                    class="w-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold py-3.5 rounded-xl transition shadow-sm active:scale-98 cursor-pointer">
                                    {{ __('Confirm') }}
                                </button>
                            </div>
                        </div>
                    </template>

                    <!-- TAB 2: OCCUPIED CONTROLS (Identical to dashboard.blade.php) -->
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
                                <p class="text-[11px] font-bold text-rose-600 mt-1 tabular-nums">
                                    {{ __('Elapsed:') }} <span x-text="getSimTableElapsedTime(selectedTableId)"></span>
                                </p>
                            </div>

                            <div x-show="paxUpdatedSuccess" x-transition.duration.200ms
                                class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-3 py-1.5 rounded-xl text-xs font-semibold text-center flex items-center justify-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                </svg>
                                <span>{{ __('Pax updated successfully!') }}</span>
                            </div>

                            <div class="bg-slate-50 border-2 border-slate-200/80 rounded-2xl p-2.5 space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 leading-tight">{{ __('Add More Person') }}</span>
                                </div>

                                <div class="flex items-center justify-between bg-white border border-slate-200 rounded-xl p-1 shadow-soft-xs">
                                    <button type="button" @click="if(additionalPax > 0) additionalPax--"
                                        class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-base flex items-center justify-center active:scale-90 transition shrink-0 cursor-pointer">-</button>

                                    <div class="text-center flex-1 px-2">
                                        <input type="number" min="0" x-model.number="additionalPax"
                                            class="w-full text-xl font-black border-none focus:ring-0 p-0 text-slate-900 bg-transparent text-center tabular-nums leading-tight">
                                    </div>

                                    <button type="button" @click="additionalPax++"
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

                            <!-- Action Buttons side-by-side -->
                            <div class="grid grid-cols-2 gap-2 pt-0.5">
                                <button type="button" @click="simCancelSession()"
                                    class="w-full h-11 bg-white hover:bg-rose-50 text-rose-700 hover:text-rose-800 text-xs font-bold px-2 rounded-xl transition border border-rose-200 shadow-soft-2xs active:scale-95 flex items-center justify-center gap-1.5 cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                    <span class="truncate">{{ __('Cancellation') }}</span>
                                </button>

                                <button type="button" @click="simFinishSession()"
                                    class="w-full h-11 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-2 rounded-xl transition shadow-soft-2xs active:scale-95 flex items-center justify-center gap-1.5 cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span class="truncate">{{ __('Checkout') }}</span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Step 1: Dashboard & Live Grid -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">1</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Reading Table Status on the Dashboard Grid') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Instant color indicators reflect live physical table occupancy.') }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="p-4 rounded-xl border border-emerald-200/80 bg-emerald-50/40 space-y-2">
                        <div class="flex items-center gap-2">
                            <span class="w-3.5 h-3.5 rounded-full bg-emerald-500 shrink-0"></span>
                            <h4 class="font-bold text-xs sm:text-sm text-emerald-900">{{ __('Green Tables — Available') }}</h4>
                        </div>
                        <p class="text-xs text-emerald-800 leading-relaxed">
                            {{ __('Tables rendered in green are currently available (empty) and ready for immediate seating. Click on any green table to begin seating arriving guests.') }}
                        </p>
                    </div>

                    <div class="p-4 rounded-xl border border-rose-200/80 bg-rose-50/40 space-y-2">
                        <div class="flex items-center gap-2">
                            <span class="w-3.5 h-3.5 rounded-full bg-rose-500 shrink-0"></span>
                            <h4 class="font-bold text-xs sm:text-sm text-rose-900">{{ __('Red Tables — Occupied (Active Dining)') }}</h4>
                        </div>
                        <p class="text-xs text-rose-800 leading-relaxed">
                            {{ __('Tables turn red when diners are seated. The red card displays the seated Pax (guest count) and a live timer tracking how long the party has been dining.') }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Step 2: Seating Guests -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">2</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('How to Seat Arriving Guests') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Seating walk-in parties directly from the floor plan.') }}</p>
                    </div>
                </div>

                <ol class="space-y-3 text-xs sm:text-sm text-slate-600">
                    <li class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-lg bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5">A</span>
                        <div>
                            <strong class="text-slate-800 font-semibold">{{ __('Click an Available Table:') }}</strong>
                            <span>{{ __('On the floor grid, click the target table. A seating modal opens displaying the table name and capacity.') }}</span>
                        </div>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-lg bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5">B</span>
                        <div>
                            <strong class="text-slate-800 font-semibold">{{ __('Enter Number of Guests (Pax):') }}</strong>
                            <span>{{ __('Type or select how many people are sitting at this table.') }}</span>
                        </div>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-lg bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5">C</span>
                        <div>
                            <strong class="text-slate-800 font-semibold">{{ __('Confirm Seating:') }}</strong>
                            <span>{{ __('Click "Confirm". The table instantly turns red (Occupied) and begins tracking dining time.') }}</span>
                        </div>
                    </li>
                </ol>
            </div>

            <!-- Step 3: During Dining & Checkout -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">3</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Updating Seated Parties & Clearing Tables') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Managing active diners and completing visits.') }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs sm:text-sm">
                    <div class="p-4 rounded-xl border border-slate-200/80 bg-slate-50/50 space-y-2">
                        <h4 class="font-bold text-slate-800 flex items-center gap-2">
                            <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                            {{ __('Adjust Guest Count (Pax)') }}
                        </h4>
                        <p class="text-slate-600 leading-relaxed">
                            {{ __('If additional friends join a seated table, click the red (Occupied) table, update the total Pax, and click Save. The timer continues running uninterrupted.') }}
                        </p>
                    </div>

                    <div class="p-4 rounded-xl border border-slate-200/80 bg-slate-50/50 space-y-2">
                        <h4 class="font-bold text-slate-800 flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            {{ __('Checkout / Clear Table') }}
                        </h4>
                        <p class="text-slate-600 leading-relaxed">
                            {{ __('Once diners leave and the table has been cleaned, click the red (Occupied) table and choose "Checkout / Finish". The table reverts back to green (Available), and session duration is automatically recorded for store analytics.') }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Step 4: Waitlist Management -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">4</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Waitlist Queue Operations') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Managing waiting customers during rush hours.') }}</p>
                    </div>
                </div>

                <div class="space-y-3 text-xs sm:text-sm text-slate-600">
                    <div class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-lg bg-amber-100 text-amber-800 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5">+</span>
                        <div>
                            <strong class="text-slate-800 font-semibold">{{ __('Adding to Waitlist:') }}</strong>
                            <span>{{ __('Open the Waitlist menu. Click "Add to Waitlist", enter customer name, phone number, and Pax size. The queue orders automatically by arrival time.') }}</span>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-800 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5">&check;</span>
                        <div>
                            <strong class="text-slate-800 font-semibold">{{ __('Seating from Waitlist:') }}</strong>
                            <span>{{ __('When a table opens up, click "Seat" next to the waiting party, choose the table number, and confirm. They are instantly transferred to the dashboard!') }}</span>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-lg bg-rose-100 text-rose-800 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5">&times;</span>
                        <div>
                            <strong class="text-slate-800 font-semibold">{{ __('Customer Cancellation:') }}</strong>
                            <span>{{ __('If a waiting party decides to leave, click "Cancel" to remove them from the active queue.') }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 5: Profile & Password Help -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">5</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Your Profile & Password Assistance') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Viewing your details and requesting help.') }}</p>
                    </div>
                </div>

                <div class="space-y-2 text-xs sm:text-sm text-slate-600">
                    <p>{{ __('In the') }} <strong class="text-slate-800">{{ __('Profile') }}</strong> {{ __('tab, you can review your registered name, email, and assigned outlet.') }}</p>
                    <p>{{ __('To change your password, click') }} <strong class="text-slate-800">{{ __('Change Password') }}</strong> {{ __('and enter your current password for verification.') }}</p>
                    <p>{{ __('If you forget your password, click "Forgot Password" on the Sign In page. Your store Administrator or Super Admin will receive a notification badge on their Profile tab and can quickly assist you with your password.') }}</p>
                </div>
            </div>

        </div>

        <!-- ========================================================================= -->
        <!-- ADMIN & SUPER ADMIN MANAGEMENT TUTORIAL -->
        <!-- ========================================================================= -->
        <div x-show="canAdminGuide && selectedRole === 'admin'" x-transition class="space-y-6">

            <!-- Admin Step 1: Floor Plan Builder & Edit Modes -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">1</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Customizing the Floor Plan (Dashboard Builder)') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Configuring tables, colored zones, and room boundaries.') }}</p>
                    </div>
                </div>

                <div class="space-y-3 text-xs sm:text-sm text-slate-600">
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200">
                        <strong class="text-slate-800 font-semibold">{{ __('Creating Tables & Sections:') }}</strong>
                        <p class="mt-1 text-slate-600">{{ __('Use the left inventory panel on the Dashboard to create new tables (with specific shapes & capacities) or colored sections (smoking area, VIP zone, outdoor patio). Drag and drop them onto the grid canvas.') }}</p>
                    </div>
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200">
                        <strong class="text-slate-800 font-semibold">{{ __('EDIT MODE Toggle (Tables vs Sections):') }}</strong>
                        <p class="mt-1 text-slate-600">{{ __('Toggle between "Tables" and "Sections" modes. When in Table edit mode, sections are locked in the background to prevent accidental drag/resizing, and vice versa.') }}</p>
                    </div>
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200">
                        <strong class="text-slate-800 font-semibold">{{ __('Canvas Dimensions & Resizing:') }}</strong>
                        <p class="mt-1 text-slate-600">{{ __('Click "Canvas Dimensions" above the grid to expand columns and rows for larger dining areas. Hover over the corner of any colored section to resize it.') }}</p>
                    </div>
                </div>
            </div>

            <!-- Admin Step 2: Account Approval Menu -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">2</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Staff Account Approvals (Approval Menu)') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Vetting and admitting newly registered staff accounts.') }}</p>
                    </div>
                </div>

                <div class="space-y-3 text-xs sm:text-sm text-slate-600">
                    <p>{{ __('When a staff member creates an account via the Register page, their account is placed into a') }} <strong class="text-slate-800">{{ __('Pending Waiting Room') }}</strong> {{ __('and cannot access the dashboard until reviewed.') }}</p>
                    <div class="p-3.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-900">
                        <strong class="font-bold flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full flex items-center justify-center bg-amber-500 text-white text-[10px] font-extrabold aspect-square">1</span>
                            {{ __('Approval Notification Badge:') }}
                        </strong>
                        <p class="mt-1 text-xs text-amber-800">{{ __('Whenever there are pending staff registrations waiting for approval, a circular notification counter badge appears on the Approval navigation button.') }}</p>
                    </div>
                    <p>{{ __('Open the') }} <strong class="text-slate-800">{{ __('Approval') }}</strong> {{ __('menu, review the applicant name, outlet, and submission time, then click') }} <strong class="text-emerald-600">{{ __('Approve') }}</strong> {{ __('or') }} <strong class="text-rose-600">{{ __('Reject') }}</strong>.</p>
                </div>
            </div>

            <!-- Admin Step 3: Password Recovery Requests -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">3</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Managing Password Recovery Requests (Profile Tab)') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Resetting or viewing credentials for staff who forgot their password.') }}</p>
                    </div>
                </div>

                <div class="space-y-3 text-xs sm:text-sm text-slate-600">
                    <p>{{ __('When a staff member submits a password recovery request, a circular notification badge appears on your') }} <strong class="text-slate-800">{{ __('Profile') }}</strong> {{ __('menu button.') }}</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                        <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                            <strong class="text-slate-800 font-bold">{{ __('Viewing Passwords:') }}</strong>
                            <p class="text-slate-600">{{ __('Admins can click the eye icon in the table to view the user current readable password and tell them verbally.') }}</p>
                        </div>
                        <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                            <strong class="text-slate-800 font-bold">{{ __('Changing Passwords & Resolving:') }}</strong>
                            <p class="text-slate-600">{{ __('Click "Change Password" to assign a new password for the staff member, or click the green checkmark button to mark the request as resolved.') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Admin Step 4: Role & User Permissions -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">4</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Granular User Permissions & Templates') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Controlling feature access per role or per individual staff member.') }}</p>
                    </div>
                </div>

                <div class="space-y-3 text-xs sm:text-sm text-slate-600">
                    <p>{{ __('In the') }} <strong class="text-slate-800">{{ __('Role & User Permission') }}</strong> {{ __('menu, you can manage access levels:') }}</p>
                    <ul class="list-disc list-inside space-y-1.5 pl-2 text-slate-600">
                        <li><strong class="text-slate-800">{{ __('Base Default Templates:') }}</strong> {{ __('Defines the baseline permissions that newly created or self-registered staff/admins inherit automatically.') }}</li>
                        <li><strong class="text-slate-800">{{ __('Bulk Overwrite:') }}</strong> {{ __('Instantly applies a standardized permission set across all existing store accounts at once.') }}</li>
                        <li><strong class="text-slate-800">{{ __('Individual User Exemptions:') }}</strong> {{ __('Search for any specific staff member by email to grant custom permissions. Exemptions differing from the default are marked with an orange indicator (!).') }}</li>
                    </ul>
                </div>
            </div>

            <!-- Admin Step 5: Database Reports & Analytics -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-soft-xs space-y-4">
                <div class="flex items-center gap-3 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0">5</div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Reports, Analytics & Peak Hour Habits') }}</h3>
                        <p class="text-xs text-slate-500 font-medium">{{ __('Data-driven insights to optimize table turnover and staffing.') }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                        <strong class="text-slate-800 font-bold">{{ __('Overall Summary:') }}</strong>
                        <p class="text-slate-600">{{ __('Total visitor counts, average dining duration, and table turnover speed across all periods.') }}</p>
                    </div>
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                        <strong class="text-slate-800 font-bold">{{ __('Periodic Trends:') }}</strong>
                        <p class="text-slate-600">{{ __('Compare daily, weekly, monthly, and yearly guest volumes to identify busy days.') }}</p>
                    </div>
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                        <strong class="text-slate-800 font-bold">{{ __('Customer Habits:') }}</strong>
                        <p class="text-slate-600">{{ __('Heatmaps and charts showing peak arrival hours for smarter staff scheduling.') }}</p>
                    </div>
                </div>
            </div>

        </div>

        @if (!$canAdminGuide && !$canStaffGuide)
            <div class="bg-white rounded-2xl border border-slate-200/80 p-10 text-center text-slate-500 space-y-2">
                <svg class="w-10 h-10 mx-auto text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <p class="font-bold text-slate-700">{{ __('No tutorial guides assigned.') }}</p>
                <p class="text-xs">{{ __('Please contact your store administrator to enable guide permissions for your account.') }}</p>
            </div>
        @endif

    </main>
</x-app-layout>