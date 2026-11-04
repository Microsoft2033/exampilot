<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'two_factor_secret' => fn (Blueprint $table) => $table->text('two_factor_secret')->nullable(),
            'two_factor_enabled_at' => fn (Blueprint $table) => $table->timestamp('two_factor_enabled_at')->nullable(),
            'two_factor_recovery_codes' => fn (Blueprint $table) => $table->text('two_factor_recovery_codes')->nullable(),
            'two_factor_last_used_counter' => fn (Blueprint $table) => $table->unsignedBigInteger('two_factor_last_used_counter')->nullable(),
            'admin_session_version' => fn (Blueprint $table) => $table->unsignedBigInteger('admin_session_version')->default(0),
        ];

        foreach ($columns as $column => $addColumn) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', $addColumn);
            }
        }

        DB::table('users')
            ->whereNull('two_factor_enabled_at')
            ->where(function ($query): void {
                $query->whereNotNull('two_factor_secret')
                    ->orWhereNotNull('two_factor_recovery_codes')
                    ->orWhereNotNull('two_factor_last_used_counter');
            })
            ->update([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_last_used_counter' => null,
            ]);
    }

    public function down(): void
    {
        if (DB::table('migrations')
            ->where('migration', '2026_10_21_120001_remove_privileged_mfa_from_users_table')
            ->exists()) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn([
                    'two_factor_secret',
                    'two_factor_enabled_at',
                    'two_factor_recovery_codes',
                    'two_factor_last_used_counter',
                ]);
            });
        }

        if (Schema::hasColumn('users', 'admin_session_version')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('admin_session_version');
            });
        }
    }
};
