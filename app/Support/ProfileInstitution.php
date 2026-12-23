<?php

namespace App\Support;

use App\Models\Institution;
use App\Models\InstitutionMunicipality;
use App\Models\InstitutionExternalOption;
use App\Models\InstitutionUnit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileInstitution
{
    public const SCOPES = [
        'province' => 'Pemerintah Provinsi Jawa Barat',
        'municipality' => 'Pemerintah Kabupaten/Kota Jawa Barat',
        'ministry' => 'Lingkup Kementerian',
        'outside_province' => 'Luar Jawa Barat',
    ];

    public static function municipalities(User $user)
    {
        return InstitutionMunicipality::where(fn ($query) => $query->where('is_active', true)
            ->orWhere('id', $user->institution_municipality_id))
            ->orderBy('name')->get();
    }

    public static function externalOptions(User $user)
    {
        return InstitutionExternalOption::where(fn ($query) => $query->where('is_active', true)
            ->orWhere('id', $user->institution_external_option_id))
            ->orderBy('name')->get();
    }

    public static function rules(Request $request, User $user): array
    {
        // Form lama hanya mengirim ID instansi master.
        if (! $request->has('institution_scope') && $request->filled('institution_id')) {
            $request->merge(['institution_scope' => 'province']);
        }

        if (!$request->has('institution_unit_id') && $request->integer('institution_id') === (int) $user->institution_id) {
            $request->merge(['institution_unit_id' => $user->institution_unit_id]);
        }
        return [
            'institution_scope' => ['required', Rule::in(array_keys(self::SCOPES))],
            'institution_id' => ['exclude_unless:institution_scope,province', 'required', 'integer',
                Rule::exists('institutions', 'id')->where('is_active', true)],
            'institution_unit_id' => ['exclude_unless:institution_scope,province', ...self::unitRules($request, $user)],
            'institution_municipality_id' => ['exclude_unless:institution_scope,municipality', 'required', 'integer',
                Rule::exists('institution_municipalities', 'id')->where(fn ($query) => $query
                    ->where(fn ($choices) => $choices->where('is_active', true)->orWhere('id', $user->institution_municipality_id)))],
            'institution_external_option_id' => ['exclude_unless:institution_scope,ministry,outside_province', 'required', 'integer',
                Rule::exists('institution_external_options', 'id')->where(fn ($query) => $query
                    ->where('kind', $request->input('institution_scope'))
                    ->where(fn ($choices) => $choices->where('is_active', true)->orWhere('id', $user->institution_external_option_id)))],
            'institution_name' => ['exclude_unless:institution_scope,municipality,outside_province', 'required', 'string', 'max:255'],
        ];
    }

    public static function unitRules(Request $request, User $user): array
    {
        return [
            Rule::requiredIf(fn () => InstitutionUnit::where('institution_id', $request->integer('institution_id'))
                ->whereNull('parent_id')->where('is_active', true)->exists()),
            'nullable',
            'integer',
            function ($attribute, $value, $fail) use ($request, $user) {
                $units = InstitutionUnit::where('institution_id', $request->integer('institution_id'))->get()->keyBy('id');
                $unit = $units->get($value);
                if (!$unit) {
                    $fail('Unit kerja harus berada di bawah instansi yang dipilih.');
                    return;
                }

                $existing = (int) $user->institution_unit_id === (int) $value
                    && (int) $user->institution_id === $request->integer('institution_id');
                $ancestor = $unit;
                while ($ancestor) {
                    if (!$ancestor->is_active) {
                        if (!$existing) $fail('Unit kerja yang dipilih sudah nonaktif.');
                        return;
                    }
                    $ancestor = $units->get($ancestor->parent_id);
                }
                if ($units->contains(fn ($child) => (int) $child->parent_id === (int) $unit->id && $child->is_active)) {
                    $fail('Pilih subunit kerja sampai tingkat terakhir yang tersedia.');
                }
            },
        ];
    }

    public static function attributes(array $validated): array
    {
        $institution = isset($validated['institution_id']) ? Institution::findOrFail($validated['institution_id']) : null;
        $external = isset($validated['institution_external_option_id']) ? InstitutionExternalOption::findOrFail($validated['institution_external_option_id']) : null;

        return [
            'institution_scope' => $validated['institution_scope'],
            'institution_id' => $institution?->id,
            'institution_unit_id' => $institution ? ($validated['institution_unit_id'] ?? null) : null,
            'institution_municipality_id' => $validated['institution_municipality_id'] ?? null,
            'institution_external_option_id' => $external?->id,
            'instansi' => $institution?->name ?? ($external?->kind === 'ministry' ? $external->name : $validated['institution_name']),
        ];
    }
}
