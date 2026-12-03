<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publishing_signing_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publishing_id')->constrained('publishings')->cascadeOnDelete();
            // Null while the sheet is new: it is created only when the round completes.
            $table->foreignId('split_sheet_id')->nullable()->constrained('split_sheets')->nullOnDelete();
            $table->unsignedInteger('round_no');
            $table->enum('status', ['open', 'completed', 'rejected', 'cancelled', 'expired'])->default('open');
            $table->dateTime('opened_at');
            $table->date('due_date');
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('rejected_by_signee_id')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->unique(['publishing_id', 'round_no']);
        });

        Schema::table('publishing_signees', function (Blueprint $table) {
            // Nullable: v1 signees predate rounds.
            $table->foreignId('signing_round_id')->nullable()->after('publishingid')
                ->constrained('publishing_signing_rounds')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('publishing_signees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signing_round_id');
        });

        Schema::dropIfExists('publishing_signing_rounds');
    }
};
