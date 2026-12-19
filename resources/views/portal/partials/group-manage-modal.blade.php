{{--
    Manage popup for a cell or a department (App\Services\GroupMembers).
    Params: $kind ('cell'|'department'), $group, $prefix ('cells'|'departments'),
    $modalId, $siblings (other groups of the same church, for Move).
    Each action is its own form - forms must never be nested.
--}}
@php
    $cfg = \App\Services\GroupMembers::config($kind);
    $noun = ucfirst($cfg['noun']);
    $people = $group->members->sortBy(fn ($m) => [array_search($m->pivot->role, array_keys($cfg['roles'])) === false ? 9 : array_search($m->pivot->role, array_keys($cfg['roles'])), $m->first_name]);
    $souls = $people->where('member_type', 'new_soul')->count();
@endphp
<div class="modal fade group-modal" id="{{ $modalId }}" tabindex="-1" aria-hidden="true" data-group-modal="{{ $kind }}-{{ $group->id }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="icofont icofont-users-alt-4"></i> {{ strtoupper($group->name) }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                {{-- Details --}}
                <form method="POST" action="{{ route($prefix . '.update', $group->id) }}" class="mb-4">
                    @csrf
                    @method('PUT')
                    <p class="modal-section-label">{{ $noun }} Details</p>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label">{{ $noun }} Name</label>
                            <input type="text" name="name" class="form-control" value="{{ $group->name }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Church</label>
                            <input type="text" class="form-control" value="{{ optional($group->church)->name }}" disabled>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Description</label>
                            <input type="text" name="description" class="form-control" value="{{ $group->description }}">
                        </div>
                        <div class="col-md-2"><button class="btn btn-primary w-100">Save details</button></div>
                    </div>
                </form>

                <hr>

                {{-- Add a person --}}
                <p class="modal-section-label">Add a person</p>
                <form method="POST" action="{{ route($prefix . '.members.add', $group->id) }}" class="row g-2 align-items-center mb-4">
                    @csrf
                    <div class="col-md-6">
                        <select name="member_id" class="form-control group-candidate-select" required
                                data-url="{{ route($prefix . '.members.candidates', $group->id) }}"
                                data-placeholder="Search a member or new soul of {{ optional($group->church)->name }}..."></select>
                    </div>
                    <div class="col-md-3">
                        <select name="role" class="form-select">
                            @foreach($cfg['roles'] as $value => $label)
                                <option value="{{ $value }}" @selected($value === $cfg['member_role'])>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3"><button class="btn btn-success w-100"><i class="icofont icofont-plus-circle"></i> Add to {{ $cfg['noun'] }}</button></div>
                    @if($cfg['one_per_person'])
                        <div class="col-12"><small class="text-muted">Search by name or phone: people of this church and the churches under it. Someone already in another cell is moved here.</small></div>
                    @endif
                </form>

                {{-- People --}}
                <p class="modal-section-label">
                    {{ $noun }} Members ({{ $people->count() - $souls }} member{{ $people->count() - $souls === 1 ? '' : 's' }}@if($souls) + {{ $souls }} new soul{{ $souls === 1 ? '' : 's' }}@endif)
                </p>

                @if($people->isEmpty())
                    <div class="text-muted">Nobody in this {{ $cfg['noun'] }} yet.</div>
                @else
                <div class="table-responsive">
                    <table class="table cell-table align-middle">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Person</th>
                                <th style="min-width:190px;">Role</th>
                                <th style="min-width:230px;">Move to</th>
                                <th class="text-end">Remove</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($people as $person)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>
                                    <strong>{{ $person->first_name }} {{ $person->last_name }}</strong>
                                    @if($person->member_type === 'new_soul')<span class="badge-pill badge-status-new ms-1" style="background:#fff4e5;color:#b45309;border-radius:20px;padding:1px 8px;font-size:.72rem;font-weight:700;">New soul</span>@endif
                                    <div class="text-muted" style="font-size:.78rem;">
                                        {{ $person->phone ?: '' }}
                                        @foreach($person->member_roles ?? [] as $r){{ $loop->first && $person->phone ? ' · ' : '' }}{{ ucwords($r->member_designation->name ?? '') }}{{ $loop->last ? '' : ', ' }}@endforeach
                                    </div>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route($prefix . '.members.role', [$group->id, $person->id]) }}">
                                        @csrf
                                        <select name="role" class="form-select form-select-sm" onchange="this.form.submit()" title="Change role">
                                            @foreach($cfg['roles'] as $value => $label)
                                                <option value="{{ $value }}" @selected(\App\Services\GroupMembers::roleLabel($kind, $person->pivot->role) === $label)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                                <td>
                                    @php $others = $siblings->where('id', '!=', $group->id); @endphp
                                    @if($others->isEmpty())
                                        <small class="text-muted">No other {{ $cfg['noun'] }} in this church</small>
                                    @else
                                        <form method="POST" action="{{ route($prefix . '.members.move', [$group->id, $person->id]) }}" class="d-flex gap-1"
                                              onsubmit="return confirm('Move {{ addslashes($person->first_name) }} to the chosen {{ $cfg['noun'] }}?')">
                                            @csrf
                                            <select name="to_id" class="form-select form-select-sm" required>
                                                <option value="">Choose {{ $cfg['noun'] }}...</option>
                                                @foreach($others as $o)<option value="{{ $o->id }}">{{ strtoupper($o->name) }}</option>@endforeach
                                            </select>
                                            <button class="btn btn-sm btn-outline-primary" title="Move"><i class="icofont icofont-exchange"></i></button>
                                        </form>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route($prefix . '.members.remove', [$group->id, $person->id]) }}"
                                          onsubmit="return confirm('Remove {{ addslashes($person->first_name) }} from this {{ $cfg['noun'] }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-light text-danger" title="Remove"><i class="icofont icofont-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if(count($cfg['single']) >= 2)
                <small class="text-muted">A {{ $cfg['noun'] }} has one {{ strtolower($cfg['roles'][$cfg['single'][0]]) }} and one {{ strtolower($cfg['roles'][$cfg['single'][1]]) }}: giving that role to someone makes the previous one a member.</small>
                @endif
                @endif
            </div>

            <div class="modal-footer">
                <button class="btn btn-light" type="button" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
