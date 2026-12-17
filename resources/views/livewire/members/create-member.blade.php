<div>

    @if (session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form wire:submit.prevent="save">

        <p class="modal-section-label">Personal Details</p>
        <div class="row">
            <div class="col-md-4 mb-3">
                <label class="form-label">Title</label>
                <select class="form-select" wire:model.defer="title_id">
                    <option value="">-- None --</option>
                    @foreach($titles as $title)
                        <option value="{{ $title->id }}">{{ $title->name }}</option>
                    @endforeach
                </select>
                @error('title_id') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
            <div class="col-md-8 mb-3"></div>
            <div class="col-md-6 mb-3">
                <label class="form-label">First Name</label>
                <input type="text" class="form-control" wire:model.defer="first_name">
                @error('first_name') <small class="text-danger">{{ $message }}</small> @enderror
                @if($errors->has('first_name') && str_contains($errors->first('first_name'), 'already registered'))
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" id="differentPerson" wire:model.defer="different_person">
                        <label class="form-check-label" for="differentPerson" style="font-size:.85rem;">Different person &mdash; register anyway</label>
                    </div>
                @endif
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label">Last Name</label>
                <input type="text" class="form-control" wire:model.defer="last_name">
                @error('last_name') <small class="text-danger">{{ $message }}</small> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label">Phone</label>
                <input type="text" class="form-control" wire:model.defer="phone" placeholder="e.g. 0712345678">
                <small class="text-muted">Used to log in.</small>
                @error('phone') <small class="text-danger d-block">{{ $message }}</small> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label">Email <span class="text-muted">(optional)</span></label>
                <input type="email" class="form-control" wire:model.defer="email">
                @error('email') <small class="text-danger">{{ $message }}</small> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label">KingsChat Username <span class="text-muted">(optional)</span></label>
                <input type="text" class="form-control" wire:model.defer="kingschat_username" placeholder="e.g. johnmushi">
                @error('kingschat_username') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Date of birth <span class="text-muted">(optional, for birthday wishes)</span></label>
                <input type="date" class="form-control" wire:model.defer="date_of_birth" max="{{ now()->toDateString() }}">
                @error('date_of_birth') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>
        <small class="text-muted d-block mb-3">
            <i class="icofont icofont-lock"></i> The member's first password is <strong>{{ \App\Services\AccountLogin::defaultPassword() }}</strong>;
            they will be asked to choose their own the first time they log in.
        </small>

        <hr class="my-3">
        <p class="modal-section-label"><i class="icofont icofont-building-alt"></i> Church Assignment</p>
        <div class="row">
            <div class="col-md-12 mb-3">
                <label class="form-label">Church</label>
                <select class="form-control" wire:model.defer="church_id">
                    <option value="">-- Select Church --</option>
                    @foreach($churches as $church)
                        <option value="{{ $church->id }}">
                            {{ strtoupper($church->name) }}@if(optional($church->current_head)->member) ({{ $church->current_head->member->first_name }} {{ $church->current_head->member->last_name }}) @endif
                        </option>
                    @endforeach
                </select>
                <small class="text-muted">The church's current head/pastor is shown in brackets.</small>
                @error('church_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
            </div>
        </div>

        <hr class="my-3">
        <p class="modal-section-label"><i class="icofont icofont-badge"></i> Member Designation(s)</p>
        <div class="row">
            <div class="col-md-12 mb-2">
                <small class="text-muted d-block mb-2">A member can hold more than one designation — tick all that apply.</small>
                <div class="row">
                    @foreach($designations as $designation)
                        <div class="col-md-4 mb-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox"
                                       id="designation_{{ $designation->id }}"
                                       value="{{ $designation->id }}"
                                       wire:model="designation_ids">
                                <label class="form-check-label" for="designation_{{ $designation->id }}">
                                    {{ ucwords($designation->name) }}
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>
                @error('designation_ids') <small class="text-danger d-block">{{ $message }}</small> @enderror
            </div>
        </div>

        <button class="btn btn-primary mt-2">
            <i class="icofont icofont-plus-circle"></i> Save Member
        </button>

    </form>
</div>
