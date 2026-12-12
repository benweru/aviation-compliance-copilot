<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_document_blobs', function (Blueprint $table) {
            $table->unsignedBigInteger('document_id')->primary();
            $table->foreign('document_id')->references('id')->on('application_documents')->cascadeOnDelete();
            $table->longText('content_base64');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_document_blobs');
    }
};
