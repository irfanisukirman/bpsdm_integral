<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = [
        'wiscoverse_categories', 'wiscoverse_knowledge', 'wiscoverse_authors',
        'wiscoverse_audience', 'wiscoverse_favorites', 'wiscoverse_revisions',
        'wiscoverse_posts', 'wiscoverse_likes', 'wiscoverse_post_saves', 'wiscoverse_comments',
    ];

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
        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $main = $connection->getDatabaseName();
        $wiscoverse = config('database.wiscoverse_database');
        foreach ([$main, $wiscoverse] as $database) {
            if (!is_string($database) || !preg_match('/^[a-zA-Z0-9_]+$/D', $database)) {
                throw new RuntimeException('Use only letters, digits, and underscores in database names.');
            }
        }

        if (strcasecmp($main, $wiscoverse) === 0 || strcasecmp((string) config('database.learning_database'), $wiscoverse) === 0) {
            throw new RuntimeException('Wiscoverse must use a different database from Integral and Learning.');
        }

        if (!$reverse && !$connection->table('information_schema.SCHEMATA')->where('SCHEMA_NAME', $wiscoverse)->exists()) {
            $connection->statement("CREATE DATABASE IF NOT EXISTS `{$wiscoverse}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }

        [$source, $target] = $reverse ? [$wiscoverse, $main] : [$main, $wiscoverse];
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
            throw new RuntimeException('Unexpected Wiscoverse table layout. No tables were moved.');
        }

        $renames = array_map(
            fn (string $table) => "`{$source}`.`{$table}` TO `{$target}`.`{$table}`",
            self::TABLES,
        );
        $connection->statement('RENAME TABLE '.implode(', ', $renames));
    }
};