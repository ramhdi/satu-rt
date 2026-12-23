<?php

use App\Support\PgSchema;
use App\Support\Sync\SyncSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Append-only log of received documents. Never stores an image or a copy of the data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('persons');
            $table->string('document_type');
            $table->foreignUuid('family_card_id')->nullable()->constrained('family_cards');
            $table->date('issued_on')->nullable();
            $table->date('received_on');
            $table->foreignId('recorded_by')->constrained('users');
            SyncSchema::columns($table);

            $table->index(['person_id', 'document_type']);
            $table->index('family_card_id');
        });

        SyncSchema::attachTrigger('person_documents');
        PgSchema::inList('person_documents', 'document_type', ['ktp', 'kk', 'kia']);
        PgSchema::check('person_documents', 'person_documents_kk_requires_card_check',
            "document_type <> 'kk' OR family_card_id IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('person_documents');
    }
};
