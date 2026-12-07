<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\SchoolStageReport;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class SchoolSeeder extends Seeder
{
    /**
     * Stage definitions matching the frontend 6-stage pipeline.
     *
     * @var array<int, array{key: string, subKeys: array<int, string>}>
     */
    private const STAGES = [
        [
            'key' => 'proposal',
            'subKeys' => ['proposal_susun', 'proposal_serah', 'proposal_terima'],
        ],
        [
            'key' => 'rab',
            'subKeys' => ['rab_draft', 'rab_review', 'rab_approval'],
        ],
        [
            'key' => 'po',
            'subKeys' => ['po_pembuatan', 'po_penyerahan', 'po_diterima'],
        ],
        [
            'key' => 'pelaksanaan',
            'subKeys' => ['pelaksanaan_persiapan', 'pelaksanaan_pengerjaan'],
        ],
        [
            'key' => 'pengiriman',
            'subKeys' => ['kirim_packing', 'kirim_jalan', 'kirim_tiba'],
        ],
        [
            'key' => 'bast',
            'subKeys' => ['bast_periksa', 'bast_ttd', 'bast_arsip'],
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (School::query()->exists()) {
            return;
        }

        $samples = [
            // Program Revitalisasi
            [
                'code' => 'REV-001',
                'program' => 'revitalisasi',
                'bo_id' => 'PKLT',
                'nama_sekolah' => 'SMAN 1 Klaten',
                'npsn' => '20309679',
                'kota' => 'Klaten',
                'nilai_program' => 'Rp 485.000.000',
                'completed' => 6,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-10',
            ],
            [
                'code' => 'REV-002',
                'program' => 'revitalisasi',
                'bo_id' => 'PKLT',
                'nama_sekolah' => 'SMPN 2 Klaten',
                'npsn' => '20309544',
                'kota' => 'Klaten',
                'nilai_program' => 'Rp 360.000.000',
                'completed' => 3,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-10-05',
            ],
            [
                'code' => 'REV-003',
                'program' => 'revitalisasi',
                'bo_id' => 'PJKT',
                'nama_sekolah' => 'SMAN 12 Jakarta Timur',
                'npsn' => '20103284',
                'kota' => 'Jakarta Timur',
                'nilai_program' => 'Rp 450.000.000',
                'completed' => 4,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-20',
            ],
            [
                'code' => 'REV-004',
                'program' => 'revitalisasi',
                'bo_id' => 'PJKT',
                'nama_sekolah' => 'SDN Menteng 03 Pagi',
                'npsn' => '20100219',
                'kota' => 'Jakarta Pusat',
                'nilai_program' => 'Rp 275.000.000',
                'completed' => 1,
                'issueStep' => 2,
                'issueNote' => 'Revisi harga satuan material pada RAB diminta oleh tim verifikasi BM.',
                'baseDate' => '2026-10-20',
            ],
            [
                'code' => 'REV-005',
                'program' => 'revitalisasi',
                'bo_id' => 'PBDG',
                'nama_sekolah' => 'SMKN 2 Bandung',
                'npsn' => '20219145',
                'kota' => 'Bandung',
                'nilai_program' => 'Rp 540.000.000',
                'completed' => 5,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-18',
            ],
            [
                'code' => 'REV-006',
                'program' => 'revitalisasi',
                'bo_id' => 'PSRB',
                'nama_sekolah' => 'SMKN 1 Surabaya',
                'npsn' => '20532205',
                'kota' => 'Surabaya',
                'nilai_program' => 'Rp 590.000.000',
                'completed' => 6,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-02',
            ],
            [
                'code' => 'REV-007',
                'program' => 'revitalisasi',
                'bo_id' => 'PMED',
                'nama_sekolah' => 'SMAN 1 Medan',
                'npsn' => '10210873',
                'kota' => 'Medan',
                'nilai_program' => 'Rp 465.000.000',
                'completed' => 2,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-10-18',
            ],
            [
                'code' => 'REV-008',
                'program' => 'revitalisasi',
                'bo_id' => 'PMKS',
                'nama_sekolah' => 'SMAN 5 Makassar',
                'npsn' => '40307381',
                'kota' => 'Makassar',
                'nilai_program' => 'Rp 440.000.000',
                'completed' => 4,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-25',
            ],

            // Program IFP
            [
                'code' => 'IFP-001',
                'program' => 'ifp',
                'bo_id' => 'PKLT',
                'nama_sekolah' => 'SMKN 2 Klaten',
                'npsn' => '20309691',
                'kota' => 'Klaten',
                'nilai_program' => '6 Unit IFP 75"',
                'completed' => 4,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-22',
            ],
            [
                'code' => 'IFP-002',
                'program' => 'ifp',
                'bo_id' => 'PJKT',
                'nama_sekolah' => 'SMAN 8 Jakarta',
                'npsn' => '20102568',
                'kota' => 'Jakarta Selatan',
                'nilai_program' => '6 Unit IFP 75"',
                'completed' => 6,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-08',
            ],
            [
                'code' => 'IFP-003',
                'program' => 'ifp',
                'bo_id' => 'PJKA',
                'nama_sekolah' => 'SMKN 26 Jakarta',
                'npsn' => '20103784',
                'kota' => 'Jakarta Timur',
                'nilai_program' => '8 Unit IFP 86"',
                'completed' => 3,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-10-10',
            ],
            [
                'code' => 'IFP-004',
                'program' => 'ifp',
                'bo_id' => 'PBDG',
                'nama_sekolah' => 'SMAN 3 Bandung',
                'npsn' => '20219309',
                'kota' => 'Bandung',
                'nilai_program' => '6 Unit IFP 75"',
                'completed' => 6,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-12',
            ],
            [
                'code' => 'IFP-005',
                'program' => 'ifp',
                'bo_id' => 'PSRB',
                'nama_sekolah' => 'SMAN 5 Surabaya',
                'npsn' => '20532248',
                'kota' => 'Surabaya',
                'nilai_program' => '6 Unit IFP 75"',
                'completed' => 5,
                'issueStep' => null,
                'issueNote' => '',
                'baseDate' => '2026-09-15',
            ],
            [
                'code' => 'IFP-006',
                'program' => 'ifp',
                'bo_id' => 'PMKS',
                'nama_sekolah' => 'SMAN 1 Makassar',
                'npsn' => '40307377',
                'kota' => 'Makassar',
                'nilai_program' => '6 Unit IFP 75"',
                'completed' => 2,
                'issueStep' => 3,
                'issueNote' => 'Menunggu penandatanganan PO oleh pihak sekolah.',
                'baseDate' => '2026-10-14',
            ],
        ];

        foreach ($samples as $item) {
            $school = School::query()->create([
                'code' => $item['code'],
                'program' => $item['program'],
                'bo_id' => $item['bo_id'],
                'nama_sekolah' => $item['nama_sekolah'],
                'npsn' => $item['npsn'],
                'kota' => $item['kota'],
                'nilai_program' => $item['nilai_program'],
                'last_reported_at' => '2026-12-06',
            ]);

            $base = Carbon::parse($item['baseDate']);

            foreach (self::STAGES as $index => $stage) {
                $stepNum = $index + 1;
                $startDate = $base->copy()->addDays($index * 6)->toDateString();
                $endDate = $base->copy()->addDays($index * 6 + 4)->toDateString();

                if ($item['issueStep'] === $stepNum) {
                    $status = 'kendala';
                    $tanggalMulai = $startDate;
                    $tanggalSelesai = null;
                    $catatan = $item['issueNote'];
                } elseif ($stepNum <= $item['completed']) {
                    $status = 'selesai';
                    $tanggalMulai = $startDate;
                    $tanggalSelesai = $endDate;
                    $catatan = 'Tahap telah diselesaikan dengan baik.';
                } elseif ($stepNum === $item['completed'] + 1) {
                    $status = 'proses';
                    $tanggalMulai = $startDate;
                    $tanggalSelesai = null;
                    $catatan = 'Sedang dalam proses koordinasi dan pelaksanaan.';
                } else {
                    $status = 'belum_mulai';
                    $tanggalMulai = null;
                    $tanggalSelesai = null;
                    $catatan = '';
                }

                $subSteps = [];
                foreach ($stage['subKeys'] as $subIdx => $subKey) {
                    if ($status === 'selesai') {
                        $subSteps[$subKey] = 'selesai';
                    } elseif ($status === 'proses') {
                        $subSteps[$subKey] = $subIdx === 0 ? 'selesai' : ($subIdx === 1 ? 'proses' : 'belum_mulai');
                    } elseif ($status === 'kendala') {
                        $subSteps[$subKey] = $subIdx === 0 ? 'selesai' : ($subIdx === 1 ? 'kendala' : 'belum_mulai');
                    } else {
                        $subSteps[$subKey] = 'belum_mulai';
                    }
                }

                SchoolStageReport::query()->create([
                    'school_id' => $school->id,
                    'stage_key' => $stage['key'],
                    'status' => $status,
                    'tanggal_mulai' => $tanggalMulai,
                    'tanggal_selesai' => $tanggalSelesai,
                    'catatan' => $catatan,
                    'sub_steps' => $subSteps,
                ]);
            }
        }
    }
}
