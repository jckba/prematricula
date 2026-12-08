<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('academic_history_imports', 'campus_id')) {
            Schema::table('academic_history_imports', fn (Blueprint $table) => $table->unsignedBigInteger('campus_id')->nullable());
        }

        $centralId = DB::table('campuses')->where('codigo', 'CENTRAL')->value('id');
        if ($centralId === null) {
            throw new RuntimeException('No existe CENTRAL para atribuir las importaciones históricas.');
        }

        DB::table('academic_history_imports')->whereNull('campus_id')->update(['campus_id' => $centralId]);
        if (DB::table('academic_history_imports')->whereNull('campus_id')->exists()) {
            throw new RuntimeException('Hay importaciones de historial sin sede.');
        }

        $nullable = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'academic_history_imports')->where('COLUMN_NAME', 'campus_id')->value('IS_NULLABLE');
        if ($nullable === 'YES') {
            Schema::table('academic_history_imports', fn (Blueprint $table) => $table->unsignedBigInteger('campus_id')->nullable(false)->change());
        }

        if (! $this->hasForeignKey()) {
            Schema::table('academic_history_imports', fn (Blueprint $table) => $table->foreign('campus_id', 'academic_history_imports_campus_id_foreign')
                ->references('id')->on('campuses')->restrictOnDelete());
        }

        if (! $this->hasIndex()) {
            Schema::table('academic_history_imports', fn (Blueprint $table) => $table->index('campus_id', 'academic_history_imports_campus_id_index'));
        }
    }

    public function down(): void
    {
        $valleId = DB::table('campuses')->where('codigo', 'VALLE')->value('id');
        if (DB::table('academic_history_imports')->where('campus_id', $valleId)->exists()) {
            throw new RuntimeException('Rollback bloqueado: existen auditorías de importación VALLE.');
        }

        if (! Schema::hasColumn('academic_history_imports', 'campus_id')) {
            return;
        }

        if ($this->hasForeignKey()) {
            Schema::table('academic_history_imports', fn (Blueprint $table) => $table->dropForeign('academic_history_imports_campus_id_foreign'));
        }
        if ($this->hasIndex()) {
            Schema::table('academic_history_imports', fn (Blueprint $table) => $table->dropIndex('academic_history_imports_campus_id_index'));
        }
        Schema::table('academic_history_imports', fn (Blueprint $table) => $table->dropColumn('campus_id'));
    }

    private function hasForeignKey(): bool
    {
        return DB::table('information_schema.KEY_COLUMN_USAGE')->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'academic_history_imports')->where('COLUMN_NAME', 'campus_id')
            ->where('REFERENCED_TABLE_NAME', 'campuses')->exists();
    }

    private function hasIndex(): bool
    {
        return DB::table('information_schema.STATISTICS')->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'academic_history_imports')->where('INDEX_NAME', 'academic_history_imports_campus_id_index')->exists();
    }
};
