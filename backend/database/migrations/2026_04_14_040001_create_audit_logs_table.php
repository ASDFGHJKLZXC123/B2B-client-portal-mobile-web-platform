<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // Who performed the action
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            // Who was affected (nullable — some actions have no specific target)
            $table->foreignId('target_id')->nullable()->constrained('users')->nullOnDelete();
            // Dot-namespaced action string, e.g. 'user.created', 'user.deactivated'
            $table->string('action');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['actor_id', 'created_at']);
            $table->index(['target_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
