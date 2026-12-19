{{-- Delete a program. Buttons: <button data-delete-program="{id}">. Loads what
     would be erased; if anything was recorded the user must type the name. --}}
<div class="modal fade" id="deleteProgramModal" tabindex="-1" aria-hidden="true">
<div class="modal-dialog">
<form class="modal-content" method="POST" id="deleteProgramForm">
    @csrf
    <div class="modal-header bg-danger text-white">
        <h5 class="modal-title"><i class="icofont icofont-warning"></i> Delete program</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body">
        <div id="dpLoading" class="text-center py-3">Checking what this program has...</div>
        <div id="dpBody" style="display:none">
            <p class="mb-2">You are about to delete <strong id="dpName"></strong>.</p>
            <div id="dpEmpty" class="alert alert-light border mb-0">Nothing was recorded under this program yet. It can be deleted safely.</div>
            <div id="dpData" style="display:none">
                <div class="alert alert-danger">
                    <strong>Warning: this program already has records.</strong> Deleting it will permanently erase:
                    <ul class="mb-1 mt-2" id="dpList"></ul>
                    <div class="small">The people themselves are kept (members and new souls stay in the system), but this program's history cannot be brought back.
                    If you only want to stop it, change its status to <em>Cancelled</em> or <em>Completed</em> instead.</div>
                </div>
                <label class="form-label">Type the program name <strong id="dpName2"></strong> to confirm</label>
                <input type="text" name="confirm_name" id="dpConfirm" class="form-control" autocomplete="off">
            </div>
            <div id="dpDenied" class="alert alert-warning mb-0 mt-2" style="display:none"></div>
        </div>
        <div id="dpError" class="alert alert-warning mb-0" style="display:none"></div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep it</button>
        <button type="submit" class="btn btn-danger" id="dpSubmit" disabled><i class="icofont icofont-trash"></i> Delete program</button>
    </div>
</form>
</div>
</div>

<script>
(function () {
    const modalEl = document.getElementById('deleteProgramModal');
    if (!modalEl || modalEl.dataset.ready) return;
    modalEl.dataset.ready = 1;
    const $ = id => document.getElementById(id);
    const norm = s => (s || '').trim().replace(/\s+/g, ' ').toLowerCase();
    let info = null;
    const fmt = n => Number(n).toLocaleString();

    function refresh() {
        const ok = info && info.can_delete && (!info.has_data || norm($('dpConfirm').value) === norm(info.name));
        $('dpSubmit').disabled = !ok;
    }
    $('dpConfirm').addEventListener('input', refresh);

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-delete-program]');
        if (!btn) return;
        e.preventDefault();
        const id = btn.dataset.deleteProgram;
        info = null;
        $('deleteProgramForm').action = '{{ route('programs.destroy', '__ID__') }}'.replace('__ID__', id);
        $('dpLoading').style.display = ''; $('dpBody').style.display = 'none'; $('dpError').style.display = 'none';
        $('dpConfirm').value = ''; refresh();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        fetch('{{ route('programs.delete-info', '__ID__') }}'.replace('__ID__', id), {headers: {'Accept': 'application/json'}})
            .then(r => r.ok ? r.json() : r.json().catch(() => ({})).then(j => Promise.reject(j.message || 'Could not check this program.')))
            .then(d => {
                info = d;
                $('dpName').textContent = d.name; $('dpName2').textContent = '"' + d.name + '"';
                const c = d.counts, items = [];
                if (c.registrations) items.push(fmt(c.registrations) + ' registration(s)');
                if (c.attendance) items.push(fmt(c.attendance) + ' attendance record(s) of ' + fmt(c.people_attended) + ' people' + (c.days ? ' over ' + fmt(c.days) + ' day(s)' : ''));
                if (c.payments) items.push(fmt(c.payments) + ' payment(s)' + (c.paid_total ? ' (' + fmt(c.paid_total) + ' ' + (d.currency || '') + ' confirmed)' : ''));
                if (c.new_souls_first_visit) items.push('the link to this program for ' + fmt(c.new_souls_first_visit) + ' new soul(s) who first came through it');
                if (c.sms_templates) items.push(fmt(c.sms_templates) + ' SMS template(s)');
                if (d.recurring) items.push('<strong>this is a recurring service/program: all its past services go too</strong>');
                $('dpList').innerHTML = items.map(t => '<li>' + t + '</li>').join('');
                $('dpEmpty').style.display = d.has_data ? 'none' : '';
                $('dpData').style.display = d.has_data ? '' : 'none';
                $('dpDenied').style.display = d.can_delete ? 'none' : '';
                $('dpDenied').textContent = d.can_delete ? '' : 'You cannot delete this program: it is held in a church that is not one of yours (programs for all churches can be deleted by the super admin only).';
                $('dpLoading').style.display = 'none'; $('dpBody').style.display = '';
                refresh();
                if (d.has_data) setTimeout(() => $('dpConfirm').focus(), 300);
            })
            .catch(msg => {
                $('dpLoading').style.display = 'none';
                $('dpError').textContent = typeof msg === 'string' ? msg : 'Could not check this program.';
                $('dpError').style.display = '';
            });
    });
})();
</script>
