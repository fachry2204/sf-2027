<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Members of a split sheet — mirrors the frontend Songwriter type.
     * Emails enable the "member can access the sheet" ownership rule.
     */
    public function up(): void
    {
        Schema::create('split_sheet_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('split_sheet_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->enum('role', ['author', 'composer', 'author_composer']);
            $table->string('email')->nullable();
            $table->decimal('share', 5, 2)->nullable();
            $table->string('ktp_num')->nullable();
            $table->string('phone')->nullable();
            $table->string('publisher')->nullable();
            $table->string('lmk')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('split_sheet_members');
    }
};
