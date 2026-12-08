<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campuses', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 100);
            $table->timestamps();
        });

        $now = now();
        DB::table('campuses')->insert([
            ['codigo' => 'CENTRAL', 'nombre' => 'Sede Central', 'created_at' => $now, 'updated_at' => $now],
            ['codigo' => 'VALLE', 'nombre' => 'Sede Valle', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        if (DB::table('campuses')->where('codigo', 'VALLE')->where(function ($query): void {
            $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('students')->whereColumn('students.campus_id', 'campuses.id'))
                ->orWhereExists(fn ($subquery) => $subquery->selectRaw('1')->from('academic_periods')->whereColumn('academic_periods.campus_id', 'campuses.id'));
        })->exists()) {
            throw new RuntimeException('No se puede revertir: VALLE tiene estudiantes o periodos. Traslade o archive los datos mediante un procedimiento aprobado.');
        }

        Schema::dropIfExists('campuses');
    }
};
