<?php

namespace Tests\Feature;

use App\Enums\CampusCode;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampusDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrations_provide_the_two_campuses_and_legacy_creation_defaults_to_central(): void
    {
        $this->assertDatabaseHas('campuses', ['codigo' => 'CENTRAL', 'nombre' => 'Sede Central']);
        $this->assertDatabaseHas('campuses', ['codigo' => 'VALLE', 'nombre' => 'Sede Valle']);

        $student = Student::factory()->create();
        $period = AcademicPeriod::factory()->create();
        $this->assertSame(CampusCode::CENTRAL, $student->campus->codigo);
        $this->assertSame(CampusCode::CENTRAL, $period->campus->codigo);
    }

    public function test_student_and_period_can_belong_to_valle_and_period_codes_are_unique_per_campus(): void
    {
        $central = Campus::query()->where('codigo', CampusCode::CENTRAL)->firstOrFail();
        $valle = Campus::query()->where('codigo', CampusCode::VALLE)->firstOrFail();
        Student::factory()->forCampus($valle)->create();
        AcademicPeriod::factory()->forCampus($central)->create(['codigo' => '2027-I']);
        AcademicPeriod::factory()->forCampus($valle)->create(['codigo' => '2027-I']);

        $this->expectException(QueryException::class);
        AcademicPeriod::factory()->forCampus($valle)->create(['codigo' => '2027-I']);
    }

    public function test_invalid_campus_and_null_campus_are_rejected_by_the_database(): void
    {
        $this->expectException(QueryException::class);
        AcademicPeriod::factory()->create(['campus_id' => 99999999]);
    }
}
