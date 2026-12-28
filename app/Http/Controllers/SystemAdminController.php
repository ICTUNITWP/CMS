<?php

namespace App\Http\Controllers;

use App\Models\BreakdownRequest;
use App\Models\Floor;
use App\Models\Role;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class SystemAdminController extends Controller
{
    /**
     * Exact request statuses defined in the existing system workflow.
     */
    private const STATUSES = [
        'New',
        'Assigned',
        'In Progress',
        'Pending Reassignment',
        'Resolved',
        'Outsource Required',
        'Closed',
        'Reopened',
    ];

    public function analysis(Request $request)
    {
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $showFilteredResults = $request->boolean('view_results')
            || $request->filled('page');

        $baseQuery = BreakdownRequest::query();

        if ($request->filled('date_from')) {
            $baseQuery->whereDate('created_at', '>=', $dateFrom);
        }

        if ($request->filled('date_to')) {
            $baseQuery->whereDate('created_at', '<=', $dateTo);
        }

        $filteredRequests = collect();

        if ($showFilteredResults) {
            $filteredRequests = (clone $baseQuery)
                ->with([
                    'floor',
                    'division',
                    'department',
                    'assignedTo',
                    'assignments.officerAssignments.technicalOfficer',
                ])
                ->latest()
                ->paginate(10)
                ->withQueryString();
        }

        $chartData = $this->buildRealChartData($baseQuery);

        return view(
            'system_admin.analysis',
            compact(
                'dateFrom',
                'dateTo',
                'showFilteredResults',
                'filteredRequests',
                'chartData'
            )
        );
    }

    public function exportPdf(Request $request)
    {
        $query = BreakdownRequest::with([
            'department',
            'floor',
            'division',
            'areaLocation',
            'category',
            'requestedBy',
            'assignedTo',
            'assignments.officerAssignments.technicalOfficer',
        ]);

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $requests = $query->latest()->get();

        $filters = [
            'request_number' => null,
            'status' => null,
            'floor_id' => null,
            'division_id' => null,
            'area_id' => null,
            'department_user_id' => null,
            'technician_id' => null,
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ];

        $selectedFloor = null;
        $selectedDivision = null;
        $selectedArea = null;
        $selectedDepartmentUser = null;
        $selectedTechnician = null;

        $pdf = Pdf::loadView(
            'reports.pdf',
            compact(
                'requests',
                'filters',
                'selectedFloor',
                'selectedDivision',
                'selectedArea',
                'selectedDepartmentUser',
                'selectedTechnician'
            )
        )->setPaper('a4', 'landscape');

        return $pdf->download(
            'analysis_report_' . now()->format('Y-m-d_H-i-s') . '.pdf'
        );
    }

    public function backup()
    {
        return view('system_admin.backup');
    }

    /**
     * Build all chart datasets strictly from live MySQL database records.
     * Every breakdown request is counted exactly once (no join multiplication).
     */
    private function buildRealChartData($baseQuery): array
    {
        $requests = (clone $baseQuery)
            ->with([
                'floor:id,name,is_active',
                'department:id,name,floor',
                'assignedTo:id,name',
                'assignments:id,request_id',
                'assignments.officerAssignments:id,assignment_id,technical_officer_id,status',
                'assignments.officerAssignments.technicalOfficer:id,name,is_active',
            ])
            ->get();

        $emptyStatuses = fn () => array_fill_keys(self::STATUSES, 0);

        // ------------------------------------------------------------------
        // 1. Floor Distribution (All Floors default + every real floor)
        // ------------------------------------------------------------------
        $usedFloorIds = $requests->pluck('floor_id')->filter()->unique()->values();

        $floors = Floor::query()
            ->where(function ($q) use ($usedFloorIds) {
                $q->where('is_active', true);
                if ($usedFloorIds->isNotEmpty()) {
                    $q->orWhereIn('id', $usedFloorIds);
                }
            })
            ->orderBy('id')
            ->get(['id', 'name', 'is_active']);

        $allFloorCounts = $emptyStatuses();
        $byFloor = [];
        $floorNameToKey = [];

        foreach ($floors as $floor) {
            $key = 'floor_' . $floor->id;
            $byFloor[$key] = $emptyStatuses();
            $floorNameToKey[mb_strtolower(trim($floor->name))] = $key;
        }

        $legacyFloorNames = [];

        foreach ($requests as $req) {
            if (array_key_exists($req->status, $allFloorCounts)) {
                $allFloorCounts[$req->status]++;
            }

            $key = null;
            if ($req->floor_id && isset($byFloor['floor_' . $req->floor_id])) {
                $key = 'floor_' . $req->floor_id;
            } elseif ($req->department && $req->department->floor) {
                $legacyName = trim($req->department->floor);
                $matched = $floorNameToKey[mb_strtolower($legacyName)] ?? null;
                if ($matched) {
                    $key = $matched;
                } else {
                    $key = 'legacy_' . mb_strtolower($legacyName);
                    if (! isset($byFloor[$key])) {
                        $byFloor[$key] = $emptyStatuses();
                        $legacyFloorNames[$key] = $legacyName;
                    }
                }
            } else {
                $key = 'unspecified';
                if (! isset($byFloor[$key])) {
                    $byFloor[$key] = $emptyStatuses();
                    $legacyFloorNames[$key] = 'Unspecified Floor';
                }
            }

            if (array_key_exists($req->status, $byFloor[$key])) {
                $byFloor[$key][$req->status]++;
            }
        }

        $floorOptions = [
            [
                'key' => 'all',
                'label' => 'All Floors',
                'counts' => $allFloorCounts,
            ],
        ];

        foreach ($floors as $floor) {
            $key = 'floor_' . $floor->id;
            $floorOptions[] = [
                'key' => $key,
                'label' => $floor->is_active ? $floor->name : "{$floor->name} (Inactive)",
                'counts' => $byFloor[$key],
            ];
        }

        foreach ($legacyFloorNames as $key => $label) {
            $floorOptions[] = [
                'key' => $key,
                'label' => $label,
                'counts' => $byFloor[$key],
            ];
        }

        // ------------------------------------------------------------------
        // 2. Status Distribution (All Statuses default + each real status)
        // ------------------------------------------------------------------
        $totalAllRequests = $requests->count();
        $statusOptions = [
            [
                'key' => 'all',
                'label' => 'All Statuses',
                'counts' => $allFloorCounts,
                'total_context' => $totalAllRequests,
            ],
        ];

        foreach (self::STATUSES as $status) {
            $single = $emptyStatuses();
            $single[$status] = $allFloorCounts[$status] ?? 0;

            $statusOptions[] = [
                'key' => $status,
                'label' => $status,
                'counts' => $single,
                'total_context' => $totalAllRequests,
                'selected_count' => $allFloorCounts[$status] ?? 0,
            ];
        }

        // ------------------------------------------------------------------
        // 3. Technician Distribution & Stacked Bar Chart
        //    Attribute each request once to its latest officer assignment
        //    (falling back to breakdown_requests.assigned_to if needed).
        // ------------------------------------------------------------------
        $assignedTechIds = collect();
        $latestTechByRequest = [];

        foreach ($requests as $req) {
            $latestOa = $req->assignments
                ->flatMap(fn ($a) => $a->officerAssignments)
                ->sortByDesc('id')
                ->first();

            $techId = $latestOa?->technical_officer_id ?? $req->assigned_to;
            if ($techId) {
                $latestTechByRequest[$req->id] = $techId;
                $assignedTechIds->push($techId);
            }
        }

        $assignedTechIds = $assignedTechIds->unique()->values();

        $technicians = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', Role::TECHNICAL_OFFICER))
            ->where(function ($q) use ($assignedTechIds) {
                $q->where('is_active', true);
                if ($assignedTechIds->isNotEmpty()) {
                    $q->orWhereIn('id', $assignedTechIds);
                }
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $allTechCounts = $emptyStatuses();
        $techBuckets = [];
        foreach ($technicians as $tech) {
            $techBuckets[$tech->id] = $emptyStatuses();
        }

        foreach ($requests as $req) {
            $techId = $latestTechByRequest[$req->id] ?? null;
            if ($techId && isset($techBuckets[$techId]) && array_key_exists($req->status, $techBuckets[$techId])) {
                $techBuckets[$techId][$req->status]++;
                $allTechCounts[$req->status]++;
            }
        }

        $techOptions = [
            [
                'key' => 'all',
                'label' => 'All Technicians',
                'counts' => $allTechCounts,
            ],
        ];

        $stackedLabels = [];
        $stackedFullNames = [];
        $stackedSeries = [];
        foreach (self::STATUSES as $status) {
            $stackedSeries[$status] = [];
        }

        foreach ($technicians as $tech) {
            $displayName = $tech->is_active ? $tech->name : "{$tech->name} (Inactive)";
            $techOptions[] = [
                'key' => 'tech_' . $tech->id,
                'label' => $displayName,
                'counts' => $techBuckets[$tech->id],
            ];

            $stackedLabels[] = $displayName;
            $stackedFullNames[] = $displayName;
            foreach (self::STATUSES as $status) {
                $stackedSeries[$status][] = $techBuckets[$tech->id][$status];
            }
        }

        return [
            'statuses' => self::STATUSES,
            'total_requests' => $totalAllRequests,
            'floors' => $floorOptions,
            'status_options' => $statusOptions,
            'technicians' => $techOptions,
            'stacked' => [
                'count' => count($technicians),
                'labels' => $stackedLabels,
                'fullNames' => $stackedFullNames,
                'series' => $stackedSeries,
            ],
        ];
    }
}
