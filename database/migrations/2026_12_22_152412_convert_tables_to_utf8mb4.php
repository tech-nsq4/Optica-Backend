<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables created with a latin1 default reject Arabic in columns added later, so convert every table that is not utf8mb4.
     */
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $database = DB::getDatabaseName();
        $collation = (string) (DB::connection()->getConfig('collation') ?: 'utf8mb4_unicode_ci');

        $tables = collect(DB::select(
            "select TABLE_NAME as name from information_schema.TABLES
             where TABLE_SCHEMA = ? and TABLE_TYPE = 'BASE TABLE' and TABLE_COLLATION not like 'utf8mb4%'",
            [$database],
        ))->pluck('name')->merge(collect(DB::select(
            "select distinct c.TABLE_NAME as name from information_schema.COLUMNS c
             join information_schema.TABLES t on t.TABLE_SCHEMA = c.TABLE_SCHEMA and t.TABLE_NAME = c.TABLE_NAME and t.TABLE_TYPE = 'BASE TABLE'
             where c.TABLE_SCHEMA = ? and c.CHARACTER_SET_NAME is not null and c.CHARACTER_SET_NAME <> 'utf8mb4'",
            [$database],
        ))->pluck('name'))->unique()->values();

        if ($tables->isEmpty()) {
            return;
        }

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                DB::statement(sprintf('ALTER TABLE `%s` CONVERT TO CHARACTER SET utf8mb4 COLLATE %s', str_replace('`', '``', (string) $table), $collation));
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        //
    }
};
