<?php

namespace App\Support;

class AttendanceGrade
{
    public static function score(int $present, int $total): int
    {
        return $total > 0 ? (int) round($present / $total * 100) : 0;
    }

    public static function predicate(int $score): string
    {
        return match (true) {
            $score === 100 => 'SANGAT BAIK',
            $score >= 85 => 'BAIK',
            $score >= 75 => 'CUKUP',
            default => 'KURANG',
        };
    }
}
