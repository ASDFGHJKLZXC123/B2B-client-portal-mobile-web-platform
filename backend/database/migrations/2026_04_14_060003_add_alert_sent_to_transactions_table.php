<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->boolean('alert_sent')->default(false)->after('currency');
            $table->index(['account_id', 'alert_sent']); // fast lookup for pending alerts
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['account_id', 'alert_sent']);
            $table->dropColumn('alert_sent');
        });
    }
};
