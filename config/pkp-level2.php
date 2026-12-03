<?php

return [
    'academic' => ['label' => 'Akademik', 'fields' => [
        'essay' => ['Penugasan Individu (Esai Agenda I, II, III)', 4, 'assignment'],
        'smart_governance' => ['Kuis Smart Governance', 2, 'quiz'],
        'group_assignment' => ['Penugasan Kelompok', 3, 'assignment'],
        'substance' => ['Evaluasi Substansi', 6, 'quiz'],
    ]],
    'field' => ['label' => 'Pembelajaran Lapangan', 'coach' => true, 'fields' => [
        'field_group' => ['Penugasan Kelompok Lesson Learnt Stula', 10],
        'field_individual' => ['Penugasan Individu Lesson Learnt Stula', 10],
    ]],
    'planning' => ['label' => 'Perencanaan Proyek Perubahan', 'coach' => true, 'fields' => [
        'plan_accuracy' => ['Ketepatan Rencana Aksi Perubahan', 4],
        'innovation' => ['Terobosan Inovatif', 4],
        'risk' => ['Tahapan Rencana Perubahan dan Pengendalian Risiko', 4],
        'resources' => ['Kejelasan Peta dan Pemanfaatan Sumber Daya Organisasi', 4],
        'competency_plan' => ['Rencana Strategi Pengembangan Kompetensi', 4],
    ]],
    'implementation' => ['label' => 'Implementasi Proyek Perubahan', 'fields' => [
        'achievement' => ['Capaian Hasil terhadap Rencana Perubahan', 5],
        'leadership' => ['Kepemimpinan Kinerja', 5],
        'benefit' => ['Kemanfaatan Aksi Perubahan', 6],
        'sustainability' => ['Keberlanjutan Aksi Perubahan', 3],
        'competency_action' => ['Pelaksanaan Strategi Pengembangan Kompetensi', 5],
        'elective' => ['Keterkaitan Mata Pelatihan Pilihan', 3],
        'dissemination' => ['Diseminasi dan Publikasi Aksi Perubahan', 3],
    ]],
    'behavior' => ['label' => 'Sikap Perilaku', 'fields' => [
        'sociometry' => ['Kerja sama, Kedisiplinan dan Kepemimpinan (Sosiometri)', 2],
        'initiative' => ['Kerja Sama dan Prakarsa (Pengampu Materi)', 3],
        'group_leadership' => ['Kepemimpinan Kerja Kelompok (Pengampu Materi)', 3],
        'discipline' => ['Kedisiplinan (Pengampu Materi)', 2],
        'organizer_discipline' => ['Kedisiplinan (Penyelenggara)', 2],
        'mentor_mapping' => ['Mentor / Penerimaan Hasil Pemetaan Sikap Perilaku Kepemimpinan', 0.5],
        'mentor_strategy' => ['Mentor / Ketepatan Strategi Pengembangan Potensi Diri', 0.5],
        'mentor_achievement' => ['Mentor / Capaian Pengembangan Potensi Diri', 0.5],
        'mentor_guidance' => ['Mentor / Mentoring Pengembangan Potensi Diri', 0.5],
        'coach_mapping' => ['Coach / Penginformasian Hasil Pemetaan Sikap Perilaku Kepemimpinan', 0.25],
        'coach_strategy' => ['Coach / Ketepatan Strategi Pengembangan Potensi Diri', 0.25],
        'coach_achievement' => ['Coach / Capaian Pengembangan Potensi Diri', 0.25],
        'coach_guidance' => ['Coach / Coaching Pengembangan Potensi Diri', 0.25],
    ]],
];
