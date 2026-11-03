{{-- View, edit, and delete user popups --}}
@foreach ($users as $user)
    @php
        $isInstructorAccount = $user->hasRole('instructor');
        $deleteBlockReason = $user->deletionBlockReason((int) auth()->id());
        $isStudentAccount = $user->hasRole('student');
    @endphp

    <div class="modal fade" id="viewUserModal{{ $user->id }}" tabindex="-1" aria-labelledby="viewUserModalLabel{{ $user->id }}" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header p-3 p-md-4">
                    <div>
                        <h3 class="modal-title h4 mb-1" id="viewUserModalLabel{{ $user->id }}">User Details</h3>
                        <p class="small text-white-50 mb-0 text-break">{{ $user->displayName() }}</p>
                    </div>
                </div>
                <div class="modal-body p-3 p-md-4">
                    <div class="row g-3 g-md-4">
                        <div class="col-12">
                            <label class="form-label fw-bold text-uppercase small">Full Name</label>
                            <div class="form-control bg-light text-break">{{ $user->displayName() }}</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-bold text-uppercase small">Email</label>
                            <div class="form-control bg-light text-break">{{ $user->email }}</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-uppercase small">Status</label>
                            <div class="form-control bg-light text-break">{{ ucfirst($user->status) }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-uppercase small">Account Type</label>
                            <div class="form-control bg-light text-break">
                                @if ($user->hasRole('super_admin'))
                                    Admin
                                @elseif ($user->hasRole('instructor'))
                                    Teacher
                                @elseif ($user->hasRole('student'))
                                    Student
                                @else
                                    Unassigned
                                @endif
                            </div>
                        </div>
                        @if (! $isStudentAccount)
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-uppercase small">Designation</label>
                                <div class="form-control bg-light text-break">
                                    @php
                                        $elevatedAccess = collect([
                                            $user->hasRole('admin_dean') ? 'Dean' : null,
                                            $user->hasRole('department_chair') ? 'Department Chair' : null,
                                        ])->filter()->implode(', ');
                                    @endphp
                                    {{ $elevatedAccess !== '' ? $elevatedAccess : 'None' }}
                                </div>
                            </div>
                        @endif
                        @if ($isInstructorAccount)
                            <div class="col-md-8">
                                <label class="form-label fw-bold text-uppercase small">Department</label>
                                <div class="form-control bg-light text-break">
                                    {{ $user->instructorProfile?->department?->dept_name ?? 'Not assigned' }}
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase small">Employee Number</label>
                                <div class="form-control bg-light text-break">
                                    {{ $user->instructorProfile?->employee_number ?? 'Not assigned' }}
                                </div>
                            </div>
                        @endif
                        @if ($isStudentAccount)
                            <div class="col-md-8">
                                <label class="form-label fw-bold text-uppercase small">Program</label>
                                <div class="form-control bg-light text-break">
                                    {{ $user->studentProfile?->program?->program_name ?? 'Not assigned' }}
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase small">Student Number</label>
                                <div class="form-control bg-light text-break">
                                    {{ $user->studentProfile?->student_number ?? 'Not assigned' }}
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
                @if ($deleteBlockReason && ! $user->hasRole('super_admin'))
                    <p class="small text-secondary px-3 px-md-4 pb-3 mb-0">{{ $deleteBlockReason }}</p>
                @endif
                <div class="modal-footer px-3 px-md-4 py-3">
                    <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Close</button>
                    @if (! $user->hasRole('super_admin'))
                        @if ($user->hasRole('admin_dean'))
                            <button class="btn btn-warning px-4" data-bs-target="#removeUserDeanDesignationModal{{ $user->id }}" data-bs-toggle="modal" type="button">Remove Designation</button>
                        @endif
                        <button class="btn btn-outline-psu px-4" data-bs-target="#editUserModal{{ $user->id }}" data-bs-toggle="modal" type="button">Edit</button>
                        <button class="btn btn-danger px-4" data-bs-target="#deleteUserModal{{ $user->id }}" data-bs-toggle="modal" type="button" @disabled($deleteBlockReason !== null)>Delete</button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if (! $user->hasRole('super_admin'))
        @if ($user->hasRole('admin_dean'))
            <div class="modal fade" id="removeUserDeanDesignationModal{{ $user->id }}" tabindex="-1" aria-labelledby="removeUserDeanDesignationModalLabel{{ $user->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form action="{{ route('super-admin.roles.revoke') }}" class="modal-content" method="POST">
                        @csrf
                        @method('DELETE')
                        <input name="user_id" type="hidden" value="{{ $user->id }}">
                        <input name="role_name" type="hidden" value="admin_dean">
                        <div class="modal-header">
                            <h3 class="modal-title h4" id="removeUserDeanDesignationModalLabel{{ $user->id }}">Remove Designation</h3>
                        </div>
                        <div class="modal-body">
                            <p class="mb-2">Remove Dean designation from this teacher?</p>
                            <div class="border rounded p-3" style="background: #eff4ff;">
                                <p class="fw-bold mb-1" style="color: var(--psu-navy);">{{ $user->displayName() }}</p>
                                <p class="small text-secondary mb-0">{{ $user->email }}</p>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                            <button class="btn btn-danger px-4" type="submit">Confirm Remove</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @php
            $isEditTarget = old('form_mode') === 'edit' && (int) old('user_id') === $user->id;
            $userBaseRole = $user->hasRole('instructor') ? 'instructor' : 'student';
            $editBaseRole = $isEditTarget ? old('base_role') : $userBaseRole;
            $editStatus = $isEditTarget ? old('status') : $user->status;
            $editDepartmentId = $isEditTarget ? old('department_id') : $user->instructorProfile?->department_id;
            $editProgramId = $isEditTarget ? old('program_id') : $user->studentProfile?->program_id;
            $editingTeacher = $editBaseRole === 'instructor';
            $editingStudent = $editBaseRole === 'student';
            $selectedAuthorizations = collect($isEditTarget ? old('authorizations', []) : [
                $user->hasRole('admin_dean') ? 'admin_dean' : null,
            ])->filter()->values();
        @endphp

        <div class="modal fade" id="editUserModal{{ $user->id }}" tabindex="-1" aria-labelledby="editUserModalLabel{{ $user->id }}" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <form action="{{ route('super-admin.users.update', $user) }}" class="modal-content" method="POST" data-ajax-form data-reload-page-on-success="true" data-preserve-page-state="true" data-user-availability-url="{{ route('super-admin.users.availability.edit', $user) }}">
                    @csrf
                    @method('PUT')
                    <input name="form_mode" type="hidden" value="edit">
                    <input name="user_id" type="hidden" value="{{ $user->id }}">
                    <div class="modal-header">
                        <h3 class="modal-title h4" id="editUserModalLabel{{ $user->id }}">Edit User Account</h3>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase small" for="edit_first_name_{{ $user->id }}">First Name</label>
                                <input class="form-control" id="edit_first_name_{{ $user->id }}" name="first_name" required type="text" value="{{ $isEditTarget ? old('first_name') : $user->first_name }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase small" for="edit_middle_name_{{ $user->id }}">Middle Name</label>
                                <input class="form-control" id="edit_middle_name_{{ $user->id }}" name="middle_name" type="text" value="{{ $isEditTarget ? old('middle_name') : $user->middle_name }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase small" for="edit_last_name_{{ $user->id }}">Last Name</label>
                                <input class="form-control" id="edit_last_name_{{ $user->id }}" name="last_name" required type="text" value="{{ $isEditTarget ? old('last_name') : $user->last_name }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-uppercase small" for="edit_email_{{ $user->id }}">Email</label>
                                <input class="form-control" id="edit_email_{{ $user->id }}" name="email" required type="email" value="{{ $isEditTarget ? old('email') : $user->email }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold text-uppercase small" for="edit_base_role_{{ $user->id }}">Account Type</label>
                                <select class="form-select" id="edit_base_role_{{ $user->id }}" name="base_role" required>
                                    <option value="instructor" @selected($editBaseRole === 'instructor')>Teacher</option>
                                    <option value="student" @selected($editBaseRole === 'student')>Student</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold text-uppercase small" for="edit_status_{{ $user->id }}">Status</label>
                                <select class="form-select" id="edit_status_{{ $user->id }}" name="status" required>
                                    <option value="active" @selected($editStatus === 'active')>Active</option>
                                    <option value="inactive" @selected($editStatus === 'inactive')>Inactive</option>
                                </select>
                            </div>
                            <div class="col-md-6 profile-section teacher-profile-section" id="edit_teacher_department_section_{{ $user->id }}" @if (! $editingTeacher) hidden @endif>
                                <label class="form-label fw-bold text-uppercase small" for="edit_department_id_{{ $user->id }}">Department</label>
                                <select class="form-select department-select" id="edit_department_id_{{ $user->id }}" name="department_id" @if (! $editingTeacher) disabled @endif @if ($editingTeacher) required @endif>
                                    <option value="">Select department</option>
                                    @forelse ($departments as $department)
                                        <option value="{{ $department->department_id }}" @selected((string) $editDepartmentId === (string) $department->department_id)>
                                            {{ $department->dept_name }} - {{ $department->college?->shortName() }}
                                        </option>
                                    @empty
                                        <option value="">No departments available yet</option>
                                    @endforelse
                                </select>
                            </div>
                            <div class="col-md-6 profile-section teacher-profile-section" id="edit_teacher_employee_section_{{ $user->id }}" @if (! $editingTeacher) hidden @endif>
                                <label class="form-label fw-bold text-uppercase small" for="edit_employee_number_{{ $user->id }}">Employee Number</label>
                                <input class="form-control teacher-profile-field" id="edit_employee_number_{{ $user->id }}" name="employee_number" type="text" value="{{ $isEditTarget ? old('employee_number') : $user->instructorProfile?->employee_number }}" @if (! $editingTeacher) disabled @endif @if ($editingTeacher) required @endif>
                            </div>
                            <div class="col-md-6 profile-section student-profile-section" id="edit_student_program_section_{{ $user->id }}" @if (! $editingStudent) hidden @endif>
                                <label class="form-label fw-bold text-uppercase small" for="edit_program_id_{{ $user->id }}">Program</label>
                                <select class="form-select student-profile-field" id="edit_program_id_{{ $user->id }}" name="program_id" @if (! $editingStudent) disabled @endif @if ($editingStudent) required @endif>
                                    <option value="">Select program</option>
                                    @forelse ($programs as $program)
                                        <option value="{{ $program->program_id }}" @selected((string) $editProgramId === (string) $program->program_id)>
                                            {{ $program->program_name }} - {{ $program->department?->dept_name }} - {{ $program->department?->college?->shortName() }}
                                        </option>
                                    @empty
                                        <option value="">No programs available yet</option>
                                    @endforelse
                                </select>
                            </div>
                            <div class="col-md-6 profile-section student-profile-section" id="edit_student_number_section_{{ $user->id }}" @if (! $editingStudent) hidden @endif>
                                <label class="form-label fw-bold text-uppercase small" for="edit_student_number_{{ $user->id }}">Student Number</label>
                                <input class="form-control student-profile-field" id="edit_student_number_{{ $user->id }}" name="student_number" type="text" value="{{ $isEditTarget ? old('student_number') : $user->studentProfile?->student_number }}" @if (! $editingStudent) disabled @endif @if ($editingStudent) required @endif>
                            </div>
                            <div class="col-12 profile-section teacher-profile-section" id="edit_authorization_section_{{ $user->id }}" @if (! $editingTeacher) hidden @endif>
                                <div class="border rounded p-3" style="background: #eff4ff;">
                                    <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                                        <div>
                                            <p class="small fw-bold text-uppercase text-secondary mb-1">Designation</p>
                                        </div>
                                        <span class="badge text-bg-light border">Teachers only</span>
                                    </div>
                                    <div class="d-grid gap-3">
                                        <label class="border rounded p-3 d-flex align-items-start gap-3 bg-white">
                                            <input class="form-check-input mt-1 authorization-checkbox" data-teacher-target="edit_base_role_{{ $user->id }}" name="authorizations[]" type="checkbox" value="admin_dean" @checked($selectedAuthorizations->contains('admin_dean')) @if (! $editingTeacher) disabled @endif>
                                            <span>
                                                <span class="fw-bold d-block" style="color: var(--psu-navy);">Dean</span>
                                            </span>
                                        </label>
                                        @if ($user->hasRole('department_chair'))
                                            <div class="small text-secondary">Department Chair designation is managed by the Dean.</div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                        <button class="btn btn-psu px-4" type="submit">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="deleteUserModal{{ $user->id }}" tabindex="-1" aria-labelledby="deleteUserModalLabel{{ $user->id }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form action="{{ route('super-admin.users.destroy', $user) }}" class="modal-content" method="POST" data-ajax-form data-reload-page-on-success="true" data-preserve-page-state="true">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header">
                        <h3 class="modal-title h4" id="deleteUserModalLabel{{ $user->id }}">Delete User</h3>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">You are about to delete this account:</p>
                        <div class="border rounded p-3" style="background: #eff4ff;">
                            <p class="fw-bold mb-1" style="color: var(--psu-navy);">{{ $user->displayName() }}</p>
                            <p class="small text-secondary mb-0">{{ $user->email }}</p>
                        </div>
                        <p class="text-danger small mt-3 mb-0">{{ $deleteBlockReason ?? 'This will permanently delete this unused account from the system.' }}</p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary px-4" data-bs-dismiss="modal" type="button">Cancel</button>
                        <button class="btn btn-danger px-4" type="submit" @disabled($deleteBlockReason !== null)>Confirm Delete</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endforeach
