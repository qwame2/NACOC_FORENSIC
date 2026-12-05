<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('drug_screening_medications') || !Schema::hasColumn('drug_screening_medications', 'prescription_source')) {
            return;
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `drug_screening_medications` MODIFY `prescription_source` VARCHAR(255) NULL');
        } else {
            Schema::table('drug_screening_medications', function (Blueprint $table) {
                $table->string('prescription_source', 255)->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('drug_screening_medications') || !Schema::hasColumn('drug_screening_medications', 'prescription_source')) {
            return;
        }

        DB::table('drug_screening_medications')
            ->whereNotNull('prescription_source')
            ->whereNotIn('prescription_source', ['doctor', 'otc', 'self_administered'])
            ->update(['prescription_source' => null]);

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `drug_screening_medications` MODIFY `prescription_source` ENUM('doctor', 'otc', 'self_administered') NULL");
        } else {
            Schema::table('drug_screening_medications', function (Blueprint $table) {
                $table->enum('prescription_source', ['doctor', 'otc', 'self_administered'])->nullable()->change();
            });
        }
    }
};

