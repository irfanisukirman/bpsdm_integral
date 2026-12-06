<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LearningOrganizer extends Model
{
    public const TYPES = ['internal' => 'Internal', 'external' => 'External'];

    protected $fillable = ['name', 'type', 'platform', 'logo_path', 'description', 'portal_slug', 'brand_color', 'portal_active', 'show_collaboration_card',
        'institution_id', 'institution_municipality_id'];
    protected $casts = ['portal_active' => 'boolean', 'show_collaboration_card' => 'boolean'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function trainings()
    {
        return $this->hasMany(Training::class);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function institutionMunicipality()
    {
        return $this->belongsTo(InstitutionMunicipality::class);
    }

    public function directoryScope(): ?string
    {
        return $this->institution_municipality_id ? 'municipality' : ($this->institution_id ? 'province' : null);
    }

    public function directoryScopeName(): ?string
    {
        return $this->institutionMunicipality?->name ?? $this->institution?->name;
    }

    public function participantDirectory(): Builder
    {
        $query = User::withRoles(['participant'])->where('profile_category', 'asn');

        return match ($this->directoryScope()) {
            'municipality' => $query->where('institution_scope', 'municipality')
                ->where('institution_municipality_id', $this->institution_municipality_id),
            'province' => $query->where(fn ($scope) => $scope->where('institution_scope', 'province')->orWhereNull('institution_scope'))
                ->where('institution_id', $this->institution_id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function getLogoUrlAttribute(): string
    {
        return $this->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->logo_path)
            : asset('assets/img/favicon/inte.png');
    }
}
