{{-- Edit and delete popups for colleges and departments --}}
@foreach ($colleges as $college)
    @php($collegeDeleteBlockReason = $college->deletionBlockReason())
    <div class="modal fade" id="viewCollegeModal{{ $college->college_id }}" tabindex="-1" aria-labelledby="viewCollegeModalLabel{{ $college->college_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h3 class="modal-title h4 mb-1" id="viewCollegeModalLabel{{ $college->college_id }}">College Details</h3>
                        <p class="small text-white-50 mb-0">{{ $college->college_name }}</p>
                    </div>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold text-uppercase small">College Acronym</label>
                            <div class="form-control bg-light text-break">{{ $college->college_acronym ?? 'Not set' }}</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold text-uppercase small">College Name</label>
                            <div class="form-control bg-light text-break">{{ $college->college_name }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-uppercase small">Departments</label>
                            <div class="form-control bg-light">{{ $college->departments_count }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-uppercase small">Created</label>
                            <div class="form-control bg-light">{{ $college->created_at?->format('M d, Y') ?? 'Not recorded' }}</div>
                        </div>
                    </div>
                </div>
                @if ($collegeDeleteBlockReason)
                    <p class="small text-secondary px-4 pb-3 mb-0">{{ $collegeDeleteBlockReason }}</p>
                @endif
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Close</button>
                    <button class="btn btn-outline-psu px-4" data-bs-target="#editCollegeModal{{ $college->college_id }}" data-bs-toggle="modal" type="button">Edit</button>
                    <button class="btn btn-danger px-4" data-bs-target="#deleteCollegeModal{{ $college->college_id }}" data-bs-toggle="modal" type="button" @disabled($collegeDeleteBlockReason !== null)>Delete</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editCollegeModal{{ $college->college_id }}" tabindex="-1" aria-labelledby="editCollegeModalLabel{{ $college->college_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('super-admin.colleges.update', $college) }}" class="modal-content" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title h4" id="editCollegeModalLabel{{ $college->college_id }}">Edit College</h3>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-uppercase small" for="edit_college_acronym_{{ $college->college_id }}">College Acronym <span class="fw-normal text-secondary">(optional)</span></label>
                        <input class="form-control form-control-lg" id="edit_college_acronym_{{ $college->college_id }}" name="college_acronym" maxlength="50" placeholder="e.g. CHMBAC" type="text" value="{{ old('college_acronym', $college->college_acronym) }}">
                    </div>
                    <label class="form-label fw-bold text-uppercase small" for="edit_college_name_{{ $college->college_id }}">College Name</label>
                    <input class="form-control form-control-lg" id="edit_college_name_{{ $college->college_id }}" name="college_name" required type="text" value="{{ old('college_name', $college->college_name) }}">
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                    <button class="btn btn-psu px-4" type="submit">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="deleteCollegeModal{{ $college->college_id }}" tabindex="-1" aria-labelledby="deleteCollegeModalLabel{{ $college->college_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('super-admin.colleges.destroy', $college) }}" class="modal-content" method="POST" data-ajax-form data-reload-page-on-success="true" data-preserve-page-state="true">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h3 class="modal-title h4" id="deleteCollegeModalLabel{{ $college->college_id }}">Delete College</h3>
                </div>
                <div class="modal-body text-center p-4">
                    <div class="delete-warning-icon mb-3">
                        <span class="material-symbols-outlined fs-2">warning</span>
                    </div>
                    <h4 class="h5 fw-bold" style="color: var(--psu-navy);">Delete {{ $college->college_name }}?</h4>
                    <p class="text-secondary mb-0">
                        {{ $collegeDeleteBlockReason ?? 'This will permanently delete this unused college.' }}
                    </p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                    <button class="btn btn-danger px-4" type="submit" @disabled($collegeDeleteBlockReason !== null)>Delete College</button>
                </div>
            </form>
        </div>
    </div>
@endforeach

@foreach ($departments as $department)
    @php($departmentDeleteBlockReason = $department->deletionBlockReason())
    <div class="modal fade" id="viewDepartmentModal{{ $department->department_id }}" tabindex="-1" aria-labelledby="viewDepartmentModalLabel{{ $department->department_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h3 class="modal-title h4 mb-1" id="viewDepartmentModalLabel{{ $department->department_id }}">Department Details</h3>
                        <p class="small text-white-50 mb-0">{{ $department->dept_name }}</p>
                    </div>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold text-uppercase small">Department Name</label>
                            <div class="form-control bg-light">{{ $department->dept_name }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-uppercase small">College</label>
                            <div class="form-control bg-light">{{ $department->college?->displayName() ?? 'Not assigned' }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-uppercase small">Instructors</label>
                            <div class="form-control bg-light">{{ $department->instructor_profiles_count }}</div>
                        </div>
                    </div>
                </div>
                @if ($departmentDeleteBlockReason)
                    <p class="small text-secondary px-4 pb-3 mb-0">{{ $departmentDeleteBlockReason }}</p>
                @endif
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Close</button>
                    <button class="btn btn-outline-psu px-4" data-bs-target="#editDepartmentModal{{ $department->department_id }}" data-bs-toggle="modal" type="button">Edit</button>
                    <button class="btn btn-danger px-4" data-bs-target="#deleteDepartmentModal{{ $department->department_id }}" data-bs-toggle="modal" type="button" @disabled($departmentDeleteBlockReason !== null)>Delete</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editDepartmentModal{{ $department->department_id }}" tabindex="-1" aria-labelledby="editDepartmentModalLabel{{ $department->department_id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('super-admin.departments.update', $department) }}" class="modal-content" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title h4" id="editDepartmentModalLabel{{ $department->department_id }}">Edit Department</h3>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-uppercase small" for="edit_department_college_id_{{ $department->department_id }}">College</label>
                        <select class="form-select form-select-lg" id="edit_department_college_id_{{ $department->department_id }}" name="college_id" required>
                            @foreach ($collegeOptions as $college)
                                <option value="{{ $college->college_id }}" @selected(old('college_id', $department->college_id) == $college->college_id)>{{ $college->shortName() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-bold text-uppercase small" for="edit_dept_name_{{ $department->department_id }}">Department Name</label>
                        <input class="form-control form-control-lg" id="edit_dept_name_{{ $department->department_id }}" name="dept_name" required type="text" value="{{ old('dept_name', $department->dept_name) }}">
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
            <form action="{{ route('super-admin.departments.destroy', $department) }}" class="modal-content" method="POST" data-ajax-form data-reload-page-on-success="true" data-preserve-page-state="true">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h3 class="modal-title h4" id="deleteDepartmentModalLabel{{ $department->department_id }}">Delete Department</h3>
                </div>
                <div class="modal-body text-center p-4">
                    <div class="delete-warning-icon mb-3">
                        <span class="material-symbols-outlined fs-2">warning</span>
                    </div>
                    <h4 class="h5 fw-bold" style="color: var(--psu-navy);">Delete {{ $department->dept_name }}?</h4>
                    <p class="text-secondary mb-0">
                        {{ $departmentDeleteBlockReason ?? 'This will permanently delete this unused department.' }}
                    </p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                    <button class="btn btn-danger px-4" type="submit" @disabled($departmentDeleteBlockReason !== null)>Delete Department</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
