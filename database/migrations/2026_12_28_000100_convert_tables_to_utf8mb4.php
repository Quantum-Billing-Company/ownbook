<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL and MariaDB only: make sure the database and every table store full Unicode
 * (utf8mb4), so emoji and other 4-byte characters can be saved. Tables made by an older
 * setup or a host default of utf8 or latin1 are converted. Other databases are skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $charset = 'utf8mb4';
        $collation = (string) ($connection->getConfig('collation') ?: 'utf8mb4_unicode_ci');
        if (! str_starts_with($collation, 'utf8mb4')) {
            $collation = 'utf8mb4_unicode_ci';
        }

        $database = $connection->getDatabaseName();
        $prefix = $connection->getTablePrefix();

        try {
            $connection->statement("ALTER DATABASE `{$database}` CHARACTER SET {$charset} COLLATE {$collation}");
        } catch (Throwable) {
            // Some shared hosts don't let the site's user change the database itself; the tables are what matter.
        }

        $tables = $connection->select(
            'SELECT TABLE_NAME AS name, TABLE_COLLATION AS collation FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ?',
            [$database, 'BASE TABLE'],
        );

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($tables as $table) {
                if ($prefix !== '' && ! str_starts_with($table->name, $prefix)) {
                    continue;
                }
                $columns = $connection->select(
                    "SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CHARACTER_SET_NAME IS NOT NULL AND CHARACTER_SET_NAME <> 'utf8mb4'",
                    [$database, $table->name],
                );
                if (str_starts_with((string) $table->collation, 'utf8mb4') && (int) $columns[0]->n === 0) {
                    continue;
                }
                $connection->statement("ALTER TABLE `{$table->name}` CONVERT TO CHARACTER SET {$charset} COLLATE {$collation}");
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        // Converting back could lose emoji, so this is left as it is.
    }
};
