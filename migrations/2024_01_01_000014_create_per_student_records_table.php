<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional consumer migration template for PerStudentRecord. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('per_student_records', function (Blueprint $table) {
            $table->id();
            $table->string('aun', 9);
            $table->string('district_name')->nullable();
            $table->string('county')->nullable();
            $table->string('fiscal_year', 9);
            $table->decimal('adm', 18, 4)->nullable();
            $table->decimal('wadm', 18, 4)->nullable();
            $table->decimal('current_expenditure_per_adm', 18, 2)->nullable();
            $table->decimal('total_expenditure_per_adm', 18, 2)->nullable();
            $table->decimal('actual_instruction_expense', 18, 2)->nullable();
            $table->decimal('instruction_expense_per_wadm', 18, 2)->nullable();
            $table->json('availability')->nullable();
            $table->json('provenance')->nullable();
            $table->timestamps();
            $table->unique(['aun', 'fiscal_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('per_student_records');
    }
};
