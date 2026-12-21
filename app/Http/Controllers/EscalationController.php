<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BreakdownRequest;
use App\Models\Escalation;
use App\Models\Floor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\EscalationEmailService;
use App\Services\EscalationDecisionEmailService;

class EscalationController extends Controller
{
    /**
     * Assign Officer forwards an unresolved request
     * to the IT Administrator.
     */
    public function forward(
        Request $request,
        BreakdownRequest $breakdownRequest
    ) {
        $user = Auth::user();

        abort_unless(
            $user->isAssignOfficer(),
            403
        );

        abort_unless(
            $breakdownRequest->status ===
                'Pending Reassignment',
            400,
            'Only pending reassignment requests can be forwarded.'
        );

        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'max:5000',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Prevent Duplicate Pending Escalations
        |--------------------------------------------------------------------------
        */

        $alreadyEscalated =
            Escalation::where(
                'breakdown_request_id',
                $breakdownRequest->id
            )
            ->where(
                'status',
                'Pending Review'
            )
            ->exists();

        if ($alreadyEscalated) {

            return back()->with(
                'error',
                'This request has already been forwarded to the IT Administrator.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Create Escalation Record
        |--------------------------------------------------------------------------
        */

        $escalation = Escalation::create([
            'breakdown_request_id' =>
                $breakdownRequest->id,

            'forwarded_by' =>
                $user->id,

            'trigger_type' =>
                'Pending Reassignment Escalation',

            'reason' =>
                $data['reason'],

            'status' =>
                'Pending Review',

            'forwarded_at' =>
                now(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Request remains actively handled
        |--------------------------------------------------------------------------
        */

        $breakdownRequest->update([
            'status' => 'In Progress',
            'assigned_to' => null,
        ]);

        ActivityLog::log(
            $breakdownRequest->id,
            $user->id,
            'Forwarded to IT Administrator',
            $data['reason']
        );

        /*
        |--------------------------------------------------------------------------
        | Send escalation email to active IT Administrators
        |--------------------------------------------------------------------------
        */
        EscalationEmailService::send($escalation);

        return redirect()
            ->route('requests.index')
            ->with(
                'success',
                'Request forwarded to IT Administrator successfully.'
            );
    }


    /**
     * IT Administrator / Assign Officer - Escalated Cases list.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        abort_unless(
            $user->canManageEscalations(),
            403
        );
        $query = Escalation::with([
            'breakdownRequest.floor',
            'breakdownRequest.division',
            'breakdownRequest.areaLocation',
            'breakdownRequest.category',
            'forwardedBy',
            'reviewedBy',
        ]);
        $this->applyEscalationFilters($query, $request);

        $escalations = $query->get();
        $floors = Floor::where(
                'is_active',
                true
            )
            ->orderBy('id')
            ->get();
        return view(
            'escalations.index',
            compact(
                'escalations',
                'floors'
            )
        );
    }


    /**
     * IT Administrator - View one escalated case.
     */
    public function show(Escalation $escalation)
    {
        $user = Auth::user();

        abort_unless(
            $user->canManageEscalations(),
            403
        );

        $this->loadCompleteEscalationData(
            $escalation
        );

        return view(
            'escalations.show',
            compact('escalation')
        );
    }


    /**
     * IT Administrator or Assign Officer submits
     * the final escalation decision.
     */
    public function decide(
        Request $request,
        Escalation $escalation
    ) {
        $user = Auth::user();

        abort_unless(
            $user->canManageEscalations(),
            403
        );

        $data = $request->validate([
            'admin_decision' => [
                'required',
                'in:Outsource Recommended,Closed - Unable to Resolve',
            ],
            'admin_remarks' => [
                'required',
                'string',
                'max:5000',
            ],
        ]);

        $escalation = DB::transaction(function () use (
            $escalation,
            $user,
            $data
        ) {
            // Lock the record to prevent duplicate decisions.
            $locked = Escalation::query()
                ->lockForUpdate()
                ->findOrFail($escalation->id);

            abort_unless(
                $locked->status === 'Pending Review',
                400,
                'This escalation has already been reviewed.'
            );

            $breakdownRequest = $locked->breakdownRequest;

            // Preserve the existing status mapping.
            $requestStatus =
                $data['admin_decision'] === 'Outsource Recommended'
                    ? 'Outsource Required'
                    : 'Closed';

            $locked->update([
                'status' => 'Reviewed',
                'admin_decision' => $data['admin_decision'],
                'admin_remarks' => $data['admin_remarks'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            $breakdownRequest->update([
                'status' => $requestStatus,
                'assigned_to' => null,
            ]);

            ActivityLog::log(
                $breakdownRequest->id,
                $user->id,
                $data['admin_decision'],
                $data['admin_remarks']
            );

            return $locked;
        });

        // Send the existing decision notification.
        EscalationDecisionEmailService::send($escalation);

        return redirect()
            ->route('escalations.show', $escalation)
            ->with(
                'success',
                'Escalation decision saved successfully. The formal report is now available.'
            );
    }


    /**
     * Update whether an escalated case has been received.
     */
    public function toggleReceived(
        Request $request,
        Escalation $escalation
    ) {
        $user = Auth::user();

        abort_unless(
            $user->canManageEscalations(),
            403
        );

        $data = $request->validate([
            'received' => [
                'required',
                'boolean',
            ],
        ]);

        $escalation->update([
            'received' => (bool) $data['received'],
        ]);

        return response()->json([
            'success' => true,
            'received' => (bool) $escalation->received,
        ]);
    }


    /**
     * Generate the formal escalation report as PDF.
     *
     * The report can only be generated after the
     * IT Administrator has submitted the final decision.
     */
    public function exportFormalReport(
        Escalation $escalation
    ) {
        $user = Auth::user();

        /*
        |--------------------------------------------------------------------------
        | Authorization
        |--------------------------------------------------------------------------
        */

        abort_unless(
            $user->canManageEscalations(),
            403
        );
        /*
        |--------------------------------------------------------------------------
        | Decision must be completed first
        |--------------------------------------------------------------------------
        */

        abort_unless(
            $escalation->status === 'Reviewed'
            && !empty($escalation->admin_decision)
            && !empty($escalation->reviewed_at),
            403,
            'The formal report is available only after the escalation decision has been submitted.'
        );

        /*
        |--------------------------------------------------------------------------
        | Load Complete Complaint / Escalation Data
        |--------------------------------------------------------------------------
        */

        $this->loadCompleteEscalationData(
            $escalation
        );

        /*
        |--------------------------------------------------------------------------
        | Generate PDF
        |--------------------------------------------------------------------------
        */

        $pdf = Pdf::loadView(
            'escalations.report-pdf',
            compact('escalation')
        )
            ->setPaper(
                'a4',
                'portrait'
            );

        /*
        |--------------------------------------------------------------------------
        | Safe File Name
        |--------------------------------------------------------------------------
        */

        $requestNumber =
            $escalation
                ->breakdownRequest
                ->request_number
                ?? 'request';

        $safeRequestNumber =
            str_replace(
                ['/', '\\', ' '],
                '-',
                $requestNumber
            );

        return $pdf->download(
            'Complaint_Report_' .
            $safeRequestNumber .
            '.pdf'
        );
    }


    /**
     * Load all information required by:
     *
     * - Escalated case details page
     * - Formal PDF report
     *
     * Keeping this in one method prevents the HTML page
     * and PDF report from loading different information.
     */
    private function loadCompleteEscalationData(
        Escalation $escalation
        ): void {
        $escalation->load([

            /*
            |--------------------------------------------------------------------------
            | Request
            |--------------------------------------------------------------------------
            */

            'breakdownRequest.floor',
            'breakdownRequest.division',
            'breakdownRequest.areaLocation',
            'breakdownRequest.category',
            'breakdownRequest.requestedBy',
            'breakdownRequest.attachments',

            /*
            |--------------------------------------------------------------------------
            | Complete Assignment Chain
            |--------------------------------------------------------------------------
            */

            'breakdownRequest.assignments.assignedBy',
            'breakdownRequest.assignments.assignOfficer',

            'breakdownRequest.assignments.officerAssignments.technicalOfficer',
            'breakdownRequest.assignments.officerAssignments.assignedBy',

            /*
            |--------------------------------------------------------------------------
            | Technician Reports + Confirmation
            |--------------------------------------------------------------------------
            */

            'breakdownRequest.assignments.officerAssignments.workReport.attachments',

            'breakdownRequest.assignments.officerAssignments.workReport.confirmation.confirmedBy',

            /*
            |--------------------------------------------------------------------------
            | Activity Log
            |--------------------------------------------------------------------------
            */

            'breakdownRequest.activityLogs.user',

            /*
            |--------------------------------------------------------------------------
            | Escalation
            |--------------------------------------------------------------------------
            */

            'forwardedBy',
            'reviewedBy',
        ]);
    }
    
    /**
     * Export a summary of all escalated cases as PDF.
     */
    public function exportSummaryPdf(Request $request)
    {
        $user = Auth::user();

        abort_unless(
            $user->canManageEscalations(),
            403
        );

        /*
        |--------------------------------------------------------------------------
        | Load Escalated Cases
        |--------------------------------------------------------------------------
        */

        $query = Escalation::with([
            'breakdownRequest.division',
            'breakdownRequest.category',
            'breakdownRequest.assignments.officerAssignments.workReport',
        ]);

        $this->applyEscalationFilters($query, $request);

        $escalations = $query->get();

        /*
        |--------------------------------------------------------------------------
        | Prepare Summary Data
        |--------------------------------------------------------------------------
        */

        $summaryRows = $escalations->map(function ($escalation) {

            $breakdown = $escalation->breakdownRequest;

            /*
            |--------------------------------------------------------------------------
            | Find latest technician work report
            |--------------------------------------------------------------------------
            */

            $latestWorkReport = $breakdown
                ?->assignments
                ->flatMap(function ($assignment) {
                    return $assignment->officerAssignments;
                })
                ->map(function ($officerAssignment) {
                    return $officerAssignment->workReport;
                })
                ->filter()
                ->sortByDesc(function ($workReport) {
                    return $workReport->reported_at
                        ?? $workReport->created_at;
                })
                ->first();

            return [
                'request_number' =>
                    $breakdown?->request_number ?? '-',

                'division' =>
                    $breakdown?->division?->name ?? '-',

                'category' =>
                    $breakdown?->category?->name ?? '-',

                'problem_identified' =>
                    $latestWorkReport?->problem_identified ?? '-',
            ];
        });

        /*
        |--------------------------------------------------------------------------
        | Generate Portrait PDF
        |--------------------------------------------------------------------------
        */

        $pdf = Pdf::loadView(
            'escalations.summary-pdf',
            compact('summaryRows')
        )
            ->setPaper(
                'a4',
                'portrait'
            );

        return $pdf->download(
            'Escalated_Cases_Summary_' .
            now()->format('Y-m-d') .
            '.pdf'
        );
    }

    private function applyEscalationFilters($query, Request $request)
    {
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if (
            $request->filled('date_from')
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date_from)
        ) {
            $query->whereDate('forwarded_at', '>=', $request->date_from);
        }

        if (
            $request->filled('date_to')
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date_to)
        ) {
            $query->whereDate('forwarded_at', '<=', $request->date_to);
        }

        if (
            $request->filled('floor_id')
            || $request->filled('division_id')
            || $request->filled('q')
        ) {
            $query->whereHas(
                'breakdownRequest',
                function ($breakdownQuery) use ($request) {
                    if ($request->filled('floor_id')) {
                        $breakdownQuery->where('floor_id', $request->floor_id);
                    }

                    if ($request->filled('division_id')) {
                        $breakdownQuery->where('division_id', $request->division_id);
                    }

                    if ($request->filled('q')) {
                        $search = $request->q;
                        $breakdownQuery->where(function ($where) use ($search) {
                            $where->where('request_number', 'like', "%{$search}%")
                                ->orWhere('title', 'like', "%{$search}%");
                        });
                    }
                }
            );
        }

        $query->latest('forwarded_at');
    }
    
}