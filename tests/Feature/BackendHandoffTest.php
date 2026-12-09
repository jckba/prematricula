<?php

namespace Tests\Feature;

use App\Enums\CampusCode;
use App\Enums\CoordinatorPosition;
use App\Models\Course;
use App\Models\User;
use App\Services\CurriculumSpreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\TestWith;
use Shuchkin\SimpleXLSXGen;
use Tests\TestCase;

class BackendHandoffTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([CampusCode::CENTRAL])]
    #[TestWith([CampusCode::VALLE])]
    public function test_complete_frontend_handoff_flow_through_versioned_api(CampusCode $campus): void
    {
        $this->travelTo('2026-10-16 15:00:00 UTC');
        $director = User::factory()->coordinator()->create();
        $secretary = User::factory()->coordinator(CoordinatorPosition::SECRETARIA)->create();
        $code = '0000000123';
        $this->post('/register', ['campus' => $campus->value, 'codigo_universitario' => $code,
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'correo_institucional' => 'handoff@unitru.edu.pe'])
            ->assertRedirect('/login');
        $directorToken = $this->login($director->correo_institucional);
        $secretaryToken = $this->login($secretary->correo_institucional);
        $studentToken = $this->login($code, $code);
        $this->asToken($directorToken);

        $context = '?campus='.$campus->value;
        $this->postJson('/api/v1/coordinator/academic-periods'.$context, ['codigo' => 'HISTORY', 'fecha_inicio' => '2026-04-01',
            'fecha_fin' => '2026-08-01', 'estado' => 'CERRADO'])->assertCreated();
        $periodId = $this->postJson('/api/v1/coordinator/academic-periods'.$context, ['codigo' => 'TARGET', 'fecha_inicio' => '2027-04-01',
            'fecha_fin' => '2027-08-01', 'estado' => 'PLANIFICACION'])->assertCreated()->json('data.id');
        $root = '/api/v1/coordinator/academic-periods/'.$periodId;
        $this->postJson($root.'/windows'.$context, ['tipo' => 'ORDINARIA', 'fecha_inicio' => '2026-10-16 09:00:00',
            'fecha_fin' => '2026-10-16 18:00:00', 'motivo' => 'Ordinary handoff window'])->assertCreated();
        $this->patchJson($root.$context, ['estado' => 'PREMATRICULA'])->assertOk();

        $file = $this->workbook('curriculum.xlsx', [CurriculumSpreadsheet::COLUMNS,
            ['BASE', 'Base course', 3, 1, 2, 0, 0, ''], ['ADV', 'Advanced course', 3, 3, 2, 1, 0, 'BASE']]);
        $preview = $this->post('/api/v1/coordinator/curriculum/validate', ['file' => $file])->assertOk()->json('data');
        $this->post('/api/v1/coordinator/curriculum/import', ['file' => $file, 'sha256' => $preview['sha256'],
            'catalog_fingerprint' => $preview['catalog_fingerprint']])->assertOk();
        $courseId = Course::query()->where('codigo', 'ADV')->sole()->id;
        $this->importResult($code, $context, 'EN_CURSO', null);

        $this->asToken($studentToken);
        $requestId = $this->postJson('/api/v1/student/pre-enrollment')->assertCreated()->json('data.id');
        $detailId = $this->postJson('/api/v1/student/pre-enrollment/courses', ['course_id' => $courseId])
            ->assertCreated()->json('data.detail_id');
        $firstRevision = $this->postJson('/api/v1/student/pre-enrollment/submit')->assertOk()->assertJsonPath('data.estado', 'ENVIADA')
            ->assertJsonPath('data.validacion_academica.estado', 'PENDIENTE_RESULTADOS')->json('data.current_revision_id');
        $firstPdf = $this->get('/api/v1/student/pre-enrollments/'.$requestId.'/receipt')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $firstPdf);
        file_put_contents(storage_path('framework/testing/handoff-receipt.pdf'), $firstPdf);

        $this->travel(1)->days();
        $this->asToken($studentToken);
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $secretaryToken = $this->login($secretary->correo_institucional);
        $studentToken = $this->login($code, $code);
        $this->asToken($secretaryToken);
        $this->importResult($code, $context, 'APROBADO', 15);
        $this->postJson($root.'/windows'.$context, ['tipo' => 'EXTRAORDINARIA', 'fecha_inicio' => '2026-10-17 09:00:00',
            'fecha_fin' => '2026-10-17 18:00:00', 'motivo' => 'Official results published'])->assertCreated();

        $this->asToken($studentToken);
        $this->postJson('/api/v1/student/pre-enrollments/'.$requestId.'/corrections')->assertOk();
        $this->patchJson('/api/v1/student/pre-enrollment/courses/'.$detailId.'/preference', ['preferencia_turno' => 'TARDE'])->assertOk();
        $this->postJson('/api/v1/student/pre-enrollment/submit')->assertOk()->assertJsonPath('data.revision_vigente.revision_number', 2);
        $this->get('/api/v1/student/pre-enrollments/'.$requestId.'/revisions/'.$firstRevision.'/receipt')->assertOk()->assertContent($firstPdf);
        $this->getJson('/api/v1/student/pre-enrollments/'.$requestId.'/revisions')->assertOk()->assertJsonCount(2, 'data');

        $this->asToken($secretaryToken);
        $this->getJson($root.'/demand'.$context)->assertOk()->assertJsonPath('data.cursos.0.registrada', 1)
            ->assertJsonPath('data.cursos.0.valida', 1)->assertJsonPath('data.cursos.0.tarde', 1);
        $this->getJson('/api/v1/coordinator/students/'.$code.'/academic'.$context.'&academic_period_id='.$periodId)
            ->assertOk()->assertJsonPath('data.prematricula.creditos_totales', 3);
        $this->patchJson($root.$context, ['estado' => 'CERRADO'])->assertOk();

        $this->assertDatabaseCount('pre_enrollment_revisions', 2);
        $this->assertDatabaseCount('academic_history_imports', 2);
    }

    private function login(string $identifier, string $password = 'password'): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/login', ['identifier' => $identifier, 'password' => $password])
            ->assertOk()->json('data.token');
    }

    private function asToken(string $token): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->withHeader('Accept', 'application/json');
    }

    private function importResult(string $code, string $context, string $state, ?int $grade): void
    {
        $file = $this->workbook('results.xlsx', [['codigo_universitario', 'codigo_curso', 'codigo_periodo', 'nota_final', 'estado'],
            [SimpleXLSXGen::raw($code), 'BASE', 'HISTORY', $grade, $state]]);
        $preview = $this->post('/api/v1/coordinator/academic-history/validate'.$context, ['file' => $file])->assertOk()->json('data');
        $this->post('/api/v1/coordinator/academic-history/import'.$context, ['file' => $file, 'sha256' => $preview['sha256'],
            'history_fingerprint' => $preview['history_fingerprint'], 'motivo' => 'Official result for handoff'])->assertOk();
    }

    /** @param list<list<mixed>> $rows */
    private function workbook(string $name, array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) SimpleXLSXGen::fromArray($rows));
    }
}
