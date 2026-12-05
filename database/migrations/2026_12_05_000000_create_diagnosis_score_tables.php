<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('diagnosis', function (Blueprint $table) {
            $table->bigIncrements('diagnosis_id');
            $table->unsignedBigInteger('user_id');
            $table->date('diagnosis_date');
            $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->index('diagnosis_date');
        });

        Schema::create('diagnosis_label', function (Blueprint $table) {
            $table->bigIncrements('label_id');
            $table->unsignedBigInteger('diagnosis_id');
            $table->string('label_name', 100);
            $table->decimal('label_cscore', 8, 6);
            $table->foreign('diagnosis_id')->references('diagnosis_id')->on('diagnosis')->cascadeOnDelete();
            $table->unique(['diagnosis_id', 'label_name']);
        });

        Schema::create('diagnosis_symptom', function (Blueprint $table) {
            $table->bigIncrements('symptom_id');
            $table->unsignedBigInteger('diagnosis_id');
            $table->string('symptom_name', 100);
            $table->foreign('diagnosis_id')->references('diagnosis_id')->on('diagnosis')->cascadeOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('diagnosis_symptom');
        Schema::dropIfExists('diagnosis_label');
        Schema::dropIfExists('diagnosis');
    }
};
