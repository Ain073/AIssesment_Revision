<?php

namespace Tests\Feature;

use Database\Seeders\RoleAndSuperAdminSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class RoleAndSuperAdminSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id('role_id');
            $table->string('role_name')->unique();
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamps();
        });
    }

    public function test_seeding_new_admin_requires_configured_password(): void
    {
        config([
            'auth.super_admin.email' => 'admin@psu.edu.ph',
            'auth.super_admin.password' => '',
        ]);

        $this->expectException(RuntimeException::class);

        $this->seed(RoleAndSuperAdminSeeder::class);
    }

    public function test_seeder_hashes_configured_password_and_preserves_existing_admin_password(): void
    {
        config([
            'auth.super_admin.email' => 'admin@psu.edu.ph',
            'auth.super_admin.password' => 'Initial#Strong99!Pass',
        ]);

        $this->seed(RoleAndSuperAdminSeeder::class);

        $admin = DB::table('users')->where('email', 'admin@psu.edu.ph')->first();

        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check('Initial#Strong99!Pass', $admin->password));

        $updatedHash = Hash::make('Rotated#Admin88!Pass');
        DB::table('users')->where('id', $admin->id)->update(['password' => $updatedHash]);

        config(['auth.super_admin.password' => '']);
        $this->seed(RoleAndSuperAdminSeeder::class);

        $reloaded = DB::table('users')->where('id', $admin->id)->first();
        $this->assertSame($updatedHash, $reloaded->password);
    }
}
