<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(), // Ganti email jadi username
            'whatsapp' => fake()->phoneNumber(),
            'role' => 'admin_bidang',
            'bidang' => 'Bidang Pengembangan Kompetensi Teknis Inti',
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function withCompleteParticipantProfile(): static
    {
        return $this->state(fn () => [
            'profile_category' => 'asn',
            'nip' => fake()->unique()->numerify('18################'),
            'nik' => fake()->unique()->numerify('32##############'),
            'gender' => 'Perempuan',
            'birth_place' => 'Bandung',
            'birth_date' => '1990-01-01',
            'provinsi' => 'JAWA BARAT',
            'kota' => 'KOTA BANDUNG',
            'kecamatan' => 'COBLONG',
            'kelurahan' => 'DAGO',
            'address' => 'Jalan Uji',
            'institution_scope' => 'municipality',
            'institution_municipality_id' => \App\Models\InstitutionMunicipality::where('name', 'Kabupaten Bandung')->firstOrFail()->id,
            'instansi' => 'Instansi Uji',
            'jabatan' => 'Analis',
            'employment_status_id' => \App\Models\EmploymentStatus::where('code', 'PNS')->firstOrFail()->id,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
