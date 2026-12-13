<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** History of Analytics downloads (who, what scope, which filters). The file itself is not stored. */
    public function up(): void
    {
        Schema::create('analytics_exports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('scope', 10); // admin | artist
            $table->string('format', 10);
            $table->string('range_key', 10);
            $table->string('platform')->nullable();
            $table->string('filename');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_exports');
    }
};
