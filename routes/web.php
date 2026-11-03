<?php

use App\Http\Controllers\AdminDean\DashboardController as AdminDeanDashboardController;
use App\Http\Controllers\AdminDean\DepartmentController as AdminDeanDepartmentController;
use App\Http\Controllers\AdminDean\DesignationController as AdminDeanDesignationController;
use App\Http\Controllers\AdminDean\TeacherController as AdminDeanTeacherController;
use App\Http\Controllers\AdminDean\UserController as AdminDeanUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\PasswordSetupController;
use App\Http\Controllers\DepartmentChair\DashboardController as DepartmentChairDashboardController;
use App\Http\Controllers\DepartmentChair\ProgramController as DepartmentChairProgramController;
use App\Http\Controllers\DepartmentChair\ReportController as DepartmentChairReportController;
use App\Http\Controllers\DepartmentChair\StudentController as DepartmentChairStudentController;
use App\Http\Controllers\DepartmentChair\SubjectController as DepartmentChairSubjectController;
use App\Http\Controllers\DepartmentChair\TeacherController as DepartmentChairTeacherController;
use App\Http\Controllers\DepartmentChair\UserController as DepartmentChairUserController;
use App\Http\Controllers\Instructor\AcceptedAnswerController as InstructorAcceptedAnswerController;
use App\Http\Controllers\Instructor\AssessmentController as InstructorAssessmentController;
use App\Http\Controllers\Instructor\AssessmentItemController as InstructorAssessmentItemController;
use App\Http\Controllers\Instructor\AssessmentPublishController as InstructorAssessmentPublishController;
use App\Http\Controllers\Instructor\AssessmentResultController as InstructorAssessmentResultController;
use App\Http\Controllers\Instructor\ClassController as InstructorClassController;
use App\Http\Controllers\Instructor\ClassStudentController as InstructorClassStudentController;
use App\Http\Controllers\Instructor\DashboardController as InstructorDashboardController;
use App\Http\Controllers\Instructor\ReportController as InstructorReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Student\AssessmentController as StudentAssessmentController;
use App\Http\Controllers\Student\ClassController as StudentClassController;
use App\Http\Controllers\Student\DashboardController as StudentDashboardController;
use App\Http\Controllers\Student\ResultController as StudentResultController;
use App\Http\Controllers\SuperAdmin\AuditLogController;
use App\Http\Controllers\SuperAdmin\CollegeDepartmentController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\PassingRateController;
use App\Http\Controllers\SuperAdmin\ProgramController;
use App\Http\Controllers\SuperAdmin\RoleController;
use App\Http\Controllers\SuperAdmin\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware(['no_cache'])->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
});

Route::middleware(['guest', 'no_cache'])->group(function () {
    Route::post('/login', [LoginController::class, 'login'])->name('login.submit');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});

Route::middleware(['auth', 'password_changed', 'no_cache'])->group(function () {
    Route::get('/password/setup', [PasswordSetupController::class, 'edit'])->name('password.setup');
    Route::put('/password/setup', [PasswordSetupController::class, 'update'])->middleware('throttle:6,1')->name('password.setup.update');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/photo', [ProfileController::class, 'photo'])->name('profile.photo.show');
    Route::put('/profile/photo', [ProfileController::class, 'updatePhoto'])->middleware('throttle:10,1')->name('profile.photo.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('profile.password.update');
    Route::get('/profile/activity-log', [ProfileController::class, 'activityLog'])->name('profile.activity');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/portal-search', [SearchController::class, 'search'])->middleware('throttle:30,1')->name('portal.search');
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('throttle:60,1')->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
});

Route::middleware(['auth', 'super_admin', 'password_changed', 'no_cache'])
    ->prefix('super-admin')
    ->name('super-admin.')
    ->group(function () {
        Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/colleges', [CollegeDepartmentController::class, 'index'])->name('colleges');
        Route::post('/colleges', [CollegeDepartmentController::class, 'storeCollege'])->name('colleges.store');
        Route::put('/colleges/{college}', [CollegeDepartmentController::class, 'updateCollege'])->name('colleges.update');
        Route::delete('/colleges/{college}', [CollegeDepartmentController::class, 'destroyCollege'])->name('colleges.destroy');
        Route::post('/departments', [CollegeDepartmentController::class, 'storeDepartment'])->name('departments.store');
        Route::put('/departments/{department}', [CollegeDepartmentController::class, 'updateDepartment'])->name('departments.update');
        Route::delete('/departments/{department}', [CollegeDepartmentController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::get('/programs', [ProgramController::class, 'index'])->name('programs');
        Route::post('/programs', [ProgramController::class, 'store'])->name('programs.store');
        Route::put('/programs/{program}', [ProgramController::class, 'update'])->name('programs.update');
        Route::delete('/programs/{program}', [ProgramController::class, 'destroy'])->name('programs.destroy');
        Route::get('/roles', [RoleController::class, 'index'])->name('roles');
        Route::post('/designation/grant', [RoleController::class, 'grant'])->name('roles.grant');
        Route::delete('/designation/revoke', [RoleController::class, 'revoke'])->name('roles.revoke');
        Route::get('/passing-rates', [PassingRateController::class, 'index'])->name('passing-rates');
        Route::put('/passing-rates', [PassingRateController::class, 'update'])->name('passing-rates.update');
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::get('/users/student-import-sample', [UserController::class, 'downloadStudentImportSample'])->name('users.students.import.sample');
        Route::post('/users/student-import-preview', [UserController::class, 'previewStudentImport'])->middleware('throttle:10,1')->name('users.students.import.preview');
        Route::post('/users/student-import-review', [UserController::class, 'reviewStudentImport'])->middleware('throttle:10,1')->name('users.students.import.review');
        Route::post('/users/student-import-confirm', [UserController::class, 'confirmStudentImport'])->middleware('throttle:10,1')->name('users.students.import.confirm');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::post('/users/check-availability', [UserController::class, 'checkAvailability'])->middleware('throttle:60,1,user-availability:')->name('users.availability');
        Route::post('/users/{user}/check-availability', [UserController::class, 'checkAvailability'])->middleware('throttle:60,1,user-availability:')->name('users.availability.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs');
    });

Route::middleware(['auth', 'instructor', 'password_changed', 'no_cache'])
    ->prefix('instructor')
    ->name('instructor.')
    ->group(function () {
        Route::get('/dashboard', [InstructorDashboardController::class, 'index'])->name('dashboard');
        Route::get('/classes', [InstructorClassController::class, 'classes'])->name('classes');
        Route::post('/classes', [InstructorClassController::class, 'storeClass'])->name('classes.store');
        Route::get('/classes/live', [InstructorClassController::class, 'classesLive'])->name('classes.live');
        Route::put('/classes/{class}', [InstructorClassController::class, 'updateClass'])->name('classes.update');
        Route::post('/classes/{class}/archive', [InstructorClassController::class, 'archiveClass'])->name('classes.archive');
        Route::post('/classes/{class}/restore', [InstructorClassController::class, 'restoreClass'])->name('classes.restore');
        Route::delete('/classes/{class}', [InstructorClassController::class, 'destroyClass'])->name('classes.destroy');
        Route::get('/classes/{class}/join-requests/live', [InstructorClassController::class, 'joinRequestsLive'])->name('classes.join-requests.live');
        Route::get('/classes/{class}/students/live', [InstructorClassController::class, 'studentsLive'])->name('classes.students.live');
        Route::get('/classes/{class}', [InstructorClassController::class, 'showClass'])->name('classes.show');
        Route::post('/classes/{class}/students', [InstructorClassStudentController::class, 'storeClassStudent'])->name('classes.students.store');
        Route::delete('/classes/{class}/students/{studentProfile}', [InstructorClassStudentController::class, 'destroyClassStudent'])->name('classes.students.destroy');
        Route::post('/classes/{class}/join-requests/{joinRequest}/approve', [InstructorClassStudentController::class, 'approveClassJoinRequest'])->whereUuid('joinRequest')->name('classes.join-requests.approve');
        Route::post('/classes/{class}/join-requests/{joinRequest}/reject', [InstructorClassStudentController::class, 'rejectClassJoinRequest'])->whereUuid('joinRequest')->name('classes.join-requests.reject');
        Route::get('/classes/{class}/students/import-sample', [InstructorClassStudentController::class, 'downloadClassStudentsImportSample'])->name('classes.students.import.sample');
        Route::post('/classes/{class}/students/import-preview', [InstructorClassStudentController::class, 'previewClassStudentsImport'])->middleware('throttle:10,1')->name('classes.students.import.preview');
        Route::post('/classes/{class}/students/import-confirm', [InstructorClassStudentController::class, 'confirmClassStudentsImport'])->middleware('throttle:10,1')->name('classes.students.import.confirm');
        Route::get('/assessments', [InstructorAssessmentController::class, 'assessments'])->name('assessments');
        Route::get('/assessments/create', [InstructorAssessmentController::class, 'createAssessment'])->name('assessments.create');
        Route::get('/assessments/publish', [InstructorAssessmentPublishController::class, 'publishAssessmentForm'])->name('assessments.publish.form');
        Route::post('/assessments/publish', [InstructorAssessmentPublishController::class, 'publishSelectedAssessment'])->name('assessments.publish.selected');
        Route::post('/assessments', [InstructorAssessmentController::class, 'storeAssessment'])->name('assessments.store');
        Route::put('/publish-assessments/{publishAssessment}/reopen', [InstructorAssessmentPublishController::class, 'reopenPublishedAssessment'])->name('assessments.published.reopen');
        Route::delete('/publish-assessments/{publishAssessment}', [InstructorAssessmentPublishController::class, 'destroyPublishedAssessment'])->name('assessments.published.destroy');
        Route::get('/publish-assessments/{publishAssessment}/results', [InstructorAssessmentResultController::class, 'assessmentResults'])->name('assessments.results');
        Route::get('/submissions/{submission}/grade', [InstructorAssessmentResultController::class, 'gradeSubmission'])->whereUuid('submission')->name('assessments.submissions.grade');
        Route::get('/submissions/{legacySubmission}/grade', [InstructorAssessmentResultController::class, 'redirectLegacyGradeSubmission'])->whereNumber('legacySubmission')->name('assessments.submissions.grade.legacy');
        Route::put('/submissions/{submission}/grade', [InstructorAssessmentResultController::class, 'updateSubmissionGrade'])->whereUuid('submission')->name('assessments.submissions.grade.update');
        Route::get('/assessments/{assessment}', [InstructorAssessmentController::class, 'showAssessment'])->name('assessments.show');
        Route::put('/assessments/{assessment}', [InstructorAssessmentController::class, 'updateAssessment'])->name('assessments.update');
        Route::delete('/assessments/{assessment}', [InstructorAssessmentController::class, 'destroyAssessment'])->name('assessments.destroy');
        Route::post('/assessments/{assessment}/items', [InstructorAssessmentItemController::class, 'storeAssessmentItem'])->name('assessments.items.store');
        Route::put('/assessments/{assessment}/items/{item}', [InstructorAssessmentItemController::class, 'updateAssessmentItem'])->whereUuid('item')->name('assessments.items.update');
        Route::delete('/assessments/{assessment}/items/{item}', [InstructorAssessmentItemController::class, 'destroyAssessmentItem'])->whereUuid('item')->name('assessments.items.destroy');
        Route::get('/assessments/{assessment}/items/{item}/accepted-answers', [InstructorAcceptedAnswerController::class, 'edit'])->whereUuid(['assessment', 'item'])->name('assessments.items.accepted-answers.edit');
        Route::post('/assessments/{assessment}/items/{item}/accepted-answers', [InstructorAcceptedAnswerController::class, 'preview'])->whereUuid(['assessment', 'item'])->name('assessments.items.accepted-answers.preview');
        Route::post('/assessments/{assessment}/items/{item}/accepted-answers/confirm', [InstructorAcceptedAnswerController::class, 'store'])->whereUuid(['assessment', 'item'])->name('assessments.items.accepted-answers.store');
        Route::post('/assessments/{assessment}/publish', [InstructorAssessmentPublishController::class, 'publishAssessment'])->name('assessments.publish');
        Route::get('/reports', [InstructorReportController::class, 'reports'])->name('reports');
        Route::post('/reports/prepare', [InstructorReportController::class, 'prepareReports'])->name('reports.prepare');
        Route::get('/reports/build', [InstructorReportController::class, 'showReportSheet'])->name('reports.build');
        Route::get('/reports/pdf', [InstructorReportController::class, 'showPdf'])->name('reports.pdf');
        Route::post('/reports/build', [InstructorReportController::class, 'saveReportSheet'])->name('reports.save');
        Route::post('/reports/autosave', [InstructorReportController::class, 'autosaveReportSheet'])->middleware('throttle:60,1,report-autosave:')->name('reports.autosave');
        Route::post('/reports/logo', [InstructorReportController::class, 'updateReportLogo'])->middleware('throttle:10,1,report-logo:')->name('reports.logo');
        Route::post('/reports/ai-drafts', [InstructorReportController::class, 'generateAiDrafts'])->middleware('throttle:10,1')->name('reports.ai-drafts');
    });

Route::middleware(['auth', 'admin_dean', 'password_changed', 'no_cache'])
    ->prefix('admin-dean')
    ->name('admin-dean.')
    ->group(function () {
        Route::get('/dashboard', [AdminDeanDashboardController::class, 'index'])->name('dashboard');
        Route::get('/departments', [AdminDeanDepartmentController::class, 'index'])->name('departments');
        Route::post('/departments', [AdminDeanDepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [AdminDeanDepartmentController::class, 'update'])->name('departments.update');
        Route::delete('/departments/{department}', [AdminDeanDepartmentController::class, 'destroy'])->name('departments.destroy');
        Route::get('/teachers', [AdminDeanTeacherController::class, 'index'])->name('teachers');
        Route::get('/designations', [AdminDeanDesignationController::class, 'index'])->name('designations');
        Route::post('/teachers/{user}/department-chair-designation', [AdminDeanDesignationController::class, 'grantDepartmentChair'])->name('teachers.department-chair.grant');
        Route::delete('/teachers/{user}/department-chair-designation', [AdminDeanDesignationController::class, 'revokeDepartmentChair'])->name('teachers.department-chair.revoke');
        Route::post('/users', [AdminDeanUserController::class, 'store'])->name('users.store');
        Route::post('/users/check-availability', [AdminDeanUserController::class, 'checkAvailability'])->middleware('throttle:60,1,user-availability:')->name('users.availability');
        Route::post('/users/{user}/check-availability', [AdminDeanUserController::class, 'checkAvailability'])->middleware('throttle:60,1,user-availability:')->name('users.availability.edit');
        Route::put('/users/{user}', [AdminDeanUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminDeanUserController::class, 'destroy'])->name('users.destroy');
    });

Route::middleware(['auth', 'department_chair', 'password_changed', 'no_cache'])
    ->prefix('department-chair')
    ->name('department-chair.')
    ->group(function () {
        Route::get('/dashboard', [DepartmentChairDashboardController::class, 'index'])->name('dashboard');
        Route::get('/programs', [DepartmentChairProgramController::class, 'index'])->name('programs');
        Route::post('/programs', [DepartmentChairProgramController::class, 'store'])->name('programs.store');
        Route::put('/programs/{program}', [DepartmentChairProgramController::class, 'update'])->name('programs.update');
        Route::delete('/programs/{program}', [DepartmentChairProgramController::class, 'destroy'])->name('programs.destroy');
        Route::get('/teachers', [DepartmentChairTeacherController::class, 'index'])->name('teachers');
        Route::get('/students', [DepartmentChairStudentController::class, 'index'])->name('students');
        Route::get('/subjects', [DepartmentChairSubjectController::class, 'index'])->name('subjects');
        Route::post('/subjects', [DepartmentChairSubjectController::class, 'store'])->name('subjects.store');
        Route::post('/subjects/active-semester', [DepartmentChairSubjectController::class, 'activateSemester'])->name('subjects.semester.activate');
        Route::put('/subjects/{subject}', [DepartmentChairSubjectController::class, 'update'])->whereUuid('subject')->name('subjects.update');
        Route::delete('/subjects/{subject}', [DepartmentChairSubjectController::class, 'destroy'])->whereUuid('subject')->name('subjects.destroy');
        Route::get('/students/import-sample', [DepartmentChairStudentController::class, 'downloadImportSample'])->name('students.import.sample');
        Route::post('/students/import-preview', [DepartmentChairStudentController::class, 'previewImport'])->middleware('throttle:10,1')->name('students.import.preview');
        Route::post('/students/import-review', [DepartmentChairStudentController::class, 'reviewImport'])->middleware('throttle:10,1')->name('students.import.review');
        Route::post('/students/import-confirm', [DepartmentChairStudentController::class, 'confirmImport'])->middleware('throttle:10,1')->name('students.import.confirm');
        Route::post('/users', [DepartmentChairUserController::class, 'store'])->name('users.store');
        Route::post('/users/check-availability', [DepartmentChairUserController::class, 'checkAvailability'])->middleware('throttle:60,1,user-availability:')->name('users.availability');
        Route::post('/users/{user}/check-availability', [DepartmentChairUserController::class, 'checkAvailability'])->middleware('throttle:60,1,user-availability:')->name('users.availability.edit');
        Route::put('/users/{user}', [DepartmentChairUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [DepartmentChairUserController::class, 'destroy'])->name('users.destroy');
        Route::get('/reports', [DepartmentChairReportController::class, 'index'])->name('reports');
        Route::get('/reports/{publishAssessment}/{type}', [DepartmentChairReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{publishAssessment}/{type}/pdf', [DepartmentChairReportController::class, 'showPdf'])->name('reports.pdf');
    });

Route::middleware(['auth', 'student', 'password_changed', 'no_cache'])
    ->prefix('student')
    ->name('student.')
    ->group(function () {
        Route::get('/dashboard', [StudentDashboardController::class, 'index'])->name('dashboard');
        Route::get('/classes', [StudentClassController::class, 'classes'])->name('classes');
        Route::get('/classes/live', [StudentClassController::class, 'classesLive'])->name('classes.live');
        Route::get('/classes/requests/live', [StudentClassController::class, 'classRequestsLive'])->name('classes.requests.live');
        Route::post('/classes/join-code', [StudentClassController::class, 'requestClassJoinByCode'])->middleware('throttle:10,1')->name('classes.join-code.request');
        Route::get('/classes/join/{token}', [StudentClassController::class, 'showClassJoinLink'])->name('classes.join.show');
        Route::post('/classes/join/{token}', [StudentClassController::class, 'requestClassJoin'])->name('classes.join.request');
        Route::get('/assessments', [StudentAssessmentController::class, 'assessments'])->name('assessments');
        Route::get('/assessments/live', [StudentAssessmentController::class, 'assessmentsLive'])->name('assessments.live');
        Route::get('/assessments/{publishAssessment}/submitted', [StudentAssessmentController::class, 'submittedAssessment'])->name('assessments.submitted');
        Route::get('/assessments/{publishAssessment}/start', [StudentAssessmentController::class, 'startAssessment'])->name('assessments.start');
        Route::post('/assessments/{publishAssessment}/security-events', [StudentAssessmentController::class, 'recordSecurityEvent'])
            ->middleware('throttle:30,1')
            ->name('assessments.security-events.store');
        Route::post('/assessments/{publishAssessment}/submit', [StudentAssessmentController::class, 'submitAssessment'])->name('assessments.submit');
        Route::get('/assessments/{publishAssessment}/take', [StudentAssessmentController::class, 'takeAssessment'])->name('assessments.take');
        Route::get('/results', [StudentResultController::class, 'results'])->name('results');
    });
