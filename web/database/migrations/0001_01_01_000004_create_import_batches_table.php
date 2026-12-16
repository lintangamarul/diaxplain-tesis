<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('batch_name', 140);
            $table->string('original_filename', 200);
            $table->string('file_type', 16)->default('csv');
            $table->string('audience', 25)->default('awam');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('success_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('summary_stats')->nullable();
            $table->string('status', 20)->default('completed')->index();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::table('screenings', function (Blueprint $table) {
            $table->uuid('import_batch_id')->nullable()->after('user_id')->index();
            $table->foreign('import_batch_id')
                ->references('id')
                ->on('import_batches')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('screenings', function (Blueprint $table) {
            $table->dropForeign(['import_batch_id']);
            $table->dropColumn('import_batch_id');
        });

        Schema::dropIfExists('import_batches');
    }
};
