<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Waitlist;
use App\Models\VisitorLog;
use App\Models\ErrorReport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->hasPermission('nav_reports')) {
            abort(403);
        }

        $permissionMap = [
            'overall'       => 'rep_overall',
            'hourly'        => 'rep_daily',
            'weekly'        => 'rep_weekly',
            'daily'         => 'rep_monthly',
            'monthly'       => 'rep_yearly',
            'habits'        => 'rep_habits',
            'waitlist'      => 'rep_waitlist',
            'error_reports' => 'rep_error_reports',
            'profiling'     => 'rep_profiling',
        ];

        // If no view specified, restore user's last visited query where they left off
        if (!$request->has('view')) {
            $savedQuery = session('last_database_query');
            if ($savedQuery) {
                parse_str($savedQuery, $parsedQuery);
                $savedView = $parsedQuery['view'] ?? null;
                if ($savedView && isset($permissionMap[$savedView]) && $user->hasPermission($permissionMap[$savedView])) {
                    return redirect('/database?' . $savedQuery);
                }
            }
        }

        $viewMode = $request->input('view');

        // If still no view specified, pick highest allowed default
        if (!$viewMode) {
            if ($user->hasPermission('rep_overall')) {
                $viewMode = 'overall';
            } elseif ($user->hasPermission('rep_daily')) {
                $viewMode = 'hourly';
            } elseif ($user->hasPermission('rep_weekly')) {
                $viewMode = 'weekly';
            } elseif ($user->hasPermission('rep_monthly')) {
                $viewMode = 'daily';
            } elseif ($user->hasPermission('rep_yearly')) {
                $viewMode = 'monthly';
            } elseif ($user->hasPermission('rep_habits')) {
                $viewMode = 'habits';
            } elseif ($user->hasPermission('rep_waitlist')) {
                $viewMode = 'waitlist';
            } elseif ($user->hasPermission('rep_error_reports')) {
                $viewMode = 'error_reports';
            } elseif ($user->hasPermission('rep_profiling')) {
                $viewMode = 'profiling';
            } else {
                abort(403, 'No report views available.');
            }
        }

        if (isset($permissionMap[$viewMode]) && !$user->hasPermission($permissionMap[$viewMode])) {
            // Redirect to a safe allowed view if they typed a URL they lack permission for
            if ($user->hasPermission('rep_daily')) {
                return redirect('/database?view=hourly');
            } elseif ($user->hasPermission('rep_weekly')) {
                return redirect('/database?view=weekly');
            } elseif ($user->hasPermission('rep_monthly')) {
                return redirect('/database?view=daily');
            } elseif ($user->hasPermission('rep_habits')) {
                $viewMode = 'habits';
            } elseif ($user->hasPermission('rep_waitlist')) {
                return redirect('/database?view=waitlist');
            }
            abort(403);
        }

        // Remember the current view & query in session
        if ($request->has('view')) {
            session(['last_database_query' => $request->getQueryString()]);
        }

        $dateFilter = $request->input('date');
        if ($dateFilter) {
            session(['dateFilter_'.$viewMode => $dateFilter]);
            session(['last_dateFilter' => $dateFilter]);
        } else {
            $dateFilter = session('dateFilter_'.$viewMode, session('last_dateFilter', now()->format('Y-m-d')));
        }

        $monthFilter = $request->input('month');
        if ($monthFilter) {
            session(['monthFilter_'.$viewMode => $monthFilter]);
            session(['last_monthFilter' => $monthFilter]);
        } else {
            $monthFilter = session('monthFilter_'.$viewMode, session('last_monthFilter', now()->format('Y-m')));
        }

        $yearFilter = $request->input('year');
        if ($yearFilter) {
            session(['yearFilter_'.$viewMode => $yearFilter]);
            session(['last_yearFilter' => $yearFilter]);
        } else {
            $yearFilter = session('yearFilter_'.$viewMode, session('last_yearFilter', now()->format('Y')));
        }

        $parsedMonth  = Carbon::parse($monthFilter);
        $startOfWeek  = Carbon::parse($dateFilter)->startOfWeek(Carbon::MONDAY);
        $endOfWeek    = Carbon::parse($dateFilter)->endOfWeek(Carbon::SUNDAY);

        $outletId = $user ? $user->outlet_id : null;
        $selectedOutletId = $outletId;
        if ($user && $user->isSuperAdmin()) {
            if ($request->has('outlet_id')) {
                $requestedOutletId = $request->input('outlet_id');
                if ($requestedOutletId === 'all' || empty($requestedOutletId)) {
                    $selectedOutletId = 'all';
                    session(['selected_outlet_id' => 'all']);
                } else {
                    $selectedOutletId = $requestedOutletId;
                    session(['selected_outlet_id' => $requestedOutletId]);
                }
            } else {
                $sessionOutletId = session('selected_outlet_id');
                if ($sessionOutletId === 'all') {
                    $selectedOutletId = 'all';
                } elseif ($sessionOutletId && \App\Models\Outlet::find($sessionOutletId)) {
                    $selectedOutletId = $sessionOutletId;
                } else {
                    $firstOutlet = \App\Models\Outlet::first();
                    $selectedOutletId = $firstOutlet ? $firstOutlet->id : null;
                    if ($selectedOutletId) {
                        session(['selected_outlet_id' => $selectedOutletId]);
                    }
                }
            }
        }
        $outlets = \App\Models\Outlet::all();

        // 2. Filter Visitor Logs dynamically based on active tab view
        $baseLogQuery = VisitorLog::query();
        if ($selectedOutletId && $selectedOutletId !== 'all') {
            $baseLogQuery->where('outlet_id', $selectedOutletId);
        }

        $logQuery = clone $baseLogQuery;

        if ($viewMode === 'hourly') {
            $logQuery->whereDate('started_at', $dateFilter);
            if ($user && $user->role === 'staff') {
                $logQuery->where('created_by', $user->name);
            }
        } elseif ($viewMode === 'weekly') {
            $logQuery->whereBetween('started_at', [$startOfWeek->copy()->startOfDay(), $endOfWeek->copy()->endOfDay()]);
        } elseif ($viewMode === 'daily') {
            $logQuery->whereYear('started_at', $parsedMonth->year)
                     ->whereMonth('started_at', $parsedMonth->month);
        } elseif ($viewMode === 'monthly') {
            $logQuery->whereYear('started_at', $yearFilter);
        } else {
            // Waitlist view: show today's logs by default
            $logQuery->whereDate('started_at', $dateFilter);
        }

        $logs = $logQuery->latest('started_at')->get();

        // 2.5 Soft-Deleted Visitor Logs for Daily Report (Separated from active reports)
        $deletedLogs = collect();
        if ($viewMode === 'hourly') {
            $deletedLogsQuery = VisitorLog::onlyTrashed()->with(['outlet', 'errorReport']);
            if ($selectedOutletId && $selectedOutletId !== 'all') {
                $deletedLogsQuery->where('outlet_id', $selectedOutletId);
            }
            $deletedLogsQuery->whereDate('started_at', $dateFilter);
            if ($user && $user->role === 'staff') {
                $deletedLogsQuery->where('created_by', $user->name);
            }
            $deletedLogs = $deletedLogsQuery->latest('deleted_at')->get();
        }

        // 3. Waitlist Query
        $waitlistQuery = Waitlist::whereDate('created_at', $dateFilter);
        if ($selectedOutletId && $selectedOutletId !== 'all') {
            $waitlistQuery->where('outlet_id', $selectedOutletId);
        }
        $waitlists = $waitlistQuery->latest()->get();

        // 3.5 Error Reports Query & Pending Count
        $errorReports = [];
        $deletedErrorReports = [];
        $errPendingQuery = ErrorReport::where('status', 'pending');
        if (!$user->isSuperAdmin() && $outletId) {
            $errPendingQuery->where('outlet_id', $outletId);
        } elseif ($user->isSuperAdmin() && $selectedOutletId && $selectedOutletId !== 'all') {
            $errPendingQuery->where('outlet_id', $selectedOutletId);
        }
        $errorReportPendingCount = $errPendingQuery->count();

        if ($viewMode === 'error_reports') {
            $errorReportsQuery = ErrorReport::with(['outlet', 'visitorLog', 'user'])
                ->where('status', 'pending')
                ->where(function ($q) use ($dateFilter) {
                    $q->whereDate('session_started_at', $dateFilter)
                      ->orWhere(function ($q2) use ($dateFilter) {
                          $q2->whereNull('session_started_at')
                             ->whereDate('created_at', $dateFilter);
                      });
                });
            if (!$user->isSuperAdmin() && $outletId) {
                $errorReportsQuery->where('outlet_id', $outletId);
            } elseif ($user->isSuperAdmin() && $selectedOutletId && $selectedOutletId !== 'all') {
                $errorReportsQuery->where('outlet_id', $selectedOutletId);
            }
            $errorReports = $errorReportsQuery->latest()->get();

            // Soft-deleted error report history (audit log)
            $deletedErrorReportsQuery = ErrorReport::with(['outlet', 'visitorLog', 'user', 'resolver'])
                ->where('status', 'deleted')
                ->where(function ($q) use ($dateFilter) {
                    $q->whereDate('session_started_at', $dateFilter)
                      ->orWhere(function ($q2) use ($dateFilter) {
                          $q2->whereNull('session_started_at')
                             ->whereDate('created_at', $dateFilter);
                      });
                });
            if (!$user->isSuperAdmin() && $outletId) {
                $deletedErrorReportsQuery->where('outlet_id', $outletId);
            } elseif ($user->isSuperAdmin() && $selectedOutletId && $selectedOutletId !== 'all') {
                $deletedErrorReportsQuery->where('outlet_id', $selectedOutletId);
            }
            $deletedErrorReports = $deletedErrorReportsQuery->latest('resolved_at')->get();
        }

        $pendingReportsByLog = ErrorReport::where('status', 'pending')->get()->keyBy('visitor_log_id');
        $reportedLogIds = $pendingReportsByLog->keys()->filter()->toArray();

        // 3.6 Profiling Stats Query
        $profilingStats = [
            'total'         => 0,
            'pekerja'       => 0,
            'mahasiswa'     => 0,
            'siswa'         => 0,
            'keluarga'      => 0,
            'other'         => 0,
            'pekerja_pct'   => 0,
            'mahasiswa_pct' => 0,
            'siswa_pct'     => 0,
            'keluarga_pct'  => 0,
            'dominant'      => null,
            'dominant_pct'  => 0,
        ];
        $profilingPeriod = $request->input('period', 'all');
        $profilingOutletComparison = [];
        $profilingLogs = [];

        if ($viewMode === 'profiling') {
            $profQuery = VisitorLog::query()->whereDate('started_at', $dateFilter);
            if ($selectedOutletId && $selectedOutletId !== 'all') {
                $profQuery->where('outlet_id', $selectedOutletId);
            }

            $profLogsAll = $profQuery->get();

            $pekerjaCount   = $profLogsAll->where('customer_profile', 'Pekerja')->count();
            $mahasiswaCount = $profLogsAll->where('customer_profile', 'Mahasiswa')->count();
            $siswaCount     = $profLogsAll->where('customer_profile', 'Siswa')->count();
            $keluargaCount  = $profLogsAll->where('customer_profile', 'Keluarga')->count();
            $totalCount     = $pekerjaCount + $mahasiswaCount + $siswaCount + $keluargaCount;
            $otherCount     = $profLogsAll->count() - $totalCount;

            $pekerjaPct   = $totalCount > 0 ? round(($pekerjaCount / $totalCount) * 100, 1) : 0;
            $mahasiswaPct = $totalCount > 0 ? round(($mahasiswaCount / $totalCount) * 100, 1) : 0;
            $siswaPct     = $totalCount > 0 ? round(($siswaCount / $totalCount) * 100, 1) : 0;
            $keluargaPct  = $totalCount > 0 ? round(($keluargaCount / $totalCount) * 100, 1) : 0;

            // Find dominant segment
            $categories = [
                'Pekerja'   => $pekerjaCount,
                'Mahasiswa' => $mahasiswaCount,
                'Siswa'     => $siswaCount,
                'Keluarga'  => $keluargaCount,
            ];
            arsort($categories);
            $dominantName = array_key_first($categories);
            $dominantVal = $categories[$dominantName];
            $dominantPct = $totalCount > 0 ? round(($dominantVal / $totalCount) * 100, 1) : 0;

            $profilingStats = [
                'total'         => $totalCount,
                'pekerja'       => $pekerjaCount,
                'mahasiswa'     => $mahasiswaCount,
                'siswa'         => $siswaCount,
                'keluarga'      => $keluargaCount,
                'other'         => $otherCount,
                'pekerja_pct'   => $pekerjaPct,
                'mahasiswa_pct' => $mahasiswaPct,
                'siswa_pct'     => $siswaPct,
                'keluarga_pct'  => $keluargaPct,
                'dominant'      => $dominantVal > 0 ? $dominantName : null,
                'dominant_pct'  => $dominantPct,
            ];

            // Outlet Comparison for all outlets
            foreach ($outlets as $out) {
                $outLogs = VisitorLog::where('outlet_id', $out->id)
                    ->whereDate('started_at', $dateFilter)
                    ->get();
                $outPekerja = $outLogs->where('customer_profile', 'Pekerja')->count();
                $outMhs = $outLogs->where('customer_profile', 'Mahasiswa')->count();
                $outSiswa = $outLogs->where('customer_profile', 'Siswa')->count();
                $outKeluarga = $outLogs->where('customer_profile', 'Keluarga')->count();
                $outTotal = $outPekerja + $outMhs + $outSiswa + $outKeluarga;

                $outCats = ['Pekerja' => $outPekerja, 'Mahasiswa' => $outMhs, 'Siswa' => $outSiswa, 'Keluarga' => $outKeluarga];
                arsort($outCats);
                $outDom = array_key_first($outCats);
                $outDomVal = $outCats[$outDom];

                $profilingOutletComparison[] = [
                    'outlet'        => $out,
                    'total'         => $outTotal,
                    'pekerja'       => $outPekerja,
                    'mahasiswa'     => $outMhs,
                    'siswa'         => $outSiswa,
                    'keluarga'      => $outKeluarga,
                    'pekerja_pct'   => $outTotal > 0 ? round(($outPekerja / $outTotal) * 100, 1) : 0,
                    'mahasiswa_pct' => $outTotal > 0 ? round(($outMhs / $outTotal) * 100, 1) : 0,
                    'siswa_pct'     => $outTotal > 0 ? round(($outSiswa / $outTotal) * 100, 1) : 0,
                    'keluarga_pct'  => $outTotal > 0 ? round(($outKeluarga / $outTotal) * 100, 1) : 0,
                    'dominant'      => $outDomVal > 0 ? $outDom : '-',
                    'dominant_pct'  => $outTotal > 0 ? round(($outDomVal / $outTotal) * 100, 1) : 0,
                ];
            }

            $profilingLogs = (clone $profQuery)->whereNotNull('customer_profile')->latest('started_at')->take(50)->get();
        }

        // 4. Totals for Cards
        $overallStats = [];
        if ($viewMode === 'overall') {
            $dateParsed = Carbon::parse($dateFilter);
            
            $targetOutlets = ($user && $user->isSuperAdmin()) ? \App\Models\Outlet::all() : \App\Models\Outlet::where('id', $outletId)->get();
            
            foreach ($targetOutlets as $out) {
                $overallStats[] = [
                    'outlet' => $out,
                    'daily' => VisitorLog::where('outlet_id', $out->id)->whereDate('started_at', $dateFilter)->sum('pax'),
                    'monthly' => VisitorLog::where('outlet_id', $out->id)
                                ->whereYear('started_at', $dateParsed->year)
                                ->whereMonth('started_at', $dateParsed->month)->sum('pax'),
                    'yearly' => VisitorLog::where('outlet_id', $out->id)
                                ->whereYear('started_at', $dateParsed->year)->sum('pax'),
                ];
            }
        }

        $dailyTotal   = (clone $baseLogQuery)->whereDate('started_at', $dateFilter)->sum('pax');
        $weeklyTotal  = (clone $baseLogQuery)->whereBetween('started_at', [$startOfWeek->copy()->startOfDay(), $endOfWeek->copy()->endOfDay()])->sum('pax');
        if ($viewMode === 'hourly' || $viewMode === 'weekly') {
            $parsedDate   = Carbon::parse($dateFilter);
            $monthlyTotal = (clone $baseLogQuery)->whereYear('started_at', $parsedDate->year)
                ->whereMonth('started_at', $parsedDate->month)
                ->sum('pax');
            $yearlyTotal  = (clone $baseLogQuery)->whereYear('started_at', $parsedDate->year)->sum('pax');
        } elseif ($viewMode === 'daily') {
            $monthlyTotal = (clone $baseLogQuery)->whereYear('started_at', $parsedMonth->year)
                ->whereMonth('started_at', $parsedMonth->month)
                ->sum('pax');
            $yearlyTotal  = (clone $baseLogQuery)->whereYear('started_at', $parsedMonth->year)->sum('pax');
        } else {
            $monthlyTotal = (clone $baseLogQuery)->whereYear('started_at', $parsedMonth->year)
                ->whereMonth('started_at', $parsedMonth->month)
                ->sum('pax');
            $yearlyTotal  = (clone $baseLogQuery)->whereYear('started_at', $yearFilter)->sum('pax');
        }

        
        // 4.5 Customer Habits
        $habitsDateLog = [];
        $habitsHourly = [];
        $habitsWeekly = [];
        $habitsYearly = [];
        $holidayName = null;
        $holidayType = null;
        
        if ($viewMode === 'habits') {
            // Default to first outlet if none selected
            if (!$selectedOutletId) {
                $firstOutlet = \App\Models\Outlet::orderBy('name')->first();
                $selectedOutletId = $firstOutlet ? $firstOutlet->id : null;
            }

            $dateParsed = \Carbon\Carbon::parse($dateFilter);
            $year = $dateParsed->year;

            // 1. Fetch Holiday Data (Safe and Cached)
            $cacheKey = "holidays_{$year}";
            $holidaysData = Cache::remember($cacheKey, 86400, function () use ($year) {
                try {
                    $response = \Illuminate\Support\Facades\Http::timeout(3)
                        ->withHeaders([
                            'User-Agent' => 'Meja-O-App/1.0 (Windows NT 10.0; Win64; x64)',
                            'Accept' => 'application/json',
                        ])
                        ->withoutVerifying()
                        ->get("https://tanggalmerah.upset.dev/api/holidays?year={$year}");

                    return ($response && $response->successful()) ? $response->json() : null;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Failed to fetch holidays for year {$year}: " . $e->getMessage());
                    return null;
                }
            });
            
            if ($holidaysData && isset($holidaysData['success']) && $holidaysData['success'] && isset($holidaysData['data']) && is_array($holidaysData['data'])) {
                foreach ($holidaysData['data'] as $item) {
                    if (isset($item['date']) && $item['date'] === $dateFilter) {
                        $holidayName = $item['name'] ?? null;
                        // the API usually doesn't have type 'collective_leave' but lets assume if it contains 'Cuti Bersama'
                        $holidayType = (isset($item['type']) && $item['type'] === 'leave') ? 'Collective Leave' : 'National Holiday';
                        break;
                    }
                }
            }

            // 2. Fetch all completed logs for the selected outlet for the given year
            $yearLogsQuery = VisitorLog::with('table')
                                  ->whereYear('started_at', $year)
                                  ->whereNotNull('ended_at');
            if ($selectedOutletId && $selectedOutletId !== 'all') {
                $yearLogsQuery->where('outlet_id', $selectedOutletId);
            }
            $yearLogs = $yearLogsQuery->get();

            // 3. Process logs
            $hourlyTracker = array_fill(0, 24, ['total' => 0, 'count' => 0]);
            $weeklyTracker = [
                'Monday' => ['total' => 0, 'count' => 0],
                'Tuesday' => ['total' => 0, 'count' => 0],
                'Wednesday' => ['total' => 0, 'count' => 0],
                'Thursday' => ['total' => 0, 'count' => 0],
                'Friday' => ['total' => 0, 'count' => 0],
                'Saturday' => ['total' => 0, 'count' => 0],
                'Sunday' => ['total' => 0, 'count' => 0],
            ];
            $yearlyTracker = array_fill(1, 12, ['total' => 0, 'count' => 0]);

            foreach ($yearLogs as $log) {
                $start = \Carbon\Carbon::parse($log->started_at);
                $end = \Carbon\Carbon::parse($log->ended_at);
                $diffInMinutes = $start->diffInMinutes($end);
                
                // Yearly
                $yearlyTracker[$start->month]['total'] += $diffInMinutes;
                $yearlyTracker[$start->month]['count']++;

                // Weekly
                $dayName = $start->format('l');
                $weeklyTracker[$dayName]['total'] += $diffInMinutes;
                $weeklyTracker[$dayName]['count']++;

                // If log is from the SPECIFIC date
                if ($start->format('Y-m-d') === $dateFilter) {
                    $habitsDateLog[] = $log; // For the complete visit log timeline
                    
                    $hour = (int) $start->format('H');
                    $hourlyTracker[$hour]['total'] += $diffInMinutes;
                    $hourlyTracker[$hour]['count']++;
                }
            }

            // 4. Calculate Averages
            for ($i = 0; $i < 24; $i++) {
                $habitsHourly[str_pad($i, 2, '0', STR_PAD_LEFT)] = $hourlyTracker[$i]['count'] > 0 ? round($hourlyTracker[$i]['total'] / $hourlyTracker[$i]['count']) : 0;
            }
            foreach ($weeklyTracker as $day => $data) {
                $habitsWeekly[$day] = $data['count'] > 0 ? round($data['total'] / $data['count']) : 0;
            }
            for ($i = 1; $i <= 12; $i++) {
                $monthName = \Carbon\Carbon::create()->month($i)->format('M');
                $habitsYearly[$monthName] = $yearlyTracker[$i]['count'] > 0 ? round($yearlyTracker[$i]['total'] / $yearlyTracker[$i]['count']) : 0;
            }
        }

        // 5. Initialize chart containers
        $hourlyData       = [];
        $weeklyReportData = [];
        $dailyReportData  = [];
        $yearlyReportData = [];

        // 6. Only calculate the graph data needed for the active view (Performance Boost)
        if ($viewMode === 'hourly') {
            for ($h = 0; $h < 24; $h++) {
                $hourlyData[$h] = (int) (clone $baseLogQuery)->whereDate('started_at', $dateFilter)
                    ->whereRaw('HOUR(started_at) = ?', [$h])
                    ->sum('pax');
            }
        } elseif ($viewMode === 'weekly') {
            for ($d = 0; $d < 7; $d++) {
                $dayDate = $startOfWeek->copy()->addDays($d);
                $dKey = $dayDate->format('Y-m-d');
                $weeklyReportData[$dKey] = [
                    'day_name'  => $dayDate->format('D'),
                    'day_full'  => $dayDate->format('l'),
                    'date'      => $dayDate->format('d M'),
                    'full_date' => $dKey,
                    'pax'       => (int) (clone $baseLogQuery)->whereDate('started_at', $dKey)->sum('pax'),
                ];
            }
        } elseif ($viewMode === 'daily') {
            for ($d = 1; $d <= $parsedMonth->daysInMonth; $d++) {
                $currDate = $monthFilter . '-' . str_pad($d, 2, '0', STR_PAD_LEFT);
                $dailyReportData[$currDate] = (int) (clone $baseLogQuery)->whereDate('started_at', $currDate)->sum('pax');
            }
        } elseif ($viewMode === 'monthly') {
            for ($m = 1; $m <= 12; $m++) {
                $mStr = str_pad($m, 2, '0', STR_PAD_LEFT);
                $yearlyReportData[$mStr] = (int) (clone $baseLogQuery)->whereYear('started_at', $yearFilter)
                    ->whereMonth('started_at', $m)
                    ->sum('pax');
            }
        }

        return view('database', compact(
            'logs',
            'dailyTotal',
            'weeklyTotal',
            'monthlyTotal',
            'yearlyTotal',
            'hourlyData',
            'weeklyReportData',
            'startOfWeek',
            'endOfWeek',
            'dateFilter',
            'monthFilter',
            'yearFilter',
            'viewMode',
            'dailyReportData',
            'yearlyReportData',
            'habitsDateLog', 'habitsHourly', 'habitsWeekly', 'habitsYearly', 'holidayName', 'holidayType',
            'waitlists',
            'overallStats',
            'outlets',
            'selectedOutletId',
            'errorReports',
            'deletedErrorReports',
            'deletedLogs',
            'pendingReportsByLog',
            'errorReportPendingCount',
            'reportedLogIds',
            'profilingStats',
            'profilingPeriod',
            'profilingOutletComparison',
            'profilingLogs'
        ));
    }

    /**
     * Export Daily, Weekly, Monthly, or Yearly report to Excel (CSV) or printable PDF
     */
    public function export(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->hasPermission('nav_reports')) {
            abort(403);
        }

        $type  = $request->query('type', 'excel'); // 'excel' or 'pdf'
        $view  = $request->query('view', 'hourly');
        
        $permissionMap = [
            'overall'       => 'rep_overall',
            'hourly'        => 'rep_daily',
            'weekly'        => 'rep_weekly',
            'daily'         => 'rep_monthly',
            'monthly'       => 'rep_yearly',
            'habits'        => 'rep_habits',
            'waitlist'      => 'rep_waitlist',
            'error_reports' => 'rep_error_reports',
            'profiling'     => 'rep_profiling',
        ];

        if (isset($permissionMap[$view]) && !$user->hasPermission($permissionMap[$view])) {
            abort(403, 'Unauthorized export request.');
        }

        $date  = $request->query('date', now()->format('Y-m-d'));
        $month = $request->query('month', now()->format('Y-m'));
        $year  = $request->query('year', now()->format('Y'));

        $outletId = $user ? $user->outlet_id : null;
        $query = VisitorLog::query();
        if ($outletId) {
            $query->where('outlet_id', $outletId);
        }

        if ($view === 'hourly') {
            $query->whereDate('started_at', $date);
            $filename = "Report-Daily-{$date}";
            $reportTitle = "Daily Visitor Report ({$date})";
        } elseif ($view === 'weekly') {
            $startOfWeek = Carbon::parse($date)->startOfWeek(Carbon::MONDAY);
            $endOfWeek   = Carbon::parse($date)->endOfWeek(Carbon::SUNDAY);
            $query->whereBetween('started_at', [$startOfWeek->copy()->startOfDay(), $endOfWeek->copy()->endOfDay()]);
            $filename = "Report-Weekly-{$startOfWeek->format('Y-m-d')}-to-{$endOfWeek->format('Y-m-d')}";
            $reportTitle = "Weekly Visitor Report ({$startOfWeek->format('d M Y')} - {$endOfWeek->format('d M Y')})";
        } elseif ($view === 'daily') {
            $parsedMonth = Carbon::parse($month);
            $query->whereYear('started_at', $parsedMonth->year)
                  ->whereMonth('started_at', $parsedMonth->month);
            $filename = "Report-Monthly-{$month}";
            $reportTitle = "Monthly Visitor Report ({$month})";
        } elseif ($view === 'monthly') {
            $query->whereYear('started_at', $year);
            $filename = "Report-Yearly-{$year}";
            $reportTitle = "Yearly Visitor Report ({$year})";
        } else {
            $filename = "Report-Database";
            $reportTitle = "Visitor Database Report";
        }

        $logs = $query->orderBy('started_at', 'asc')->get();

        // 1. EXCEL EXPORT (CSV format natively opened by Microsoft Excel)
        if ($type === 'excel') {
            $headers = [
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
                'Expires'             => '0'
            ];

            $callback = function () use ($logs) {
                $file = fopen('php://output', 'w');
                // UTF-8 BOM so Excel displays characters correctly
                fputs($file, "\xEF\xBB\xBF");

                fputcsv($file, ['Log ID', 'Customer Name', 'Phone', 'Pax', 'Session Started', 'Session Ended', 'Time Elapsed', 'Created By']);

                foreach ($logs as $log) {
                    fputcsv($file, [
                        $log->id,
                        ($log->customer_name && !in_array($log->customer_name, ['Walk-in Guest', 'Walk-In Guest', 'Walk-in', 'Walk-In'])) ? $log->customer_name : 'Guest',
                        $log->phone ?? '-',
                        $log->pax,
                        $log->started_at ? Carbon::parse($log->started_at)->format('d-m-Y H:i:s') : '-',
                        $log->ended_at ? Carbon::parse($log->ended_at)->format('d-m-Y H:i:s') : 'In Progress',
                        $log->time_elapsed ?? '-',
                        $log->created_by ?? 'System'
                    ]);
                }
                fclose($file);
            };

            return response()->stream($callback, 200, $headers);
        }

        // 2. PDF / PRINT VIEW
        return view('reports.export-pdf', compact('logs', 'view', 'date', 'month', 'year', 'filename', 'reportTitle'));
    }

    /**
     * Submit an error report by staff for a misclicked checkout / wrong pax
     */
    public function storeErrorReport(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        $request->validate([
            'visitor_log_id' => 'required|exists:visitor_logs,id',
            'reason'         => 'nullable|string|max:500',
        ]);

        $log = VisitorLog::findOrFail($request->visitor_log_id);

        // Safety measure: Error reports can only be submitted for sessions within 1 week
        if ($log->started_at && Carbon::parse($log->started_at)->lt(now()->subDays(7)->startOfDay())) {
            return back()->with('error', __('Error reports can only be submitted for sessions within 1 week.'));
        }

        // Check if an active error report already exists for this log
        $existing = ErrorReport::where('visitor_log_id', $log->id)
            ->where('status', 'pending')
            ->first();

        if ($existing) {
            return back()->with('error', __('An error report has already been submitted for this session.'));
        }

        ErrorReport::create([
            'outlet_id'          => $log->outlet_id,
            'visitor_log_id'     => $log->id,
            'user_id'            => $user->id,
            'staff_name'         => $user->name,
            'table_number'       => $log->table_number,
            'pax'                => $log->pax,
            'customer_name'      => $log->customer_name,
            'session_started_at' => $log->started_at,
            'session_ended_at'   => $log->ended_at,
            'reason'             => $request->reason ?: __('Checkout misclick / Customer canceled'),
            'status'             => 'pending',
        ]);

        return back()->with('success', __('Error report submitted successfully. Admin has been notified.'));
    }

    /**
     * Cancel / abort a pending error report (e.g. if staff accidentally reported the wrong log)
     */
    public function cancelErrorReport(Request $request, $visitorLogId)
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        $report = ErrorReport::where('visitor_log_id', $visitorLogId)
            ->where('status', 'pending')
            ->first();

        if (!$report) {
            return back()->with('error', __('No pending error report found to cancel.'));
        }

        $canCancel = $user->isSuperAdmin()
            || ($user->isAdmin() && $report->outlet_id === $user->outlet_id)
            || ($report->user_id === $user->id);

        if (!$canCancel) {
            abort(403, 'Unauthorized to cancel this error report.');
        }

        $report->delete();

        return back()->with('success', __('Error report cancelled. It has been removed from the Admin queue.'));
    }

    /**
     * Soft-delete erroneous visitor log (keeps row in DB with deleted_at, automatically excluded from all active reports)
     */
    public function deleteErrorReportRecord(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdmin() && !$user->isSuperAdmin())) {
            abort(403, 'Unauthorized');
        }

        $report = ErrorReport::findOrFail($id);

        if ($user->isAdmin() && $report->outlet_id !== $user->outlet_id) {
            abort(403, 'Unauthorized for this outlet.');
        }

        // Soft-delete the visitor log so it stays in DB for audit/history but is excluded from all active reports & charts
        $log = $report->visitorLog ?? ($report->visitor_log_id ? VisitorLog::withTrashed()->find($report->visitor_log_id) : null);
        if ($log && !$log->trashed()) {
            $log->update([
                'deleted_by'    => $user->email ?? $user->name,
                'delete_reason' => $report->reason ?: __('Reported error'),
            ]);
            $log->delete();
        }

        // Mark error report as deleted (keep audit history instead of hard deleting)
        $report->update([
            'status'      => 'deleted',
            'resolved_by' => $user->id,
            'resolved_at' => now(),
        ]);

        return back()->with('success', __('Record soft-deleted and separated from active reports.'));
    }

    /**
     * Dismiss an error report without deleting the visitor log
     */
    public function dismissErrorReport(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdmin() && !$user->isSuperAdmin())) {
            abort(403, 'Unauthorized');
        }

        $report = ErrorReport::findOrFail($id);

        if ($user->isAdmin() && $report->outlet_id !== $user->outlet_id) {
            abort(403, 'Unauthorized for this outlet.');
        }

        $report->update([
            'status'      => 'dismissed',
            'resolved_by' => $user->id,
            'resolved_at' => now(),
        ]);

        return back()->with('success', __('Error report dismissed.'));
    }
}