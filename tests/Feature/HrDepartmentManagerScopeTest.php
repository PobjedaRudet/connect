<?php

namespace Tests\Feature;

use App\Http\Controllers\HR\Concerns\ScopesEmployeesByUser;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HrDepartmentManagerScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::dropIfExists('employees');
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empID')->nullable();
            $table->string('firstName')->nullable();
            $table->string('lastName')->nullable();
            $table->string('email')->nullable();
            $table->string('dept')->nullable();
            $table->boolean('Active')->default(true);
            $table->json('nadlezne_osobe')->nullable();
            $table->json('pass_approvers')->nullable();
            $table->timestamps();
        });
    }

    public function test_department_hr_sees_every_employee_on_the_directory_and_her_department_plus_assigned_elsewhere(): void
    {
        $manager = new User();
        $manager->forceFill([
            'id' => 13,
            'name' => 'Lejla Hubanić',
            'email' => 'h.lejla@pobjeda.com',
            'funkcija' => 'HR',
            'isadmin' => false,
        ]);
        $manager->exists = true;

        $own = Employee::query()->create([
            'empID' => 1,
            'firstName' => 'A',
            'lastName' => 'Kop',
            'email' => 'h.lejla@pobjeda.com',
            'dept' => '12',
            'Active' => true,
        ]);
        $outside = Employee::query()->create([
            'empID' => 2,
            'firstName' => 'B',
            'lastName' => 'Drugi',
            'dept' => '17',
            'Active' => true,
            'nadlezne_osobe' => [13],
        ]);
        $stranger = Employee::query()->create([
            'empID' => 3,
            'firstName' => 'C',
            'lastName' => 'Treći',
            'dept' => '17',
            'Active' => true,
            'nadlezne_osobe' => [99],
        ]);

        $scope = new class {
            use ScopesEmployeesByUser;

            public function directoryIds(?User $user): array
            {
                return $this->employeeDirectoryQuery($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
            }

            public function visibleIds(?User $user): array
            {
                return $this->visibleEmployeeQuery($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
            }

            public function canOpenDirectory(?User $user, int $employeeId): bool
            {
                return $this->canEditEmployeeDirectory($user, $employeeId);
            }

            public function canOpenTimesheet(?User $user, int $employeeId): bool
            {
                return $this->canAccessEmployee($user, $employeeId);
            }
        };

        $this->assertEqualsCanonicalizing([$own->id, $outside->id, $stranger->id], $scope->directoryIds($manager));
        $this->assertEqualsCanonicalizing([$own->id, $outside->id], $scope->visibleIds($manager));
        $this->assertTrue($scope->canOpenDirectory($manager, $outside->id));
        $this->assertTrue($scope->canOpenTimesheet($manager, $outside->id));
        $this->assertTrue($scope->canOpenTimesheet($manager, $own->id));
        $this->assertFalse($scope->canOpenTimesheet($manager, $stranger->id));
    }
}
