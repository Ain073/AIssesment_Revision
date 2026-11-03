<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AccountFeatureTestCase;

class UserDeletionTest extends AccountFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createAccountDeletionTables();
    }

    public static function linkedAccounts(): array
    {
        $cases = [];
        foreach (self::portals() as $name => [$portal, $role]) {
            foreach ([
                'class records' => 'instructor', 'assessments' => 'instructor',
                'designation history' => 'instructor', 'submissions' => 'student',
                'student class records' => 'student', 'grading history' => 'instructor',
                'designation actions' => 'instructor', 'activity history' => 'student',
                'active designation' => 'instructor',
            ] as $link => $baseRole) {
                $cases["{$name}: {$link}"] = [$portal, $role, $baseRole, $link];
            }
        }

        return $cases;
    }

    #[DataProvider('accountUpdates')]
    public function test_only_unused_accounts_can_be_deleted(string $portal, string $role, string $baseRole): void
    {
        $this->signInAccount($this->actor($role));
        $target = $this->account([$baseRole]);

        $this->postJson(route("{$portal}.users.destroy", $target), ['_method' => 'DELETE'])
            ->assertOk()->assertJsonPath('message', 'User account deleted successfully.');
        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'DELETE', 'auditable_type' => User::class, 'auditable_id' => $target->id,
        ]);
    }

    #[DataProvider('linkedAccounts')]
    public function test_linked_accounts_reject_direct_deletes_even_when_inactive(string $portal, string $role, string $baseRole, string $link): void
    {
        $this->signInAccount($this->actor($role));
        $target = $this->account([$baseRole]);
        $this->attachLink($target, $link);
        $target->update(['status' => 'inactive']);

        $this->deleteJson(route("{$portal}.users.destroy", $target))->assertUnprocessable()
            ->assertJsonValidationErrors('user')->assertSee('Inactive');
        $this->assertDatabaseHas('users', ['id' => $target->id, 'status' => 'inactive']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'DELETE']);
    }

    #[DataProvider('accountUpdates')]
    public function test_deactivating_a_linked_account_keeps_its_records_and_invalidates_sessions(string $portal, string $role, string $baseRole): void
    {
        $this->withoutExceptionHandling();
        $this->signInAccount($this->actor($role));
        $target = $this->account([$baseRole]);
        $link = $baseRole === 'student' ? 'submissions' : 'class records';
        $this->attachLink($target, $link);
        $before = DB::table($baseRole === 'student' ? 'submissions' : 'class_details')->get()->toArray();

        $this->putJson(route("{$portal}.users.update", $target), [
            ...$this->payload($target), 'status' => 'inactive',
        ])->assertOk();
        $this->assertSame('inactive', $target->fresh()->status);
        $this->assertSame(1, $target->fresh()->session_version);
        $this->assertEquals($before, DB::table($baseRole === 'student' ? 'submissions' : 'class_details')->get()->toArray());
    }

    #[DataProvider('portals')]
    public function test_teacher_details_have_close_and_disable_delete_for_designated_teachers(string $portal, string $role): void
    {
        $this->signInAccount($this->actor($role));
        $unused = $this->account(['instructor']);
        $designated = $this->account(['instructor', 'department_chair']);
        $page = route($portal === 'super-admin' ? 'super-admin.users' : "{$portal}.teachers");

        foreach ([[], ['X-Requested-With' => 'XMLHttpRequest']] as $headers) {
            $response = $this->get($page, $headers)->assertOk()->assertSee('set Status to Inactive');
            $document = new DOMDocument();
            @$document->loadHTML($response->getContent());
            $xpath = new DOMXPath($document);
            $prefix = $portal === 'super-admin' ? 'User' : 'Account';
            foreach ([$unused->id => false, $designated->id => true] as $id => $disabled) {
                $view = "//div[@id='view{$prefix}Modal{$id}']";
                $this->assertCount(1, $xpath->query($view."//button[@data-bs-dismiss='modal' and normalize-space(.)='Close']"));
                $this->assertCount(0, $xpath->query($view."//button[contains(@class, 'btn-close')]"));
                foreach ([
                    $view."//button[@data-bs-target='#delete{$prefix}Modal{$id}']",
                    "//div[@id='delete{$prefix}Modal{$id}']//button[@type='submit']",
                ] as $selector) {
                    $buttons = $xpath->query($selector);
                    $this->assertCount(1, $buttons);
                    $this->assertSame($disabled, $buttons->item(0)->hasAttribute('disabled'));
                }
            }
        }
    }

    #[DataProvider('portals')]
    public function test_self_delete_is_rejected(string $portal, string $role): void
    {
        $actor = $this->actor($role);
        $this->signInAccount($actor)->deleteJson(route("{$portal}.users.destroy", $actor))
            ->assertUnprocessable()->assertJsonValidationErrors('user')->assertSee('own account');
        $this->assertDatabaseHas('users', ['id' => $actor->id]);
    }

    public function test_normal_blocked_delete_redirects_with_reason_and_foreign_accounts_are_forbidden(): void
    {
        $target = $this->account(['student']);
        $foreign = $this->account(['student'], 3);
        $this->attachLink($target, 'submissions');
        foreach (['admin-dean' => 'admin_dean', 'department-chair' => 'department_chair'] as $portal => $role) {
            $this->signInAccount($this->actor($role));
            $page = route("{$portal}.teachers");
            $this->from($page)->delete(route("{$portal}.users.destroy", $target))
                ->assertRedirect($page)->assertSessionHasErrors('user');
            $this->deleteJson(route("{$portal}.users.destroy", $foreign))->assertForbidden();
        }
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertDatabaseHas('users', ['id' => $foreign->id]);
    }

    public function test_changing_account_type_cannot_bypass_history_protection(): void
    {
        $this->signInAccount($this->actor('super_admin'));
        $target = $this->account(['student']);
        $this->attachLink($target, 'submissions');

        $this->putJson(route('super-admin.users.update', $target), [
            'first_name' => 'Changed', 'last_name' => 'Person', 'email' => $target->email,
            'status' => 'active', 'base_role' => 'instructor', 'department_id' => 1,
            'employee_number' => 'EMP-90001',
        ])->assertUnprocessable()->assertJsonValidationErrors('base_role');
        $this->assertDatabaseHas('student_profiles', ['user_id' => $target->id]);
        $this->assertDatabaseHas('submissions', ['student_profile_id' => $target->studentProfile->getKey()]);
        $this->assertSame('Original', $target->fresh()->first_name);
    }

    private function attachLink(User $user, string $link): void
    {
        switch ($link) {
            case 'class records':
            case 'student class records':
                $instructor = $user->instructorProfile ?? $this->account(['instructor'])->instructorProfile;
                DB::table('class_details')->insert([
                    'class_id' => 1, 'instructor_id' => $instructor->getKey(),
                    'student_id' => $user->studentProfile?->getKey(), 'subject_id' => 1,
                    'status' => 'approved', 'entry_method' => 'manual_add',
                ]);
                break;
            case 'assessments':
                DB::table('assessments')->insert(['instructor_id' => $user->instructorProfile->getKey(), 'title' => 'Historical Assessment']);
                break;
            case 'submissions':
                DB::table('submissions')->insert(['student_profile_id' => $user->studentProfile->getKey(), 'status' => 'submitted']);
                break;
            case 'grading history':
                DB::table('submission_answers')->insert(['checked_by' => $user->id]);
                break;
            case 'designation history':
            case 'designation actions':
                $instructor = $link === 'designation history' ? $user->instructorProfile : $this->account(['instructor'])->instructorProfile;
                DB::table('designation_details')->insert([
                    'instructor_id' => $instructor->getKey(), 'designation_id' => 2,
                    'department_id' => 1, 'college_id' => 1, 'academic_year' => '2025-2026',
                    'effectivity_date' => '2025-06-01', 'end_date' => '2026-05-31', 'status' => 'completed',
                    'designated_by' => $link === 'designation actions' ? $user->id : null,
                ]);
                break;
            case 'activity history':
                DB::table('audit_logs')->insert(['user_id' => $user->id, 'action' => 'LOGIN', 'module' => 'Auth', 'description' => 'Historical login', 'created_at' => now()]);
                break;
            case 'active designation':
                $user->roles()->attach(DB::table('roles')->where('role_name', 'department_chair')->value('role_id'));
                break;
        }
    }
}
