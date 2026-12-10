<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');

        Schema::create('clauses', function (Blueprint $table) {
            $table->id();
            $table->string('source');                       // e.g. LN95-2018
            $table->unsignedInteger('regulation_number');
            $table->string('clause_ref');                   // e.g. "Reg 41(e)"
            $table->string('part')->nullable();
            $table->string('subheading')->nullable();
            $table->string('heading')->nullable();
            $table->text('text');
            $table->unsignedInteger('page')->nullable();
            $table->timestamps();

            $table->unique(['source', 'clause_ref']);
            $table->index('regulation_number');
        });

        // 768-dimension embeddings for semantic search (pgvector).
        DB::statement('ALTER TABLE clauses ADD COLUMN embedding vector(768)');
        DB::statement('CREATE INDEX clauses_embedding_idx ON clauses USING hnsw (embedding vector_cosine_ops)');

        // Postgres keeps this full-text column up to date by itself.
        DB::statement("ALTER TABLE clauses ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector('english', coalesce(heading, '') || ' ' || coalesce(subheading, '') || ' ' || text)) STORED");
        DB::statement('CREATE INDEX clauses_search_vector_idx ON clauses USING gin (search_vector)');
    }

    public function down(): void
    {
        Schema::dropIfExists('clauses');
    }
};
