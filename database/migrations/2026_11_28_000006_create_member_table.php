<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member', function (Blueprint $table): void {
            $table->increments('member_id');
            $table->unsignedBigInteger('user_id');
            $table->string('name');
            $table->unsignedInteger('application_id');
            $table->unsignedInteger('user_group_id');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }
};
