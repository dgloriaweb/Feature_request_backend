<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application', function (Blueprint $table): void {
            $table->string('slug')->nullable()->after('name')->unique('application_slug_unique');
        });
    }

    public function down(): void
    {
        Schema::table('application', function (Blueprint $table): void {
            $table->dropUnique('application_slug_unique');
            $table->dropColumn('slug');
        });
    }
};
