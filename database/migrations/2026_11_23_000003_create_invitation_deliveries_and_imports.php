<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per card image sent to a guest (WhatsApp Cloud). `batch` groups one "send" run.
        Schema::create('invitation_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wedding_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('design_id')->nullable()->constrained('invitation_designs')->nullOnDelete();
            $table->string('batch', 36)->index();
            $table->string('channel', 20)->default('whatsapp');
            $table->string('to', 30);
            $table->string('image_path');                 // public disk; the file, never the bytes in the DB
            $table->string('status', 20)->default('queued'); // queued, sending, sent, delivered, read, failed
            $table->string('provider_message_id')->nullable()->index();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
            $table->index(['wedding_id', 'guest_id', 'status']);
        });

        // Text taken from a document or a scanned card, kept so it can be reused. Files are not stored.
        Schema::create('invitation_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wedding_id')->constrained()->cascadeOnDelete();
            $table->foreignId('design_id')->nullable()->constrained('invitation_designs')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);                   // document, pdf, scan
            $table->string('source_name')->nullable();
            $table->json('paragraphs');                   // [{text, heading, kind, target}]
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_imports');
        Schema::dropIfExists('invitation_deliveries');
    }
};
