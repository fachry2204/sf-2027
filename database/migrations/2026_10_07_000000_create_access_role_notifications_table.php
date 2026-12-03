<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_role_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->string('category'); // aggregator | publishing | system
            $table->timestamps();

            $table->foreign('role_id')
                ->references('id')
                ->on('access_roles')
                ->onDelete('cascade');

            $table->unique(['role_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_role_notifications');
    }
};
