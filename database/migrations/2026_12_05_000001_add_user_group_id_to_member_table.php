<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('member', 'user_group_id')) {
            Schema::table('member', function (Blueprint $table): void {
                $table->unsignedInteger('user_group_id')->default(4)->after('application_id');
            });
        }

        Schema::table('member', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });

        if (! Schema::hasForeignKey('member', ['user_id'])) {
            Schema::table('member', function (Blueprint $table): void {
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasForeignKey('member', ['application_id'])) {
            Schema::table('member', function (Blueprint $table): void {
                $table->foreign('application_id')->references('application_id')->on('application')->cascadeOnDelete();
            });
        }

        if (! Schema::hasForeignKey('member', ['user_group_id'])) {
            Schema::table('member', function (Blueprint $table): void {
                $table->foreign('user_group_id')->references('user_group_id')->on('user_group')->restrictOnDelete();
            });
        }

        if (! Schema::hasIndex('member', 'member_user_application_unique', 'unique')) {
            Schema::table('member', function (Blueprint $table): void {
                $table->unique(['user_id', 'application_id'], 'member_user_application_unique');
            });
        }

        if (Schema::hasColumn('member', 'email')) {
            Schema::table('member', function (Blueprint $table): void {
                $table->dropColumn('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('member', 'member_user_application_unique', 'unique')) {
            Schema::table('member', function (Blueprint $table): void {
                $table->dropUnique('member_user_application_unique');
            });
        }

        foreach (['user_id', 'application_id', 'user_group_id'] as $column) {
            if (Schema::hasForeignKey('member', [$column])) {
                Schema::table('member', function (Blueprint $table) use ($column): void {
                    $table->dropForeign([$column]);
                });
            }
        }

        if (! Schema::hasColumn('member', 'email')) {
            Schema::table('member', function (Blueprint $table): void {
                $table->string('email')->nullable();
            });
        }

        Schema::table('member', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        if (Schema::hasColumn('member', 'user_group_id')) {
            Schema::table('member', function (Blueprint $table): void {
                $table->dropColumn('user_group_id');
            });
        }
    }
};
