<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            $table->index(['action', 'sequence'], 'audit_events_action_sequence_index');
            $table->index(['actor_id', 'sequence'], 'audit_events_actor_id_sequence_index');
            $table->index('occurred_at', 'audit_events_occurred_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            $table->dropIndex('audit_events_action_sequence_index');
            $table->dropIndex('audit_events_actor_id_sequence_index');
            $table->dropIndex('audit_events_occurred_at_index');
        });
    }
};
