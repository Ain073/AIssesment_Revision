@foreach ($departments as $department)
    @php($deleteBlockReason = $department->deletionBlockReason())
    <div class="modal fade" id="viewDepartmentModal{{ $department->department_id }}" tabindex="-1" aria-labelledby="viewDepartmentModalLabel{{ $department->department_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title h4" id="viewDepartmentModalLabel{{ $department->department_id }}">Department Details</h3>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold text-uppercase small">Department Name</label>
                            <div class="form-control bg-light text-break">{{ $department->dept_name }}</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold text-uppercase small">College</label>
                            <div class="form-control bg-light text-break">{{ $department->college?->displayName() ?? 'Not assigned' }}</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold text-uppercase small">Instructors</label>
                            <div class="form-control bg-light">{{ $department->instructor_profiles_count }}</div>
                        </div>
                    </div>
                    @if ($deleteBlockReason)
                        <p class="small text-secondary mt-3 mb-0">{{ $deleteBlockReason }}</p>
                    @endif
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Close</button>
                    <button class="btn btn-outline-psu px-4" data-bs-target="#editDepartmentModal{{ $department->department_id }}" data-bs-toggle="modal" type="button">Edit</button>
                    <button class="btn btn-danger px-4" data-bs-target="#deleteDepartmentModal{{ $department->department_id }}" data-bs-toggle="modal" type="button" @disabled($deleteBlockReason !== null)>Delete</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editDepartmentModal{{ $department->department_id }}" tabindex="-1" aria-labelledby="editDepartmentModalLabel{{ $department->department_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('admin-dean.departments.update', $department) }}" class="modal-content" method="POST" data-ajax-form data-reload-page-on-success="true" data-preserve-page-state="true">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title h4" id="editDepartmentModalLabel{{ $department->department_id }}">Edit Department</h3>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-uppercase small" for="edit_department_college_{{ $department->department_id }}">College</label>
                        <input class="form-control form-control-lg" id="edit_department_college_{{ $department->department_id }}" type="text" value="{{ $department->college?->shortName() }}" readonly>
                    </div>
                    <div>
                        <label class="form-label fw-bold text-uppercase small" for="edit_dept_name_{{ $department->department_id }}">Department Name</label>
                        <input class="form-control form-control-lg" id="edit_dept_name_{{ $department->department_id }}" name="dept_name" maxlength="255" required type="text" value="{{ $department->dept_name }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                    <button class="btn btn-psu px-4" type="submit">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
    <div class="modal fade" id="deleteDepartmentModal{{ $department->department_id }}" tabindex="-1" aria-labelledby="deleteDepartmentModalLabel{{ $department->department_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('admin-dean.departments.destroy', $department) }}" class="modal-content" method="POST" data-ajax-form data-reload-page-on-success="true" data-preserve-page-state="true">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h3 class="modal-title h4" id="deleteDepartmentModalLabel{{ $department->department_id }}">Delete Department</h3>
                </div>
                <div class="modal-body p-4">
                    <p>Delete <strong>{{ $department->dept_name }}</strong>?</p>
                    <p class="text-secondary mb-0">{{ $deleteBlockReason ?? 'This will permanently delete this unused department.' }}</p>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                    <button class="btn btn-danger px-4" type="submit" @disabled($deleteBlockReason !== null)>Delete Department</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
