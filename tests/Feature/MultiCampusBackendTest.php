<?php

namespace Tests\Feature;

use App\Enums\AcademicHistoryStatus;
use App\Enums\CampusCode;
use App\Enums\RecordStatus;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\Course;
use App\Models\Student;
use App\Models\User;
use App\Services\AcademicHistoryImportValidator;
use App\Services\ActivePreEnrollmentWindow;
use App\Services\CurrentPreEnrollmentPeriod;
use App\Services\PreEnrollmentPeriodValidator;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiCampusBackendTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_is_public_and_coordinator_context_defaults_to_central_and_rejects_invalid_codes(): void
    {
        $this->getJson('/api/v1/campuses')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['codigo' => 'CENTRAL', 'nombre' => 'Sede Central'])
            ->assertJsonFragment(['codigo' => 'VALLE', 'nombre' => 'Sede Valle']);

        $period = AcademicPeriod::factory()->create(['codigo' => 'CENTRAL-ONLY']);
        $this->asCoordinator()->getJson('/api/v1/academic-periods')->assertOk()->assertJsonFragment(['codigo' => 'CENTRAL-ONLY']);
        $this->getJson('/api/v1/academic-periods?campus=VALLE')->assertOk()->assertJsonMissing(['codigo' => 'CENTRAL-ONLY']);
        $this->getJson('/api/v1/academic-periods?campus=UNKNOWN')->assertUnprocessable()->assertJsonValidationErrors('campus');
        $this->assertDatabaseHas('academic_periods', ['id' => $period->id, 'campus_id' => $period->campus_id]);
    }

    public function test_coordinator_can_create_the_same_period_code_in_different_campuses_but_not_twice_in_one(): void
    {
        $this->asCoordinator();
        $payload = ['codigo' => '2028-I', 'fecha_inicio' => '2028-04-01', 'fecha_fin' => '2028-08-01', 'estado' => 'PLANIFICACION'];

        $this->postJson('/api/v1/coordinator/academic-periods', $payload)->assertCreated()->assertJsonPath('data.sede.codigo', 'CENTRAL');
        $this->postJson('/api/v1/coordinator/academic-periods?campus=VALLE', $payload)->assertCreated()->assertJsonPath('data.sede.codigo', 'VALLE');
        $this->postJson('/api/v1/coordinator/academic-periods?campus=VALLE', $payload)->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $this->assertDatabaseCount('academic_periods', 2);
    }

    public function test_active_pre_enrollment_periods_are_selected_independently_by_campus(): void
    {
        $central = $this->campus(CampusCode::CENTRAL);
        $valle = $this->campus(CampusCode::VALLE);
        $centralPeriod = AcademicPeriod::factory()->forCampus($central)->create(['codigo' => 'CURRENT']);
        $vallePeriod = AcademicPeriod::factory()->forCampus($valle)->create(['codigo' => 'CURRENT']);

        $this->assertSame($centralPeriod->id, app(CurrentPreEnrollmentPeriod::class)->get($central)->id);
        $this->assertSame($vallePeriod->id, app(CurrentPreEnrollmentPeriod::class)->get($valle)->id);
        $this->assertSame($centralPeriod->id, app(ActivePreEnrollmentWindow::class)->currentPeriod($central)->id);
        $this->assertSame($vallePeriod->id, app(ActivePreEnrollmentWindow::class)->currentPeriod($valle)->id);
    }

    public function test_one_campus_without_an_enabled_period_does_not_block_the_other_and_ambiguity_is_rejected(): void
    {
        $central = $this->campus(CampusCode::CENTRAL);
        $valle = $this->campus(CampusCode::VALLE);
        AcademicPeriod::factory()->forCampus($central)->closed()->create(['codigo' => 'CENTRAL-CLOSED']);
        $vallePeriod = AcademicPeriod::factory()->forCampus($valle)->create(['codigo' => 'VALLE-OPEN']);

        $this->assertSame($vallePeriod->id, app(CurrentPreEnrollmentPeriod::class)->get($valle)->id);
        try {
            app(CurrentPreEnrollmentPeriod::class)->get($central);
            $this->fail('Una sede sin periodo habilitado no debe tomar el periodo de otra sede.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        AcademicPeriod::factory()->forCampus($valle)->create(['codigo' => 'VALLE-ALSO-OPEN']);
        $this->expectException(DomainException::class);
        app(CurrentPreEnrollmentPeriod::class)->get($valle);
    }

    public function test_direct_domain_operations_reject_cross_campus_student_and_period_pairs(): void
    {
        $student = Student::factory()->create();
        $vallePeriod = AcademicPeriod::factory()->forCampus($this->campus(CampusCode::VALLE))->create();

        $this->expectException(DomainException::class);
        app(PreEnrollmentPeriodValidator::class)->validate($vallePeriod, $student);
    }

    public function test_import_resolves_period_codes_inside_the_selected_campus_and_rejects_foreign_students(): void
    {
        $central = $this->campus(CampusCode::CENTRAL);
        $valle = $this->campus(CampusCode::VALLE);
        $centralStudent = Student::factory()->forCampus($central)->create(['codigo_universitario' => '0000000001']);
        $valleStudent = Student::factory()->forCampus($valle)->create(['codigo_universitario' => '0000000002']);
        AcademicPeriod::factory()->forCampus($central)->closed()->create(['codigo' => '2027-II']);
        $vallePeriod = AcademicPeriod::factory()->forCampus($valle)->closed()->create(['codigo' => '2027-II']);
        $course = Course::factory()->create(['codigo' => 'CMP101']);
        $validator = app(AcademicHistoryImportValidator::class);

        $valid = $validator->validate([[
            'row' => 2, 'codigo_universitario' => $valleStudent->codigo_universitario, 'codigo_curso' => $course->codigo,
            'codigo_periodo' => '2027-II', 'nota_final' => '15.00', 'estado' => AcademicHistoryStatus::APROBADO->value,
        ]], $valle);
        $this->assertTrue($valid['valid']);
        $this->assertSame($vallePeriod->id, $valid['rows'][0]['academic_period_id']);

        $foreignStudent = $validator->validate([[
            'row' => 2, 'codigo_universitario' => $centralStudent->codigo_universitario, 'codigo_curso' => $course->codigo,
            'codigo_periodo' => '2027-II', 'nota_final' => '15.00', 'estado' => AcademicHistoryStatus::APROBADO->value,
        ]], $valle);
        $this->assertFalse($foreignStudent['valid']);
        $this->assertSame('El estudiante no pertenece a la sede seleccionada.', $foreignStudent['errors'][0]['message']);
    }

    public function test_public_valle_registration_uses_original_active_state_and_login_flow(): void
    {
        $this->post('/register', [
            'campus' => CampusCode::VALLE->value,
            'codigo_universitario' => '9876543210',
            'nombres' => 'Estudiante',
            'apellidos' => 'Valle',
            'correo_institucional' => 'campus.valle@unitru.edu.pe',
        ])->assertRedirect('/login');

        $account = User::query()->where('correo_institucional', 'campus.valle@unitru.edu.pe')->firstOrFail();
        $this->assertSame(RecordStatus::ACTIVO, $account->estado);
        $this->assertSame(RecordStatus::ACTIVO, $account->student->estado);
        $this->assertSame(CampusCode::VALLE, $account->student->campus->codigo);

        $this->postJson('/api/v1/login', ['identifier' => $account->correo_institucional, 'password' => '9876543210'])
            ->assertOk()->assertJsonPath('data.user.estudiante.sede.codigo', CampusCode::VALLE->value);
        $this->assertNotNull($account->student->campus_id);
    }

    public function test_legacy_public_registration_without_campus_remains_active_in_central(): void
    {
        $this->post('/register', [
            'codigo_universitario' => '0123456789',
            'nombres' => 'Estudiante',
            'apellidos' => 'Central',
            'correo_institucional' => 'central.legacy@unitru.edu.pe',
        ])->assertRedirect('/login');

        $account = User::query()->where('correo_institucional', 'central.legacy@unitru.edu.pe')->firstOrFail();
        $this->assertSame(RecordStatus::ACTIVO, $account->estado);
        $this->assertSame(RecordStatus::ACTIVO, $account->student->estado);
        $this->assertSame(CampusCode::CENTRAL, $account->student->campus->codigo);
    }

    public function test_explicit_invalid_campus_and_campus_ids_are_not_silently_defaulted(): void
    {
        $this->asCoordinator();
        $payload = ['codigo' => '2029-I', 'fecha_inicio' => '2029-04-01', 'fecha_fin' => '2029-08-01', 'estado' => 'PLANIFICACION'];
        $this->postJson('/api/v1/coordinator/academic-periods?campus=NOT-A-CAMPUS', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/coordinator/academic-periods', $payload + ['campus_id' => 999999])->assertUnprocessable();
        $this->postJson('/api/v1/coordinator/academic-periods', $payload + ['campus' => CampusCode::VALLE->value])->assertUnprocessable();
        $this->assertDatabaseCount('academic_periods', 0);
    }

    public function test_coordinator_account_listing_and_valle_activation_use_the_selected_campus(): void
    {
        $this->asCoordinator();
        $payload = [
            'correo_institucional' => 'valle.account@unitru.edu.pe',
            'password' => 'test-password-123',
            'estudiante' => [
                'codigo_universitario' => 'VALLE00001',
                'nombres' => 'Nombre Ficticio',
                'apellidos' => 'Apellido Ficticio',
            ],
        ];

        $this->postJson('/api/v1/coordinator/accounts?campus=VALLE', $payload)->assertCreated()
            ->assertJsonPath('data.estudiante.sede.codigo', CampusCode::VALLE->value);
        $account = User::query()->where('correo_institucional', $payload['correo_institucional'])->firstOrFail();
        $this->assertSame(RecordStatus::ACTIVO, $account->estado);
        $this->assertSame(RecordStatus::ACTIVO, $account->student->estado);
        $this->getJson('/api/v1/coordinator/accounts?campus=CENTRAL')->assertOk()
            ->assertJsonMissing(['correo_institucional' => $payload['correo_institucional']]);
        $this->getJson('/api/v1/coordinator/accounts?campus=VALLE')->assertOk()
            ->assertJsonFragment(['correo_institucional' => $payload['correo_institucional']]);

        $account->student->update(['estado' => RecordStatus::INACTIVO]);
        $account->update(['estado' => RecordStatus::INACTIVO]);
        $this->patchJson('/api/v1/coordinator/accounts/'.$account->id.'?campus=VALLE', ['estado' => 'ACTIVO'])
            ->assertOk()->assertJsonPath('data.estado', RecordStatus::ACTIVO->value)
            ->assertJsonPath('data.estudiante.estado', RecordStatus::INACTIVO->value);
        $this->getJson('/api/v1/coordinator/accounts/'.$account->id.'?campus=CENTRAL')->assertNotFound();
    }

    public function test_campus_summary_returns_null_process_metrics_without_a_period(): void
    {
        Student::factory()->create();
        $this->asCoordinator()->getJson('/api/v1/coordinator/campus-summary')->assertOk()
            ->assertJsonPath('data.sede.codigo', CampusCode::CENTRAL->value)
            ->assertJsonPath('data.estudiantes_registrados', 1)
            ->assertJsonPath('data.estudiantes_activos', 1)
            ->assertJsonPath('data.periodo_disponible', false)
            ->assertJsonPath('data.prematriculas_enviadas', null)
            ->assertJsonPath('data.borradores', null)
            ->assertJsonPath('data.corrigiendo_prematricula_enviada', null)
            ->assertJsonPath('data.activos_sin_prematricula_registrada', null);
    }

    private function asCoordinator(): static
    {
        $coordinator = User::factory()->coordinator()->create();
        $this->withToken($coordinator->createToken('multi-campus-test')->plainTextToken);

        return $this;
    }

    private function campus(CampusCode $code): Campus
    {
        return Campus::query()->where('codigo', $code->value)->firstOrFail();
    }
}
