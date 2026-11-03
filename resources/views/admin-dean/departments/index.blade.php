@extends('layouts.portal')

@section('title', 'Departments | AIssessment Dean')
@section('header', 'Departments')
@section('record-search-toolbar', 'true')

@push('styles')
    <x-page-style path="css/pages/admin-dean/departments/index.css" />
@endpush

@section('content')
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="record-toolbar">
        @include('partials.record-search', ['inToolbar' => true])
        <button class="btn btn-psu record-toolbar-actions d-flex align-items-center gap-2" data-bs-target="#departmentModal" data-bs-toggle="modal" type="button">
            <span class="material-symbols-outlined fs-5">add</span>
            Department
        </button>
    </div>

    @if ($scopedCollege)
        <div class="alert alert-primary border-0 shadow-sm mb-4">
            New departments created here will automatically belong to <strong>{{ $scopedCollege->shortName() }}</strong>.
        </div>
    @endif

    <section class="directory-card shadow-sm">
        <div class="directory-header d-flex align-items-center justify-content-between px-4 py-3">
            <h3 class="h4 mb-0">Departments List</h3>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0 departments-table compact-data-table">
                <thead>
                    <tr>
                        <th>Department Name</th>
                        <th>College</th>
                        <th>Instructors</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($departments as $department)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <span class="icon-box"><span class="material-symbols-outlined">apartment</span></span>
                                    <span class="fw-bold" style="color: var(--psu-navy);">{{ $department->dept_name }}</span>
                                </div>
                            </td>
                            <td>{{ $department->college?->shortName() ?? 'Not assigned' }}</td>
                            <td>
                                {{ $department->instructor_profiles_count }}
                                {{ $department->instructor_profiles_count === 1 ? 'Instructor' : 'Instructors' }}
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm record-action-trigger" data-bs-target="#viewDepartmentModal{{ $department->department_id }}" data-bs-toggle="modal" type="button" aria-label="View {{ $department->dept_name }}">
                                    <span class="material-symbols-outlined fs-6">visibility</span>
                                    View
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="text-center py-5" colspan="4">
                                <div class="empty-icon mb-3"><span class="material-symbols-outlined fs-2">apartment</span></div>
                                <h4 class="h4" style="color: var(--psu-navy);">No departments yet</h4>
                                <button class="btn btn-psu d-inline-flex align-items-center gap-2" data-bs-target="#departmentModal" data-bs-toggle="modal" type="button">
                                    <span class="material-symbols-outlined fs-5">add</span>
                                    Department
                                </button>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-flex align-items-center justify-content-between px-4 py-3 border-top" style="background: #edf2ff;">
            <span class="small text-secondary">Showing {{ $departments->count() }} {{ $departments->count() === 1 ? 'entry' : 'entries' }}</span>
        </div>
    </section>

    @include('admin-dean.departments.create-department-form')
    @include('admin-dean.departments.view-edit-popups')
@endsection

@push('scripts')
    @if (request('action') === 'create-department')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('departmentModal');
                if (modal) {
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                }
            });
        </script>
    @endif
@endpush
