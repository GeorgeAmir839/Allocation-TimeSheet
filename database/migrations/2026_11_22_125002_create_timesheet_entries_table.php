<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('timesheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('vsts_id')->index();
            $table->decimal('hours', 6, 2);
            $table->string('resource_name', 150)->index();
            $table->string('project_name', 150)->index();
            $table->string('area_name')->index();
            $table->string('task_name', 500);
            $table->string('iteration_name')->nullable();
            $table->date('work_date')->index();
            $table->string('status', 10)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('timesheet_entries');
    }
};
