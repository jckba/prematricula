<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->unsignedBigInteger('campus_id')->nullable());
        Schema::table('academic_periods', fn (Blueprint $table) => $table->unsignedBigInteger('campus_id')->nullable());

        $centralId = DB::table('campuses')->where('codigo', 'CENTRAL')->value('id');
        if ($centralId === null) {
            throw new RuntimeException('No existe la sede CENTRAL; no se asignaron registros.');
        }

        DB::table('students')->whereNull('campus_id')->update(['campus_id' => $centralId]);
        DB::table('academic_periods')->whereNull('campus_id')->update(['campus_id' => $centralId]);

        if (DB::table('students')->whereNull('campus_id')->exists() || DB::table('academic_periods')->whereNull('campus_id')->exists()) {
            throw new RuntimeException('Hay estudiantes o periodos sin sede; se abortan restricciones.');
        }

        Schema::table('students', function (Blueprint $table): void {
            $table->unsignedBigInteger('campus_id')->nullable(false)->change();
            $table->foreign('campus_id', 'students_campus_id_foreign')->references('id')->on('campuses')->restrictOnDelete();
            $table->index('campus_id', 'students_campus_id_index');
        });

        Schema::table('academic_periods', function (Blueprint $table): void {
            $table->dropUnique(['codigo']);
            $table->unsignedBigInteger('campus_id')->nullable(false)->change();
            $table->unique(['campus_id', 'codigo'], 'academic_periods_campus_codigo_unique');
            $table->foreign('campus_id', 'academic_periods_campus_id_foreign')->references('id')->on('campuses')->restrictOnDelete();
            $table->index('campus_id', 'academic_periods_campus_id_index');
        });
    }

    public function down(): void
    {
        $centralId = DB::table('campuses')->where('codigo', 'CENTRAL')->value('id');
        $valleId = DB::table('campuses')->where('codigo', 'VALLE')->value('id');
        $hasValleStudents = DB::table('students')->where('campus_id', $valleId)->exists();
        $hasVallePeriods = DB::table('academic_periods')->where('campus_id', $valleId)->exists();
        $duplicateCodes = DB::table('academic_periods')->select('codigo')->where('campus_id', $centralId)
            ->groupBy('codigo')->havingRaw('COUNT(*) > 1')->exists();

        if ($hasValleStudents || $hasVallePeriods || $duplicateCodes) {
            throw new RuntimeException('Rollback bloqueado: existen datos VALLE o códigos que colisionan. Requiere plan explícito de traslado y reconciliación, sin borrar datos.');
        }

        Schema::table('students', function (Blueprint $table): void {
            $table->dropForeign('students_campus_id_foreign');
            $table->dropIndex('students_campus_id_index');
            $table->dropColumn('campus_id');
        });
        Schema::table('academic_periods', function (Blueprint $table): void {
            $table->dropForeign('academic_periods_campus_id_foreign');
            $table->dropIndex('academic_periods_campus_id_index');
            $table->dropUnique('academic_periods_campus_codigo_unique');
            $table->dropColumn('campus_id');
            $table->unique('codigo');
        });
    }
};
