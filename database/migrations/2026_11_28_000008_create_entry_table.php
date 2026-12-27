<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entry', function (Blueprint $table): void {
            $table->increments('entry_id');
            $table->unsignedInteger('member_id');
            $table->string('type');
            $table->string('title');
            $table->text('description');
            $table->unsignedInteger('category_id');
            $table->unsignedInteger('user_group_id');
            $table->unsignedInteger('status_id');
            $table->string('teacher_name')->nullable('');
            $table->string('teacher_instrument')->nullable('');
            $table->unsignedInteger('application_id');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }
};
