<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application', function (Blueprint $table): void {
            $table->increments('application_id');
            $table->string('name');
            $table->string('url');
            $table->tinyint('status');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::table('member', function (Blueprint $table): void {
            $table->foreignId('user_id')
                ->nullable()
                ->after('member_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->unsignedInteger('application_id');
        });

        Schema::table('entry', function (Blueprint $table): void {
            $table->unsignedInteger('application_id');
        });
    }

    public function down(): void
    {
        Schema::table('entry', function (Blueprint $table): void {
            $table->dropColumn('application_id');
        });

        Schema::table('member', function (Blueprint $table): void {
            $table->dropColumn('application_id');
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::dropIfExists('application');
    }
};
