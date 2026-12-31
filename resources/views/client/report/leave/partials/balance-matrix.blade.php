{{-- Leave Balance (Type-wise): one row per employee, one column per leave type; NA = not assigned. --}}
<style>
    #matrixTable { font-size: 11px; }
    #matrixTable th { font-size: 9.5px; font-weight: 700; text-transform: uppercase; color: #6b7385; padding: 6px 10px; white-space: nowrap; background: #f7faff; }
    #matrixTable td { padding: 6px 10px; vertical-align: middle; white-space: nowrap; }
    #matrixTable .num { text-align: center; }
    #matrixTable .na { color: #94a3b8; }
    #matrixTable .neg { color: #dc2626; font-weight: 600; }
</style>
<div class="card stretch stretch-full">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0" id="matrixTable">
                <thead>
                    <tr>
                        <th style="width:60px">Sr. No.</th>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Designation</th>
                        @if ($branchesEnabled)
                            <th>Branch</th>
                        @endif
                        @foreach ($types as $type)
                            <th class="num">{{ $type->name }}</th>
                        @endforeach
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($employees as $e)
                        <tr>
                            <td>{{ $employees->firstItem() + $loop->index }}</td>
                            <td>
                                <strong>{{ $e->name }}</strong> <small class="text-muted">({{ $e->employee_id ?? 'N/A' }})</small>
                                <div class="text-muted">{{ $e->email }}</div>
                            </td>
                            <td>{{ $e->department ?? '—' }}</td>
                            <td>{{ $e->designation ?? '—' }}</td>
                            @if ($branchesEnabled)
                                <td>{{ $e->branch ?? '—' }}</td>
                            @endif
                            @foreach ($types as $type)
                                @php $days = $cells[$e->id][$type->id] ?? null; @endphp
                                @if ($days === null)
                                    <td class="num na" title="This leave type is not assigned">NA</td>
                                @else
                                    <td class="num {{ $days < 0 ? 'neg' : '' }}">{{ number_format($days, 2) }}</td>
                                @endif
                            @endforeach
                            <td class="num"><strong>{{ number_format(array_sum($cells[$e->id] ?? []), 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 5 + $types->count() + ($branchesEnabled ? 1 : 0) }}" class="text-center py-4 text-muted">Nothing to show for this selection.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-ui.pagination-footer :paginator="$employees" label="employees" />
    </div>
</div>
