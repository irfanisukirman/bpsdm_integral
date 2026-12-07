<?php

namespace App\Models\Concerns;

trait UsesLearningDatabase
{
    public function getTable()
    {
        $table = parent::getTable();
        $database = config('database.learning_database');

        if (!$database || str_contains($table, '.') || !in_array($this->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $table;
        }

        return $database.'.'.$table;
    }
}
