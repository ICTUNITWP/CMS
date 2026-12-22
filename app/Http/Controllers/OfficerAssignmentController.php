<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Assignment;
use App\Models\BreakdownRequest;
use App\Models\OfficerAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\NewJobEmailService;

class OfficerAssignmentController extends Controller
{
    /**
     * Assign Officer directly assigns a New/Reopened request
     * to a Technical Officer.
     */
    public function store(Request $request, BreakdownRequest $breakdownRequest)
    {
        $user = Auth::user();

        abort_unless($user->isAssignOfficer(), 403);

        abort_unless(
            in_array(
                $breakdownRequest->status,
                [
                    'New',
                    'Reopened',
                    'Pending Reassignment',
                ],
                true
            ),
            400,
            'This request cannot be assigned.'
        );

        $data = $request->validate([
            'technical_officer_id' => ['required', 'exists:users,id'],
            'due_date' => ['required', 'date' , 'after_or_equal:today',],
            'note' => ['nullable', 'string'],
        ]);

        /*
         * Create the internal Assignment record automatically.
         *
         * The Assign Officer is now both:
         * - the person receiving/managing the request
         * - the person assigning the technician
         */
        $officerAssignment = DB::transaction(function () use (
            $breakdownRequest,
            $user,
            $data
        ) {
            // Hide any previous officer assignments for this request so prior
            // technicians no longer see it once reassigned, while the newly
            // assigned technician gets a visible active assignment.
            OfficerAssignment::whereHas(
                'assignment',
                fn ($query) => $query->where('request_id', $breakdownRequest->id)
            )->update([
                'hidden_from_officer' => true,
            ]);

            $assignment = Assignment::create([
                'request_id' => $breakdownRequest->id,

                // There is no IT Head assignment anymore,
                // therefore store the current Assign Officer.
                'assigned_by' => $user->id,

                'assign_officer_id' => $user->id,
                'note' => $data['note'] ?? null,
                'assigned_at' => now(),
                'status' => 'Forwarded',
            ]);

            $officerAssignment = OfficerAssignment::create([
                'assignment_id' => $assignment->id,
                'technical_officer_id' => $data['technical_officer_id'],
                'assigned_by' => $user->id,
                'due_date' => $data['due_date'],
                'note' => $data['note'] ?? null,
                'assigned_at' => now(),
                'status' => 'Pending',
                'hidden_from_officer' => false,
            ]);

            $breakdownRequest->update([
                'assigned_to' => $data['technical_officer_id'],
                'status' => 'Assigned',
            ]);

            ActivityLog::log(
                $breakdownRequest->id,
                $user->id,
                'Assigned to Technical Officer',
                $officerAssignment->technicalOfficer->name ?? null
            );

            return $officerAssignment;
        });

        /*
        |--------------------------------------------------------------------------
        | Email notification to assigned Technical Officer
        |--------------------------------------------------------------------------
        */
        NewJobEmailService::send($officerAssignment);


        return back()->with(
            'success',
            'Request assigned to Technical Officer successfully.'
        );
    }
}