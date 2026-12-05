<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discussion', function (Blueprint $table): void {
            $table->increments('discussion_id');
            $table->unsignedInteger('entry_id');
            $table->unsignedInteger('member_id');
            $table->string('author_name');
            $table->unsignedInteger('user_group_id');
            $table->text('comment');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discussion');
    }
};
