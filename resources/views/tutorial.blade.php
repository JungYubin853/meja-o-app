<x-app-layout title="Meja-O | Tutorial & Guidelines">
    @php
        $canAdminGuide = Auth::user()->hasPermission('tut_admin_guide');
        $canStaffGuide = Auth::user()->hasPermission('tut_staff_guide');
        $canSimChapter1 = Auth::user()->hasPermission('tut_sim_chapter1');
        $canSimChapter2 = Auth::user()->hasPermission('tut_sim_chapter2');
        $canSimChapter3 = Auth::user()->hasPermission('tut_sim_chapter3');
        $canSimChapter4 = Auth::user()->hasPermission('tut_sim_chapter4');
        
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
                    selectedRole: (function() {
                        let saved = localStorage.getItem('tutorial_selected_role');
                        if (saved === 'simulation') return 'simulation';
                        if (saved === 'admin' && {{ $canAdminGuide ? 'true' : 'false' }}) return 'admin';
                        if (saved === 'staff' && {{ $canStaffGuide ? 'true' : 'false' }}) return 'staff';
                        return '{{ $defaultTab }}';
                    })(),
                    canAdminGuide: {{ $canAdminGuide ? 'true' : 'false' }},
                    canStaffGuide: {{ $canStaffGuide ? 'true' : 'false' }},
                    canSimChapter1: {{ $canSimChapter1 ? 'true' : 'false' }},
                    canSimChapter2: {{ $canSimChapter2 ? 'true' : 'false' }},
                    canSimChapter3: {{ $canSimChapter3 ? 'true' : 'false' }},
                    canSimChapter4: {{ $canSimChapter4 ? 'true' : 'false' }},
                    staffStep: 1,
                    adminStep: 1,

                    // Chapter & Sub-Simulation State
                    selectedChapter: 1, // 1: Table Operations, 2: Canvas & Floor Setting, 3: Tables & Sections, 4: Try Out Simulation
                    simSubMode: 'checkout', // 'checkout', 'cancellation', 'add_pax'
                    chapter2Sub: 'canvas_size', // 'canvas_size', 'floor_mgmt'
                    chapter3Sub: 'edit_modes', // 'edit_modes', 'create_items', 'drag_drop'
                    simHintError: '',
                    simMenuOpen: false,

                    // Chapter 2 & 3 Simulation State (Canvas & Floor Setting, Tables & Sections)
                    simGridW: 0,
                    simGridH: 0,
                    tempGridW: 0,
                    tempGridH: 0,
                    canvasSettingsModalOpen: false,
                    simFloors: [
                        { id: 1, name: 'Floor 1', floor_number: 1, grid_width: 0, grid_height: 0, tables_count: 0 }
                    ],
                    activeSimFloorId: 1,
                    newFloorName: '',
                    newFloorOrder: 2,
                    newFloorWidth: 0,
                    newFloorHeight: 0,
                    editingFloorId: null,
                    editFloorName: '',
                    editFloorNumber: 1,
                    editFloorWidth: 0,
                    editFloorHeight: 0,
                    simCh2Step: 1,
                    bubbleMinimizedCh23: false,

                    // Chapter 3 Simulation State (Tables & Sections)
                    simEditMode: 'view', // 'view', 'table', 'section'
                    simCh3Step: 1,
                    simNewTableModalOpen: false,
                    simNewSectionModalOpen: false,
                    newSimTableNumber: 'T-01',
                    newSimTableShape: 'square',
                    newSimTableCapacity: 4,
                    newSimTableWidth: 2,
                    newSimTableHeight: 2,
                    newSimSecName: 'VIP Lounge',
                    newSimSecColor: 'blue',
                    newSimSecW: 5,
                    newSimSecH: 5,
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
                    getSectionHex(color) {
                        const c = this.sectionColors.find(item => item.id === color);
                        return c ? c.hex : '#3b82f6';
                    },
                    simUnplacedTables: [],
                    simUnplacedSections: [],
                    simPlacedCh3Tables: [],
                    simPlacedCh3Sections: [],

                    // Table & Section Resizing Simulation State
                    isResizingSimTable: false,
                    resizingSimTableId: null,
                    simTableResizeGridX: 1,
                    simTableResizeGridY: 1,
                    simResizeStartX: 0,
                    simResizeStartY: 0,
                    simTableStartW: 2,
                    simTableStartH: 2,

                    isResizingSimSection: false,
                    resizingSimSectionId: null,
                    simSecResizeX: 1,
                    simSecResizeY: 1,
                    simSecStartW: 3,
                    simSecStartH: 3,

                    scrollToSimViewport() {
                        this.$nextTick(() => {
                            setTimeout(() => {
                                const el = this.selectedChapter === 1
                                    ? (document.getElementById('sim-canvas-viewport-ch1') || document.getElementById('sim-canvas-viewport'))
                                    : (document.getElementById('sim-canvas-viewport-ch23') || document.getElementById('sim-canvas-viewport'));
                                if (el) {
                                    const navHeight = 72;
                                    const topPos = el.getBoundingClientRect().top + window.pageYOffset - navHeight;
                                    window.scrollTo({ top: Math.max(0, topPos), behavior: 'smooth' });
                                }
                            }, 100);
                        });
                    },

                    selectSimulation(ch, sub) {
                        if (ch === 2 && !this.canSimChapter2) return;
                        if (ch === 3 && !this.canSimChapter3) return;
                        if (ch === 4 && !this.canSimChapter4) return;
                        this.selectedChapter = ch;
                        this.simHintError = '';
                        if (ch === 1) {
                            this.simSubMode = sub;
                            this.resetSimulation();
                        } else if (ch === 2) {
                            this.chapter2Sub = sub;
                            this.resetCh2Simulation();
                        } else if (ch === 3) {
                            this.chapter3Sub = sub;
                            this.resetCh3Simulation();
                        } else if (ch === 4) {
                            this.resetCh4Simulation();
                        }
                        this.simMenuOpen = false;
                        this.scrollToSimViewport();
                    },

                    activeChapterShort() {
                        if (this.selectedChapter === 1) return '{{ __('Chapter 1') }}';
                        if (this.selectedChapter === 2) return '{{ __('Chapter 2') }}';
                        if (this.selectedChapter === 3) return '{{ __('Chapter 3') }}';
                        return '{{ __('Chapter 4') }}';
                    },

                    activeChapterSubtitle() {
                        if (this.selectedChapter === 1) return '{{ __('Table Operations') }}';
                        if (this.selectedChapter === 2) return '{{ __('Canvas & Floor Setting') }}';
                        if (this.selectedChapter === 3) return '{{ __('Tables & Sections') }}';
                        return '{{ __('Try out simulation') }}';
                    },

                    activeSimTitle() {
                        if (this.selectedChapter === 1) {
                            if (this.simSubMode === 'checkout') return '1. {{ __('Table Operation Checkout') }}';
                            if (this.simSubMode === 'cancellation') return '2. {{ __('Table Operation Cancellation') }}';
                            return '3. {{ __('Table Operation Add more person') }}';
                        } else if (this.selectedChapter === 2) {
                            if (this.chapter2Sub === 'canvas_size') return '1. {{ __('Canvas Dimensions') }}';
                            return '2. {{ __('Floor Level Management') }}';
                        } else if (this.selectedChapter === 3) {
                            if (this.chapter3Sub === 'edit_modes') return '1. {{ __('Switch Edit Modes') }}';
                            if (this.chapter3Sub === 'create_items') return '2. {{ __('Create Tables & Sections') }}';
                            return '3. {{ __('Drag & Drop in 2D Floor Map') }}';
                        } else {
                            return '1. {{ __('Try out simulation') }}';
                        }
                    },

                    selectChapter(ch) {
                        if (ch === 2 && !this.canSimChapter2) return;
                        if (ch === 3 && !this.canSimChapter3) return;
                        if (ch === 4 && !this.canSimChapter4) return;
                        this.selectedChapter = ch;
                        this.simHintError = '';
                        if (ch === 1) this.resetSimulation();
                        else if (ch === 2) {
                            this.chapter2Sub = 'canvas_size';
                            this.resetCh2Simulation();
                        } else if (ch === 3) {
                            this.chapter3Sub = 'edit_modes';
                            this.resetCh3Simulation();
                        } else if (ch === 4) {
                            this.resetCh4Simulation();
                        }
                        this.simMenuOpen = false;
                        this.scrollToSimViewport();
                    },

                    setSubMode(mode) {
                        this.simSubMode = mode;
                        this.simHintError = '';
                        this.resetSimulation();
                    },

                    handleSimCancel() {
                        if (this.selectedChapter === 4) {
                            let t = this.simPlacedCh3Tables.find(item => item.id === this.selectedTableId);
                            if (t) {
                                t.status = 'available';
                                t.pax = 0;
                                delete t.occupied_at;
                            }
                            this.simModalOpen = false;
                            return;
                        }
                        if (this.simSubMode === 'checkout') {
                            this.simHintError = '{{ __('In this simulation, please press the Checkout button to complete the 1st simulation.') }}';
                            return;
                        }
                        this.simHintError = '';
                        this.simCancelSession();
                    },

                    handleSimCheckout() {
                        if (this.selectedChapter === 4) {
                            let t = this.simPlacedCh3Tables.find(item => item.id === this.selectedTableId);
                            if (t) {
                                t.status = 'available';
                                t.pax = 0;
                                delete t.occupied_at;
                            }
                            this.simModalOpen = false;
                            return;
                        }
                        if (this.simSubMode === 'cancellation') {
                            this.simHintError = '{{ __('In this simulation, please press the Cancellation button to practice cancelling dining sessions.') }}';
                            return;
                        }
                        this.simHintError = '';
                        this.simFinishSession();
                    },

                    handleSaveAdditionalPax() {
                        if (this.selectedChapter === 4) {
                            let add = parseInt(this.additionalPax) || 0;
                            let t = this.simPlacedCh3Tables.find(item => item.id === this.selectedTableId);
                            if (t) {
                                t.pax = this.initialPax + add;
                                this.occupiedPax = t.pax;
                            }
                            this.paxUpdatedSuccess = true;
                            setTimeout(() => {
                                this.paxUpdatedSuccess = false;
                                this.simModalOpen = false;
                            }, 600);
                            return;
                        }
                        if (this.simSubMode === 'checkout') {
                            this.simHintError = '{{ __('In this simulation, please press the Checkout button to complete the 1st simulation.') }}';
                            return;
                        }
                        if (this.simSubMode === 'cancellation') {
                            this.simHintError = '{{ __('In this simulation, please press the Cancellation button to practice cancelling dining sessions.') }}';
                            return;
                        }
                        this.saveAdditionalPax();
                        if (this.simSubMode === 'add_pax') {
                            this.simHintError = '';
                            setTimeout(() => {
                                this.simModalOpen = false;
                                this.simStep = 5;
                            }, 800);
                        }
                    },

                    // Chapter 2 Handlers
                    openCanvasModal() {
                        this.tempGridW = this.simGridW || 0;
                        this.tempGridH = this.simGridH || 0;
                        this.canvasSettingsModalOpen = true;
                        if (this.selectedChapter === 2 && this.simCh2Step === 1) {
                            this.simCh2Step = 2;
                        }
                    },

                    applyCanvasDimensions() {
                        let w = Math.max(0, Math.min(50, parseInt(this.tempGridW) || 0));
                        let h = Math.max(0, Math.min(50, parseInt(this.tempGridH) || 0));
                        this.simGridW = w;
                        this.simGridH = h;
                        let activeFl = this.simFloors.find(f => f.id === this.activeSimFloorId);
                        if (activeFl) {
                            activeFl.grid_width = w;
                            activeFl.grid_height = h;
                        }
                        this.canvasSettingsModalOpen = false;
                        if (this.selectedChapter === 2 && this.chapter2Sub === 'canvas_size') {
                            this.simCh2Step = 3;
                        }
                    },

                    createFloorLevel() {
                        let name = (this.newFloorName || '').trim() || ('Floor ' + (this.simFloors.length + 1));
                        let num = parseInt(this.newFloorOrder) || (this.simFloors.length + 1);
                        let gw = parseInt(this.newFloorWidth) || 0;
                        let gh = parseInt(this.newFloorHeight) || 0;
                        let newId = Date.now();
                        this.simFloors.push({
                            id: newId,
                            name: name,
                            floor_number: num,
                            grid_width: gw,
                            grid_height: gh,
                            tables_count: 0
                        });
                        this.activeSimFloorId = newId;
                        this.simGridW = gw;
                        this.simGridH = gh;
                        this.tempGridW = gw || 0;
                        this.tempGridH = gh || 0;
                        this.newFloorName = '';
                        this.newFloorOrder = this.simFloors.length + 1;
                        this.canvasSettingsModalOpen = false;
                        if (this.selectedChapter === 2 && this.chapter2Sub === 'floor_mgmt') {
                            this.simCh2Step = 3;
                        }
                    },

                    switchFloor(id) {
                        this.activeSimFloorId = id;
                        let fl = this.simFloors.find(f => f.id === id);
                        if (fl) {
                            this.simGridW = fl.grid_width;
                            this.simGridH = fl.grid_height;
                            this.tempGridW = fl.grid_width || 0;
                            this.tempGridH = fl.grid_height || 0;
                        }
                        if (this.selectedChapter === 2 && this.chapter2Sub === 'floor_mgmt' && this.simCh2Step >= 2) {
                            this.simCh2Step = 3;
                        }
                    },

                    saveEditFloor(flId) {
                        let fl = this.simFloors.find(f => f.id === flId);
                        if (fl) {
                            fl.name = this.editFloorName || fl.name;
                            fl.floor_number = parseInt(this.editFloorNumber) || fl.floor_number;
                            fl.grid_width = parseInt(this.editFloorWidth) || 0;
                            fl.grid_height = parseInt(this.editFloorHeight) || 0;
                            if (this.activeSimFloorId === flId) {
                                this.simGridW = fl.grid_width;
                                this.simGridH = fl.grid_height;
                            }
                        }
                        this.editingFloorId = null;
                    },

                    deleteFloor(flId) {
                        if (this.simFloors.length <= 1) return;
                        this.simFloors = this.simFloors.filter(f => f.id !== flId);
                        if (this.activeSimFloorId === flId) {
                            this.switchFloor(this.simFloors[0].id);
                        }
                    },

                    resetCh2Simulation() {
                        this.canvasSettingsModalOpen = false;
                        this.editingFloorId = null;
                        this.simCh2Step = 1;
                        this.bubbleMinimizedCh23 = false;
                        this.simEditMode = 'view';
                        this.simNewTableModalOpen = false;
                        this.simNewSectionModalOpen = false;

                        if (this.chapter2Sub === 'canvas_size') {
                            this.simGridW = 0;
                            this.simGridH = 0;
                            this.tempGridW = 0;
                            this.tempGridH = 0;
                            this.simFloors = [
                                { id: 1, name: 'Floor 1', floor_number: 1, grid_width: 0, grid_height: 0, tables_count: 0 }
                            ];
                            this.activeSimFloorId = 1;
                            this.newFloorName = '';
                            this.newFloorOrder = 2;
                            this.newFloorWidth = 0;
                            this.newFloorHeight = 0;
                            this.simUnplacedTables = [];
                            this.simUnplacedSections = [];
                            this.simPlacedCh3Tables = [];
                            this.simPlacedCh3Sections = [];
                        } else if (this.chapter2Sub === 'floor_mgmt') {
                            this.simGridW = 0;
                            this.simGridH = 0;
                            this.tempGridW = 0;
                            this.tempGridH = 0;
                            this.simFloors = [
                                { id: 1, name: 'Floor 1', floor_number: 1, grid_width: 0, grid_height: 0, tables_count: 0 }
                            ];
                            this.activeSimFloorId = 1;
                            this.newFloorName = '';
                            this.newFloorOrder = 2;
                            this.newFloorWidth = 0;
                            this.newFloorHeight = 0;
                            this.simUnplacedTables = [];
                            this.simUnplacedSections = [];
                            this.simPlacedCh3Tables = [];
                            this.simPlacedCh3Sections = [];
                        }
                    },

                    // Chapter 3 Handlers
                    setCh3EditMode(mode) {
                        if (this.selectedChapter === 2) return;
                        this.simEditMode = mode;
                        if (this.selectedChapter === 3 && this.chapter3Sub === 'edit_modes') {
                            if (mode === 'table' && this.simCh3Step === 1) this.simCh3Step = 2;
                            else if (mode === 'section' && this.simCh3Step === 2) this.simCh3Step = 3;
                            else if (mode === 'view' && this.simCh3Step === 3) this.simCh3Step = 4;
                        }
                    },

                    openNewTableModal() {
                        if (this.selectedChapter === 2) return;
                        this.newSimTableNumber = 'T-0' + (this.simPlacedCh3Tables.length + this.simUnplacedTables.length + 1);
                        this.newSimTableShape = 'square';
                        this.newSimTableCapacity = 4;
                        this.newSimTableWidth = 2;
                        this.newSimTableHeight = 2;
                        this.simNewTableModalOpen = true;
                    },

                    createSimTable() {
                        let t = {
                            id: Date.now(),
                            table_number: this.newSimTableNumber || ('T-0' + (this.simPlacedCh3Tables.length + this.simUnplacedTables.length + 1)),
                            shape: this.newSimTableShape || 'square',
                            capacity: parseInt(this.newSimTableCapacity) || 4,
                            width: parseInt(this.newSimTableWidth) || 2,
                            height: parseInt(this.newSimTableHeight) || 2,
                            status: 'available'
                        };
                        this.simUnplacedTables.push(t);
                        this.simNewTableModalOpen = false;
                        if (this.selectedChapter === 3 && this.chapter3Sub === 'create_items' && this.simCh3Step === 1) {
                            this.simCh3Step = 2;
                        }
                    },

                    openNewSectionModal() {
                        if (this.selectedChapter === 2) return;
                        this.newSimSecName = 'VIP Lounge';
                        this.newSimSecColor = 'blue';
                        this.newSimSecW = 5;
                        this.newSimSecH = 5;
                        this.simNewSectionModalOpen = true;
                    },

                    createSimSection() {
                        let s = {
                            id: Date.now(),
                            name: this.newSimSecName || 'VIP Lounge',
                            color: this.newSimSecColor || 'blue',
                            w: parseInt(this.newSimSecW) || 5,
                            h: parseInt(this.newSimSecH) || 5
                        };
                        this.simUnplacedSections.push(s);
                        this.simNewSectionModalOpen = false;
                        if (this.selectedChapter === 3 && this.chapter3Sub === 'create_items') {
                            this.simCh3Step = 3;
                        }
                    },

                    prevSimStepCh23() {
                        if (this.simNewTableModalOpen || this.simNewSectionModalOpen) return;
                        if (this.selectedChapter === 2) {
                            if (this.simCh2Step > 1) {
                                this.simCh2Step--;
                                if (this.simCh2Step === 1) {
                                    this.canvasSettingsModalOpen = false;
                                }
                            }
                        } else if (this.selectedChapter === 3) {
                            if (this.simCh3Step > 1) this.simCh3Step--;
                        }
                    },

                    nextSimStepCh23() {
                        if (this.simNewTableModalOpen || this.simNewSectionModalOpen) return;
                        if (this.selectedChapter === 2) {
                            if (this.simCh2Step < 3) {
                                this.simCh2Step++;
                                if (this.simCh2Step === 3) {
                                    this.canvasSettingsModalOpen = false;
                                }
                            }
                        } else if (this.selectedChapter === 3) {
                            let maxStep = this.chapter3Sub === 'edit_modes' ? 4 : 3;
                            if (this.simCh3Step < maxStep) this.simCh3Step++;
                        }
                    },

                    // Chapter 3 True Drag & Drop Handlers
                    handleSimGridDrop(e) {
                        let rect = e.currentTarget.getBoundingClientRect();
                        let cellWidthScreen = 40 * (this.simZoom || 1);
                        let dropCol = Math.floor((e.clientX - rect.left) / cellWidthScreen) + 1;
                        let dropRow = Math.floor((e.clientY - rect.top) / cellWidthScreen) + 1;
                        let type = e.dataTransfer.getData('type');
                        let ox = parseInt(e.dataTransfer.getData('ox') || 0);
                        let oy = parseInt(e.dataTransfer.getData('oy') || 0);
                        let w = parseInt(e.dataTransfer.getData('w') || 2);
                        let h = parseInt(e.dataTransfer.getData('h') || 2);

                        let targetCol = Math.max(1, Math.min(this.simGridW - w + 1, dropCol - ox));
                        let targetRow = Math.max(1, Math.min(this.simGridH - h + 1, dropRow - oy));

                        if (type === 'unplaced_table') {
                            let id = parseInt(e.dataTransfer.getData('tableId'));
                            let t = this.simUnplacedTables.find(item => item.id === id);
                            if (t) {
                                this.placeSimTableAt(t, targetCol, targetRow);
                            }
                        } else if (type === 'placed_table') {
                            if (this.simEditMode !== 'table') return;
                            let id = parseInt(e.dataTransfer.getData('tableId'));
                            let t = this.simPlacedCh3Tables.find(item => item.id === id);
                            if (t) {
                                t.grid_x = targetCol;
                                t.grid_y = targetRow;
                                if (this.selectedChapter === 3 && this.chapter3Sub === 'drag_drop' && this.simCh3Step === 1) {
                                    this.simCh3Step = 2;
                                }
                            }
                        } else if (type === 'unplaced_section') {
                            let id = parseInt(e.dataTransfer.getData('sectionId'));
                            let s = this.simUnplacedSections.find(item => item.id === id);
                            if (s) {
                                this.placeSimSectionAt(s, targetCol, targetRow);
                            }
                        } else if (type === 'placed_section') {
                            if (this.simEditMode !== 'section') return;
                            let id = parseInt(e.dataTransfer.getData('sectionId'));
                            let s = this.simPlacedCh3Sections.find(item => item.id === id);
                            if (s) {
                                s.x = targetCol;
                                s.y = targetRow;
                                if (this.selectedChapter === 3 && this.chapter3Sub === 'drag_drop' && this.simCh3Step === 2) {
                                    this.simCh3Step = 3;
                                }
                            }
                        }
                    },

                    placeSimTableAt(t, col, row) {
                        let w = t.width || 2;
                        let h = t.height || 2;
                        let targetCol = Math.max(1, Math.min(this.simGridW - w + 1, col));
                        let targetRow = Math.max(1, Math.min(this.simGridH - h + 1, row));
                        
                        this.simUnplacedTables = this.simUnplacedTables.filter(item => item.id !== t.id);
                        this.simPlacedCh3Tables.push({ ...t, grid_x: targetCol, grid_y: targetRow });
                        let fl = this.simFloors.find(f => f.id === this.activeSimFloorId);
                        if (fl) fl.tables_count = this.simPlacedCh3Tables.length;

                        if (this.selectedChapter === 3 && this.chapter3Sub === 'drag_drop' && this.simCh3Step === 1) {
                            this.simCh3Step = 2;
                        }
                    },

                    placeSimSectionAt(s, col, row) {
                        let w = s.w || 4;
                        let h = s.h || 4;
                        let targetCol = Math.max(1, Math.min(this.simGridW - w + 1, col));
                        let targetRow = Math.max(1, Math.min(this.simGridH - h + 1, row));

                        this.simUnplacedSections = this.simUnplacedSections.filter(item => item.id !== s.id);
                        this.simPlacedCh3Sections.push({ ...s, x: targetCol, y: targetRow });

                        if (this.selectedChapter === 3 && this.chapter3Sub === 'drag_drop') {
                            this.simCh3Step = 3;
                        }
                    },

                    unplaceSimTable(id) {
                        let t = this.simPlacedCh3Tables.find(item => item.id === id);
                        if (t) {
                            this.simPlacedCh3Tables = this.simPlacedCh3Tables.filter(item => item.id !== id);
                            this.simUnplacedTables.push({
                                id: t.id,
                                table_number: t.table_number,
                                capacity: t.capacity,
                                shape: t.shape,
                                width: t.width || 2,
                                height: t.height || 2,
                                status: 'available'
                            });
                            let fl = this.simFloors.find(f => f.id === this.activeSimFloorId);
                            if (fl) fl.tables_count = this.simPlacedCh3Tables.length;
                        }
                    },

                    unplaceSimSection(id) {
                        let s = this.simPlacedCh3Sections.find(item => item.id === id);
                        if (s) {
                            this.simPlacedCh3Sections = this.simPlacedCh3Sections.filter(item => item.id !== id);
                            this.simUnplacedSections.push({
                                id: s.id,
                                name: s.name,
                                color: s.color,
                                w: s.w || 3,
                                h: s.h || 3
                            });
                        }
                    },

                    startSimTableResize(e, id, gridX, gridY, startW, startH) {
                        e.preventDefault();
                        e.stopPropagation();
                        this.isResizingSimTable = true;
                        this.resizingSimTableId = id;
                        this.simTableResizeGridX = gridX;
                        this.simTableResizeGridY = gridY;
                        this.simResizeStartX = e.clientX;
                        this.simResizeStartY = e.clientY;
                        this.simTableStartW = startW;
                        this.simTableStartH = startH;
                        
                        this.simTableResizeMoveHandler = this.onSimTableResizeMove.bind(this);
                        this.simTableResizeUpHandler = this.onSimTableResizeUp.bind(this);
                        document.addEventListener('mousemove', this.simTableResizeMoveHandler);
                        document.addEventListener('mouseup', this.simTableResizeUpHandler);
                    },

                    onSimTableResizeMove(e) {
                        if (!this.isResizingSimTable) return;
                        let z = this.simZoom || 1;
                        let dx = (e.clientX - this.simResizeStartX) / z;
                        let dy = (e.clientY - this.simResizeStartY) / z;
                        
                        let proposedW = Math.max(1, Math.min(10, this.simTableStartW + Math.round(dx / 40)));
                        let proposedH = Math.max(1, Math.min(10, this.simTableStartH + Math.round(dy / 40)));
                        
                        let maxAllowedW = Math.max(1, this.simGridW - this.simTableResizeGridX + 1);
                        let maxAllowedH = Math.max(1, this.simGridH - this.simTableResizeGridY + 1);
                        
                        let t = this.simPlacedCh3Tables.find(item => item.id === this.resizingSimTableId);
                        if (t) {
                            t.width = Math.max(1, Math.min(proposedW, maxAllowedW));
                            t.height = Math.max(1, Math.min(proposedH, maxAllowedH));
                        }
                    },

                    onSimTableResizeUp(e) {
                        if (!this.isResizingSimTable) return;
                        this.isResizingSimTable = false;
                        document.removeEventListener('mousemove', this.simTableResizeMoveHandler);
                        document.removeEventListener('mouseup', this.simTableResizeUpHandler);
                    },

                    startSimSectionResize(e, id, secX, secY, startW, startH) {
                        e.preventDefault();
                        e.stopPropagation();
                        this.isResizingSimSection = true;
                        this.resizingSimSectionId = id;
                        this.simSecResizeX = secX;
                        this.simSecResizeY = secY;
                        this.simResizeStartX = e.clientX;
                        this.simResizeStartY = e.clientY;
                        this.simSecStartW = startW;
                        this.simSecStartH = startH;
                        
                        this.simSectionResizeMoveHandler = this.onSimSectionResizeMove.bind(this);
                        this.simSectionResizeUpHandler = this.onSimSectionResizeUp.bind(this);
                        document.addEventListener('mousemove', this.simSectionResizeMoveHandler);
                        document.addEventListener('mouseup', this.simSectionResizeUpHandler);
                    },

                    onSimSectionResizeMove(e) {
                        if (!this.isResizingSimSection) return;
                        let z = this.simZoom || 1;
                        let dx = (e.clientX - this.simResizeStartX) / z;
                        let dy = (e.clientY - this.simResizeStartY) / z;
                        
                        let proposedW = Math.max(1, Math.min(15, this.simSecStartW + Math.round(dx / 40)));
                        let proposedH = Math.max(1, Math.min(15, this.simSecStartH + Math.round(dy / 40)));
                        
                        let maxAllowedW = Math.max(1, this.simGridW - this.simSecResizeX + 1);
                        let maxAllowedH = Math.max(1, this.simGridH - this.simSecResizeY + 1);
                        
                        let s = this.simPlacedCh3Sections.find(item => item.id === this.resizingSimSectionId);
                        if (s) {
                            s.w = Math.max(1, Math.min(proposedW, maxAllowedW));
                            s.h = Math.max(1, Math.min(proposedH, maxAllowedH));
                        }
                    },

                    onSimSectionResizeUp(e) {
                        if (!this.isResizingSimSection) return;
                        this.isResizingSimSection = false;
                        document.removeEventListener('mousemove', this.simSectionResizeMoveHandler);
                        document.removeEventListener('mouseup', this.simSectionResizeUpHandler);
                    },

                    placeSimTable(item) {
                        let col = 3;
                        let row = 2;
                        if (this.simPlacedCh3Tables.some(t => t.grid_x === col && t.grid_y === row)) {
                            col = Math.min(this.simGridW - 1, 5);
                            row = Math.min(this.simGridH - 1, 4);
                        }
                        this.placeSimTableAt(item, col, row);
                    },

                    placeSimSection(item) {
                        let col = 2;
                        let row = 1;
                        if (this.simPlacedCh3Sections.some(s => s.x === col && s.y === row)) {
                            col = 1;
                            row = 3;
                        }
                        this.placeSimSectionAt(item, col, row);
                    },

                    resetCh3Simulation() {
                        this.simCh3Step = 1;
                        this.bubbleMinimizedCh23 = false;
                        this.simNewTableModalOpen = false;
                        this.simNewSectionModalOpen = false;
                        this.canvasSettingsModalOpen = false;

                        if (this.chapter3Sub === 'edit_modes') {
                            // Lesson 3.1: Switch Edit Modes starts with uninitialized 0x0 canvas and no tables/sections
                            this.simGridW = 0;
                            this.simGridH = 0;
                            this.tempGridW = 0;
                            this.tempGridH = 0;
                            this.simFloors = [
                                { id: 1, name: 'Floor 1', floor_number: 1, grid_width: 0, grid_height: 0, tables_count: 0 }
                            ];
                            this.activeSimFloorId = 1;
                            this.simEditMode = 'view';
                            this.simUnplacedTables = [];
                            this.simUnplacedSections = [];
                            this.simPlacedCh3Tables = [];
                            this.simPlacedCh3Sections = [];
                        } else if (this.chapter3Sub === 'create_items') {
                            this.simGridW = 8;
                            this.simGridH = 8;
                            this.tempGridW = 8;
                            this.tempGridH = 8;
                            this.simFloors = [
                                { id: 1, name: 'Floor 1', floor_number: 1, grid_width: 8, grid_height: 8, tables_count: 0 }
                            ];
                            this.activeSimFloorId = 1;
                            this.simEditMode = 'table';
                            this.simUnplacedTables = [];
                            this.simUnplacedSections = [];
                            this.simPlacedCh3Tables = [];
                            this.simPlacedCh3Sections = [];
                            this.newSimTableNumber = 'T-01';
                            this.newSimTableShape = 'square';
                            this.newSimTableCapacity = 4;
                            this.newSimTableWidth = 2;
                            this.newSimTableHeight = 2;
                            this.newSimSecName = 'VIP Lounge';
                            this.newSimSecColor = 'blue';
                            this.newSimSecW = 5;
                            this.newSimSecH = 5;
                            this.simFloors[0].tables_count = 0;
                        } else if (this.chapter3Sub === 'drag_drop') {
                            this.simGridW = 8;
                            this.simGridH = 8;
                            this.tempGridW = 8;
                            this.tempGridH = 8;
                            this.simFloors = [
                                { id: 1, name: 'Floor 1', floor_number: 1, grid_width: 8, grid_height: 8, tables_count: 0 }
                            ];
                            this.activeSimFloorId = 1;
                            this.simEditMode = 'table';
                            this.simUnplacedTables = [
                                { id: 101, table_number: 'T-01', capacity: 4, shape: 'square', width: 2, height: 2, status: 'available' }
                            ];
                            this.simUnplacedSections = [
                                { id: 201, name: 'VIP Area', color: 'blue', w: 5, h: 5 }
                            ];
                            this.simPlacedCh3Tables = [];
                            this.simPlacedCh3Sections = [];
                            this.simFloors[0].tables_count = 0;
                        }
                    },

                    resetCh4Simulation() {
                        this.canvasSettingsModalOpen = false;
                        this.editingFloorId = null;
                        this.simNewTableModalOpen = false;
                        this.simNewSectionModalOpen = false;
                        this.simModalOpen = false;
                        this.simEditMode = 'view';
                        this.bubbleMinimizedCh23 = false;
                        
                        // Chapter 4 Try Out Sandbox: Initialized with an 8x8 floor, ready-to-use tables and section
                        this.simGridW = 8;
                        this.simGridH = 8;
                        this.tempGridW = 8;
                        this.tempGridH = 8;
                        this.simFloors = [
                            { id: 1, name: 'Floor 1', floor_number: 1, grid_width: 8, grid_height: 8, tables_count: 1 }
                        ];
                        this.activeSimFloorId = 1;
                        this.newFloorName = '';
                        this.newFloorOrder = 2;
                        this.newFloorWidth = 8;
                        this.newFloorHeight = 8;
                        
                        this.simPlacedCh3Tables = [
                            { id: 101, table_number: '01', shape: 'square', capacity: 4, width: 2, height: 2, grid_x: 2, grid_y: 2, status: 'available', pax: 0 }
                        ];
                        this.simUnplacedTables = [
                            { id: 102, table_number: '02', shape: 'circle', capacity: 2, width: 2, height: 2, status: 'available', pax: 0 }
                        ];
                        this.simPlacedCh3Sections = [];
                        this.simUnplacedSections = [
                            { id: 201, name: 'VIP Area', color: 'indigo', w: 4, h: 4 }
                        ];
                    },

                    handleTableClickInViewMode(t) {
                        if (this.selectedChapter === 4) {
                            this.selectedTableId = t.id;
                            this.tableNumber = t.table_number;
                            this.tableCapacity = t.capacity;
                            this.tableStatus = t.status || 'available';
                            this.paxCount = t.pax || 0;
                            this.initialPax = t.pax || 0;
                            this.additionalPax = 0;
                            this.paxError = '';
                            this.simHintError = '';
                            this.simModalOpen = true;
                        }
                    },

                    // Interactive Simulation State
                    simulationMode: true,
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
                        let savedRole = localStorage.getItem('tutorial_selected_role');
                        if (savedRole && (savedRole === 'simulation' || (savedRole === 'admin' && this.canAdminGuide) || (savedRole === 'staff' && this.canStaffGuide))) {
                            this.selectedRole = savedRole;
                        }
                        this.$watch('selectedRole', val => {
                            if (val) localStorage.setItem('tutorial_selected_role', val);
                        });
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
                        this.simHintError = '';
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

                        if (this.selectedChapter === 4) {
                            let t = this.simPlacedCh3Tables.find(item => item.id === this.selectedTableId);
                            if (t) {
                                t.status = 'occupied';
                                t.pax = parseInt(this.paxCount);
                                t.occupied_at = Date.now();
                            }
                            this.simModalOpen = false;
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
                        if (this.selectedChapter === 4) {
                            let t = this.simPlacedCh3Tables.find(item => item.id === id);
                            if (!t || !t.occupied_at) return '00:01';
                            let diffSecs = Math.max(0, Math.floor((this.simNow - t.occupied_at) / 1000));
                            let hrs = Math.floor(diffSecs / 3600);
                            let mins = Math.floor((diffSecs % 3600) / 60);
                            let secs = diffSecs % 60;
                            let pad = (n) => String(n).padStart(2, '0');
                            return hrs > 0 ? `${pad(hrs)}:${pad(mins)}:${pad(secs)}` : `${pad(mins)}:${pad(secs)}`;
                        }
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
                        let prefix = '';
                        if (this.simSubMode === 'checkout') prefix = 'CHECKOUT · ';
                        else if (this.simSubMode === 'cancellation') prefix = 'CANCEL · ';
                        else if (this.simSubMode === 'add_pax') prefix = 'ADD PAX · ';

                        if (this.simStep === 1) return prefix + '{{ __('STEP 1 OF 4') }}';
                        if (this.simStep === 2) return prefix + '{{ __('STEP 2 OF 4') }}';
                        if (this.simStep === 3) return prefix + '{{ __('STEP 3 OF 4') }}';
                        if (this.simStep === 4) return prefix + '{{ __('STEP 4 OF 4') }}';
                        return prefix + '{{ __('COMPLETE!') }}';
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

            <!-- Role & Simulation View Switcher -->
            <div class="flex items-center gap-1.5 p-1 bg-slate-100 rounded-xl border border-slate-200/80 self-start sm:self-auto shrink-0 text-xs font-bold">
                @if ($canAdminGuide)
                    <button type="button" @click="selectedRole = 'admin'; localStorage.setItem('tutorial_selected_role', 'admin')"
                        :class="selectedRole === 'admin' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                        class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                        <span>{{ __('Admin Guide') }}</span>
                    </button>
                @endif
                @if ($canStaffGuide)
                    <button type="button" @click="selectedRole = 'staff'; localStorage.setItem('tutorial_selected_role', 'staff')"
                        :class="selectedRole === 'staff' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                        class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                        <span>{{ __('Staff Guide') }}</span>
                    </button>
                @endif
                <button type="button" @click="selectedRole = 'simulation'; localStorage.setItem('tutorial_selected_role', 'simulation')"
                    :class="selectedRole === 'simulation' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                    class="px-3 py-1.5 rounded-lg transition cursor-pointer">
                    <span>{{ __('Simulation Guide') }}</span>
                </button>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- STAFF OPERATIONAL TUTORIAL -->
        <!-- ========================================================================= -->
        <div x-show="canStaffGuide && selectedRole === 'staff'" x-transition class="space-y-6">

            <!-- Interactive Practice Banner -->
            <div class="bg-gradient-to-r from-slate-900 to-indigo-950 rounded-2xl p-4 sm:p-5 text-white shadow-soft-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/20 text-[10px] font-black uppercase tracking-wider">
                        {{ __('Interactive Practice Available') }}
                    </div>
                    <h3 class="text-sm sm:text-base font-bold">{{ __('Practice Real Table Operations') }}</h3>
                    <p class="text-xs text-slate-300 max-w-xl font-medium leading-relaxed">
                        {{ __('Test seating walk-in guests, using the numerical keypad, and managing active dining timers in our 2D simulation.') }}
                    </p>
                </div>
                <button type="button" @click="selectedRole = 'simulation'; localStorage.setItem('tutorial_selected_role', 'simulation'); setSimulation(1)"
                    class="px-4 py-2 text-xs font-bold rounded-xl bg-white hover:bg-slate-100 text-slate-900 transition shadow-2xs shrink-0 cursor-pointer flex items-center gap-1.5">
                    <span>{{ __('Launch Simulation') }}</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                </button>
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

            <!-- Admin Interactive Practice Banner -->
            <div class="bg-gradient-to-r from-slate-900 to-indigo-950 rounded-2xl p-4 sm:p-5 text-white shadow-soft-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/20 text-[10px] font-black uppercase tracking-wider">
                        {{ __('Interactive Simulations') }}
                    </div>
                    <h3 class="text-sm sm:text-base font-bold">{{ __('Try Store Operations & Floor Plan Simulations') }}</h3>
                    <p class="text-xs text-slate-300 max-w-xl font-medium leading-relaxed">
                        {{ __('Experience guest seating workflows and practice floor builder tutorials directly in the browser.') }}
                    </p>
                </div>
                <button type="button" @click="selectedRole = 'simulation'; localStorage.setItem('tutorial_selected_role', 'simulation'); setSimulation(1)"
                    class="px-4 py-2 text-xs font-bold rounded-xl bg-white hover:bg-slate-100 text-slate-900 transition shadow-2xs shrink-0 cursor-pointer flex items-center gap-1.5">
                    <span>{{ __('Launch Simulation') }}</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                </button>
            </div>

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

        <!-- ========================================================================= -->
        <!-- SIMULATION GUIDE (Interactive Simulations: Accessible by Admin and Staff) -->
        <!-- ========================================================================= -->
        <div x-show="selectedRole === 'simulation'" x-transition class="space-y-4">

            <!-- MODERN & POLISHED CHAPTER / LESSON SELECTOR -->
            <div class="relative w-full max-w-full" @click.outside="simMenuOpen = false">
                <!-- Dropdown Trigger Button -->
                <button type="button" @click="simMenuOpen = !simMenuOpen"
                    class="w-full bg-white hover:bg-slate-50/80 active:bg-slate-100 border border-slate-200/90 rounded-2xl px-3.5 sm:px-4 py-2.5 sm:py-3 shadow-soft-xs flex items-center justify-between gap-3 transition cursor-pointer select-none">
                    
                    <div class="flex items-center gap-3 min-w-0">
                        <!-- Chapter Icon / Tag -->
                        <div class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                            <span x-text="'C' + selectedChapter"></span>
                        </div>
                        
                        <div class="text-left min-w-0">
                            <div class="flex items-center gap-1.5 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                                <span x-text="activeChapterShort()"></span>
                                <span class="text-slate-300">·</span>
                                <span class="text-slate-500 font-semibold" x-text="activeChapterSubtitle()"></span>
                            </div>
                            <div class="text-xs sm:text-sm font-extrabold text-slate-900 truncate" x-text="activeSimTitle()"></div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-xs font-semibold text-slate-500 hidden sm:inline">{{ __('Change Lesson') }}</span>
                        <div class="w-7 h-7 rounded-xl bg-slate-100 flex items-center justify-center text-slate-600 transition-transform duration-200"
                            :class="simMenuOpen ? 'rotate-180 bg-slate-200 text-slate-900' : ''">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </div>
                    </div>
                </button>

                <!-- Clean, Elegant Grouped Dropdown Popover Menu -->
                <div x-show="simMenuOpen" x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.99]"
                    x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                    x-transition:leave-end="opacity-0 -translate-y-1 scale-[0.99]"
                    class="absolute left-0 right-0 top-full mt-2 bg-white rounded-2xl border border-slate-200/90 shadow-2xl overflow-hidden z-50 max-h-[75vh] sm:max-h-[80vh] overflow-y-auto divide-y divide-slate-100">
                    
                    <!-- Chapter 1 Group -->
                    <div class="p-2 sm:p-2.5">
                        <div class="px-3 py-1.5 flex items-center justify-between text-slate-400">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-slate-100 text-slate-700">
                                    {{ __('Chapter 1') }}
                                </span>
                                <span class="text-xs font-bold text-slate-800">{{ __('Table Operations') }}</span>
                            </div>
                            <span class="text-[10px] font-semibold text-slate-400">3 {{ __('Lessons') }}</span>
                        </div>

                        <div class="mt-1 space-y-1">
                            <!-- Lesson 1.1 -->
                            <button type="button" @click="selectSimulation(1, 'checkout')"
                                :class="(selectedChapter === 1 && simSubMode === 'checkout') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                        :class="(selectedChapter === 1 && simSubMode === 'checkout') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                        1
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-xs sm:text-sm font-bold truncate"
                                            :class="(selectedChapter === 1 && simSubMode === 'checkout') ? 'text-white' : 'text-slate-900'">
                                            {{ __('Table Operation Checkout') }}
                                        </div>
                                        <div class="text-[11px] truncate hidden sm:block"
                                            :class="(selectedChapter === 1 && simSubMode === 'checkout') ? 'text-slate-300' : 'text-slate-500'">
                                            {{ __('Settle dining bill, complete guest payment, and reset table to available') }}
                                        </div>
                                    </div>
                                </div>
                                <div class="shrink-0">
                                    <span x-show="selectedChapter === 1 && simSubMode === 'checkout'"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                        {{ __('Active') }}
                                    </span>
                                    <span x-show="!(selectedChapter === 1 && simSubMode === 'checkout')"
                                        class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                        →
                                    </span>
                                </div>
                            </button>

                            <!-- Lesson 1.2 -->
                            <button type="button" @click="selectSimulation(1, 'cancellation')"
                                :class="(selectedChapter === 1 && simSubMode === 'cancellation') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                        :class="(selectedChapter === 1 && simSubMode === 'cancellation') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                        2
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-xs sm:text-sm font-bold truncate"
                                            :class="(selectedChapter === 1 && simSubMode === 'cancellation') ? 'text-white' : 'text-slate-900'">
                                            {{ __('Table Operation Cancellation') }}
                                        </div>
                                        <div class="text-[11px] truncate hidden sm:block"
                                            :class="(selectedChapter === 1 && simSubMode === 'cancellation') ? 'text-slate-300' : 'text-slate-500'">
                                            {{ __('Safely cancel pending table orders and restore available status') }}
                                        </div>
                                    </div>
                                </div>
                                <div class="shrink-0">
                                    <span x-show="selectedChapter === 1 && simSubMode === 'cancellation'"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                        {{ __('Active') }}
                                    </span>
                                    <span x-show="!(selectedChapter === 1 && simSubMode === 'cancellation')"
                                        class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                        →
                                    </span>
                                </div>
                            </button>

                            <!-- Lesson 1.3 -->
                            <button type="button" @click="selectSimulation(1, 'add_pax')"
                                :class="(selectedChapter === 1 && simSubMode === 'add_pax') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                        :class="(selectedChapter === 1 && simSubMode === 'add_pax') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                        3
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-xs sm:text-sm font-bold truncate"
                                            :class="(selectedChapter === 1 && simSubMode === 'add_pax') ? 'text-white' : 'text-slate-900'">
                                            {{ __('Table Operation Add more person') }}
                                        </div>
                                        <div class="text-[11px] truncate hidden sm:block"
                                            :class="(selectedChapter === 1 && simSubMode === 'add_pax') ? 'text-slate-300' : 'text-slate-500'">
                                            {{ __('Dynamically update guest count on an active seated table') }}
                                        </div>
                                    </div>
                                </div>
                                <div class="shrink-0">
                                    <span x-show="selectedChapter === 1 && simSubMode === 'add_pax'"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                        {{ __('Active') }}
                                    </span>
                                    <span x-show="!(selectedChapter === 1 && simSubMode === 'add_pax')"
                                        class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                        →
                                    </span>
                                </div>
                            </button>
                        </div>
                    </div>

                    <!-- Chapter 2 Group (Admin Only) -->
                    <template x-if="canSimChapter2">
                        <div class="p-2 sm:p-2.5">
                            <div class="px-3 py-1.5 flex items-center justify-between text-slate-400">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-slate-100 text-slate-700">
                                        {{ __('Chapter 2') }}
                                    </span>
                                    <span class="text-xs font-bold text-slate-800">{{ __('Canvas & Floor Setting') }}</span>
                                </div>
                                <span class="text-[10px] font-semibold text-slate-400">2 {{ __('Lessons') }}</span>
                            </div>

                            <div class="mt-1 space-y-1">
                                <!-- Lesson 2.1 -->
                                <button type="button" @click="selectSimulation(2, 'canvas_size')"
                                    :class="(selectedChapter === 2 && chapter2Sub === 'canvas_size') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                    class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                            :class="(selectedChapter === 2 && chapter2Sub === 'canvas_size') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                            1
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs sm:text-sm font-bold truncate"
                                                :class="(selectedChapter === 2 && chapter2Sub === 'canvas_size') ? 'text-white' : 'text-slate-900'">
                                                {{ __('Canvas Dimensions') }}
                                            </div>
                                            <div class="text-[11px] truncate hidden sm:block"
                                                :class="(selectedChapter === 2 && chapter2Sub === 'canvas_size') ? 'text-slate-300' : 'text-slate-500'">
                                                {{ __('Configure floor canvas grid width and height up to 50x50') }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shrink-0">
                                        <span x-show="selectedChapter === 2 && chapter2Sub === 'canvas_size'"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                            {{ __('Active') }}
                                        </span>
                                        <span x-show="!(selectedChapter === 2 && chapter2Sub === 'canvas_size')"
                                            class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                            →
                                        </span>
                                    </div>
                                </button>

                                <!-- Lesson 2.2 -->
                                <button type="button" @click="selectSimulation(2, 'floor_mgmt')"
                                    :class="(selectedChapter === 2 && chapter2Sub === 'floor_mgmt') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                    class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                            :class="(selectedChapter === 2 && chapter2Sub === 'floor_mgmt') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                            2
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs sm:text-sm font-bold truncate"
                                                :class="(selectedChapter === 2 && chapter2Sub === 'floor_mgmt') ? 'text-white' : 'text-slate-900'">
                                                {{ __('Floor Level Management') }}
                                            </div>
                                            <div class="text-[11px] truncate hidden sm:block"
                                                :class="(selectedChapter === 2 && chapter2Sub === 'floor_mgmt') ? 'text-slate-300' : 'text-slate-500'">
                                                {{ __('Create and manage multiple floor levels for the outlet') }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shrink-0">
                                        <span x-show="selectedChapter === 2 && chapter2Sub === 'floor_mgmt'"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                            {{ __('Active') }}
                                        </span>
                                        <span x-show="!(selectedChapter === 2 && chapter2Sub === 'floor_mgmt')"
                                            class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                            →
                                        </span>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </template>

                    <!-- Chapter 3 Group (Admin Only) -->
                    <template x-if="canSimChapter3">
                        <div class="p-2 sm:p-2.5">
                            <div class="px-3 py-1.5 flex items-center justify-between text-slate-400">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-slate-100 text-slate-700">
                                        {{ __('Chapter 3') }}
                                    </span>
                                    <span class="text-xs font-bold text-slate-800">{{ __('Tables & Sections') }}</span>
                                </div>
                                <span class="text-[10px] font-semibold text-slate-400">3 {{ __('Lessons') }}</span>
                            </div>

                            <div class="mt-1 space-y-1">
                                <!-- Lesson 3.1 -->
                                <button type="button" @click="selectSimulation(3, 'edit_modes')"
                                    :class="(selectedChapter === 3 && chapter3Sub === 'edit_modes') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                    class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                            :class="(selectedChapter === 3 && chapter3Sub === 'edit_modes') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                            1
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs sm:text-sm font-bold truncate"
                                                :class="(selectedChapter === 3 && chapter3Sub === 'edit_modes') ? 'text-white' : 'text-slate-900'">
                                                {{ __('Switch Edit Modes') }}
                                            </div>
                                            <div class="text-[11px] truncate hidden sm:block"
                                                :class="(selectedChapter === 3 && chapter3Sub === 'edit_modes') ? 'text-slate-300' : 'text-slate-500'">
                                                {{ __('Toggle smoothly between View, Table Edit, and Section Edit modes') }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shrink-0">
                                        <span x-show="selectedChapter === 3 && chapter3Sub === 'edit_modes'"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                            {{ __('Active') }}
                                        </span>
                                        <span x-show="!(selectedChapter === 3 && chapter3Sub === 'edit_modes')"
                                            class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                            →
                                        </span>
                                    </div>
                                </button>

                                <!-- Lesson 3.2 -->
                                <button type="button" @click="selectSimulation(3, 'create_items')"
                                    :class="(selectedChapter === 3 && chapter3Sub === 'create_items') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                    class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                            :class="(selectedChapter === 3 && chapter3Sub === 'create_items') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                            2
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs sm:text-sm font-bold truncate"
                                                :class="(selectedChapter === 3 && chapter3Sub === 'create_items') ? 'text-white' : 'text-slate-900'">
                                                {{ __('Create Tables & Sections') }}
                                            </div>
                                            <div class="text-[11px] truncate hidden sm:block"
                                                :class="(selectedChapter === 3 && chapter3Sub === 'create_items') ? 'text-slate-300' : 'text-slate-500'">
                                                {{ __('Add new dining tables or VIP sections with custom dimensions') }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shrink-0">
                                        <span x-show="selectedChapter === 3 && chapter3Sub === 'create_items'"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                            {{ __('Active') }}
                                        </span>
                                        <span x-show="!(selectedChapter === 3 && chapter3Sub === 'create_items')"
                                            class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                            →
                                        </span>
                                    </div>
                                </button>

                                <!-- Lesson 3.3 -->
                                <button type="button" @click="selectSimulation(3, 'drag_drop')"
                                    :class="(selectedChapter === 3 && chapter3Sub === 'drag_drop') ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                    class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                            :class="(selectedChapter === 3 && chapter3Sub === 'drag_drop') ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                            3
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs sm:text-sm font-bold truncate"
                                                :class="(selectedChapter === 3 && chapter3Sub === 'drag_drop') ? 'text-white' : 'text-slate-900'">
                                                {{ __('Drag & Drop in 2D Floor Map') }}
                                            </div>
                                            <div class="text-[11px] truncate hidden sm:block"
                                                :class="(selectedChapter === 3 && chapter3Sub === 'drag_drop') ? 'text-slate-300' : 'text-slate-500'">
                                                {{ __('Freely reposition and resize tables or VIP sections across the canvas') }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shrink-0">
                                        <span x-show="selectedChapter === 3 && chapter3Sub === 'drag_drop'"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                            {{ __('Active') }}
                                        </span>
                                        <span x-show="!(selectedChapter === 3 && chapter3Sub === 'drag_drop')"
                                            class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                            →
                                        </span>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </template>

                    <!-- Chapter 4 Group (Super Admin & Admin Only) -->
                    <template x-if="canSimChapter4">
                        <div class="p-2 sm:p-2.5">
                            <div class="px-3 py-1.5 flex items-center justify-between text-slate-400">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-slate-100 text-slate-700">
                                        {{ __('Chapter 4') }}
                                    </span>
                                    <span class="text-xs font-bold text-slate-800">{{ __('Try out simulation') }}</span>
                                </div>
                                <span class="text-[10px] font-semibold text-slate-400">1 {{ __('Sandbox') }}</span>
                            </div>

                            <div class="mt-1 space-y-1">
                                <button type="button" @click="selectSimulation(4, 'sandbox')"
                                    :class="(selectedChapter === 4) ? 'bg-slate-900 text-white shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800'"
                                    class="w-full text-left px-3 py-2.5 rounded-xl transition flex items-center justify-between gap-3 group cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 transition"
                                            :class="(selectedChapter === 4) ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 group-hover:bg-slate-200'">
                                            1
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs sm:text-sm font-bold truncate"
                                                :class="(selectedChapter === 4) ? 'text-white' : 'text-slate-900'">
                                                {{ __('Try out simulation') }}
                                            </div>
                                            <div class="text-[11px] truncate hidden sm:block"
                                                :class="(selectedChapter === 4) ? 'text-slate-300' : 'text-slate-500'">
                                                {{ __('Free sandbox mode with all features unlocked — no guidelines or restrictions') }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="shrink-0">
                                        <span x-show="selectedChapter === 4"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                            {{ __('Active') }}
                                        </span>
                                        <span x-show="selectedChapter !== 4"
                                            class="text-slate-300 group-hover:text-slate-600 transition group-hover:translate-x-0.5 text-xs font-semibold">
                                            →
                                        </span>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- CHAPTER 1 ACTIVE 2D FLOOR CANVAS -->
            <div id="sim-canvas-viewport-ch1" x-show="selectedChapter === 1" x-transition class="space-y-4 w-full max-w-full scroll-mt-20">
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
                                            <div class="space-y-1.5">
                                                <template x-if="simSubMode === 'checkout'">
                                                    <div class="space-y-0.5">
                                                        <p class="text-slate-900 leading-snug font-bold">{{ __('Table Operation Checkout') }}</p>
                                                        <p class="text-slate-900 leading-snug">{{ __('Press the green "Checkout" button to complete the dining session and log customer data.') }}</p>
                                                        <p class="text-slate-500 text-[11px] leading-snug">{{ __('If you press Cancellation, the system will ask you to press Checkout to finish the exercise.') }}</p>
                                                    </div>
                                                </template>
                                                <template x-if="simSubMode === 'cancellation'">
                                                    <div class="space-y-0.5">
                                                        <p class="text-slate-900 leading-snug font-bold">{{ __('Table Operation Cancellation') }}</p>
                                                        <p class="text-slate-900 leading-snug">{{ __('Scenario: Customer cancelled dining before ordering, or wants to move to another table.') }}</p>
                                                        <p class="text-rose-700 text-[11px] leading-snug font-semibold">{{ __('Press "Cancellation". Notice that customer data will NOT be recorded in the database.') }}</p>
                                                    </div>
                                                </template>
                                                <template x-if="simSubMode === 'add_pax'">
                                                    <div class="space-y-0.5">
                                                        <p class="text-slate-900 leading-snug font-bold">{{ __('Table Operation Add more person') }}</p>
                                                        <p class="text-slate-900 leading-snug">{{ __('More friends joined the party? Use the (+) button to add additional guests as much as you want.') }}</p>
                                                        <p class="text-slate-900 leading-snug">{{ __('Click "Update Pax" to save and complete this simulation.') }}</p>
                                                    </div>
                                                </template>

                                                <!-- Warning Alert in Speech Bubble if wrong button pressed -->
                                                <div x-show="simHintError" x-transition class="mt-1 p-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold flex items-center gap-1.5">
                                                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                                    <span x-text="simHintError"></span>
                                                </div>
                                            </div>
                                        </template>

                                        <template x-if="simStep === 5">
                                            <div class="space-y-2">
                                                <template x-if="simSubMode === 'checkout'">
                                                    <div class="space-y-1">
                                                        <p class="text-emerald-700 font-bold leading-snug">{{ __('Simulation 1.1 Complete: Checkout Recorded!') }}</p>
                                                        <p class="text-slate-700 leading-snug text-xs">{{ __('Customer dining duration and Pax have been successfully recorded in database reports.') }}</p>
                                                        <div class="pt-1 flex items-center gap-2">
                                                            <button type="button" @click="setSubMode('cancellation')"
                                                                class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                <span>{{ __('Next: Table Operation Cancellation') }} →</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                <template x-if="simSubMode === 'cancellation'">
                                                    <div class="space-y-1">
                                                        <p class="text-emerald-700 font-bold leading-snug">{{ __('Simulation 1.2 Complete: Table Cancelled!') }}</p>
                                                        <p class="text-slate-700 leading-snug text-xs">{{ __('Table released back to available without recording data in reports. Ideal for customer walkouts or table switches.') }}</p>
                                                        <div class="pt-1 flex items-center gap-2">
                                                            <button type="button" @click="setSubMode('add_pax')"
                                                                class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                <span>{{ __('Next: Table Operation Add More Person') }} →</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                <template x-if="simSubMode === 'add_pax'">
                                                    <div class="space-y-1">
                                                        <p class="text-emerald-700 font-bold leading-snug">{{ __('Simulation 1.3 Complete: Additional Pax Saved!') }}</p>
                                                        <p class="text-slate-700 leading-snug text-xs">{{ __('Total party size updated in real-time. You have mastered all Chapter 1 Table Operations!') }}</p>
                                                        <div class="pt-1 flex items-center gap-2 flex-wrap">
                                                            <template x-if="canSimChapter2">
                                                                <button type="button" @click="selectChapter(2)"
                                                                    class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                    <span>{{ __('Proceed to Chapter 2: Tables & Sections') }} →</span>
                                                                </button>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </template>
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

                            <div class="bg-slate-50 border-2 border-slate-200/80 rounded-2xl p-2.5 space-y-2 transition"
                                :class="(selectedChapter === 1 && simSubMode !== 'add_pax') ? 'opacity-60' : ''">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 leading-tight">{{ __('Add More Person') }}</span>
                                    <span x-show="selectedChapter === 1 && simSubMode !== 'add_pax'" class="text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md bg-amber-100 text-amber-800">
                                        {{ __('Disabled in this Lesson') }}
                                    </span>
                                </div>

                                <div class="flex items-center justify-between bg-white border border-slate-200 rounded-xl p-1 shadow-soft-xs">
                                    <button type="button" 
                                        :disabled="selectedChapter === 1 && simSubMode !== 'add_pax'"
                                        @click="if (simSubMode === 'checkout') { simHintError = '{{ __('In this simulation, please press the Checkout button to complete the 1st simulation.') }}'; return; } if (simSubMode === 'cancellation') { simHintError = '{{ __('In this simulation, please press the Cancellation button to practice cancelling dining sessions.') }}'; return; } if(additionalPax > 0) additionalPax--"
                                        class="w-9 h-9 rounded-lg font-bold text-base flex items-center justify-center transition shrink-0"
                                        :class="(selectedChapter === 1 && simSubMode !== 'add_pax') ? 'bg-slate-200/70 text-slate-400 cursor-not-allowed' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 active:scale-90 cursor-pointer'">-</button>

                                    <div class="text-center flex-1 px-2">
                                        <input type="number" min="0" x-model.number="additionalPax"
                                            :disabled="selectedChapter === 1 && simSubMode !== 'add_pax'"
                                            class="w-full text-xl font-black border-none focus:ring-0 p-0 text-slate-900 bg-transparent text-center tabular-nums leading-tight"
                                            :class="(selectedChapter === 1 && simSubMode !== 'add_pax') ? 'text-slate-400 cursor-not-allowed' : ''">
                                    </div>

                                    <button type="button" 
                                        :disabled="selectedChapter === 1 && simSubMode !== 'add_pax'"
                                        @click="if (simSubMode === 'checkout') { simHintError = '{{ __('In this simulation, please press the Checkout button to complete the 1st simulation.') }}'; return; } if (simSubMode === 'cancellation') { simHintError = '{{ __('In this simulation, please press the Cancellation button to practice cancelling dining sessions.') }}'; return; } additionalPax++"
                                        class="w-9 h-9 rounded-lg font-bold text-base flex items-center justify-center transition shrink-0"
                                        :class="(selectedChapter === 1 && simSubMode !== 'add_pax') ? 'bg-slate-200/70 text-slate-400 cursor-not-allowed' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 active:scale-90 cursor-pointer'">+</button>
                                </div>

                                <button type="button" 
                                    :disabled="selectedChapter === 1 && simSubMode !== 'add_pax'"
                                    @click="if (simSubMode === 'checkout') { simHintError = '{{ __('In this simulation, please press the Checkout button to complete the 1st simulation.') }}'; return; } if (simSubMode === 'cancellation') { simHintError = '{{ __('In this simulation, please press the Cancellation button to practice cancelling dining sessions.') }}'; return; } handleSaveAdditionalPax()"
                                    class="w-full text-xs font-bold py-2.5 px-3 rounded-xl transition shadow-xs flex items-center justify-center"
                                    :class="(selectedChapter === 1 && simSubMode !== 'add_pax') ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-slate-900 hover:bg-slate-800 text-white active:scale-95 cursor-pointer'">
                                    <template x-if="additionalPax > 0">
                                        <span>+{{ __('Add') }} <strong x-text="additionalPax"></strong> {{ __('Pax') }} (<span x-text="initialPax + additionalPax"></span> {{ __('Pax Total') }})</span>
                                    </template>
                                    <template x-if="!additionalPax || additionalPax <= 0">
                                        <span>{{ __('Update Pax') }} (<span x-text="initialPax"></span> {{ __('Pax Total') }})</span>
                                    </template>
                                </button>
                            </div>

                            <!-- Hint Alert if wrong button pressed -->
                            <div x-show="simHintError" x-transition class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs font-semibold flex items-center gap-2">
                                <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <span x-text="simHintError"></span>
                            </div>

                            <!-- Action Buttons side-by-side -->
                            <div class="grid grid-cols-2 gap-2 pt-0.5">
                                <button type="button" @click="handleSimCancel()"
                                    class="w-full h-11 bg-white hover:bg-rose-50 text-rose-700 hover:text-rose-800 text-xs font-bold px-2 rounded-xl transition border border-rose-200 shadow-soft-2xs active:scale-95 flex items-center justify-center gap-1.5 cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                    <span class="truncate">{{ __('Cancellation') }}</span>
                                </button>

                                <button type="button" @click="handleSimCheckout()"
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

            <!-- ============================================================= -->
            <!-- CHAPTER 2, 3 & 4: CANVAS & FLOOR SETTING / TABLES & SECTIONS  -->
            <!-- ============================================================= -->
            <div id="sim-canvas-viewport-ch23" x-show="selectedChapter === 2 || selectedChapter === 3 || selectedChapter === 4" x-transition class="space-y-4 w-full max-w-full scroll-mt-20">
                
                <div class="flex flex-col lg:flex-row gap-6 items-start w-full max-w-full">

                    <!-- LEFT COLUMN: EDIT MODES + TABLE INVENTORY + SECTION INVENTORY -->
                    <div class="order-2 lg:order-1 w-full lg:w-[320px] shrink-0 space-y-4">
                        
                        <!-- EDIT MODE SWITCHER -->
                        <div class="bg-white p-1 rounded-2xl border border-slate-200/80 shadow-soft-xs flex flex-col">
                            <div class="flex bg-slate-100 p-1 rounded-xl">
                                <button type="button" 
                                    :disabled="selectedChapter === 2"
                                    @click="if (selectedChapter !== 2) setCh3EditMode('view')"
                                    :class="[
                                        selectedChapter === 2 ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
                                        simEditMode === 'view' ? 'bg-white shadow text-slate-900 font-bold' : 'text-slate-500 hover:text-slate-700 font-semibold',
                                        (selectedChapter === 3 && chapter3Sub === 'edit_modes' && simCh3Step === 3) ? 'ring-2 ring-indigo-500 border border-indigo-500' : ''
                                    ]"
                                    class="flex-1 py-1.5 text-[11px] rounded-lg transition">{{ __('View') }}</button>
                                <button type="button" 
                                    :disabled="selectedChapter === 2"
                                    @click="if (selectedChapter !== 2) setCh3EditMode('table')"
                                    :class="[
                                        selectedChapter === 2 ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
                                        simEditMode === 'table' ? 'bg-white shadow text-slate-900 font-bold' : 'text-slate-500 hover:text-slate-700 font-semibold',
                                        (selectedChapter === 3 && chapter3Sub === 'edit_modes' && simCh3Step === 1) ? 'ring-2 ring-indigo-500 border border-indigo-500' : ''
                                    ]"
                                    class="flex-1 py-1.5 text-[11px] rounded-lg transition">{{ __('Table Edit') }}</button>
                                <button type="button" 
                                    :disabled="selectedChapter === 2"
                                    @click="if (selectedChapter !== 2) setCh3EditMode('section')"
                                    :class="[
                                        selectedChapter === 2 ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
                                        simEditMode === 'section' ? 'bg-white shadow text-slate-900 font-bold' : 'text-slate-500 hover:text-slate-700 font-semibold',
                                        (selectedChapter === 3 && chapter3Sub === 'edit_modes' && simCh3Step === 2) ? 'ring-2 ring-indigo-500 border border-indigo-500' : ''
                                    ]"
                                    class="flex-1 py-1.5 text-[11px] rounded-lg transition">{{ __('Section Edit') }}</button>
                            </div>
                        </div>

                        <!-- TABLE INVENTORY TRAY -->
                        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-soft-xs space-y-3">
                            <button type="button" 
                                :disabled="selectedChapter === 2"
                                @click="if (selectedChapter !== 2) openNewTableModal()"
                                :class="[
                                    selectedChapter === 2 ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer active:scale-98',
                                    (selectedChapter === 3 && chapter3Sub === 'create_items' && simCh3Step === 1) ? 'ring-2 ring-indigo-500 border-2 border-indigo-500' : ''
                                ]"
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold py-2.5 sm:py-3 px-3.5 sm:px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                </svg>
                                <span>{{ __('Create New Table') }}</span>
                            </button>

                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                                <h3 class="font-bold text-slate-800 text-[11px] tracking-wider uppercase">{{ __('Table Inventory') }}</h3>
                            </div>

                            <div class="space-y-2 max-h-[260px] sm:max-h-[380px] overflow-y-auto p-2 sm:p-2.5 border border-dashed border-slate-200/90 rounded-xl bg-slate-50/70"
                                @dragover.prevent
                                @drop.prevent="if (selectedChapter !== 2) { let type = $event.dataTransfer.getData('type'); if (type === 'placed_table') { unplaceSimTable(parseInt($event.dataTransfer.getData('tableId'))); } }">
                                <template x-for="t in simUnplacedTables" :key="'unp_t_' + t.id">
                                    <div class="bg-white border border-slate-200/90 shadow-soft-xs hover:border-slate-400 hover:shadow-sm rounded-xl px-2.5 py-2 sm:px-3 sm:py-2.5 flex items-center justify-between gap-2 transition select-none"
                                        :draggable="selectedChapter === 3 || selectedChapter === 4"
                                        @dragstart="if (selectedChapter === 2) { $event.preventDefault(); return; } $event.dataTransfer.setData('type', 'unplaced_table'); $event.dataTransfer.setData('tableId', t.id); $event.dataTransfer.setData('w', t.width || 2); $event.dataTransfer.setData('h', t.height || 2); $event.dataTransfer.setData('ox', '0'); $event.dataTransfer.setData('oy', '0');">
                                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                            <div class="w-4 h-4 bg-slate-800 shrink-0"
                                                :class="t.shape === 'circle' ? 'rounded-full' : (t.shape === 'triangle' ? '' : 'rounded-sm')"
                                                :style="t.shape === 'triangle' ? 'clip-path: polygon(50% 0%, 0% 100%, 100% 100%);' : ''"></div>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-bold text-slate-900 truncate" x-text="t.table_number"></p>
                                                <p class="text-[10px] text-slate-500 font-medium truncate" x-text="t.capacity + ' {{ __('Pax') }} (' + (t.width || 2) + '×' + (t.height || 2) + ')'"></p>
                                            </div>
                                        </div>
                                        <button type="button" 
                                            :disabled="selectedChapter === 2"
                                            @click="if (selectedChapter === 3 || selectedChapter === 4) placeSimTable(t)"
                                            :class="[
                                                selectedChapter === 2 ? 'opacity-50 cursor-not-allowed' : 'cursor-grab active:cursor-grabbing',
                                                (selectedChapter === 3 && chapter3Sub === 'drag_drop' && simCh3Step === 1) ? 'ring-2 ring-indigo-500 border-indigo-500 bg-indigo-50 text-indigo-700 font-black' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 border-slate-200 font-bold'
                                            ]"
                                            class="text-[11px] border px-2 py-1 rounded-lg transition flex items-center gap-1 shrink-0">
                                            <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16" />
                                            </svg>
                                            <span>{{ __('Drag me') }}</span>
                                        </button>
                                    </div>
                                </template>

                                <div x-show="simUnplacedTables.length === 0" class="text-center py-6 px-2">
                                    <div class="w-7 h-7 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-1.5 text-xs font-bold">✓</div>
                                    <p class="text-xs text-slate-500 font-medium">{{ __('No Available Tables') }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION INVENTORY TRAY -->
                        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-soft-xs space-y-3">
                            <button type="button" 
                                :disabled="selectedChapter === 2"
                                @click="if (selectedChapter !== 2) openNewSectionModal()"
                                :class="[
                                    selectedChapter === 2 ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer active:scale-98',
                                    (selectedChapter === 3 && chapter3Sub === 'create_items' && simCh3Step === 2) ? 'ring-2 ring-indigo-500 border-2 border-indigo-500' : ''
                                ]"
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold py-2.5 sm:py-3 px-3.5 sm:px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                </svg>
                                <span>{{ __('Create New Section') }}</span>
                            </button>

                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                                <h3 class="font-bold text-slate-800 text-[11px] tracking-wider uppercase">{{ __('Section Inventory') }}</h3>
                            </div>

                            <div class="space-y-2 max-h-[260px] sm:max-h-[380px] overflow-y-auto p-2 sm:p-2.5 border border-dashed border-slate-200/90 rounded-xl bg-slate-50/70"
                                @dragover.prevent
                                @drop.prevent="if (selectedChapter !== 2) { let type = $event.dataTransfer.getData('type'); if (type === 'placed_section') { unplaceSimSection(parseInt($event.dataTransfer.getData('sectionId'))); } }">
                                <template x-for="s in simUnplacedSections" :key="'unp_s_' + s.id">
                                    <div class="bg-white border border-slate-200/90 shadow-soft-xs hover:border-slate-400 hover:shadow-sm rounded-xl px-2.5 py-2 sm:px-3 sm:py-2.5 flex items-center justify-between gap-2 transition select-none"
                                        :draggable="selectedChapter === 3 || selectedChapter === 4"
                                        @dragstart="if (selectedChapter === 2) { $event.preventDefault(); return; } $event.dataTransfer.setData('type', 'unplaced_section'); $event.dataTransfer.setData('sectionId', s.id); $event.dataTransfer.setData('w', s.w || 5); $event.dataTransfer.setData('h', s.h || 5); $event.dataTransfer.setData('ox', '0'); $event.dataTransfer.setData('oy', '0');">
                                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                            <div class="w-4 h-4 rounded-sm shrink-0 shadow-xs" :style="{ backgroundColor: getSectionHex(s.color) }"></div>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-bold text-slate-900 truncate" x-text="s.name"></p>
                                                <p class="text-[10px] text-slate-500 font-medium truncate" x-text="s.w + '×' + s.h"></p>
                                            </div>
                                        </div>
                                        <button type="button" 
                                            :disabled="selectedChapter === 2"
                                            @click="if (selectedChapter === 3 || selectedChapter === 4) placeSimSection(s)"
                                            :class="[
                                                selectedChapter === 2 ? 'opacity-50 cursor-not-allowed' : 'cursor-grab active:cursor-grabbing',
                                                (selectedChapter === 3 && chapter3Sub === 'drag_drop' && simCh3Step === 2) ? 'ring-2 ring-indigo-500 border-indigo-500 bg-indigo-50 text-indigo-700 font-black' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 border-slate-200 font-bold'
                                            ]"
                                            class="text-[11px] border px-2 py-1 rounded-lg transition flex items-center gap-1 shrink-0">
                                            <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16" />
                                            </svg>
                                            <span>{{ __('Drag me') }}</span>
                                        </button>
                                    </div>
                                </template>

                                <div x-show="simUnplacedSections.length === 0" class="text-center py-6 px-2">
                                    <div class="w-7 h-7 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-1.5 text-xs font-bold">✓</div>
                                    <p class="text-xs text-slate-500 font-medium">{{ __('No Available Sections') }}</p>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- RIGHT COLUMN: 2D FLOOR PLAN CANVAS WORKSPACE -->
                    <div class="order-1 lg:order-2 flex-1 min-w-0 w-full space-y-3">
                        
                        <!-- Map Toolbar Bar -->
                        <div class="bg-white p-3 sm:p-4 rounded-2xl border border-slate-200/80 shadow-soft-xs flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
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
                                <div class="flex sm:hidden items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80 shrink-0">
                                    <button type="button" @click="simZoom = Math.max(0.5, simZoom - 0.1)"
                                        class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">-</button>
                                    <span class="text-xs font-semibold text-slate-800 w-11 text-center tabular-nums" x-text="Math.round(simZoom * 100) + '%'"></span>
                                    <button type="button" @click="simZoom = Math.min(1.5, simZoom + 0.1)"
                                        class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">+</button>
                                </div>
                            </div>

                            <!-- Floor Selector + Gear Settings Button + Desktop Zoom Controls -->
                            <div class="flex flex-wrap items-center justify-start sm:justify-end gap-2 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100 w-full sm:w-auto">
                                
                                <!-- Floor Switcher Dropdown (No Outlet Dropdown!) -->
                                <select x-model="activeSimFloorId" @change="switchFloor(parseInt(activeSimFloorId))"
                                    class="text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-slate-900 shadow-soft-xs h-9 transition cursor-pointer"
                                    title="{{ __('Choose Floor') }}">
                                    <template x-for="fl in simFloors" :key="fl.id">
                                        <option :value="fl.id" x-text="fl.name + ' ({{ __('Fl.') }} ' + fl.floor_number + ')'"></option>
                                    </template>
                                </select>

                                <!-- Gear Icon Settings Button -->
                                <button type="button" @click="openCanvasModal()"
                                    :class="(selectedChapter === 2 && simCh2Step === 1) ? 'ring-2 ring-indigo-500 border-indigo-500 bg-indigo-50' : 'bg-white hover:bg-slate-50 border-slate-200'"
                                    class="inline-flex items-center justify-center w-9 h-9 text-slate-700 rounded-xl transition border shadow-soft-xs active:scale-95 shrink-0 cursor-pointer"
                                    title="{{ __('Canvas & Floor Settings') }}">
                                    <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                </button>

                                <!-- Desktop Zoom Controls -->
                                <div class="hidden sm:flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80 shrink-0">
                                    <button type="button" @click="simZoom = Math.max(0.5, simZoom - 0.1)"
                                        class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">-</button>
                                    <span class="text-xs font-semibold text-slate-800 w-11 text-center tabular-nums" x-text="Math.round(simZoom * 100) + '%'"></span>
                                    <button type="button" @click="simZoom = Math.min(1.5, simZoom + 0.1)"
                                        class="w-7 h-7 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-sm flex items-center justify-center border border-slate-200 shadow-soft-xs active:scale-90 transition cursor-pointer">+</button>
                                </div>
                            </div>
                        </div>

                        <!-- Canvas Board with Popping Comic Speech Bubble -->
                        <div class="bg-slate-950 rounded-2xl border border-slate-200/80 shadow-soft-xs overflow-hidden p-3 sm:p-6 space-y-4">
                            
                            <!-- SPEECH BUBBLE FOR CHAPTER 2 & CHAPTER 3 -->
                            <div x-show="selectedChapter === 2 || selectedChapter === 3" class="w-full max-w-lg mx-auto">
                                <!-- Minimized State -->
                                <div x-show="bubbleMinimizedCh23" x-transition class="flex justify-center">
                                    <button type="button" @click="bubbleMinimizedCh23 = false"
                                        class="bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold px-4 py-1.5 rounded-xl shadow-md border border-slate-800 transition active:scale-95 cursor-pointer">
                                        {{ __('Open Guide') }}
                                    </button>
                                </div>

                                <!-- Expanded Speech Bubble -->
                                <div x-show="!bubbleMinimizedCh23" x-transition class="relative w-full drop-shadow-xl">
                                    <div class="bg-white rounded-2xl sm:rounded-3xl border-2 border-indigo-500 shadow-indigo-500/10 p-3.5 sm:p-4 text-slate-900">
                                        
                                        <!-- Top Bar: Badge & Controls (<, >, Step Counter, Reset, Minimize) -->
                                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2 mb-2">
                                            <template x-if="selectedChapter === 2">
                                                <span class="text-[10px] sm:text-[11px] font-black uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800"
                                                    x-text="chapter2Sub === 'canvas_size' ? '{{ __('CANVAS SIZING') }} · STEP ' + simCh2Step + ' OF 3' : '{{ __('FLOOR LEVEL') }} · STEP ' + simCh2Step + ' OF 3'">
                                                </span>
                                            </template>
                                            <template x-if="selectedChapter === 3">
                                                <span class="text-[10px] sm:text-[11px] font-black uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800"
                                                    x-text="chapter3Sub === 'edit_modes' ? '{{ __('EDIT MODES') }} · STEP ' + simCh3Step + ' OF 4' : (chapter3Sub === 'create_items' ? '{{ __('CREATE ITEMS') }} · STEP ' + simCh3Step + ' OF 3' : '{{ __('DRAG & DROP') }} · STEP ' + simCh3Step + ' OF 3')">
                                                </span>
                                            </template>

                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <!-- < Back Button -->
                                                <button type="button" @click="prevSimStepCh23()" 
                                                    :disabled="(selectedChapter === 2 ? simCh2Step <= 1 : simCh3Step <= 1) || canvasSettingsModalOpen || simNewTableModalOpen || simNewSectionModalOpen"
                                                    title="{{ __('Previous Step') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs transition border cursor-pointer"
                                                    :class="((selectedChapter === 2 ? simCh2Step <= 1 : simCh3Step <= 1) || canvasSettingsModalOpen || simNewTableModalOpen || simNewSectionModalOpen) ? 'opacity-30 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-slate-900 hover:bg-slate-800 text-white border-slate-900 shadow-2xs active:scale-95'">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                                                </button>

                                                <!-- Step Indicator -->
                                                <span class="text-xs font-black text-slate-700 px-1 tabular-nums"
                                                    x-text="selectedChapter === 2 ? (simCh2Step >= 3 ? '✓' : simCh2Step + '/3') : (chapter3Sub === 'edit_modes' ? (simCh3Step >= 4 ? '✓' : simCh3Step + '/4') : (simCh3Step >= 3 ? '✓' : simCh3Step + '/3'))">
                                                </span>

                                                <!-- > Next Button -->
                                                <button type="button" @click="nextSimStepCh23()" 
                                                    :disabled="(selectedChapter === 2 ? simCh2Step >= 3 : (chapter3Sub === 'edit_modes' ? simCh3Step >= 4 : simCh3Step >= 3)) || canvasSettingsModalOpen || simNewTableModalOpen || simNewSectionModalOpen"
                                                    title="{{ __('Next Step') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs transition border cursor-pointer"
                                                    :class="((selectedChapter === 2 ? simCh2Step >= 3 : (chapter3Sub === 'edit_modes' ? simCh3Step >= 4 : simCh3Step >= 3)) || canvasSettingsModalOpen || simNewTableModalOpen || simNewSectionModalOpen) ? 'opacity-30 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-slate-900 hover:bg-slate-800 text-white border-slate-900 shadow-2xs active:scale-95'">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                                </button>

                                                <div class="w-px h-4 bg-slate-200 mx-0.5"></div>

                                                <!-- Reset Button -->
                                                <button type="button" @click="selectedChapter === 2 ? resetCh2Simulation() : resetCh3Simulation()" title="{{ __('Reset Tutorial') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center bg-slate-900 hover:bg-slate-800 text-white border border-slate-900 shadow-2xs transition active:scale-95 cursor-pointer">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                </button>

                                                <!-- Minimize Button -->
                                                <button type="button" @click="bubbleMinimizedCh23 = true" title="{{ __('Minimize bubble') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center bg-slate-900 hover:bg-slate-800 text-white border border-slate-900 shadow-2xs transition active:scale-95 cursor-pointer">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- CHAPTER 2 CONTENT -->
                                        <template x-if="selectedChapter === 2">
                                            <div class="space-y-1 text-xs sm:text-sm font-semibold text-slate-900 py-0.5">
                                                <!-- Lesson 2.1: Canvas Dimensions -->
                                                <template x-if="chapter2Sub === 'canvas_size'">
                                                    <div class="space-y-1">
                                                        <template x-if="simCh2Step === 1">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Canvas dimensions are uninitialized (0 × 0) as shown on the floor canvas below.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Click "Set Dimensions (X × Y)" on the canvas or the Gear icon ⚙ in the toolbar above.') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Tap either highlighted button to begin') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh2Step === 2">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('In the modal, look at "Canvas Size" on the right side.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Enter Width and Height (e.g. 8 Columns and 8 Rows).') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Click "Apply Dimensions" to initialize your floor grid') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh2Step === 3">
                                                            <div class="space-y-2">
                                                                <p class="text-emerald-700 font-bold leading-snug">{{ __('Canvas Initialized Successfully to ') }} <span x-text="simGridW + ' × ' + simGridH"></span>!</p>
                                                                <p class="text-slate-700 text-xs leading-snug">{{ __('The 2D floor grid is now active and ready for dining tables.') }}</p>
                                                                <div class="pt-1 flex items-center gap-2">
                                                                    <button type="button" @click="selectSimulation(2, 'floor_mgmt')"
                                                                        class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                        <span>{{ __('Next: Floor Level Management') }} →</span>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>

                                                <!-- Lesson 2.2: Floor Management -->
                                                <template x-if="chapter2Sub === 'floor_mgmt'">
                                                    <div class="space-y-1">
                                                        <template x-if="simCh2Step === 1">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Stores with multiple floors or rooftops can configure separate floor levels.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Click the Gear icon ⚙ in the toolbar above to open Canvas & Floor Settings.') }}</p>
                                                                <p class="text-slate-500 text-[11px] leading-snug">{{ __('Each floor maintains its own isolated tables, sections, and canvas grid size.') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh2Step === 2">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Under "Add New Floor" on the left column, enter Floor Name (e.g. "2nd Floor VIP").') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Enter Floor Number and grid dimensions.') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Click "Create Floor" to add it to your outlet') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh2Step === 3">
                                                            <div class="space-y-2">
                                                                <p class="text-emerald-700 font-bold leading-snug">{{ __('Floor Level Created!') }}</p>
                                                                <p class="text-slate-700 text-xs leading-snug">{{ __('Notice your new floor is now active and selectable in the floor dropdown above!') }}</p>
                                                                <div class="pt-1 flex items-center gap-2 flex-wrap">
                                                                    <template x-if="canSimChapter3">
                                                                        <button type="button" @click="selectChapter(3)"
                                                                            class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                            <span>{{ __('Proceed to Chapter 3: Tables & Sections') }} →</span>
                                                                        </button>
                                                                    </template>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>

                                        <!-- CHAPTER 3 CONTENT -->
                                        <template x-if="selectedChapter === 3">
                                            <div class="space-y-1 text-xs sm:text-sm font-semibold text-slate-900 py-0.5">
                                                <!-- Lesson 3.1: Edit Modes -->
                                                <template x-if="chapter3Sub === 'edit_modes'">
                                                    <div class="space-y-1">
                                                        <template x-if="simCh3Step === 1">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Currently in "View Mode" (Live cashier mode for customer seating).') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('To position, move, or resize dining tables, enter Table Edit mode.') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Click "Table Edit" on the top-left mode switcher') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh3Step === 2">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Table Edit mode active! Tables can be positioned and resized via bottom-right white circle handles.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('To configure colored room zones and boundaries, enter Section Edit mode.') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Click "Section Edit" on the top-left mode switcher') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh3Step === 3">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Section Edit mode active! Room zones can be moved or resized via bottom-right white circle handles.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Once floor adjustments are done, return to cashier View Mode.') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Click "View" on the mode switcher') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh3Step === 4">
                                                            <div class="space-y-2">
                                                                <p class="text-emerald-700 font-bold leading-snug">{{ __('Edit Modes Mastered!') }}</p>
                                                                <p class="text-slate-700 text-xs leading-snug">{{ __('Separating edit modes prevents accidental table displacement during rush hours.') }}</p>
                                                                <div class="pt-1 flex items-center gap-2">
                                                                    <button type="button" @click="selectSimulation(3, 'create_items')"
                                                                        class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                        <span>{{ __('Next: Create Tables & Sections') }} →</span>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>

                                                <!-- Lesson 3.2: Create Items -->
                                                <template x-if="chapter3Sub === 'create_items'">
                                                    <div class="space-y-1">
                                                        <template x-if="simCh3Step === 1">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('New tables and room boundaries are authored from the sidebar inventory.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Click "+ Create New Table" in the left sidebar to author a dining table.') }}</p>
                                                                <p class="text-slate-500 text-[11px] leading-snug">{{ __('Set chair capacity and table number') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh3Step === 2">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Table added to Table Inventory!') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Now click "+ Create New Section" in the left sidebar to define a room area.') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Choose a color theme and save') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh3Step === 3">
                                                            <div class="space-y-2">
                                                                <p class="text-emerald-700 font-bold leading-snug">{{ __('Tables & Sections Created Successfully!') }}</p>
                                                                <p class="text-slate-700 text-xs leading-snug">{{ __('Both items are safely stored in your unplaced inventory drawers ready to be positioned.') }}</p>
                                                                <div class="pt-1 flex items-center gap-2">
                                                                    <button type="button" @click="selectSimulation(3, 'drag_drop')"
                                                                        class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                        <span>{{ __('Next: Drag & Drop Placement') }} →</span>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>

                                                <!-- Lesson 3.3: Drag & Drop -->
                                                <template x-if="chapter3Sub === 'drag_drop'">
                                                    <div class="space-y-1">
                                                        <template x-if="simCh3Step === 1">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Look at the unplaced table in your Table Inventory on the left.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Click "Drag me" on the table to position it onto the 2D floor grid.') }}</p>
                                                                <p class="text-slate-500 text-[11px] leading-snug">{{ __('Tables automatically snap to grid coordinates') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh3Step === 2">
                                                            <div class="space-y-1">
                                                                <p class="text-slate-900 leading-snug">{{ __('Table placed on grid! Now place the colored room section.') }}</p>
                                                                <p class="text-slate-900 leading-snug">{{ __('Click "Drag me" on the room section in Section Inventory.') }}</p>
                                                                <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Sections render colored background zones underneath tables') }}</p>
                                                            </div>
                                                        </template>
                                                        <template x-if="simCh3Step === 3">
                                                            <div class="space-y-2">
                                                                <p class="text-emerald-700 font-bold leading-snug">{{ __('Congratulations! 2D Floor Plan Mastered!') }}</p>
                                                                <p class="text-slate-700 text-xs leading-snug">{{ __('You have completed Canvas Dimensions, Floor Management, Edit Modes, Item Creation, and Layout Placement!') }}</p>
                                                                <div class="pt-1 flex flex-wrap items-center gap-2">
                                                                    <template x-if="canSimChapter4">
                                                                        <button type="button" @click="selectChapter(4)"
                                                                            class="px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                            <span>{{ __('Proceed to Chapter 4: Try out simulation →') }}</span>
                                                                        </button>
                                                                    </template>
                                                                    <button type="button" @click="selectChapter(1)"
                                                                        class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-2xs transition active:scale-95 flex items-center gap-1.5 cursor-pointer">
                                                                        <span>{{ __('Back to Chapter 1: Table Operations') }}</span>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>

                                    </div>
                                    <!-- Tail -->
                                    <div class="flex justify-center -mt-[1px]">
                                        <div class="w-4 h-4 bg-white border-b-2 border-r-2 border-indigo-500 transform rotate-45 -translate-y-2 origin-center shadow-xs"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- CHAPTER 4 TOP BANNER (Free Sandbox Mode - No Guidelines) -->
                            <div x-show="selectedChapter === 4" x-transition class="w-full max-w-2xl mx-auto">
                                <div class="flex flex-col sm:flex-row items-center justify-between gap-3 bg-slate-900 border border-slate-800 rounded-2xl px-4 py-3 shadow-lg text-white">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-xl bg-emerald-500/20 border border-emerald-500/30 flex items-center justify-center text-emerald-400 font-bold text-xs shrink-0">
                                            ★
                                        </div>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-bold text-white">{{ __('Chapter 4: Try Out Simulation') }}</span>
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                                    {{ __('Free Sandbox') }}
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-slate-400 font-normal mt-0.5">
                                                {{ __('No guidelines or restrictions. Freely design floors, create tables, and test cashier operations.') }}
                                            </p>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
                                        <button type="button" @click="resetCh4Simulation()"
                                            class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 shadow-2xs transition flex items-center gap-1.5 active:scale-95 cursor-pointer">
                                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <span>{{ __('Reset Sandbox') }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- CANVAS BODY: UNINITIALIZED EMPTY STATE (EXACT MATCH SCREENSHOT 1) -->
                            <div x-show="simGridW === 0 || simGridH === 0"
                                class="w-full py-16 flex flex-col items-center justify-center text-center p-6 space-y-3">
                                <div class="w-12 h-12 rounded-2xl bg-slate-900 border border-slate-800 flex items-center justify-center text-slate-500">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-slate-200">{{ __('Canvas dimensions uninitialized') }}</p>
                                    <p class="text-xs text-slate-400 mt-1 max-w-xs mx-auto">{{ __('Set grid dimensions to begin mapping tables.') }}</p>
                                </div>
                                <button type="button" @click="openCanvasModal()"
                                    :class="(selectedChapter === 2 && chapter2Sub === 'canvas_size' && simCh2Step === 1) ? 'ring-2 ring-indigo-500 border border-indigo-500 shadow-md' : ''"
                                    class="bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold px-4 py-2.5 rounded-xl shadow transition cursor-pointer active:scale-95">
                                    {{ __('Set Dimensions (X × Y)') }}
                                </button>
                            </div>

                            <!-- CANVAS BODY: INITIALIZED 2D GRID -->
                            <div x-show="simGridW > 0 && simGridH > 0"
                                class="flex items-center justify-center overflow-auto p-2 sm:p-4 w-full">
                                <div class="inline-grid border border-slate-800 relative select-none shadow-2xl rounded-xl p-1 bg-slate-900/60"
                                    @dragover.prevent
                                    @drop.prevent="handleSimGridDrop($event)"
                                    :style="'grid-template-columns: repeat(' + simGridW + ', 38px); grid-template-rows: repeat(' + simGridH + ', 38px); gap: 2px; background-color: #0f172a; width: max-content; height: max-content; min-width: max-content; min-height: max-content; transform: scale(' + simZoom + '); transform-origin: center center;'">
                                    
                                    <template x-for="r in simGridH" :key="'r' + r">
                                        <template x-for="c in simGridW" :key="'r' + r + 'c' + c">
                                            <div class="border border-slate-800/80 bg-slate-900 w-[38px] h-[38px]"
                                                :style="'grid-column: ' + c + '; grid-row: ' + r + ';'">
                                            </div>
                                        </template>
                                    </template>

                                    <!-- Placed Sections (Underneath) -->
                                    <template x-for="s in simPlacedCh3Sections" :key="'placed_sec_' + s.id">
                                        <div class="absolute border-2 rounded-xl transition-all"
                                            :draggable="simEditMode === 'section' && !isResizingSimSection"
                                            @dragstart="if (simEditMode !== 'section' || isResizingSimSection) { $event.preventDefault(); return; } let r = $event.currentTarget.getBoundingClientRect(); let z = simZoom || 1; let c = 40 * z; $event.dataTransfer.setData('type', 'placed_section'); $event.dataTransfer.setData('sectionId', s.id); $event.dataTransfer.setData('w', s.w || 5); $event.dataTransfer.setData('h', s.h || 5); $event.dataTransfer.setData('ox', Math.floor(($event.clientX - r.left)/c)); $event.dataTransfer.setData('oy', Math.floor(($event.clientY - r.top)/c));"
                                            :class="simEditMode === 'section' ? 'ring-2 ring-indigo-400 cursor-move z-20' : 'opacity-70 z-0'"
                                            :style="'grid-column: ' + s.x + ' / span ' + s.w + '; grid-row: ' + s.y + ' / span ' + s.h + '; width: calc((' + s.w + ' * 38px) + ((' + s.w + ' - 1) * 2px)); height: calc((' + s.h + ' * 38px) + ((' + s.h + ' - 1) * 2px)); background-color: ' + getSectionHex(s.color) + '26; border-color: ' + getSectionHex(s.color) + 'cc; color: ' + getSectionHex(s.color) + ';'">
                                            <div class="w-full h-full relative group">
                                                <span class="block p-1.5 text-[10px] font-black uppercase tracking-wider" x-text="s.name + ' (' + s.w + '×' + s.h + ')'"></span>

                                                <!-- Resize Handle (bottom-right white circle) -->
                                                <template x-if="simEditMode === 'section'">
                                                    <div class="absolute -bottom-[3px] -right-[3px] w-[14px] h-[14px] bg-white border-2 border-slate-900 rounded-full cursor-se-resize shadow-md pointer-events-auto z-30"
                                                        @mousedown.stop.prevent="startSimSectionResize($event, s.id, s.x, s.y, s.w, s.h)"
                                                        @click.stop=""
                                                        title="{{ __('Drag to resize section') }}"></div>
                                                </template>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- Placed Tables -->
                                    <template x-for="t in simPlacedCh3Tables" :key="'placed_t_' + t.id">
                                        <div class="relative border flex flex-col items-center justify-center transition-all select-none"
                                            :draggable="simEditMode === 'table' && !isResizingSimTable"
                                            @click="if (simEditMode === 'view' && selectedChapter === 4) handleTableClickInViewMode(t)"
                                            @dragstart="if (simEditMode !== 'table' || isResizingSimTable) { $event.preventDefault(); return; } let r = $event.currentTarget.getBoundingClientRect(); let z = simZoom || 1; let c = 40 * z; $event.dataTransfer.setData('type', 'placed_table'); $event.dataTransfer.setData('tableId', t.id); $event.dataTransfer.setData('w', t.width || 2); $event.dataTransfer.setData('h', t.height || 2); $event.dataTransfer.setData('ox', Math.floor(($event.clientX - r.left)/c)); $event.dataTransfer.setData('oy', Math.floor(($event.clientY - r.top)/c));"
                                            :class="[
                                                t.shape === 'circle' ? 'rounded-full' : (t.shape === 'triangle' ? '' : 'rounded-xl'),
                                                (t.status === 'occupied') ? 'border-rose-500 bg-rose-950/90 text-rose-300' : 'border-emerald-500 bg-emerald-950/90 text-emerald-300',
                                                simEditMode === 'table' ? 'ring-2 ring-emerald-400 cursor-move z-30' : (simEditMode === 'section' ? 'opacity-30 blur-[0.5px] z-10' : (selectedChapter === 4 ? 'cursor-pointer hover:scale-[1.02] hover:shadow-lg active:scale-95 z-20' : 'z-20'))
                                            ]"
                                            :style="'grid-column: ' + t.grid_x + ' / span ' + (t.width || 2) + '; grid-row: ' + t.grid_y + ' / span ' + (t.height || 2) + '; width: calc((' + (t.width || 2) + ' * 38px) + ((' + (t.width || 2) + ' - 1) * 2px)); height: calc((' + (t.height || 2) + ' * 38px) + ((' + (t.height || 2) + ' - 1) * 2px));' + (t.shape === 'triangle' ? ' clip-path: polygon(50% 0%, 0% 100%, 100% 100%); padding-top: 10px;' : '')">
                                            <p class="font-extrabold text-white text-xs leading-none" x-text="t.table_number"></p>
                                            <template x-if="t.status === 'occupied'">
                                                <p class="text-[9px] text-rose-300 font-bold mt-0.5" x-text="t.pax + ' Pax (Occupied)'"></p>
                                            </template>
                                            <template x-if="t.status !== 'occupied'">
                                                <p class="text-[9px] text-emerald-400 font-bold mt-0.5" x-text="t.capacity + ' Pax (' + (t.width || 2) + '×' + (t.height || 2) + ')'"></p>
                                            </template>

                                            <!-- Resize Handle (bottom-right white circle) -->
                                            <template x-if="simEditMode === 'table'">
                                                <div class="absolute -bottom-[3px] -right-[3px] w-[14px] h-[14px] bg-white border-2 border-slate-900 rounded-full cursor-se-resize shadow-md pointer-events-auto z-40"
                                                    @mousedown.stop.prevent="startSimTableResize($event, t.id, t.grid_x, t.grid_y, t.width || 2, t.height || 2)"
                                                    @click.stop=""
                                                    title="{{ __('Drag to resize table') }}"></div>
                                            </template>
                                        </div>
                                    </template>

                                </div>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- ================================================================= -->
            <!-- DUMMY CANVAS & FLOOR SETTINGS MODAL (EXACT MATCH SCREENSHOT 2)    -->
            <!-- ================================================================= -->
            <div x-show="canvasSettingsModalOpen" x-transition x-cloak
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 backdrop-blur-xs p-4">
                <div class="bg-white rounded-2xl w-full max-w-4xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[92vh]">
                    
                    <!-- Header -->
                    <div class="px-5 sm:px-6 py-4 border-b border-slate-200/80 flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                                <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                </svg>
                                <span>{{ __('Canvas & Floor Settings') }}</span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                {{ __('Configure floors and adjust canvas grid dimensions in one screen.') }}
                            </p>
                        </div>
                        <button type="button" @click="canvasSettingsModalOpen = false" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition cursor-pointer">✕</button>
                    </div>

                    <!-- Modal Body: Two-Column Responsive Grid -->
                    <div class="p-5 sm:p-6 overflow-y-auto max-h-[calc(92vh-100px)]">
                        <!-- TUTORIAL SPEECH BUBBLE INSIDE CANVAS SETTINGS MODAL (STEP 2 OF 3) -->
                        <template x-if="selectedChapter === 2">
                            <div class="mb-5 w-full">
                                <!-- Minimized State -->
                                <div x-show="bubbleMinimizedCh23" x-transition class="flex justify-center mb-2">
                                    <button type="button" @click="bubbleMinimizedCh23 = false"
                                        class="bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold px-4 py-1.5 rounded-xl shadow-md border border-slate-800 transition active:scale-95 cursor-pointer">
                                        {{ __('Open Guide') }}
                                    </button>
                                </div>

                                <!-- Expanded Speech Bubble -->
                                <div x-show="!bubbleMinimizedCh23" x-transition class="relative w-full drop-shadow-md">
                                    <div class="bg-indigo-50/90 rounded-2xl border-2 border-indigo-500 shadow-sm p-3.5 sm:p-4 text-slate-900">
                                        <!-- Top Bar: Badge & Controls (<, >, Step Counter, Reset, Minimize) -->
                                        <div class="flex items-center justify-between gap-2 border-b border-indigo-200/80 pb-2 mb-2">
                                            <span class="text-[10px] sm:text-[11px] font-black uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800"
                                                x-text="chapter2Sub === 'canvas_size' ? '{{ __('CANVAS SIZING') }} · STEP ' + simCh2Step + ' OF 3' : '{{ __('FLOOR LEVEL') }} · STEP ' + simCh2Step + ' OF 3'">
                                            </span>

                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <!-- < Back Button -->
                                                <button type="button" @click="prevSimStepCh23()" 
                                                    :disabled="simCh2Step <= 1"
                                                    title="{{ __('Previous Step') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs transition border cursor-pointer"
                                                    :class="simCh2Step <= 1 ? 'opacity-30 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-slate-900 hover:bg-slate-800 text-white border-slate-900 shadow-2xs active:scale-95'">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                                                </button>

                                                <!-- Step Indicator -->
                                                <span class="text-xs font-black text-slate-700 px-1 tabular-nums"
                                                    x-text="simCh2Step >= 3 ? '✓' : simCh2Step + '/3'">
                                                </span>

                                                <!-- > Next Button -->
                                                <button type="button" @click="nextSimStepCh23()" 
                                                    :disabled="simCh2Step >= 3"
                                                    title="{{ __('Next Step') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs transition border cursor-pointer"
                                                    :class="simCh2Step >= 3 ? 'opacity-30 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-slate-900 hover:bg-slate-800 text-white border-slate-900 shadow-2xs active:scale-95'">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                                </button>

                                                <div class="w-px h-4 bg-indigo-200 mx-0.5"></div>

                                                <!-- Reset Button -->
                                                <button type="button" @click="resetCh2Simulation()" title="{{ __('Reset Tutorial') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center bg-slate-900 hover:bg-slate-800 text-white border border-slate-900 shadow-2xs transition active:scale-95 cursor-pointer">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                </button>

                                                <!-- Minimize Button -->
                                                <button type="button" @click="bubbleMinimizedCh23 = true" title="{{ __('Minimize bubble') }}"
                                                    class="w-7 h-7 rounded-lg flex items-center justify-center bg-slate-900 hover:bg-slate-800 text-white border border-slate-900 shadow-2xs transition active:scale-95 cursor-pointer">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Step Content inside Modal -->
                                        <div class="space-y-1 text-xs sm:text-sm font-semibold text-slate-900 py-0.5">
                                            <template x-if="chapter2Sub === 'canvas_size'">
                                                <div class="space-y-1">
                                                    <p class="text-slate-900 leading-snug">{{ __('In the modal, look at "Canvas Size" on the right side.') }}</p>
                                                    <p class="text-slate-900 leading-snug">{{ __('Enter Width and Height (e.g. 8 Columns and 8 Rows).') }}</p>
                                                    <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Click "Apply Dimensions" to initialize your floor grid') }}</p>
                                                </div>
                                            </template>

                                            <template x-if="chapter2Sub === 'floor_mgmt'">
                                                <div class="space-y-1">
                                                    <p class="text-slate-900 leading-snug">{{ __('Under "Add New Floor" on the left column, enter Floor Name (e.g. "2nd Floor VIP").') }}</p>
                                                    <p class="text-slate-900 leading-snug">{{ __('Enter Floor Number and grid dimensions.') }}</p>
                                                    <p class="text-indigo-600 text-[11px] leading-snug font-bold">{{ __('Click "Create Floor" to add it to your outlet') }}</p>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">

                            <!-- LEFT COLUMN: MANAGE FLOORS (7 cols) -->
                            <div class="md:col-span-7 space-y-6">

                                <!-- Existing Floors -->
                                <div class="space-y-3">
                                    <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center justify-between">
                                        <span>{{ __('Existing Floors') }} (<span x-text="simFloors.length"></span>)</span>
                                    </h4>

                                    <div class="space-y-2.5 max-h-[260px] overflow-y-auto pr-1">
                                        <template x-for="fl in simFloors" :key="fl.id">
                                            <div class="p-3 rounded-xl border transition"
                                                :class="activeSimFloorId === fl.id ? 'border-slate-300 bg-slate-50' : 'border-slate-200 bg-white hover:border-slate-300'">
                                                <div class="flex items-center justify-between gap-3">
                                                    <div class="flex items-center gap-2.5 min-w-0">
                                                        <div class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs shrink-0"
                                                            :class="activeSimFloorId === fl.id ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'"
                                                            x-text="fl.floor_number">
                                                        </div>
                                                        <div class="min-w-0">
                                                            <div class="flex items-center gap-2">
                                                                <p class="text-xs font-bold text-slate-900 truncate" x-text="fl.name"></p>
                                                                <span x-show="activeSimFloorId === fl.id"
                                                                    class="text-[9px] font-bold px-1.5 py-0.5 rounded-md bg-slate-900 text-white uppercase tracking-wider">{{ __('Active') }}</span>
                                                            </div>
                                                            <p class="text-[10px] text-slate-500 font-medium">
                                                                <span x-text="(fl.grid_width > 0 && fl.grid_height > 0) ? (fl.grid_width + '×' + fl.grid_height) : '{{ __('Uninitialized') }}'"></span>
                                                                · <span x-text="fl.tables_count || 0"></span> {{ __('placed tables') }}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div class="flex items-center gap-1 shrink-0">
                                                        <button type="button" x-show="activeSimFloorId !== fl.id" @click="switchFloor(fl.id)"
                                                            class="px-2 py-1 text-[11px] font-bold text-slate-700 hover:text-slate-900 hover:bg-slate-100 rounded-lg transition border border-slate-200 cursor-pointer">
                                                            {{ __('Switch') }}
                                                        </button>
                                                        <button type="button" @click="editingFloorId = (editingFloorId === fl.id ? null : fl.id); editFloorName = fl.name; editFloorNumber = fl.floor_number; editFloorWidth = fl.grid_width; editFloorHeight = fl.grid_height;"
                                                            class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition cursor-pointer" title="{{ __('Edit Floor') }}">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                                        </button>
                                                        <button type="button" x-show="simFloors.length > 1" @click="deleteFloor(fl.id)"
                                                            class="p-1.5 text-rose-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition cursor-pointer" title="{{ __('Delete Floor') }}">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                        </button>
                                                    </div>
                                                </div>

                                                <!-- Inline Edit Form -->
                                                <div x-show="editingFloorId === fl.id" x-cloak class="mt-2.5 pt-2.5 border-t border-slate-200 space-y-2.5">
                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                        <div>
                                                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">{{ __('Floor Name') }}</label>
                                                            <input type="text" x-model="editFloorName" class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-slate-900">
                                                        </div>
                                                        <div>
                                                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">{{ __('Floor Number') }}</label>
                                                            <input type="number" x-model.number="editFloorNumber" class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-slate-900">
                                                        </div>
                                                    </div>
                                                    <div class="flex items-center justify-end gap-2 pt-1">
                                                        <button type="button" @click="editingFloorId = null" class="px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-lg transition">{{ __('Cancel') }}</button>
                                                        <button type="button" @click="saveEditFloor(fl.id)" class="px-3 py-1 text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 rounded-lg transition shadow-sm cursor-pointer">{{ __('Save Changes') }}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <!-- Add New Floor Form -->
                                <div class="border-t border-slate-200 pt-4">
                                    <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2.5">
                                        <span>{{ __('Add New Floor') }}</span>
                                    </h4>

                                    <div class="space-y-2.5 p-3.5 rounded-xl border transition"
                                        :class="(selectedChapter === 2 && chapter2Sub === 'floor_mgmt' && simCh2Step === 2) ? 'bg-indigo-50/50 border-indigo-400 ring-2 ring-indigo-500' : 'bg-slate-50 border-slate-200'">
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <div>
                                                <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Floor Name') }}</label>
                                                <input type="text" x-model="newFloorName" placeholder="{{ __('e.g. 2nd Floor VIP') }}"
                                                    class="w-full text-xs p-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-slate-900 shadow-sm">
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Floor Number') }}</label>
                                                <input type="number" x-model.number="newFloorOrder"
                                                    class="w-full text-xs p-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-slate-900 shadow-sm">
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-2 gap-2.5">
                                            <div>
                                                <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Width (Columns)') }}</label>
                                                <input type="number" x-model.number="newFloorWidth" min="0" max="50"
                                                    class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 text-center">
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-semibold text-slate-700 mb-0.5">{{ __('Height (Rows)') }}</label>
                                                <input type="number" x-model.number="newFloorHeight" min="0" max="50"
                                                    class="w-full text-xs p-1.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-800 text-center">
                                            </div>
                                        </div>

                                        <button type="button" @click="createFloorLevel()"
                                            :class="(selectedChapter === 2 && chapter2Sub === 'floor_mgmt' && simCh2Step === 2) ? 'bg-indigo-600 hover:bg-indigo-700 ring-2 ring-indigo-500 font-black' : 'bg-slate-900 hover:bg-slate-800 font-bold'"
                                            class="w-full text-white text-xs py-2.5 rounded-xl shadow-md transition active:scale-98 flex items-center justify-center gap-1.5 mt-1 cursor-pointer">
                                            <span>{{ __('Create Floor') }}</span>
                                        </button>
                                    </div>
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
                                        {{ __('Configure floor width and height grid units.') }}
                                    </p>
                                </div>

                                <div class="space-y-4">
                                    <div class="grid grid-cols-2 gap-3 p-2 rounded-xl transition"
                                        :class="(selectedChapter === 2 && chapter2Sub === 'canvas_size' && simCh2Step === 2) ? 'bg-indigo-50/60 border border-indigo-400 ring-2 ring-indigo-500' : ''">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">{{ __('Width (Columns)') }}</label>
                                            <input type="number" min="0" max="50" x-model.number="tempGridW"
                                                class="w-full text-sm p-2.5 bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 font-bold text-center">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">{{ __('Height (Rows)') }}</label>
                                            <input type="number" min="0" max="50" x-model.number="tempGridH"
                                                class="w-full text-sm p-2.5 bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 font-bold text-center">
                                        </div>
                                    </div>

                                    <div class="bg-white p-3 rounded-xl border border-slate-200 text-[11px] text-slate-500 space-y-1">
                                        <p class="font-semibold text-slate-700">{{ __('Current Dimensions:') }}</p>
                                        <p class="font-bold text-slate-900 tabular-nums">
                                            <template x-if="simGridW > 0 && simGridH > 0">
                                                <span x-text="simGridW + ' × ' + simGridH + ' (' + (simGridW * simGridH) + ' {{ __('cells') }})'"></span>
                                            </template>
                                            <template x-if="simGridW === 0 || simGridH === 0">
                                                <span class="text-amber-600 font-semibold">{{ __('Uninitialized (0 × 0)') }}</span>
                                            </template>
                                        </p>
                                        <p class="text-[10px] text-slate-400">
                                            {{ __('Set to 0 to uninitialize map. Must be large enough to contain placed tables.') }}
                                        </p>
                                    </div>

                                    <button type="button" @click="applyCanvasDimensions()"
                                        :class="(selectedChapter === 2 && chapter2Sub === 'canvas_size' && simCh2Step === 2 && tempGridW > 0 && tempGridH > 0) ? 'bg-indigo-600 hover:bg-indigo-700 ring-2 ring-indigo-500 font-black text-white' : 'bg-slate-900 hover:bg-slate-800 text-white font-bold'"
                                        class="w-full text-xs py-3 rounded-xl shadow-md transition active:scale-98 flex items-center justify-center gap-1.5 cursor-pointer">
                                        <span>{{ __('Apply Dimensions') }}</span>
                                    </button>
                                </div>
                            </div>

                        </div>
                    </div>

                </div>
            </div>

            <!-- ================================================================= -->
            <!-- DUMMY CREATE NEW TABLE MODAL (EXACT COPY OF DASHBOARD.BLADE.PHP)  -->
            <!-- ================================================================= -->
            <div x-show="simNewTableModalOpen" x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:px-4"
                x-cloak>
                <div class="bg-white rounded-t-3xl sm:rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-soft-xl border border-slate-100 space-y-4 safe-pb"
                    @click.away="simNewTableModalOpen = false">

                    <div class="w-10 h-1 bg-slate-300 rounded-full mx-auto sm:hidden mb-1"></div>

                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Create New Table') }}</h3>
                            <p class="text-[11px] text-slate-500">{{ __('Define table specifications and dimensions.') }}</p>
                        </div>
                        <button type="button" @click="simNewTableModalOpen = false"
                            class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition cursor-pointer">✕</button>
                    </div>

                    <div class="space-y-3.5 pt-1">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">{{ __('Table Number') }}
                                    (Opt.)</label>
                                <input type="text" x-model="newSimTableNumber"
                                    placeholder="{{ __('e.g. T-01') }}"
                                    class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Capacity
                                    ({{ __('Pax') }})</label>
                                <input type="number" x-model.number="newSimTableCapacity" min="1"
                                    placeholder="e.g. 4"
                                    class="w-full text-xs p-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Geometry Shape</label>
                            <select x-model="newSimTableShape"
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
                                    <button type="button" @click="newSimTableWidth = Math.max(1, newSimTableWidth - 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200 cursor-pointer">-</button>
                                    <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                        x-text="newSimTableWidth"></span>
                                    <button type="button" @click="newSimTableWidth = Math.min(10, newSimTableWidth + 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200 cursor-pointer">+</button>
                                </div>
                            </div>
                            <div
                                class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-300">
                                <span class="text-[11px] font-semibold text-slate-600">{{ __('Height:') }}</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="newSimTableHeight = Math.max(1, newSimTableHeight - 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200 cursor-pointer">-</button>
                                    <span class="text-xs font-bold text-slate-900 w-4 text-center tabular-nums"
                                        x-text="newSimTableHeight"></span>
                                    <button type="button" @click="newSimTableHeight = Math.min(10, newSimTableHeight + 1)"
                                        class="w-6 h-6 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-md flex items-center justify-center transition border border-slate-200 cursor-pointer">+</button>
                                </div>
                            </div>
                        </div>

                        <button type="button" @click="createSimTable()"
                            class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-3 rounded-xl transition shadow-sm mt-2 active:scale-98 cursor-pointer">
                            {{ __('Confirm & Add to Inventory') }}
                        </button>
                        <button type="button" @click="simNewTableModalOpen = false"
                            class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold py-2.5 rounded-xl transition border border-slate-200 cursor-pointer">
                            {{ __('Cancel') }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- ================================================================= -->
            <!-- DUMMY CREATE NEW SECTION MODAL (EXACT COPY OF DASHBOARD.BLADE.PHP)-->
            <!-- ================================================================= -->
            <div x-show="simNewSectionModalOpen" x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:px-4"
                x-cloak>
                <div class="bg-white rounded-t-3xl sm:rounded-2xl max-w-md w-full shadow-soft-xl border border-slate-100 safe-pb overflow-hidden"
                    @click.away="simNewSectionModalOpen = false">
                    <div class="p-5 sm:p-6 bg-white space-y-4 relative">
                        
                        <div class="w-10 h-1 bg-slate-300 rounded-full mx-auto sm:hidden mb-1"></div>

                        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                            <div>
                                <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ __('Create New Section') }}</h3>
                                <p class="text-[11px] text-slate-500">{{ __('Configure layout section properties.') }}</p>
                            </div>
                            <button type="button" @click="simNewSectionModalOpen = false" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center font-bold text-xs transition cursor-pointer">✕</button>
                        </div>
                        
                        <div class="space-y-4 pt-1">
                            <!-- Section Name (Optional) -->
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-xs font-bold text-slate-800">{{ __('Section Name') }}</label>
                                    <span class="text-[10px] font-bold text-slate-400 bg-slate-100 px-2 py-0.5 rounded-full">{{ __('Optional') }}</span>
                                </div>
                                <input type="text" x-model="newSimSecName" class="w-full text-xs p-2.5 bg-slate-50 hover:bg-slate-100/60 focus:bg-white border border-slate-300 focus:border-slate-800 rounded-xl font-bold text-slate-900 outline-none transition" placeholder="e.g. VIP, Outdoor, Bar Area... (Optional)">
                            </div>

                            <!-- Section Color Visual Picker -->
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <label class="block text-xs font-bold text-slate-800">{{ __('Section Color') }}</label>
                                    <div class="flex items-center gap-1.5 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200">
                                        <span class="w-2.5 h-2.5 rounded-full shrink-0 shadow-xs" :style="{ backgroundColor: getSectionHex(newSimSecColor) }"></span>
                                        <span class="text-[11px] font-bold text-slate-800" x-text="sectionColors.find(c => c.id === newSimSecColor)?.name || newSimSecColor"></span>
                                    </div>
                                </div>
                                
                                <!-- Color Swatches Grid (6 cols x 2 rows) -->
                                <div class="grid grid-cols-6 gap-2 p-2.5 bg-slate-50/80 rounded-xl border border-slate-200">
                                    <template x-for="c in sectionColors" :key="c.id">
                                        <button type="button"
                                            @click="newSimSecColor = c.id"
                                            :title="c.name"
                                            class="h-8 rounded-lg transition-all transform active:scale-90 flex items-center justify-center relative shadow-xs cursor-pointer"
                                            :style="{ backgroundColor: c.hex }"
                                            :class="newSimSecColor === c.id ? 'ring-2 ring-offset-2 ring-slate-900 scale-105 z-10' : 'hover:scale-105 opacity-80 hover:opacity-100'">
                                            <svg x-show="newSimSecColor === c.id" class="w-4 h-4" :class="['yellow', 'amber', 'lime'].includes(c.id) ? 'text-slate-900' : 'text-white drop-shadow-md'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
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
                                    <span class="text-[10px] font-bold text-slate-500" x-text="newSimSecW + ' × ' + newSimSecH + ' Grid Units'"></span>
                                </div>
                                <div class="h-16 rounded-xl border-2 border-dashed flex flex-col items-center justify-center transition-all p-2 relative overflow-hidden"
                                     :style="{
                                         backgroundColor: getSectionHex(newSimSecColor) + '26',
                                         borderColor: getSectionHex(newSimSecColor) + 'cc'
                                     }">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2.5 h-2.5 rounded-full" :style="{ backgroundColor: getSectionHex(newSimSecColor) }"></span>
                                        <span class="text-xs font-bold text-slate-800 tracking-wide" x-text="newSimSecName ? newSimSecName : '— (Untitled Section)'"></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Width & Height Adjusters -->
                            <div class="grid grid-cols-2 gap-3">
                                <div class="flex items-center justify-between bg-slate-50 px-3 py-2.5 rounded-xl border border-slate-300">
                                    <span class="text-[11px] font-bold text-slate-700">{{ __('Width:') }}</span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="newSimSecW = Math.max(1, parseInt(newSimSecW) - 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs cursor-pointer">-</button>
                                        <span class="text-xs font-extrabold text-slate-900 w-5 text-center tabular-nums" x-text="newSimSecW"></span>
                                        <button type="button" @click="newSimSecW = Math.min(20, parseInt(newSimSecW) + 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs cursor-pointer">+</button>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between bg-slate-50 px-3 py-2.5 rounded-xl border border-slate-300">
                                    <span class="text-[11px] font-bold text-slate-700">{{ __('Height:') }}</span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="newSimSecH = Math.max(1, parseInt(newSimSecH) - 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs cursor-pointer">-</button>
                                        <span class="text-xs font-extrabold text-slate-900 w-5 text-center tabular-nums" x-text="newSimSecH"></span>
                                        <button type="button" @click="newSimSecH = Math.min(20, parseInt(newSimSecH) + 1)" class="w-7 h-7 bg-white hover:bg-slate-200 text-slate-800 font-bold rounded-lg flex items-center justify-center transition border border-slate-200 active:scale-95 shadow-xs cursor-pointer">+</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="pt-4 border-t border-slate-100 space-y-2 mt-4">
                            <button type="button" @click="createSimSection()" class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-3 rounded-xl shadow-md transition active:scale-98 cursor-pointer">{{ __('Confirm & Add to Inventory') }}</button>
                            <button type="button" @click="simNewSectionModalOpen = false" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold py-2.5 rounded-xl transition border border-slate-200 cursor-pointer">{{ __('Cancel') }}</button>
                        </div>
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