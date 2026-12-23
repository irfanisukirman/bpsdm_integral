<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class InstitutionUnit extends Model
{
    protected $fillable = ['institution_id', 'parent_id', 'name', 'is_active', 'sort_order'];
    protected $casts = ['is_active' => 'boolean'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function parent() { return $this->belongsTo(self::class, 'parent_id'); }
    public function children() { return $this->hasMany(self::class, 'parent_id'); }
    public function users() { return $this->hasMany(User::class); }

    public static function ordered(): Collection
    {
        return self::orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
    }

    public function path(Collection $units): string
    {
        return implode(' / ', $this->pathNames($units));
    }

    public function pathNames(Collection $units): array
    {
        $names = [$this->name];
        $parent = $this->parent_id;
        while ($parent && ($unit = $units->get($parent))) {
            array_unshift($names, $unit->name);
            $parent = $unit->parent_id;
        }

        return $names;
    }

    public function subtreeIds(Collection $units): array
    {
        $ids = [$this->id];
        for ($index = 0; $index < count($ids); $index++) {
            foreach ($units->where('parent_id', $ids[$index]) as $child) {
                $ids[] = $child->id;
            }
        }

        return $ids;
    }
}
