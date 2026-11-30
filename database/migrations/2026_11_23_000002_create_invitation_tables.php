<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform library. Designs are JSON (see App\Invitations\Design); sizes in mm.
        Schema::create('invitation_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 40)->index();
            $table->decimal('width_mm', 6, 1);
            $table->decimal('height_mm', 6, 1);
            $table->json('design');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // A wedding's own copy of a template, edited independently.
        Schema::create('invitation_designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wedding_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('invitation_templates')->nullOnDelete();
            $table->string('name');
            $table->decimal('width_mm', 6, 1);
            $table->decimal('height_mm', 6, 1);
            $table->json('design');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['wedding_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_designs');
        Schema::dropIfExists('invitation_templates');
    }
};
