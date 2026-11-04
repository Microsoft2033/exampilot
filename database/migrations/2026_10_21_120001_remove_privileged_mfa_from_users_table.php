<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['two_factor_secret', 'two_factor_enabled_at', 'two_factor_recovery_codes', 'two_factor_last_used_counter'] as $column) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', function (\Illuminate\Database\Schema\Blueprint $table) use ($column): void {
                    if ($column === 'two_factor_enabled_at') {
                        $table->timestamp($column)->nullable();
                    } elseif ($column === 'two_factor_last_used_counter') {
                        $table->unsignedBigInteger($column)->nullable();
                    } else {
                        $table->text($column)->nullable();
                    }
                });
            }
        }
    }

    public function down(): void
    {
        // The earlier MFA migration owns these columns; rolling back this compatibility migration must preserve them.
    }
};
