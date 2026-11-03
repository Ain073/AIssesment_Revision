<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Department;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AccountFeatureTestCase;

class DepartmentDeletionTest extends AccountFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createAcademicDesignationTables();
        Schema::table('departments', fn (Blueprint $table) => $table->timestamps());
        foreach ([1, 2, 3] as $id) {
            DB::table('departments')->where('department_id', $id)->update(['public_id' => (string) Str::uuid()]);
        }
    }

    public static function managers(): array
    {
        return ['admin' => ['super_admin', 'super-admin'], 'dean' => ['admin_dean', 'admin-dean']];
    }

    public static function dependencies(): array
    {
        $cases = [];
        foreach (self::managers() as $name => [$role, $portal]) {
            foreach (['instructors', 'programs', 'subjects', 'designation history'] as $link) {
                $cases["{$name} with {$link}"] = [$role, $portal, $link];
            }
        }

        return $cases;
    }

    #[DataProvider('managers')]
    public function test_unused_department_can_be_deleted_and_is_audited(string $role, string $portal): void
    {
        $this->signInAccount($this->actor($role));
        $department = $this->unusedDepartment();
        $url = route("{$portal}.departments.destroy", $department);

        $this->postJson($url, ['_method' => 'DELETE'])->assertOk()->assertJsonStructure(['message']);
        $this->assertDatabaseMissing('departments', ['department_id' => $department->getKey()]);
        $this->assertDatabaseHas('departments', ['department_id' => 1]);
        $this->assertSame(1, DB::table('audit_logs')->where([
            'action' => 'DELETE', 'auditable_type' => Department::class, 'auditable_id' => $department->getKey(),
        ])->count());
        $this->deleteJson($url)->assertNotFound();
    }

    #[DataProvider('managers')]
    public function test_normal_department_delete_redirects_to_the_list(string $role, string $portal): void
    {
        $this->signInAccount($this->actor($role));
        $department = $this->unusedDepartment();

        $this->delete(route("{$portal}.departments.destroy", $department))
            ->assertRedirect($this->listUrl($portal))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('departments', ['department_id' => $department->getKey()]);
    }

    #[DataProvider('dependencies')]
    public function test_each_dependency_blocks_a_direct_delete_even_after_the_page_was_loaded(string $role, string $portal, string $link): void
    {
        $this->signInAccount($this->actor($role));
        $department = $this->unusedDepartment();
        $this->get($this->listUrl($portal))->assertOk();
        $this->attachDependency($department, $link);

        $this->deleteJson(route("{$portal}.departments.destroy", $department))->assertUnprocessable()
            ->assertJsonValidationErrors('department')->assertSee($link);
        $this->assertDatabaseHas('departments', ['department_id' => $department->getKey()]);
        $this->assertNotNull($department->fresh()->deletionBlockReason());
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'DELETE')->count());
    }

    #[DataProvider('managers')]
    public function test_normal_blocked_delete_returns_the_reason(string $role, string $portal): void
    {
        $this->signInAccount($this->actor($role));
        $department = $this->unusedDepartment();
        $this->attachDependency($department, 'programs');

        $this->from($this->listUrl($portal))->delete(route("{$portal}.departments.destroy", $department))
            ->assertRedirect($this->listUrl($portal))->assertSessionHasErrors('department');
        $this->assertDatabaseHas('programs', ['department_id' => $department->getKey()]);
    }

    #[DataProvider('managers')]
    public function test_view_and_confirmation_buttons_are_disabled_only_for_linked_departments(string $role, string $portal): void
    {
        $this->signInAccount($this->actor($role));
        $unused = $this->unusedDepartment();
        $linked = $this->unusedDepartment();
        $this->attachDependency($linked, 'programs');

        foreach ([[], ['X-Requested-With' => 'XMLHttpRequest']] as $headers) {
            $html = $this->get($this->listUrl($portal), $headers)->assertOk()->getContent();
            $this->assertDeleteButtons($html, 'Department', $unused->getKey(), false);
            $this->assertDeleteButtons($html, 'Department', $linked->getKey(), true);
            $this->assertStringContainsString('This department has linked programs and cannot be deleted.', $html);
        }
    }

    public function test_dean_delete_rejects_foreign_departments_invalid_ids_and_missing_role_or_college(): void
    {
        $own = $this->unusedDepartment();
        $foreign = $this->unusedDepartment(2);
        $this->signInAccount($this->actor('admin_dean'));
        foreach ([$foreign->public_id, (string) $own->getKey(), 'invalid', (string) Str::uuid()] as $key) {
            $this->deleteJson(route('admin-dean.departments.destroy', $key))->assertNotFound();
        }
        foreach ([['admin_dean'], ['instructor']] as $roles) {
            $this->signInAccount($this->account($roles));
            $this->deleteJson(route('admin-dean.departments.destroy', $own))->assertForbidden();
        }
        $this->assertDatabaseHas('departments', ['department_id' => $own->getKey()]);
        $this->assertDatabaseHas('departments', ['department_id' => $foreign->getKey()]);
    }

    public function test_college_delete_cannot_bypass_department_protection(): void
    {
        $this->signInAccount($this->actor('super_admin'));
        $college = College::findOrFail(1);
        $before = DB::table('departments')->get()->toArray();
        $html = $this->get(route('super-admin.colleges'))->assertOk()->getContent();
        $this->assertDeleteButtons($html, 'College', 1, true);

        $this->deleteJson(route('super-admin.colleges.destroy', $college))->assertUnprocessable()
            ->assertJsonValidationErrors('college');
        $this->assertEquals($before, DB::table('departments')->get()->toArray());
        $this->assertDatabaseHas('colleges', ['college_id' => 1]);
        $this->assertDatabaseHas('programs', ['program_id' => 1, 'department_id' => 1]);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'DELETE')->count());
    }

    public function test_college_with_only_designation_history_cannot_be_deleted(): void
    {
        $this->signInAccount($this->actor('super_admin'));
        $college = College::create(['college_name' => 'Historical College']);
        $department = $this->unusedDepartment();
        $this->attachDependency($department, 'designation history');
        DB::table('designation_details')->update(['department_id' => null, 'college_id' => $college->getKey()]);

        $this->deleteJson(route('super-admin.colleges.destroy', $college))->assertUnprocessable()
            ->assertJsonValidationErrors('college')->assertSee('designation history');
        $html = $this->get(route('super-admin.colleges'))->assertOk()->getContent();
        $this->assertDeleteButtons($html, 'College', $college->getKey(), true);
        $this->assertDatabaseHas('designation_details', ['college_id' => $college->getKey()]);
    }

    public function test_unused_college_can_be_deleted_with_ajax_or_a_normal_form(): void
    {
        $this->signInAccount($this->actor('super_admin'));
        foreach ([true, false] as $ajax) {
            $college = College::create(['college_name' => 'Unused College']);
            $html = $this->get(route('super-admin.colleges'))->assertOk()->getContent();
            $this->assertDeleteButtons($html, 'College', $college->getKey(), false);
            $url = route('super-admin.colleges.destroy', $college);
            if ($ajax) {
                $this->postJson($url, ['_method' => 'DELETE'])->assertOk()->assertJsonStructure(['message']);
            } else {
                $this->delete($url)->assertRedirect(route('super-admin.colleges'))->assertSessionHasNoErrors();
            }
            $this->assertDatabaseMissing('colleges', ['college_id' => $college->getKey()]);
        }
    }

    private function unusedDepartment(int $collegeId = 1): Department
    {
        return Department::create(['college_id' => $collegeId, 'dept_name' => 'Unused Department '.Str::random(8)]);
    }

    private function listUrl(string $portal): string
    {
        return route($portal === 'super-admin' ? 'super-admin.colleges' : 'admin-dean.departments');
    }

    private function attachDependency(Department $department, string $link): void
    {
        $id = $department->getKey();
        match ($link) {
            'instructors' => $this->account(['instructor'], $id),
            'programs' => DB::table('programs')->insert(['department_id' => $id, 'program_name' => 'Linked Program']),
            'subjects' => DB::table('subjects')->insert(['department_id' => $id, 'subject_code' => 'LINK101', 'subject_name' => 'Linked Subject']),
            'designation history' => DB::table('designation_details')->insert([
                'department_id' => $id, 'college_id' => $department->college_id,
                'instructor_id' => $this->account(['instructor'])->instructorProfile->getKey(),
                'designation_id' => 2, 'academic_year' => '2025-2026',
                'effectivity_date' => '2025-06-01', 'end_date' => '2026-05-31', 'status' => 'completed',
            ]),
        };
    }

    private function assertDeleteButtons(string $html, string $type, int $id, bool $disabled): void
    {
        $document = new DOMDocument();
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        foreach ([
            "//div[@id='view{$type}Modal{$id}']//button[@data-bs-target='#delete{$type}Modal{$id}']",
            "//div[@id='delete{$type}Modal{$id}']//button[@type='submit']",
        ] as $selector) {
            $buttons = $xpath->query($selector);
            $this->assertCount(1, $buttons);
            $this->assertSame($disabled, $buttons->item(0)->hasAttribute('disabled'));
        }
    }
}
