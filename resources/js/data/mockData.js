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
            'Monitoring progres BO mulai dari penyampaian proposal, kesiapan ARKAS sekolah, PO, pengiriman barang, hingga pembayaran.',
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
            'Pelaporan progres pengadaan perangkat IFP tiap BO mulai dari proposal, ARKAS sekolah, PO, pengiriman barang, hingga pembayaran.',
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

export const ANSWER_OPTIONS = [
    { value: 'Belum', statusKey: 'belum_mulai', label: 'Belum', icon: 'bi-circle', weight: 0 },
    { value: 'Proses', statusKey: 'proses', label: 'Proses', icon: 'bi-arrow-repeat', weight: 0.5 },
    { value: 'Sudah', statusKey: 'selesai', label: 'Sudah', icon: 'bi-check-lg', weight: 1 },
    { value: 'Kendala', statusKey: 'kendala', label: 'Kendala', icon: 'bi-exclamation-triangle-fill', weight: 0.25 },
];

export const ANSWER_META = Object.fromEntries(ANSWER_OPTIONS.map((opt) => [opt.value, opt]));

export const REPORT_QUESTIONS = [
    {
        step: 1,
        key: 'Apakah proposal sudah tersampaikan?',
        label: 'Apakah proposal sudah tersampaikan?',
    },
    {
        step: 2,
        key: 'Apakah sekolah sudah membuat ARKAS?',
        label: 'Apakah sekolah sudah membuat ARKAS?',
    },
    {
        step: 3,
        key: 'Apakah barang yang kita tawarkan masuk ke dalam ARKAS sekolah?',
        label: 'Apakah barang yang kita tawarkan masuk ke dalam ARKAS sekolah?',
    },
    {
        step: 4,
        key: 'Apakah sudah PO?',
        label: 'Apakah sudah PO?',
    },
    {
        step: 5,
        key: 'Apakah sudah terkirim barang?',
        label: 'Apakah sudah terkirim barang?',
    },
    {
        step: 6,
        key: 'Apakah sudah terbayar?',
        label: 'Apakah sudah terbayar?',
    },
];
