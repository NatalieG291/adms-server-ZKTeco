<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fingerprints', function (Blueprint $table) {
            $table->unsignedInteger('template_index')->default(0);
            $table->boolean('duress')->default(false);
            $table->unsignedTinyInteger('bio_type')->nullable();
            $table->unsignedInteger('major_version')->nullable();
            $table->unsignedInteger('minor_version')->nullable();
            $table->unsignedInteger('format')->default(0);
        });

        Schema::table('faces', function (Blueprint $table) {
            $table->unsignedInteger('template_index')->default(0);
            $table->boolean('duress')->default(false);
            $table->unsignedTinyInteger('bio_type')->nullable();
            $table->unsignedInteger('major_version')->nullable();
            $table->unsignedInteger('minor_version')->nullable();
            $table->unsignedInteger('format')->default(0);
        });

        Schema::create('biometric_templates', function (Blueprint $table) {
            $table->id();
            $table->string('pin');
            $table->unsignedTinyInteger('bio_type');
            $table->unsignedInteger('biological_no')->default(0);
            $table->unsignedInteger('template_index')->default(0);
            $table->boolean('valid')->default(true);
            $table->boolean('duress')->default(false);
            $table->unsignedInteger('major_version')->nullable();
            $table->unsignedInteger('minor_version')->nullable();
            $table->unsignedInteger('format')->default(0);
            $table->longText('template');
            $table->string('device_id')->nullable();
            $table->timestamps();

            $table->unique(
                ['pin', 'bio_type', 'biological_no', 'template_index'],
                'biometric_templates_identity_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_templates');

        Schema::table('fingerprints', function (Blueprint $table) {
            $table->dropColumn([
                'template_index',
                'duress',
                'bio_type',
                'major_version',
                'minor_version',
                'format',
            ]);
        });

        Schema::table('faces', function (Blueprint $table) {
            $table->dropColumn([
                'template_index',
                'duress',
                'bio_type',
                'major_version',
                'minor_version',
                'format',
            ]);
        });
    }
};
