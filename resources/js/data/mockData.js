export const PROGRAMS = {
    revitalisasi: {
        id: 'revitalisasi',
        name: 'Program Revitalisasi',
        shortName: 'Revitalisasi',
        tagline: 'Revitalisasi Sarana, Prasarana & Infrastruktur Sekolah',
        badge: 'REVIT-2026',
        icon: 'bi-buildings-fill',
        accentHex: '#0d9488',
        secondaryHex: '#059669',
        description:
            'Monitoring progres BO mulai dari pengajuan proposal, penyusunan RAB, pelaksanaan pekerjaan, hingga serah terima ke sekolah.',
    },
    ifp: {
        id: 'ifp',
        name: 'Program IFP',
        shortName: 'IFP',
        tagline: 'Pengadaan & Implementasi Interactive Flat Panel Sekolah',
        badge: 'IFP-2026',
        icon: 'bi-display-fill',
        accentHex: '#4f46e5',
        secondaryHex: '#2563eb',
        description:
            'Pelaporan progres pengadaan perangkat IFP tiap BO mulai dari proposal, RAB, PO, pengiriman, hingga BAST sekolah.',
    },
};

export const STAGE_STATUSES = {
    belum_mulai: {
        value: 'belum_mulai',
        label: 'Belum Mulai',
        icon: 'bi-circle',
        weight: 0,
    },
    proses: {
        value: 'proses',
        label: 'Dalam Proses',
        icon: 'bi-arrow-repeat',
        weight: 0.5,
    },
    selesai: {
        value: 'selesai',
        label: 'Selesai',
        icon: 'bi-check-circle-fill',
        weight: 1,
    },
    kendala: {
        value: 'kendala',
        label: 'Kendala / Tertunda',
        icon: 'bi-exclamation-triangle-fill',
        weight: 0.25,
    },
};

export const MILESTONES = [
    {
        step: 1,
        key: 'proposal',
        title: 'Penyerahan Proposal',
        shortTitle: 'Proposal',
        icon: 'bi-file-earmark-text',
        subSteps: [
            { key: 'Penyusunan Dokumen Proposal', label: 'Penyusunan Dokumen Proposal' },
            { key: 'Penyerahan Proposal ke Sekolah', label: 'Penyerahan Proposal ke Sekolah' },
            { key: 'Proposal Diterima & Disetujui Sekolah', label: 'Proposal Diterima & Disetujui Sekolah' },
        ],
    },
    {
        step: 2,
        key: 'rab',
        title: 'Penyusunan & Approval RAB',
        shortTitle: 'RAB',
        icon: 'bi-calculator',
        subSteps: [
            { key: 'Perhitungan & Penyusunan Draft RAB', label: 'Perhitungan & Penyusunan Draft RAB' },
            { key: 'Review & Verifikasi RAB oleh BM', label: 'Review & Verifikasi RAB oleh BM' },
            { key: 'Persetujuan (Approval) Final RAB', label: 'Persetujuan (Approval) Final RAB' },
        ],
    },
    {
        step: 3,
        key: 'po',
        title: 'PO',
        shortTitle: 'PO',
        icon: 'bi-file-earmark-check',
        subSteps: [
            { key: 'Pembuatan PO', label: 'Pembuatan PO' },
            { key: 'Penyerahan PO ke Sekolah', label: 'Penyerahan PO ke Sekolah' },
            { key: 'PO Diterima dari Sekolah', label: 'PO Diterima dari Sekolah' },
        ],
    },
    {
        step: 4,
        key: 'pelaksanaan',
        title: 'Pengadaan / Pelaksanaan',
        shortTitle: 'Pelaksanaan',
        icon: 'bi-tools',
        subSteps: [
            { key: 'Persiapan Unit', label: 'Persiapan Unit' },
            { key: 'Pengerjaan Unit', label: 'Pengerjaan Unit' },
        ],
    },
    {
        step: 5,
        key: 'pengiriman',
        title: 'Pengiriman ke Sekolah',
        shortTitle: 'Pengiriman',
        icon: 'bi-truck',
        subSteps: [
            { key: 'Packing & Penjadwalan Armada', label: 'Packing & Penjadwalan Armada' },
            { key: 'Dalam Perjalanan Menuju Sekolah', label: 'Dalam Perjalanan Menuju Sekolah' },
            { key: 'Barang Tiba di Lokasi Sekolah', label: 'Barang Tiba di Lokasi Sekolah' },
        ],
    },
    {
        step: 6,
        key: 'bast',
        title: 'Barang Diterima Relasi (BAST)',
        shortTitle: 'Diterima (BAST)',
        icon: 'bi-patch-check',
        subSteps: [
            { key: 'Pemeriksaan Akhir Bersama Pihak Sekolah', label: 'Pemeriksaan Akhir Bersama Pihak Sekolah' },
            { key: 'Penandatanganan BAST oleh Relasi (Sekolah)', label: 'Penandatanganan BAST oleh Relasi (Sekolah)' },
            { key: 'Serah Terima Selesai & Arsip Final', label: 'Serah Terima Selesai & Arsip Final' },
        ],
    },
];
