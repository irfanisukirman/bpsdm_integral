<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = ['learning_activities', 'learning_progress', 'learning_project_groups'];

    public function up(): void
    {
        $this->moveTables(false);
    }

    public function down(): void
    {
        $this->moveTables(true);
    }

    private function moveTables(bool $reverse): void
    {
        $connection = DB::connection();
        $learning = config('database.learning_database');

        if (!$learning || !in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $main = $connection->getDatabaseName();
        foreach ([$main, $learning] as $database) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/D', $database)) {
                throw new RuntimeException('Use only letters, digits, and underscores in database names.');
            }
        }
        if (strcasecmp($main, $learning) === 0) {
            throw new RuntimeException('The learning database must differ from the main database.');
        }

        if (!$reverse && !$connection->table('information_schema.SCHEMATA')->where('SCHEMA_NAME', $learning)->exists()) {
            $connection->statement("CREATE DATABASE IF NOT EXISTS `{$learning}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }

        [$source, $target] = $reverse ? [$learning, $main] : [$main, $learning];
        $existing = $connection->table('information_schema.TABLES')
            ->whereIn('TABLE_SCHEMA', [$source, $target])
            ->whereIn('TABLE_NAME', self::TABLES)
            ->get(['TABLE_SCHEMA', 'TABLE_NAME'])->groupBy('TABLE_SCHEMA');

        $sourceCount = $existing->get($source, collect())->count();
        $targetCount = $existing->get($target, collect())->count();
        if ($sourceCount === 0 && $targetCount === count(self::TABLES)) {
            return;
        }
        if ($sourceCount !== count(self::TABLES) || $targetCount !== 0) {
            throw new RuntimeException('Unexpected learning table layout. No tables were moved.');
        }

        $renames = array_map(
            fn (string $table) => "`{$source}`.`{$table}` TO `{$target}`.`{$table}`",
            self::TABLES,
        );
        $connection->statement('RENAME TABLE '.implode(', ', $renames));
    }
};
