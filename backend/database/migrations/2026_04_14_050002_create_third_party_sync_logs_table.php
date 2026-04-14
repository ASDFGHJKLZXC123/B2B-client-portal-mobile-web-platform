<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('third_party_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->enum('direction', ['outbound', 'inbound']);
            $table->string('entity_type')->nullable();          // 'account', 'transaction', etc.
            $table->unsignedBigInteger('entity_id')->nullable(); // our internal ID
            $table->string('external_id')->nullable();           // provider's ID
            $table->string('operation');                         // e.g. 'fetchAccount', 'fetchTransactions'
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->enum('status', ['success', 'failed']);
            $table->unsignedInteger('duration_ms');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['direction', 'status', 'created_at']);
            $table->index(['entity_type', 'entity_id']);
            $table->index('external_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_sync_logs');
    }
};
