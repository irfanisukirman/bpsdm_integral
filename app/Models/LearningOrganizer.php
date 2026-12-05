<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningOrganizer extends Model
{
    public const TYPES = ['internal' => 'Internal', 'external' => 'External'];

    protected $fillable = ['name', 'type', 'platform', 'logo_path', 'description'];
}
