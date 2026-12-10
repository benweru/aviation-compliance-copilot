<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();          // e.g. PEL-2026-04817
            $table->foreignId('applicant_id')->constrained('users');
            $table->foreignId('inspector_id')->nullable()->constrained('users');
            $table->string('licence_type');
            $table->string('status')->index();
            $table->jsonb('declared');                     // what the applicant typed in the form
            $table->jsonb('extraction')->nullable();       // what was read from the documents
            $table->timestamp('submitted_at')->index();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->uuid('last_check_run_id')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('ai_mode')->nullable();         // live | offline
            $table->timestamps();
        });

        Schema::create('application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('original_name');
            $table->string('path');                        // on the private "local" disk, never public
            $table->string('mime');
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->jsonb('known_fields')->nullable();     // seeded synthetic docs only: the printed ground truth
            $table->timestamps();
        });

        Schema::create('status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('actor_id')->constrained('users');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->uuid('check_run_id')->index();
            $table->string('rule_code')->nullable();       // e.g. medical.expired (rule findings only)
            $table->string('source');                      // rule | ai
            $table->string('severity');
            $table->string('title');
            $table->text('detail');
            $table->foreignId('clause_id')->nullable()->constrained('clauses')->nullOnDelete();
            $table->string('clause_ref')->nullable();
            $table->text('clause_quote')->nullable();
            $table->boolean('verified')->default(false);
            $table->decimal('confidence', 4, 3)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('findings');
        Schema::dropIfExists('status_changes');
        Schema::dropIfExists('application_documents');
        Schema::dropIfExists('applications');
    }
};
