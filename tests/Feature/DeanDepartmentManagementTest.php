<?php

namespace Tests\Feature;

use App\Models\Department;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\AccountFeatureTestCase;

class DeanDepartmentManagementTest extends AccountFeatureTestCase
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

    public function test_dean_sees_view_and_edit_modals_only_for_departments_in_their_college(): void
    {
        $this->signInAccount($this->actor('admin_dean'));

        foreach ([[], ['X-Requested-With' => 'XMLHttpRequest']] as $headers) {
            $this->get(route('admin-dean.departments'), $headers)->assertOk()
                ->assertSee('View First Department')
                ->assertSee('View Second Department')
                ->assertSee('Department Details')
                ->assertSee(route('admin-dean.departments.update', Department::findOrFail(1)), false)
                ->assertDontSee('Other Department')
                ->assertSee(route('admin-dean.departments.destroy', Department::findOrFail(1)), false);
        }
    }

    public function test_dean_renames_a_department_without_changing_its_college_or_linked_records(): void
    {
        $dean = $this->actor('admin_dean');
        $department = Department::findOrFail(1);
        $publicId = $department->public_id;
        $this->signInAccount($dean);

        $this->put(route('admin-dean.departments.update', $department), [
            'dept_name' => 'Renamed Department', 'college_id' => 2,
        ])->assertRedirect(route('admin-dean.departments'))->assertSessionHasNoErrors();

        $department->refresh();
        $this->assertSame('Renamed Department', $department->dept_name);
        $this->assertSame(1, $department->college_id);
        $this->assertSame($publicId, $department->public_id);
        $this->assertSame(1, $dean->instructorProfile->fresh()->department_id);
        $this->assertSame(1, DB::table('programs')->where('program_id', 1)->value('department_id'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'UPDATE', 'auditable_type' => Department::class, 'auditable_id' => 1,
        ]);
        $this->get(route('admin-dean.departments'))->assertOk()->assertSee('Renamed Department');
    }

    public function test_department_name_validation_is_scoped_to_the_deans_college(): void
    {
        $this->signInAccount($this->actor('admin_dean'));
        $department = Department::findOrFail(1);
        $url = route('admin-dean.departments.update', $department);

        foreach (['', 'Second Department', str_repeat('X', 256), ['invalid']] as $name) {
            $this->putJson($url, ['dept_name' => $name])->assertUnprocessable()
                ->assertJsonValidationErrors('dept_name');
            $this->assertSame('First Department', $department->fresh()->dept_name);
        }

        foreach (['First Department', 'Other Department'] as $name) {
            $this->put($url, ['dept_name' => $name])->assertRedirect(route('admin-dean.departments'))
                ->assertSessionHasNoErrors();
            $this->assertSame($name, $department->fresh()->dept_name);
        }
    }

    public function test_ajax_edit_returns_success_and_updated_department_details(): void
    {
        $this->signInAccount($this->actor('admin_dean'));
        $department = Department::findOrFail(2);

        $this->postJson(route('admin-dean.departments.update', $department), [
            '_method' => 'PUT', 'dept_name' => 'Updated Department',
        ])->assertOk()->assertJsonPath('message', 'Department updated successfully.');

        $this->get(route('admin-dean.departments'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('View Updated Department')
            ->assertSee('value="Updated Department"', false);
    }

    public function test_dean_cannot_edit_another_colleges_department_or_use_invalid_identifiers(): void
    {
        $this->signInAccount($this->actor('admin_dean'));
        $other = Department::findOrFail(3);

        foreach ([$other->public_id, (string) $other->getKey(), 'invalid', (string) Str::uuid()] as $identifier) {
            $this->putJson(route('admin-dean.departments.update', $identifier), [
                'dept_name' => 'Unauthorized Rename',
            ])->assertNotFound();
        }

        $this->assertSame('Other Department', $other->fresh()->dept_name);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'UPDATE', 'auditable_type' => Department::class]);
    }

    public function test_dean_without_a_college_cannot_edit_departments(): void
    {
        $this->signInAccount($this->account(['admin_dean']));
        $department = Department::findOrFail(1);

        $this->putJson(route('admin-dean.departments.update', $department), [
            'dept_name' => 'Unauthorized Rename',
        ])->assertForbidden();
        $this->assertSame('First Department', $department->fresh()->dept_name);
    }

    public function test_an_instructor_without_the_dean_role_cannot_edit_departments(): void
    {
        $this->signInAccount($this->account(['instructor']));
        $department = Department::findOrFail(1);

        $this->putJson(route('admin-dean.departments.update', $department), [
            'dept_name' => 'Unauthorized Rename',
        ])->assertForbidden();
        $this->assertSame('First Department', $department->fresh()->dept_name);
    }
}
