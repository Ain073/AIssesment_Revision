<?php

namespace App\Http\Controllers\AdminDean;

use App\Models\Department;
use App\Models\Program;
use App\Models\User;
use App\Services\UserAccountService;
use App\Services\UserAccountAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends BaseController
{
    public function checkAvailability(Request $request, UserAccountAvailability $availability, ?User $user = null): JsonResponse
    {
        $college = $this->scopedCollege($this->currentUser());
        abort_unless($college, 403, 'Dean account needs an assigned college before managing users.');

        return $availability->check($request, $user ? $this->scopedUser($user, $college->college_id) : null);
    }

    public function store(Request $request, UserAccountService $accounts): JsonResponse|RedirectResponse
    {
        $user = $this->currentUser();
        $scopedCollege = $this->scopedCollege($user);

        abort_unless($scopedCollege, 403, 'Dean account needs an assigned college before creating users.');

        $departmentIds = Department::query()
            ->where('college_id', $scopedCollege->college_id)
            ->pluck('department_id')
            ->all();
        $programIds = Program::query()
            ->whereHas('department', fn ($query) => $query->where('college_id', $scopedCollege->college_id))
            ->pluck('program_id')
            ->all();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'base_role' => ['required', Rule::in(UserAccountService::BASE_ROLES)],
            'department_id' => [
                Rule::requiredIf(fn () => $request->input('base_role') === 'instructor'),
                'nullable',
                'integer',
                Rule::in($departmentIds),
            ],
            'employee_number' => [
                Rule::requiredIf(fn () => $request->input('base_role') === 'instructor'),
                'nullable',
                'string',
                'max:255',
                UserAccountService::identifierPasswordDigitsRule(),
                'unique:instructor_profiles,employee_number',
            ],
            'program_id' => [
                Rule::requiredIf(fn () => $request->input('base_role') === 'student'),
                'nullable',
                'integer',
                Rule::in($programIds),
            ],
            'student_number' => [
                Rule::requiredIf(fn () => $request->input('base_role') === 'student'),
                'nullable',
                'string',
                'max:255',
                UserAccountService::identifierPasswordDigitsRule(),
                'unique:student_profiles,student_number',
            ],
            'designation' => ['nullable', Rule::in(['instructor', 'department_chair'])],
            'authorizations' => ['nullable', 'array'],
            'authorizations.*' => [Rule::in(['department_chair'])],
        ]);

        $selectedAuthorizations = ($validated['designation'] ?? 'instructor') === 'department_chair'
            ? ['department_chair']
            : ($validated['authorizations'] ?? []);

        $managedRoles = collect($selectedAuthorizations)
            ->intersect(['department_chair'])
            ->unique()
            ->values();

        if ($managedRoles->isNotEmpty() && $validated['base_role'] !== 'instructor') {
            throw ValidationException::withMessages([
                'authorizations' => 'Only teacher accounts can receive a designation.',
            ]);
        }

        if ($managedRoles->contains('department_chair') && $this->departmentHasChair((int) $validated['department_id'])) {
            throw ValidationException::withMessages([
                'authorizations' => 'This department already has a Department Chair. Remove the current designation first.',
            ]);
        }

        $initialPassword = $accounts->initialPasswordFor($validated);
        $validated['password'] = $initialPassword;

        $createdUser = DB::transaction(function () use ($validated, $user, $scopedCollege, $accounts, $managedRoles) {
            $createdUser = $accounts->createAccount($validated, $managedRoles->all());

            Log::info('User account created by admin/dean.', [
                'actor_id' => $user->id,
                'user_id' => $createdUser->id,
                'base_role' => $validated['base_role'],
                'authorizations' => $managedRoles->all(),
                'college_id' => $scopedCollege->college_id,
                'department_id' => $validated['department_id'] ?? null,
                'program_id' => $validated['program_id'] ?? null,
            ]);

            return $createdUser;
        });

        $accounts->sendAccountCreatedNotification($createdUser);
        $response = $request->expectsJson()
            ? response()->json([
                'message' => 'User account created successfully.',
                'warning' => null,
            ], 201)
            : redirect()->back();

        DB::afterCommit(function () use ($accounts, $createdUser, $initialPassword, $response): void {
            if ($response instanceof RedirectResponse) {
                $response->with('status', 'User account created successfully.');
            }
            if ($accounts->sendInitialPasswordEmail($createdUser, $initialPassword)) {
                return;
            }
            $warning = 'Account was created, but the initial password email was not delivered.';
            if ($response instanceof JsonResponse) {
                $response->setData([...$response->getData(true), 'warning' => $warning]);
            } else {
                $response->with('mail_warning', $warning);
            }
        });

        return $response;
    }

    public function update(Request $request, User $user, UserAccountService $accounts): JsonResponse|RedirectResponse
    {
        $actor = $this->currentUser();
        $scopedCollege = $this->scopedCollege($actor);

        abort_unless($scopedCollege, 403, 'Dean account needs an assigned college before updating users.');

        $targetUser = $this->scopedUser($user, $scopedCollege->college_id);
        $targetBaseRole = $this->baseRoleFor($targetUser);

        abort_unless($targetBaseRole, 403, 'Only teacher and student accounts can be updated here.');

        $departmentIds = Department::query()
            ->where('college_id', $scopedCollege->college_id)
            ->pluck('department_id')
            ->all();
        $programIds = Program::query()
            ->whereHas('department', fn ($query) => $query->where('college_id', $scopedCollege->college_id))
            ->pluck('program_id')
            ->all();

        $employeeNumberRule = Rule::unique('instructor_profiles', 'employee_number');
        if ($targetUser->instructorProfile) {
            $employeeNumberRule->ignore($targetUser->instructorProfile->instructor_profile_id, 'instructor_profile_id');
        }

        $studentNumberRule = Rule::unique('student_profiles', 'student_number');
        if ($targetUser->studentProfile) {
            $studentNumberRule->ignore($targetUser->studentProfile->student_profile_id, 'student_profile_id');
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($targetUser->id)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'base_role' => ['required', Rule::in([$targetBaseRole])],
            'department_id' => [
                Rule::requiredIf($targetBaseRole === 'instructor'),
                'nullable',
                'integer',
                Rule::in($departmentIds),
            ],
            'employee_number' => [
                Rule::requiredIf($targetBaseRole === 'instructor'),
                'nullable',
                'string',
                'max:255',
                $employeeNumberRule,
            ],
            'program_id' => [
                Rule::requiredIf($targetBaseRole === 'student'),
                'nullable',
                'integer',
                Rule::in($programIds),
            ],
            'student_number' => [
                Rule::requiredIf($targetBaseRole === 'student'),
                'nullable',
                'string',
                'max:255',
                $studentNumberRule,
            ],
        ]);

        $managedRoles = $targetUser->roles
            ->pluck('role_name')
            ->intersect(UserAccountService::MANAGED_ROLES)
            ->values()
            ->all();

        if (
            in_array('department_chair', $managedRoles, true)
            && $this->departmentHasChair((int) $validated['department_id'], $targetUser->id)
        ) {
            throw ValidationException::withMessages([
                'authorizations' => 'This department already has a Department Chair. Remove the current designation first.',
            ]);
        }

        DB::transaction(function () use ($targetUser, $validated, $actor, $scopedCollege, $accounts, $managedRoles) {
            $accounts->updateAccount($targetUser, $validated, $managedRoles);

            Log::info('User account updated by admin/dean.', [
                'actor_id' => $actor->id,
                'user_id' => $targetUser->id,
                'base_role' => $validated['base_role'],
                'college_id' => $scopedCollege->college_id,
            ]);
        });

        if ($request->expectsJson()) {
            return response()->json(['message' => 'User account updated successfully.']);
        }

        return redirect()
            ->back()
            ->with('status', 'User account updated successfully.');
    }

    public function destroy(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $actor = $this->currentUser();
        $scopedCollege = $this->scopedCollege($actor);

        abort_unless($scopedCollege, 403, 'Dean account needs an assigned college before deleting users.');

        DB::transaction(function () use ($user, $actor, $scopedCollege) {
            $targetUser = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $targetUser = $this->scopedUser($targetUser, $scopedCollege->college_id);
            if ($reason = $targetUser->deletionBlockReason($actor->id)) {
                throw ValidationException::withMessages(['user' => $reason]);
            }

            Log::info('User account deleted by admin/dean.', [
                'actor_id' => $actor->id,
                'user_id' => $targetUser->id,
                'college_id' => $scopedCollege->college_id,
            ]);

            $targetUser->delete();
        });

        if ($request->expectsJson()) {
            return response()->json(['message' => 'User account deleted successfully.']);
        }

        return redirect()
            ->back()
            ->with('status', 'User account deleted successfully.');
    }

    private function scopedUser(User $user, int $collegeId): User
    {
        $user->loadMissing(['roles', 'instructorProfile.department', 'studentProfile.program.department']);

        $isCollegeInstructor = $user->hasRole('instructor')
            && (int) $user->instructorProfile?->department?->college_id === $collegeId;
        $isCollegeStudent = $user->hasRole('student')
            && (int) $user->studentProfile?->program?->department?->college_id === $collegeId;

        abort_unless($isCollegeInstructor || $isCollegeStudent, 403);

        return $user;
    }

    private function baseRoleFor(User $user): ?string
    {
        if ($user->hasRole('instructor')) {
            return 'instructor';
        }

        if ($user->hasRole('student')) {
            return 'student';
        }

        return null;
    }

    private function departmentHasChair(int $departmentId, ?int $exceptUserId = null): bool
    {
        return User::query()
            ->when($exceptUserId, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->whereHas('roles', fn ($query) => $query->where('role_name', 'department_chair'))
            ->whereHas('instructorProfile', fn ($query) => $query->where('department_id', $departmentId))
            ->exists();
    }
}
