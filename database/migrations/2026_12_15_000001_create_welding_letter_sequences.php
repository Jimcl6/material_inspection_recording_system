<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('welding_letter_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('checksheet_type_id');
            $table->string('item_code', 50);
            $table->date('production_date');
            $table->string('machine_no', 20);
            $table->string('job_number', 50);
            $table->unique(
                ['checksheet_type_id', 'item_code', 'production_date', 'machine_no', 'job_number'],
                'welding_letter_sequences_origin_unique'
            );
        });

        Schema::table('welding_checksheets', function (Blueprint $table) {
            $table->foreignId('letter_sequence_id')->nullable()->constrained('welding_letter_sequences');
        });
    }

    public function down(): void
    {
        Schema::table('welding_checksheets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('letter_sequence_id');
        });

        Schema::dropIfExists('welding_letter_sequences');
    }
};
