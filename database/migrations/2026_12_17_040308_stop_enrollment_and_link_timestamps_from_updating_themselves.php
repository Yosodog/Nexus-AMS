<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Installs migrated on MariaDB before 10.10, where explicit_defaults_for_timestamp was off, gave
 * these columns DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, so any later update to the
 * row overwrote the enrollment or link time. This restores the intended plain NOT NULL column and
 * leaves every other install untouched.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const COLUMNS = [
        'direct_deposit_enrollments' => 'enrolled_at',
        'discord_accounts' => 'linked_at',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            if ($this->updatesItselfOnWrite($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL");
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }

    private function updatesItselfOnWrite(string $table, string $column): bool
    {
        return DB::table('information_schema.COLUMNS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->where('EXTRA', 'like', '%on update%')
            ->exists();
    }
};
