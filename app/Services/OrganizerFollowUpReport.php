<?php

namespace App\Services;

use App\Models\AiGeneration;
use App\Models\EvaluationL1TextSummary;
use App\Models\EvaluationResultL1;
use App\Models\LevelOneRecapImport;
use App\Models\Training;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrganizerFollowUpReport
{
    public function __construct(private LevelOneEvaluationScores $scores) {}

    public function download(Training $training, ?EvaluationL1TextSummary $summary, ?AiGeneration $draft): BinaryFileResponse
    {
        $results = EvaluationResultL1::with('question')->where('training_id', $training->id)->whereNull('schedule_id')->get();
        $imports = LevelOneRecapImport::where('training_id', $training->id)->where('kind', 'penyelenggara')->latest('id')->get();
        $scores = $this->scores->calculate($results, $imports);
        $conclusion = $draft?->generated_content['conclusion'] ?? $summary?->conclusion;
        $followUp = $draft?->generated_content['follow_up'] ?? $summary?->follow_up;
        $sourceDate = ($draft?->generated_at ?? $summary?->reviewed_at)?->locale('id')->translatedFormat('d F Y H:i');
        $formatScore = static fn ($score) => $score === null ? 'Belum tersedia' : number_format($score, 1, ',', '.').'/100';

        $word = new PhpWord;
        $word->setDefaultFontName('Calibri');
        $word->setDefaultFontSize(11);
        $section = $word->addSection(['marginLeft' => 950, 'marginRight' => 950]);
        $section->addText('LAPORAN TINDAK LANJUT HASIL EVALUASI', ['bold' => true, 'size' => 16, 'color' => '14633F'], ['alignment' => 'center']);
        $section->addText('Penyelenggaraan Pelatihan · Evaluasi Level 1', ['bold' => true], ['alignment' => 'center']);
        $section->addText($training->nama_pelatihan, ['bold' => true], ['alignment' => 'center']);
        $section->addText('Angkatan '.$training->angkatan.' | '.$training->program_evaluasi.' | '.$training->bidang);
        $section->addText('Periode pelatihan: '.$training->tgl_mulai.' s.d. '.$training->tgl_selesai);
        $section->addText('Tanggal laporan: '.now()->locale('id')->translatedFormat('d F Y'));
        $section->addText($draft ? 'Status sumber: Draf AI, menunggu telaah penyelenggara.' : 'Status sumber: Rangkuman dan rencana tindak lanjut tersimpan.', ['italic' => true]);
        $section->addText('Tanggal rangkuman: '.($sourceDate ?? 'Belum tercatat'));
        if (! $draft && $summary?->reviewer) {
            $section->addText('Penelaah rangkuman: '.$summary->reviewer->name);
        }

        $section->addText('A. Dasar dan tujuan', ['bold' => true, 'color' => '14633F']);
        $section->addText('Peraturan LAN Nomor 2 Tahun 2021 tentang Penjaminan Mutu Pelatihan ASN dan Keputusan Kepala LAN Nomor 244/K.1/HKM.02.2 Tahun 2024 tentang Pedoman Penjaminan Mutu Pelatihan ASN. Matriks pemantauan mengacu pada Formulir 13 Anak Lampiran.');
        $section->addText('Laporan ini mendokumentasikan masukan peserta, rencana perbaikan penyelenggaraan, dan pemantauan realisasinya.');

        $section->addText('B. Hasil evaluasi dan temuan', ['bold' => true, 'color' => '14633F']);
        $section->addText('Rerata penyelenggara: '.$formatScore($scores['organizer'])
            .' | Responden teridentifikasi: '.$scores['respondentIds']->count().($scores['usesImport'] ? ' | Sumber skor: Rekap impor' : ' | Sumber skor: Form Integral'));
        $section->addText('Nilai diambil saat laporan diunduh.');
        $style = ['borderSize' => 5, 'borderColor' => 'B9CCC2', 'cellMargin' => 80];
        if ($scores['indicators']->isNotEmpty()) {
            $table = $section->addTable($style);
            $this->addRow($table, ['Indikator penyelenggara', 'Rerata', 'Jumlah jawaban'], true);
            foreach ($scores['indicators'] as $indicator) {
                $this->addRow($table, [$indicator['label'], $formatScore($indicator['average']), (string) ($indicator['responses'] ?? '-')]);
            }
        }
        foreach (preg_split('/\R/u', trim((string) $conclusion), -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $section->addText($line);
        }

        $section->addText('C. Matriks pemantauan tindak lanjut', ['bold' => true, 'color' => '14633F']);
        $section->addText('Rekomendasi diambil dari rencana tindak lanjut dalam rangkuman. Isi realisasi, tanggal pelaksanaan, penanggung jawab, serta status dan bukti setelah diverifikasi.');
        $table = $section->addTable($style);
        $this->addRow($table, ['No.', 'Rekomendasi', 'Tindak Lanjut', 'Waktu Pelaksanaan', 'Penanggung Jawab', 'Keterangan'], true);
        $actions = preg_split('/\R+/u', trim((string) $followUp), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($actions as $index => $action) {
            $action = preg_replace('/^\s*(?:\d+[.)]\s+|[-*•]\s+)/u', '', $action);
            $this->addRow($table, [(string) ($index + 1), $action, '', '', '', '']);
        }
        $section->addText('D. Verifikasi penyelenggara', ['bold' => true, 'color' => '14633F']);
        $section->addText('Tanggal verifikasi: ____________________');
        $section->addText('Nama, jabatan, dan tanda tangan: ____________________');

        $path = tempnam(sys_get_temp_dir(), 'tindak-lanjut-');
        $escaping = Settings::isOutputEscapingEnabled();
        try {
            Settings::setOutputEscapingEnabled(true);
            IOFactory::createWriter($word, 'Word2007')->save($path);
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        } finally {
            Settings::setOutputEscapingEnabled($escaping);
        }

        return response()->download($path, 'Laporan_Tindak_Lanjut_'.Str::slug($training->nama_pelatihan, '_').'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    private function addRow(\PhpOffice\PhpWord\Element\Table $table, array $cells, bool $header = false): void
    {
        $table->addRow(null, $header ? ['tblHeader' => true] : []);
        foreach ($cells as $value) {
            $table->addCell(null, $header ? ['bgColor' => 'E8F3EC'] : [])->addText($value, ['bold' => $header]);
        }
    }
}
