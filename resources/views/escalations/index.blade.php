@extends('layouts.app')
@section('title', 'Escalated Cases')
@section('content')
    <div
        class="d-flex
            justify-content-between
            align-items-center
            mb-3"
    >
        <h4 class="mb-0">
            Escalated Cases
        </h4>
        <a
            href="{{ route(
                'escalations.summary.pdf',
                request()->only([
                    'q',
                    'status',
                    'floor_id',
                    'division_id',
                    'date_from',
                    'date_to',
                ])
            ) }}"
            class="btn btn-danger"
        >
            <i class="bi bi-file-earmark-pdf me-1"></i>
            Export Summary PDF
        </a>
    </div>
    {{-- =========================================================
         FILTERS
    ========================================================= --}}
    <form
        method="GET"
        action="{{ route('escalations.index') }}"
        class="card stat-card p-3 mb-3"
    >
        <div class="row g-2 align-items-end">
            {{-- Search --}}
            <div class="col-md-3">
                <input
                    type="text"
                    name="q"
                    class="form-control form-control-sm"
                    placeholder="Search request no. / title"
                    value="{{ request('q') }}"
                >
            </div>
            {{-- Status --}}
            <div class="col-md-2">
                <select
                    name="status"
                    class="form-select form-select-sm"
                >
                    <option value="">
                        All Statuses
                    </option>
                    @foreach([
                        'Pending Review',
                        'Reviewed',
                    ] as $s)
                        <option
                            value="{{ $s }}"
                            @selected(
                                request('status') === $s
                            )
                        >
                            {{ $s }}
                        </option>
                    @endforeach
                </select>
            </div>
            {{-- Floor --}}
            <div class="col-md-2">
                <select
                    name="floor_id"
                    id="filterFloor"
                    class="form-select form-select-sm"
                >
                    <option value="">
                        All Floors
                    </option>
                    @foreach($floors as $floor)
                        <option
                            value="{{ $floor->id }}"
                            @selected(
                                (string) request('floor_id')
                                ===
                                (string) $floor->id
                            )
                        >
                            {{ $floor->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            {{-- Division --}}
            <div class="col-md-3">
                <select
                    name="division_id"
                    id="filterDivision"
                    class="form-select form-select-sm"
                    {{ request('floor_id') ? '' : 'disabled' }}
                >
                    <option value="">
                        {{
                            request('floor_id')
                                ? 'All Divisions'
                                : 'Select Floor First'
                        }}
                    </option>
                </select>
            </div>
            {{-- Filter Button --}}
            <div class="col-md-2">
                <button
                    type="submit"
                    class="btn btn-sm btn-primary w-100"
                >
                    <i class="bi bi-search me-1"></i>
                    Filter
                </button>
            </div>
            {{-- From Date --}}
            <div class="col-md-3">
                <label
                    for="dateFrom"
                    class="form-label small text-muted mb-1"
                >
                    From Date
                </label>
                <input
                    type="date"
                    name="date_from"
                    id="dateFrom"
                    class="form-control form-control-sm"
                    value="{{ request('date_from') }}"
                >
            </div>
            {{-- To Date --}}
            <div class="col-md-3">
                <label
                    for="dateTo"
                    class="form-label small text-muted mb-1"
                >
                    To Date
                </label>
                <input
                    type="date"
                    name="date_to"
                    id="dateTo"
                    class="form-control form-control-sm"
                    value="{{ request('date_to') }}"
                >
            </div>
        </div>
        {{-- Clear Filters --}}
        @if(
            request('q')
            || request('status')
            || request('floor_id')
            || request('division_id')
            || request('date_from')
            || request('date_to')
        )
            <div class="mt-2">
                <a
                    href="{{ route('escalations.index') }}"
                    class="btn btn-sm btn-outline-secondary"
                >
                    <i class="bi bi-x-circle me-1"></i>
                    Clear Filters
                </a>
            </div>
        @endif
    </form>
<div class="card stat-card">
    <div class="card-body">
        @if($escalations->isEmpty())
            <div class="text-center text-muted py-4">
                No escalated cases available.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Request No.</th>
                            <th>Division</th>
                            <th>Forwarded By</th>
                            <th>Forwarded Date</th>
                            <th>Status</th>
                            <th class="text-center align-middle">Received</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($escalations as $escalation)
                        @php
                            $breakdown =
                                $escalation->breakdownRequest;
                        @endphp
                        <tr>
                            <td>
                                {{ $breakdown->request_number }}
                            </td>
                            <td>
                                {{ $breakdown->division->name ?? '-' }}
                            </td>
                            <td>
                                {{ $escalation->forwardedBy->name ?? '-' }}
                            </td>
                            <td>
                                {{ optional(
                                    $escalation->forwarded_at
                                )->format('d M Y h:i A') }}
                            </td>
                            <td>
                                @if(
                                    $escalation->status
                                    === 'Pending Review'
                                )
                                    <span class="badge bg-warning text-dark">
                                        Pending Review
                                    </span>
                                @else
                                    <span class="badge bg-success">
                                        Reviewed
                                    </span>
                                @endif
                            </td>
                            <td class="text-center align-middle">
                                <div class="d-flex justify-content-center align-items-center">
                                    <input
                                        type="checkbox"
                                        class="form-check-input m-0 escalation-received-checkbox"
                                        data-update-url="{{ route('escalations.received', $escalation) }}"
                                        aria-label="Received for {{ $breakdown->request_number }}"
                                        @checked($escalation->received)
                                    >
                                </div>
                            </td>
                            <td>
                                <a
                                    href="{{ route(
                                        'escalations.show',
                                        $escalation
                                    ) }}"
                                    class="btn btn-sm btn-outline-primary"
                                >
                                    Review
                                </a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
{{-- =========================================================
     FLOOR -> DIVISION FILTER
========================================================= --}}
<script>
document.addEventListener(
    'DOMContentLoaded',
    function () {
        const floorSelect =
            document.getElementById('filterFloor');
        const divisionSelect =
            document.getElementById('filterDivision');
        const selectedDivisionId =
            @json(request('division_id'));
        function toTitleCase(text) {
            if (!text) {
                return '';
            }
            const abbreviations = [
                'IT',
                'ICT',
                'ITRDA',
                'HR'
            ];
            return text
                .toLowerCase()
                .replace(/\b\w+/g, function (word) {
                    const upper = word.toUpperCase();
                    if (abbreviations.includes(upper)) {
                        return upper;
                    }
                    return word.charAt(0).toUpperCase() + word.slice(1);
                });
        }
        async function loadDivisions(floorId, selectedId = null) {
            divisionSelect.disabled = true;
            if (!floorId) {
                divisionSelect.innerHTML =
                    '<option value="">Select Floor First</option>';
                return;
            }
            divisionSelect.innerHTML =
                '<option value="">Loading divisions...</option>';
            try {
                const response = await fetch(
                    `/locations/floors/${floorId}/divisions`,
                    {
                        headers: {
                            'Accept': 'application/json'
                        }
                    }
                );
                if (!response.ok) {
                    throw new Error('Unable to load divisions.');
                }
                const divisions = await response.json();
                divisionSelect.innerHTML =
                    '<option value="">All Divisions</option>';
                divisions.forEach(function (division) {
                    const option = document.createElement('option');
                    option.value = division.id;
                    option.textContent = toTitleCase(division.name);
                    if (
                        selectedId &&
                        String(selectedId) === String(division.id)
                    ) {
                        option.selected = true;
                    }
                    divisionSelect.appendChild(option);
                });
                divisionSelect.disabled = false;
            } catch (error) {
                console.error('Division loading error:', error);
                divisionSelect.innerHTML =
                    '<option value="">Unable to load divisions</option>';
                divisionSelect.disabled = true;
            }
        }
        floorSelect.addEventListener('change', function () {
            loadDivisions(this.value);
        });
        if (floorSelect.value) {
            loadDivisions(floorSelect.value, selectedDivisionId);
        }

        const csrfToken = @json(csrf_token());
        document.querySelectorAll('.escalation-received-checkbox').forEach(function (checkbox) {
            checkbox.addEventListener('change', async function () {
                const nextState = checkbox.checked;
                checkbox.disabled = true;

                try {
                    const response = await fetch(checkbox.dataset.updateUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            received: nextState,
                        }),
                    });

                    if (!response.ok) {
                        throw new Error('Unable to update received status.');
                    }

                    const result = await response.json();
                    checkbox.checked = Boolean(result.received);
                } catch (error) {
                    console.error('Received status update error:', error);
                    checkbox.checked = !nextState;
                    alert('Unable to update received status. Please try again.');
                } finally {
                    checkbox.disabled = false;
                }
            });
        });
    }
);
</script>
@endsection
