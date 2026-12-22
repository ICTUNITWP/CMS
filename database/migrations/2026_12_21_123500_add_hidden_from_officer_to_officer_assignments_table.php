<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('officer_assignments', function (Blueprint $table) {
            $table->boolean('hidden_from_officer')
                ->default(false)
                ->after('status');
        });

        // Hide older assignments that have already been superseded by a newer assignment on the same request.
        $latestIds = DB::table('officer_assignments')
            ->join('assignments', 'assignments.id', '=', 'officer_assignments.assignment_id')
            ->select('assignments.request_id', DB::raw('MAX(officer_assignments.id) as latest_id'))
            ->groupBy('assignments.request_id')
            ->pluck('latest_id');

        if ($latestIds->isNotEmpty()) {
            DB::table('officer_assignments')
                ->whereNotIn('id', $latestIds->all())
                ->update(['hidden_from_officer' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('officer_assignments', function (Blueprint $table) {
            $table->dropColumn('hidden_from_officer');
        });
    }
};
