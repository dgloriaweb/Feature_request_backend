<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $membership = ['user_id', 'application_id'];
        $hasDuplicates = DB::table('member')->useWritePdo()
            ->select($membership)
            ->groupBy(...$membership)
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicates) {
            throw new RuntimeException('Duplicate (user_id, application_id) pairs found in member. No member indexes were added.');
        }

        Schema::table('member', function (Blueprint $table) use ($membership): void {
            if (! Schema::hasIndex('member', $membership, 'unique')) {
                $table->unique($membership);
            }

            foreach (['application_id', 'user_group_id'] as $column) {
                if (! Schema::hasIndex('member', [$column])) {
                    $table->index($column);
                }
            }
        });
    }
};
