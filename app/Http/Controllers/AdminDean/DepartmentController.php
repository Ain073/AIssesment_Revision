<?php

namespace App\Http\Controllers\AdminDean;

use App\Support\RecordSearch;

use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DepartmentController extends BaseController
{
    public function index(): View
    {
        $user = $this->currentUser();
        $scopedCollege = $this->scopedCollege($user);
        $scopedCollegeId = $scopedCollege?->college_id;

        return view('admin-dean.departments.index', $this->sharedData('departments') + [
            'departments' => Department::with('college')
                ->tap(fn ($query) => RecordSearch::apply($query, ['dept_name']))
                ->when($scopedCollegeId, fn ($query) => $query->where('college_id', $scopedCollegeId), fn ($query) => $query->whereRaw('1 = 0'))
                ->withCount(['instructorProfiles', 'programs', 'subjects', 'designationDetails'])
                ->orderBy('dept_name')
                ->get(),
            'colleges' => $scopedCollege
                ? collect([$scopedCollege->loadCount('departments')])
                : collect(),
            'scopedCollege' => $scopedCollege,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $scopedCollege = $this->scopedCollege($this->currentUser());
        $scopedCollegeId = $scopedCollege?->college_id;

        abort_unless($scopedCollege, 403, 'Dean account needs an assigned college before creating departments.');

        $validated = $request->validate([
            'college_id' => ['nullable', 'integer', Rule::in([$scopedCollegeId])],
            'dept_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'dept_name')
                    ->where('college_id', $scopedCollegeId),
            ],
        ]);

        $validated['college_id'] = $scopedCollegeId;
        $department = Department::create($validated);

        Log::info('Department created by dean.', [
            'actor_id' => Auth::id(),
            'department_id' => $department->department_id,
            'department_name' => $department->dept_name,
            'college_id' => $department->college_id,
        ]);

        return redirect()
            ->route('admin-dean.departments')
            ->with('status', 'Department added successfully.');
    }

    public function update(Request $request, Department $department): JsonResponse|RedirectResponse
    {
        $scopedCollege = $this->scopedCollege($this->currentUser());

        abort_unless($scopedCollege, 403, 'Dean account needs an assigned college before editing departments.');
        abort_unless((int) $department->college_id === (int) $scopedCollege->college_id, 404);

        $validated = $request->validate([
            'dept_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'dept_name')
                    ->where('college_id', $scopedCollege->college_id)
                    ->ignore($department->getKey(), $department->getKeyName()),
            ],
        ]);

        $department->update($validated);

        Log::info('Department updated by dean.', [
            'actor_id' => Auth::id(),
            'department_id' => $department->department_id,
            'department_name' => $department->dept_name,
            'college_id' => $department->college_id,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Department updated successfully.']);
        }

        return redirect()
            ->route('admin-dean.departments')
            ->with('status', 'Department updated successfully.');
    }

    public function destroy(Request $request, Department $department): JsonResponse|RedirectResponse
    {
        $college = $this->scopedCollege($this->currentUser());
        abort_unless($college, 403, 'Dean account needs an assigned college before deleting departments.');

        DB::transaction(function () use ($department, $college): void {
            $ownedDepartment = Department::where('college_id', $college->college_id)
                ->whereKey($department->getKey())->lockForUpdate()->firstOrFail();

            if ($reason = $ownedDepartment->deletionBlockReason()) {
                throw ValidationException::withMessages(['department' => $reason]);
            }

            $ownedDepartment->delete();
        });

        Log::info('Department deleted by dean.', [
            'actor_id' => Auth::id(),
            'department_id' => $department->department_id,
            'department_name' => $department->dept_name,
            'college_id' => $department->college_id,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Department deleted successfully.']);
        }

        return redirect()->route('admin-dean.departments')->with('status', 'Department deleted successfully.');
    }
}
