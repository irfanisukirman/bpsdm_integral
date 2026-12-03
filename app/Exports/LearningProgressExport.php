<?php

namespace App\Exports;

use App\Models\Training;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LearningProgressExport implements WithMultipleSheets
{
    public function __construct(
        private Training $training,
        private Collection $sections,
        private bool $byMunicipality,
        private ?string $selectedGroup = null,
    ) {}

    public function sheets(): array
    {
        return [
            new LearningProgressSheet($this->training, $this->sections, $this->byMunicipality, $this->selectedGroup),
            new LearningProgressSheet($this->training, $this->sections, $this->byMunicipality, $this->selectedGroup, grades: true),
        ];
    }
}
