<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('category', function (Blueprint $table): void {
            $table->unique(['application_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::table('category', function (Blueprint $table): void {
            $table->dropUnique(['application_id', 'code']);
        });
    }
};
