<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedInteger('application_id')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable()->index();
            $table->string('event_type', 40);
            $table->string('details')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('origin', 512)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('accept_language')->nullable();
            $table->string('platform')->nullable();
            $table->boolean('is_mobile')->nullable();
            $table->timestamps();
            foreach (['user_id', 'application_id', 'event_type'] as $column) {
                $table->index([$column, 'created_at', 'id']);
            }
            $table->index('created_at');
        });
    }
};
