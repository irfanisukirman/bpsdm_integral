<?php

namespace App\Services;

use App\Models\TrainingFinalQuiz;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class QuizQuestions
{
    private const QUESTION_HEADERS = ['Jenis Soal', 'Pertanyaan', 'Pilihan A', 'Pilihan B', 'Pilihan C', 'Pilihan D', 'Kunci Jawaban'];

    public function questionItem(array $input, ?string $id = null): array
    {
        $multiple = ($input['type'] ?? null) === 'multiple';
        $data = Validator::make($input, [
            'prompt' => ['required', 'string', 'max:2000'],
            'group' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(['multiple', 'boolean'])],
            'options' => ['exclude_unless:type,multiple', 'required', 'array', 'list', 'size:4'],
            'options.*' => ['required', 'string', 'max:500', 'distinct:ignore_case'],
            'correct' => ['required', 'integer', 'between:0,'.($multiple ? '3' : '1')],
        ])->validate();

        return [
            'id' => $id ?? (string) Str::uuid(),
            'prompt' => $data['prompt'],
            'group' => $data['group'] ?? null,
            'type' => $data['type'],
            'options' => $multiple ? $data['options'] : ['Benar', 'Salah'],
            'correct' => (int) $data['correct'],
        ];

    }

    public function template(string $filename = 'template-soal-level-2.xlsx')
    {
        return response()->streamDownload(function () {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet();
            $sheet->setTitle('Soal');
            $sheet->fromArray([...self::QUESTION_HEADERS, 'Rumpun']);
            $sheet->getStyle('A1:H1')->getFont()->setBold(true);
            $sheet->freezePane('A2');
            $sheet->getColumnDimension('B')->setWidth(50);
            foreach (['A', 'C', 'D', 'E', 'F', 'G', 'H'] as $column) {
                $sheet->getColumnDimension($column)->setWidth(20);
            }
            $instructions = $book->createSheet();
            $instructions->setTitle('Contoh');
            $instructions->fromArray([
                [...self::QUESTION_HEADERS, 'Rumpun'],
                ['Pilihan Ganda', 'Ibu kota Jawa Barat adalah?', 'Bandung', 'Bogor', 'Bekasi', 'Depok', 'A', 'Geografi'],
                ['Benar / Salah', 'Bandung berada di Jawa Barat.', null, null, null, null, 'Benar', 'Geografi'],
            ]);
            $instructions->getColumnDimension('B')->setWidth(50);
            $book->setActiveSheetIndex(0);
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function read(string $path): array
    {
        try {
            $reader = new XlsxReader();
            $sheets = $reader->listWorksheetInfo($path);
            $info = collect($sheets)->firstWhere('worksheetName', 'Soal');
            if (!$info || $info['totalRows'] > TrainingFinalQuiz::MAX_QUESTIONS + 1 || $info['totalColumns'] > 8) {
                throw ValidationException::withMessages(['question_file' => 'Gunakan lembar Soal dari template, dengan maksimal 100 baris soal dan 8 kolom.']);
            }
            $book = $reader->setLoadSheetsOnly('Soal')->load($path);
        } catch (\PhpOffice\PhpSpreadsheet\Exception $exception) {
            throw ValidationException::withMessages(['question_file' => 'File Excel tidak bisa dibaca. Gunakan template soal .xlsx.']);
        }

        try {
            $sheet = $book->getSheet(0);
            $rows = $sheet->rangeToArray('A1:H'.max(1, $info['totalRows']), null, false, false);
            $headers = array_shift($rows);
            if (array_slice($headers, 0, 7) !== self::QUESTION_HEADERS
                || !in_array($headers[7], [null, 'Rumpun'], true)) {
                throw ValidationException::withMessages(['question_file' => 'Judul kolom harus sama dengan template.']);
            }
            $items = [];
            foreach ($rows as $index => $row) {
                $row = array_map(fn ($value) => trim((string) $value), $row);
                if (!array_filter($row, fn ($value) => $value !== '')) {
                    continue;
                }
                foreach (range('A', 'H') as $column) {
                    if ($sheet->getCell($column.($index + 2))->isFormula()) {
                        throw ValidationException::withMessages(['question_file' => 'Baris '.($index + 2).' berisi rumus. Gunakan nilai teks biasa.']);
                    }
                }
                [$type, $prompt, $a, $b, $c, $d, $key, $group] = $row;
                $type = match (strtolower($type)) {
                    'pilihan ganda' => 'multiple',
                    'benar / salah', 'benar/salah', 'benar salah' => 'boolean',
                    default => '',
                };
                $answers = $type === 'multiple' ? ['a', 'b', 'c', 'd'] : ['benar', 'salah'];
                $correct = array_search(strtolower($key), $answers, true);
                if (!$type || $correct === false) {
                    throw ValidationException::withMessages(['question_file' => 'Jenis soal atau kunci jawaban tidak sesuai pada baris '.($index + 2).'.']);
                }
                try {
                    $items[] = $this->questionItem(['type' => $type, 'prompt' => $prompt, 'group' => $group === '' ? null : $group, 'options' => [$a, $b, $c, $d], 'correct' => $correct]);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['question_file' => 'Baris '.($index + 2).' tidak valid. Isi pertanyaan dan empat pilihan berbeda untuk Pilihan Ganda, sesuai batas panjang soal.']);
                }
            }
        } finally {
            $book->disconnectWorksheets();
        }

        if (!$items) {
            throw ValidationException::withMessages(['question_file' => 'Lembar Soal belum berisi pertanyaan.']);
        }
        return $items;
    }
}
