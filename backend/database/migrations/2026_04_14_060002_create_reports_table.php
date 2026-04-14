<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('type');                             // 'daily_transactions', 'monthly_summary'
            $table->enum('status', ['pending', 'processing', 'ready', 'failed'])->default('pending');
            $table->json('parameters');                         // {date, month, year, ...}
            $table->string('file_disk')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedInteger('file_size_bytes')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['type', 'status', 'created_at']);
            $table->index('generated_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
