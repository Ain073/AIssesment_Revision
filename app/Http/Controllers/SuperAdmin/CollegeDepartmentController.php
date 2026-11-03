<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Support\RecordSearch;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Department;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CollegeDepartmentController extends Controller
{
    public function index(): View
    {
        return view('super-admin.colleges.index', [
            'collegeOptions' => College::orderBy('college_name')->get(),
            'colleges' => College::withCount(['departments', 'designationDetails'])
                ->tap(fn ($query) => RecordSearch::apply($query, ['college_name', 'college_acronym']))
                ->orderBy('college_name')
                ->get(),
            'departments' => Department::with('college')
                ->tap(fn ($query) => RecordSearch::apply($query, ['dept_name', 'college.college_name', 'college.college_acronym']))
                ->withCount(['instructorProfiles', 'programs', 'subjects', 'designationDetails'])
                ->orderBy('dept_name')
                ->get(),
        ]);
    }

    public function storeCollege(Request $request): RedirectResponse
    {
        $this->normalizeAcronym($request);

        $validated = $request->validate([
            'college_name' => ['required', 'string', 'max:255', 'unique:colleges,college_name'],
            'college_acronym' => ['nullable', 'string', 'max:50', 'unique:colleges,college_acronym'],
        ]);

        $college = College::create($validated);

        Log::info('College created by super admin.', [
            'actor_id' => Auth::id(),
            'college_id' => $college->college_id,
            'college_name' => $college->college_name,
        ]);

        AuditLogger::log('CREATE', 'Colleges', "Created college '{$college->college_name}'", $college);

        return redirect()
            ->route('super-admin.colleges')
            ->with('status', 'College added successfully.');
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'college_id' => ['required', 'exists:colleges,college_id'],
            'dept_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'dept_name')
                    ->where('college_id', $request->input('college_id')),
            ],
        ]);

        $department = Department::create($validated);

        Log::info('Department created by super admin.', [
            'actor_id' => Auth::id(),
            'department_id' => $department->department_id,
            'department_name' => $department->dept_name,
            'college_id' => $department->college_id,
        ]);

        AuditLogger::log('CREATE', 'Colleges', "Created department '{$department->dept_name}' in {$department->college?->college_name}", $department);

        return redirect()
            ->route('super-admin.colleges')
            ->with('status', 'Department added successfully.');
    }

    public function updateCollege(Request $request, College $college): RedirectResponse
    {
        $this->normalizeAcronym($request);

        $validated = $request->validate([
            'college_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('colleges', 'college_name')
                    ->ignore($college->getKey(), $college->getKeyName()),
            ],
            'college_acronym' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('colleges', 'college_acronym')
                    ->ignore($college->getKey(), $college->getKeyName()),
            ],
        ]);

        $college->update($validated);

        Log::info('College updated by super admin.', [
            'actor_id' => Auth::id(),
            'college_id' => $college->college_id,
            'college_name' => $college->college_name,
        ]);

        AuditLogger::log('UPDATE', 'Colleges', "Updated college '{$college->college_name}'", $college);

        return redirect()
            ->route('super-admin.colleges')
            ->with('status', 'College updated successfully.');
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        $validated = $request->validate([
            'college_id' => ['required', 'exists:colleges,college_id'],
            'dept_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'dept_name')
                    ->where('college_id', $request->input('college_id'))
                    ->ignore($department->getKey(), $department->getKeyName()),
            ],
        ]);

        $department->update($validated);

        Log::info('Department updated by super admin.', [
            'actor_id' => Auth::id(),
            'department_id' => $department->department_id,
            'department_name' => $department->dept_name,
            'college_id' => $department->college_id,
        ]);

        AuditLogger::log('UPDATE', 'Colleges', "Updated department '{$department->dept_name}'", $department);

        return redirect()
            ->route('super-admin.colleges')
            ->with('status', 'Department updated successfully.');
    }

    private function normalizeAcronym(Request $request): void
    {
        $acronym = $request->input('college_acronym');
        if (is_string($acronym)) {
            $request->merge(['college_acronym' => trim($acronym) !== '' ? mb_strtoupper(trim($acronym)) : null]);
        }
    }

    public function destroyCollege(Request $request, College $college): JsonResponse|RedirectResponse
    {
        $collegeName = $college->college_name;

        try {
            DB::transaction(function () use ($college): void {
                $lockedCollege = College::whereKey($college->getKey())->lockForUpdate()->firstOrFail();
                if ($reason = $lockedCollege->deletionBlockReason()) {
                    throw ValidationException::withMessages(['college' => $reason]);
                }
                $lockedCollege->delete();
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('College delete failed.', [
                'actor_id' => Auth::id(),
                'college_id' => $college->college_id,
                'error' => $exception->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json(['message' => "Unable to delete {$collegeName} right now. Please try again."], 422);
            }

            return redirect()
                ->route('super-admin.colleges')
                ->withErrors("Unable to delete {$collegeName} right now. Please try again.");
        }

        Log::info('College deleted by super admin.', [
            'actor_id' => Auth::id(),
            'college_id' => $college->college_id,
            'college_name' => $collegeName,
        ]);

        AuditLogger::log('DELETE', 'Colleges', "Deleted college '{$collegeName}'", $college);

        if ($request->expectsJson()) {
            return response()->json(['message' => "{$collegeName} deleted successfully."]);
        }

        return redirect()
            ->route('super-admin.colleges')
            ->with('status', "{$collegeName} deleted successfully.");
    }

    public function destroyDepartment(Request $request, Department $department): JsonResponse|RedirectResponse
    {
        $departmentName = $department->dept_name;

        try {
            DB::transaction(function () use ($department): void {
                $lockedDepartment = Department::whereKey($department->getKey())->lockForUpdate()->firstOrFail();
                if ($reason = $lockedDepartment->deletionBlockReason()) {
                    throw ValidationException::withMessages(['department' => $reason]);
                }
                $lockedDepartment->delete();
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('Department delete failed.', [
                'actor_id' => Auth::id(),
                'department_id' => $department->department_id,
                'error' => $exception->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json(['message' => "Unable to delete {$departmentName} right now. Please try again."], 422);
            }

            return redirect()
                ->route('super-admin.colleges')
                ->withErrors("Unable to delete {$departmentName} right now. Please try again.");
        }

        Log::info('Department deleted by super admin.', [
            'actor_id' => Auth::id(),
            'department_id' => $department->department_id,
            'department_name' => $departmentName,
        ]);

        AuditLogger::log('DELETE', 'Colleges', "Deleted department '{$departmentName}'", $department);

        if ($request->expectsJson()) {
            return response()->json(['message' => "{$departmentName} deleted successfully."]);
        }

        return redirect()
            ->route('super-admin.colleges')
            ->with('status', "{$departmentName} deleted successfully.");
    }
}
