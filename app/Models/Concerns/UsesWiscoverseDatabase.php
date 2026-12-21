<?php

namespace App\Models\Concerns;

trait UsesWiscoverseDatabase
{
    public function getTable()
    {
        return $this->wiscoverseTable(parent::getTable());
    }

    protected function wiscoverseTable(string $table): string
    {
        $database = config('database.wiscoverse_database');

        if (!$database || str_contains($table, '.') || !in_array($this->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $table;
        }

        return $database.'.'.$table;
    }
}