<?php
/**
 * Seed data contoh Aplikasi Amin.
 * Jalankan dari terminal: php database/seed.php
 */

require_once __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$tables = [
    'activity_log', 'prayer_cache', 'access_requests', 'service_requests', 'announcements', 'events',
    'asset_maintenance', 'assets', 'qurban_participants', 'qurban_animals', 'qurban_seasons',
    'ziswaf_distributions', 'ziswaf_records', 'donations', 'letters', 'journal_lines', 'journals',
    'accounts', 'bank_accounts', 'jamaah', 'users', 'settings',
];
foreach ($tables as $table) {
    $pdo->exec("TRUNCATE TABLE `{$table}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$settings = settings_defaults();
$settings['schema_version'] = APP_SCHEMA_VERSION;
$settings['masjid_name'] = 'Masjid Jami\' Nusantara';
$settings['tagline'] = 'Masjid Makmur, Jamaah Sejahtera';
$settings['address'] = 'Jl. Masjid Raya No. 17, Kel. Taba Pingin, Kec. Lubuklinggau Timur';
$settings['city'] = 'Megang Sakti';
$settings['province'] = 'Musi Rawas';
$settings['postal_code'] = '31626';
$settings['phone'] = '(0733) 451-217';
$settings['whatsapp'] = '6281234567890';
$settings['admin_whatsapp'] = '6281234567890';
$settings['email'] = 'sekretariat@masjidnusantara.id';
$settings['latitude'] = '-3.037900';
$settings['longitude'] = '103.025400';
$settings['simas_id'] = 'MASJID-1674-0032';
$settings['simas_status'] = 'Data profil terisi';
$settings['founded_year'] = '1987';
$settings['capacity'] = '450';
$settings['land_area'] = '1.250 m²';
$settings['about'] = 'Masjid Jami\' Nusantara berdiri sejak tahun 1987 sebagai rumah bersama umat. Kami mengelola ibadah, dakwah, pendidikan, sosial, dan pemberdayaan jamaah dengan amanah serta transparan.';
$settings['mission'] = 'Menyelenggarakan ibadah dengan nyaman dan tertib.|Membina ilmu, akhlak, dan ukhuwah jamaah.|Menguatkan kepedulian sosial dan pemberdayaan ekonomi umat.|Mengelola amanah keuangan secara profesional dan transparan.';

$settingStmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)');
foreach ($settings as $key => $value) {
    $settingStmt->execute([$key, $value]);
}

$users = [
    ['H. Ahmad Fauzi', 'admin@amin.id', '081234567890', password_hash('admin123', PASSWORD_BCRYPT), 'admin'],
    ['Muhammad Rizki', 'takmir@amin.id', '081234567891', password_hash('admin123', PASSWORD_BCRYPT), 'takmir'],
    ['Siti Aminah, S.E.', 'bendahara@amin.id', '081234567892', password_hash('admin123', PASSWORD_BCRYPT), 'bendahara'],
];
$userStmt = $pdo->prepare('INSERT INTO users (name, email, phone, password, role) VALUES (?, ?, ?, ?, ?)');
$userIds = [];
foreach ($users as $user) {
    $userStmt->execute($user);
    $userIds[$user[1]] = (int) $pdo->lastInsertId();
}

$accounts = [
    ['1001', 'Kas Masjid', 'asset', 1, 'Uang tunai di masjid'],
    ['1002', 'Bank Masjid', 'asset', 1, 'Rekening bank masjid'],
    ['1003', 'Piutang', 'asset', 0, 'Piutang kegiatan'],
    ['1201', 'Aset Tetap Masjid', 'asset', 0, 'Bangunan, tanah, dan aset tetap'],
    ['1202', 'Hewan Kurban', 'asset', 0, 'Hewan kurban yang telah dibeli'],
    ['2001', 'Utang', 'liability', 0, 'Kewajiban masjid'],
    ['2002', 'Dana ZISWAF', 'liability', 0, 'Dana amanah zakat, infak, sedekah, wakaf'],
    ['2003', 'Dana Kurban', 'liability', 0, 'Dana amanah peserta kurban'],
    ['3001', 'Saldo Awal', 'equity', 0, 'Saldo awal pembukuan'],
    ['3002', 'Surplus/Defisit', 'equity', 0, 'Akumulasi surplus defisit'],
    ['4001', 'Infak dan Sedekah', 'income', 0, 'Penerimaan infak dan sedekah'],
    ['4002', 'Donasi Pembangunan', 'income', 0, 'Donasi pembangunan dan renovasi'],
    ['4003', 'Pendapatan Lain', 'income', 0, 'Penerimaan lain-lain'],
    ['5001', 'Beban Operasional', 'expense', 0, 'Listrik, air, honor, dan operasional'],
    ['5002', 'Pemeliharaan dan Perbaikan', 'expense', 0, 'Perawatan sarana masjid'],
    ['5003', 'Kegiatan dan Dakwah', 'expense', 0, 'Kajian, kegiatan, dan dakwah'],
    ['5004', 'Penyaluran ZISWAF', 'expense', 0, 'Penyaluran dana infak dan sedekah'],
];
$accStmt = $pdo->prepare('INSERT INTO accounts (code, name, type, is_cash, description) VALUES (?, ?, ?, ?, ?)');
$acc = [];
foreach ($accounts as $account) {
    $accStmt->execute($account);
    $acc[$account[0]] = (int) $pdo->lastInsertId();
}

$banks = [
    ['Bank Syariah Indonesia', '7210 8899 017', 'Masjid Jami\' Nusantara', 'KCP Lubuklinggau', 1],
    ['Bank Mandiri', '161-00-0987654-3', 'Masjid Jami\' Nusantara', 'KCP Lubuklinggau', 2],
    ['Bank Rakyat Indonesia', '0032-01-045678-30-1', 'Masjid Jami\' Nusantara', 'KCP Lubuklinggau', 3],
];
$bankStmt = $pdo->prepare('INSERT INTO bank_accounts (bank_name, account_number, account_holder, branch, sort_order) VALUES (?, ?, ?, ?, ?)');
$bankIds = [];
foreach ($banks as $bank) {
    $bankStmt->execute($bank);
    $bankIds[] = (int) $pdo->lastInsertId();
}

create_journal('2026-01-01', 'Saldo awal pembukuan masjid', [
    ['account_id' => $acc['1001'], 'debit' => 12500000, 'credit' => 0, 'memo' => 'Saldo kas awal'],
    ['account_id' => $acc['1002'], 'debit' => 178450000, 'credit' => 0, 'memo' => 'Saldo bank awal'],
    ['account_id' => $acc['1201'], 'debit' => 1450000000, 'credit' => 0, 'memo' => 'Aset tetap masjid'],
    ['account_id' => $acc['3001'], 'debit' => 0, 'credit' => 1640950000, 'memo' => 'Saldo awal'],
], 'opening', null, 'AWAL-2026', $userIds['admin@amin.id']);

$genericTransactions = [
    ['2026-05-05', 'Infaq Jumat dan sedekah jamaah', $acc['1002'], $acc['4001'], 4250000, 'Bank'],
    ['2026-05-09', 'Honor petugas dan kebersihan masjid', $acc['5001'], $acc['1002'], 1850000, 'Bank'],
    ['2026-05-17', 'Perawatan sound system ruang utama', $acc['5002'], $acc['1002'], 950000, 'Bank'],
    ['2026-05-24', 'Konsumsi kajian rutin Ahad', $acc['5003'], $acc['1001'], 350000, 'Kas'],
    ['2026-06-06', 'Infaq Jumat dan kotak amal', $acc['1002'], $acc['4001'], 3875000, 'Bank'],
    ['2026-06-12', 'Tagihan listrik dan air', $acc['5001'], $acc['1002'], 1475000, 'Bank'],
    ['2026-06-21', 'Santunan anak yatim bulanan', $acc['5003'], $acc['1002'], 1250000, 'Bank'],
    ['2026-07-03', 'Infaq Jumat dan sedekah jamaah', $acc['1002'], $acc['4001'], 4150000, 'Bank'],
    ['2026-07-10', 'Perbaikan karpet dan lampu aula', $acc['5002'], $acc['1002'], 2100000, 'Bank'],
    ['2026-07-18', 'Honor imam dan muazin', $acc['5001'], $acc['1002'], 2400000, 'Bank'],
    ['2026-07-26', 'Kegiatan buka bersama remaja masjid', $acc['5003'], $acc['1001'], 275000, 'Kas'],
    ['2026-08-01', 'Infaq Jumat dan kotak amal', $acc['1002'], $acc['4001'], 4520000, 'Bank'],
    ['2026-08-08', 'Tagihan listrik, air, dan internet', $acc['5001'], $acc['1002'], 1675000, 'Bank'],
    ['2026-08-15', 'Pemeliharaan taman dan tempat wudhu', $acc['5002'], $acc['1002'], 1875000, 'Bank'],
    ['2026-08-23', 'Tabligh akbar dan konsumsi jamaah', $acc['5003'], $acc['1002'], 2850000, 'Bank'],
    ['2026-09-04', 'Infaq Jumat dan sedekah jamaah', $acc['1002'], $acc['4001'], 4385000, 'Bank'],
    ['2026-09-11', 'Honor petugas dan operasional', $acc['5001'], $acc['1002'], 1950000, 'Bank'],
    ['2026-09-19', 'Renovasi kanopi serambi masjid', $acc['5002'], $acc['1002'], 3750000, 'Bank'],
    ['2026-09-27', 'Donasi pembangunan ruang kelas TPQ', $acc['1002'], $acc['4002'], 15000000, 'Bank'],
    ['2026-10-02', 'Infaq Jumat dan kotak amal', $acc['1002'], $acc['4001'], 4650000, 'Bank'],
    ['2026-10-10', 'Pembelian perlengkapan jenazah', $acc['5002'], $acc['1002'], 1750000, 'Bank'],
    ['2026-10-16', 'Listrik, air, dan internet', $acc['5001'], $acc['1002'], 1525000, 'Bank'],
    ['2026-10-25', 'Kajian akbar dan konsumsi', $acc['5003'], $acc['1002'], 2250000, 'Bank'],
    ['2026-11-01', 'Infaq Jumat bulan November', $acc['1002'], $acc['4001'], 5120000, 'Bank'],
    ['2026-11-05', 'Perawatan AC dan ruang utama', $acc['5002'], $acc['1002'], 1950000, 'Bank'],
    ['2026-11-08', 'Honor imam, muazin, dan petugas', $acc['5001'], $acc['1002'], 2700000, 'Bank'],
];

foreach ($genericTransactions as $index => $trx) {
    [$date, $desc, $debitAccount, $creditAccount, $amount, $channel] = $trx;
    $debitAccount = (int) $debitAccount;
    $creditAccount = (int) $creditAccount;
    $isExpense = in_array($debitAccount, [$acc['5001'], $acc['5002'], $acc['5003']], true);
    create_journal($date, $desc, [
        ['account_id' => $debitAccount, 'debit' => $amount, 'credit' => 0, 'memo' => $desc],
        ['account_id' => $creditAccount, 'debit' => 0, 'credit' => $amount, 'memo' => $desc],
    ], $isExpense ? 'expense' : 'income', null, 'TRX-' . str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT), $userIds['bendahara@amin.id']);
}

$donationData = [
    ['DON-2026-0001', 'Ahmad Subki', '081298765401', 'infak', 500000, '2026-06-14', 'verified', 0, 'Infaq pembangunan kegiatan remaja'],
    ['DON-2026-0002', 'Hamba Allah', '', 'sedekah', 1500000, '2026-07-02', 'verified', 1, 'Sedekah untuk santunan yatim'],
    ['DON-2026-0003', 'PT Cahaya Nusantara', '081298765402', 'pembangunan', 5000000, '2026-08-21', 'verified', 0, 'Donasi renovasi serambi'],
    ['DON-2026-0004', 'Siti Khadijah', '081298765403', 'zakat', 2500000, '2026-09-05', 'verified', 0, 'Zakat maal'],
    ['DON-2026-0005', 'Abdul Rahman', '081298765404', 'wakaf', 3000000, '2026-10-17', 'verified', 0, 'Wakaf pembelian kitab'],
    ['DON-2026-0006', 'Aisyah Putri', '081234567893', 'infak', 750000, date('Y-m-d'), 'pending', 0, 'Infak operasional masjid'],
    ['DON-2026-0007', 'Budi Santoso', '081298765405', 'zakat', 1200000, date('Y-m-d'), 'pending', 0, 'Zakat penghasilan'],
    ['DON-2026-0008', 'Lina Marlina', '081298765406', 'sedekah', 300000, date('Y-m-d', strtotime('-1 day')), 'rejected', 0, 'Bukti transfer tidak terbaca'],
];
$donationStmt = $pdo->prepare('INSERT INTO donations (receipt_no, donor_name, donor_phone, user_id, donation_type, amount, bank_account_id, transfer_date, status, is_anonymous, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$verifiedDonationIds = [];
foreach ($donationData as $d) {
    $uid = null;
    $donationStmt->execute([$d[0], $d[1], $d[2] ?: null, $uid, $d[3], $d[4], $bankIds[0], $d[5], $d[6], $d[7], $d[8]]);
    $id = (int) $pdo->lastInsertId();
    if ($d[6] === 'verified') {
        verify_donation($id, $userIds['admin@amin.id']);
        $verifiedDonationIds[] = $id;
    }
}

record_ziswaf([
    'type' => 'zakat',
    'muzakki' => 'H. Sulaiman Abdullah',
    'phone' => '081367890123',
    'amount' => 3500000,
    'received_date' => '2026-10-24',
    'notes' => 'Zakat maal diserahkan langsung ke sekretariat',
], $userIds['bendahara@amin.id']);

record_ziswaf([
    'type' => 'infak',
    'muzakki' => 'Jamaah Jumat',
    'amount' => 1200000,
    'received_date' => '2026-10-30',
    'notes' => 'Infaq Jumat pekan keempat',
], $userIds['bendahara@amin.id']);

record_ziswaf([
    'type' => 'wakaf',
    'muzakki' => 'Keluarga H. Marzuki',
    'amount' => 2000000,
    'received_date' => '2026-09-30',
    'notes' => 'Wakaf uang untuk pengembangan perpustakaan',
], $userIds['bendahara@amin.id']);

record_ziswaf_distribution([
    'type' => 'zakat',
    'recipient' => '40 mustahik Kecamatan Lubuklinggau Timur',
    'amount' => 2000000,
    'distribution_date' => '2026-10-30',
    'description' => 'Penyaluran zakat maal berupa paket sembako dan bantuan pendidikan',
], $userIds['bendahara@amin.id']);

record_ziswaf_distribution([
    'type' => 'infak',
    'recipient' => 'Santri dan anak yatim binaan masjid',
    'amount' => 800000,
    'distribution_date' => '2026-11-02',
    'description' => 'Bantuan perlengkapan sekolah',
], $userIds['bendahara@amin.id']);

$season = $pdo->prepare('INSERT INTO qurban_seasons (year, title, description, registration_open, is_active) VALUES (?, ?, ?, ?, ?)');
$season->execute([2026, 'Kurban 1447 H / 2026 M', 'Program kurban bersama Masjid Jami\' Nusantara. Harga sapi Rp 17.500.000 per 7 share dan kambing Rp 3.500.000.', 1, 1]);
$seasonId = (int) $pdo->lastInsertId();

$animalStmt = $pdo->prepare('INSERT INTO qurban_animals (season_id, type, name, price, share_capacity, purchased_price, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$animals = [
    [$seasonId, 'sapi', 'Sapi Limousin A - 450 kg', 17500000, 7, 16250000, 'terbeli', 'Penimbangan 450 kg, sehat.'],
    [$seasonId, 'sapi', 'Sapi Simmental B - 410 kg', 17500000, 7, null, 'tersedia', 'Menunggu pembelian.'],
    [$seasonId, 'kambing', 'Kambing Etawa C - 38 kg', 3500000, 1, 3200000, 'terbeli', 'Kambing jantan sehat.'],
    [$seasonId, 'kambing', 'Kambing Boer D - 35 kg', 3500000, 1, null, 'tersedia', 'Stok tambahan.'],
];
$animalIds = [];
foreach ($animals as $animal) {
    $animalStmt->execute($animal);
    $animalIds[] = (int) $pdo->lastInsertId();
}

$participantStmt = $pdo->prepare('INSERT INTO qurban_participants (animal_id, user_id, name, phone, share_number, amount, payment_status, distribution_status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$participants = [
    [0, null, 'Ahmad Fauzi', '081367000111', 1, 2500000, 'verified', 'belum', 'Peserta share 1'],
    [0, null, 'Budi Santoso', '081367000112', 2, 2500000, 'verified', 'belum', 'Peserta share 2'],
    [0, null, 'Siti Khadijah', '081367000113', 3, 2500000, 'verified', 'belum', 'Peserta share 3'],
    [0, null, 'Abdul Rahman', '081367000114', 4, 2500000, 'verified', 'belum', 'Peserta share 4'],
    [0, null, 'Lina Marlina', '081367000115', 5, 2500000, 'pending', 'belum', 'Menunggu konfirmasi transfer'],
    [0, null, 'Keluarga Hasan', '081367000116', 6, 2500000, 'verified', 'belum', 'Peserta share 6'],
    [1, null, 'Hamba Allah', '', 1, 2500000, 'pending', 'belum', 'Peserta share 1 sapi B'],
    [1, null, 'Muhammad Rizki', '081367000117', 2, 2500000, 'verified', 'belum', 'Peserta share 2 sapi B'],
    [2, null, 'Aisyah Putri', '081367000118', 1, 3500000, 'verified', 'belum', 'Kurban kambing'],
];
$verifiedParticipants = [];
foreach ($participants as $p) {
    $participantStmt->execute([
        $animalIds[$p[0]], $p[1], $p[2], $p[3] ?: null, $p[4], $p[5], $p[6], $p[7], $p[8],
    ]);
    $pid = (int) $pdo->lastInsertId();
    if ($p[6] === 'verified') {
        verify_qurban_payment($pid, $userIds['bendahara@amin.id']);
        $verifiedParticipants[] = $pid;
    }
}

$assetStmt = $pdo->prepare('INSERT INTO assets (category, code, name, quantity, unit, item_condition, location, acquired_date, value, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$assets = [
    ['Ibadah', 'AST-001', 'Karpet sajadah ruang utama', 12, 'gulung', 'baik', 'Ruang Utama', '2024-03-12', 24000000, 'Karpet tebal motif geometris.'],
    ['Ibadah', 'AST-002', 'Al-Qur\'an besar meja imam', 5, 'buah', 'baik', 'Mimbar', '2024-05-20', 2500000, 'Edisi tafsir per halaman.'],
    ['Audio Visual', 'AST-003', 'Sound system utama', 1, 'set', 'baik', 'Ruang Utama', '2023-08-11', 18500000, 'Mixer, amplifier, dan 4 speaker.'],
    ['Audio Visual', 'AST-004', 'Microphone wireless', 6, 'unit', 'baik', 'Ruang Utama', '2024-01-15', 4800000, 'Dua unit sedang diperbaiki.'],
    ['Audio Visual', 'AST-005', 'Proyektor khutbah', 2, 'unit', 'rusak_ringan', 'Ruang Utama', '2022-11-02', 7000000, 'Satu proyektor perlu penggantian lampu.'],
    ['Perlengkapan Jenazah', 'AST-006', 'Keranda jenazah', 2, 'unit', 'baik', 'Gudang', '2021-06-18', 3000000, 'Tersedia untuk layanan jamaah.'],
    ['Perlengkapan Jenazah', 'AST-007', 'Perlengkapan memandikan jenazah', 2, 'set', 'baik', 'Ruang Jenazah', '2023-02-09', 4500000, 'Termasuk meja dan kain.'],
    ['Kebersihan', 'AST-008', 'Mesin vacuum cleaner', 2, 'unit', 'baik', 'Gudang', '2023-04-22', 3200000, 'Digunakan petugas kebersihan.'],
    ['Kebersihan', 'AST-009', 'Tempat sampah pilah', 10, 'unit', 'rusak_ringan', 'Area Masjid', '2022-09-14', 1500000, 'Tiga unit tutup rusak.'],
    ['Perpustakaan', 'AST-010', 'Rak buku perpustakaan', 6, 'unit', 'baik', 'Perpustakaan', '2020-10-05', 9000000, 'Rak kayu dua tingkat.'],
    ['Perpustakaan', 'AST-011', 'Koleksi buku islami', 850, 'eksemplar', 'baik', 'Perpustakaan', '2024-07-01', 25500000, 'Katalog sedang didigitalisasi.'],
    ['Kantor', 'AST-012', 'Laptop sekretariat', 2, 'unit', 'baik', 'Kantor', '2024-02-11', 14000000, 'Untuk administrasi dan laporan.'],
    ['Kantor', 'AST-013', 'Printer multifungsi', 1, 'unit', 'rusak_ringan', 'Kantor', '2021-12-20', 3500000, 'Bagian scanner perlu servis.'],
    ['Bangunan', 'AST-014', 'Genset darurat 5000 watt', 1, 'unit', 'baik', 'Gudang Belakang', '2023-10-30', 12500000, 'Dipakai saat listrik padam.'],
];
$assetIds = [];
foreach ($assets as $asset) {
    $assetStmt->execute($asset);
    $assetIds[] = (int) $pdo->lastInsertId();
}

$maintenance = $pdo->prepare('INSERT INTO asset_maintenance (asset_id, maintenance_date, description, cost, performed_by) VALUES (?, ?, ?, ?, ?)');
$maintenance->execute([$assetIds[2], '2026-09-12', 'Pembersihan dan pengecekan kabel sound system', 350000, 'Teknisi Masjid']);
$maintenance->execute([$assetIds[4], '2026-10-03', 'Penggantian lampu proyektor ruang utama', 850000, 'CV Cahaya Elektronik']);
$maintenance->execute([$assetIds[12], '2026-10-18', 'Servis scanner dan pembersihan printer', 425000, 'Teknisi Kantor']);

$eventStmt = $pdo->prepare('INSERT INTO events (title, slug, category, speaker, event_date, start_time, end_time, location, description, is_published, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$events = [
    ['Kajian Tafsir Al-Qur\'an: Surah Al-Fatihah', 'kajian-tafsir-al-fatihah', 'kajian', 'Ust. H. Abdul Hakim, Lc.', date('Y-m-d', strtotime('+3 days')), '19:30', '21:00', 'Aula Utama Masjid', 'Kajian rutin membahas tafsir Surah Al-Fatihah dan makna ibadah dalam kehidupan sehari-hari. Terbuka untuk umum.', 1],
    ['Kajian Fiqih Ibadah: Tata Cara Sholat Sesuai Sunnah', 'kajian-fiqih-ibadah', 'kajian', 'Ust. Muhammad Fadhil, M.Ag.', date('Y-m-d', strtotime('+10 days')), '19:30', '21:00', 'Aula Utama Masjid', 'Pembahasan praktis tata cara sholat, bacaan, dan hal-hal yang sering ditanyakan jamaah.', 1],
    ['Bakti Sosial dan Santunan Anak Yatim', 'bakti-sosial-santunan-yatim', 'sosial', 'Panitia Sosial Masjid', date('Y-m-d', strtotime('+14 days')), '08:00', '12:00', 'Halaman Masjid', 'Kegiatan santunan, pemeriksaan kesehatan gratis, dan pembagian paket sembako untuk keluarga prasejahtera.', 1],
    ['Tabligh Akbar: Menjadi Pribadi Qur\'ani di Era Digital', 'tabligh-akbar-qurani-era-digital', 'kajian', 'Ust. Dr. Ahmad Zaky, M.Pd.', date('Y-m-d', strtotime('+21 days')), '19:30', '22:00', 'Lapangan Masjid', 'Kajian akbar bersama jamaah dan komunitas remaja masjid. Ajak keluarga dan sahabat untuk hadir.', 1],
    ['Kajian Muslimah: Membangun Rumah Tangga Sakinah', 'kajian-muslimah-sakinah', 'kajian', 'Ustadzah Nur Hidayah, S.Pd.', date('Y-m-d', strtotime('+27 days')), '09:00', '11:00', 'Aula Utama Masjid', 'Kajian khusus muslimah membahas adab, komunikasi, dan pendidikan anak dalam keluarga.', 1],
    ['Peringatan Maulid Nabi Muhammad SAW', 'peringatan-maulid-nabi', 'hari_besar', 'Ust. H. Abdul Hakim, Lc.', date('Y-m-d', strtotime('-18 days')), '19:30', '21:30', 'Ruang Utama Masjid', 'Peringatan Maulid Nabi bersama pembacaan syair dan kajian sirah nabawiyah.', 1],
];
foreach ($events as $event) {
    $eventStmt->execute([
        $event[0], $event[1], $event[2], $event[3], $event[4], $event[5], $event[6], $event[7], $event[8], $event[9], $userIds['takmir@amin.id'],
    ]);
}

$announcementStmt = $pdo->prepare('INSERT INTO announcements (title, slug, category, excerpt, content, is_pinned, is_published, published_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$announcements = [
    ['Laporan Kas Masjid Bulan Oktober 2026', 'laporan-kas-oktober-2026', 'laporan_kas', 'Laporan pemasukan dan pengeluaran kas masjid bulan Oktober 2026 telah tersedia untuk jamaah.', 'Alhamdulillah, laporan kas masjid bulan Oktober 2026 telah selesai disusun.

Total pemasukan bulan Oktober tercatat Rp 19.450.000 dan total pengeluaran Rp 17.275.000. Saldo kas dan bank per 31 Oktober 2026 tetap sehat dan dapat dilihat pada halaman transparansi keuangan.

Jamaah dapat mengakses rincian laporan dan mengunduh dokumen melalui halaman Transparansi Keuangan. Pertanyaan dapat disampaikan kepada sekretariat masjid.', 1, 1, date('Y-m-d H:i:s', strtotime('-2 days')), $userIds['takmir@amin.id']],
    ['Jadwal Kajian Rutin Bulan November', 'jadwal-kajian-rutin-november', 'umum', 'Jadwal kajian rutin Ahad malam dan kajian muslimah bulan November 2026.', 'Marhaban ya jamaah, berikut jadwal kajian rutin bulan November 2026:

1. Kajian Tafsir Al-Qur\'an setiap Ahad malam pukul 19.30 WIB.
2. Kajian Fiqih Ibadah setiap Rabu malam pukul 19.30 WIB.
3. Kajian Muslimah setiap Sabtu pagi pukul 09.00 WIB.

Semua kajian dilaksanakan di Aula Utama Masjid Jami\' Nusantara dan terbuka untuk umum.', 0, 1, date('Y-m-d H:i:s', strtotime('-4 days')), $userIds['takmir@amin.id']],
    ['Innalillahi wa Inna Ilaihi Raji\'un', 'berita-duka-keluarga-bapak-sulaiman', 'duka', 'Telah berpulang ke Rahmatullah Bapak H. Sulaiman Abdullah, jamaah Masjid Jami\' Nusantara.', 'Innalillahi wa inna ilaihi raji\'un.

Telah berpulang ke Rahmatullah Bapak H. Sulaiman Abdullah pada hari ini. Almarhum adalah jamaah dan pengurus masjid yang telah banyak berjasa.

Sholat jenazah dilaksanakan di Masjid Jami\' Nusantara setelah sholat Ashar, dilanjutkan pemakaman di TPU setempat. Kami atas nama keluarga besar masjid menyampaikan duka cita yang mendalam. Semoga almarhum husnul khatimah dan keluarga diberikan kesabaran.', 1, 1, date('Y-m-d H:i:s', strtotime('-5 days')), $userIds['takmir@amin.id']],
    ['Pembukaan Pendaftaran Kurban 1447 H', 'pembukaan-kurban-1447-h', 'umum', 'Pendaftaran kurban 1447 H telah dibuka. Tersedia sapi dan kambing dengan pengelolaan amanah.', 'Bismillah, pendaftaran program kurban 1447 H / 2026 M telah dibuka.

Harga sapi Rp 17.500.000 per tujuh share atau Rp 2.500.000 per share. Kambing Rp 3.500.000 per peserta. Pembayaran dapat dilakukan melalui rekening masjid dan konfirmasi melalui halaman kurban.

Kuota terbatas. Mari tunaikan kurban bersama untuk berbagi kebahagiaan dengan sesama.', 0, 1, date('Y-m-d H:i:s', strtotime('-7 days')), $userIds['takmir@amin.id']],
    ['Program Santunan dan Pemeriksaan Kesehatan Gratis', 'program-santunan-pemeriksaan-kesehatan', 'sosial', 'Masjid bekerja sama dengan relawan kesehatan mengadakan pemeriksaan gratis dan santunan.', 'Dalam rangka mempererat kepedulian sosial, Masjid Jami\' Nusantara akan menyelenggarakan pemeriksaan kesehatan gratis, donor darah, dan santunan untuk keluarga prasejahtera.

Kegiatan terbuka untuk seluruh warga sekitar masjid. Pendaftaran dapat dilakukan melalui sekretariat atau halaman Layanan Jamaah.', 0, 1, date('Y-m-d H:i:s', strtotime('-9 days')), $userIds['takmir@amin.id']],
];
foreach ($announcements as $announcement) {
    $announcementStmt->execute($announcement);
}

$jamaahData = [
    ['Aisyah Putri', 'P', '1996-04-18', '081234567893', 'Jl. Melati No. 8', '003', '002', 'Taba Pingin', 'Lubuklinggau Timur', 'Guru', 'menikah', 3, 'relawan', 'Pendidikan, literasi', 'Aktif di kajian muslimah', null],
    ['Ahmad Subki', 'L', '1982-01-12', '081298765401', 'Jl. Kenanga No. 11', '001', '004', 'Taba Pingin', 'Lubuklinggau Timur', 'Wirausaha', 'menikah', 4, 'jamaah', '', '', null],
    ['Hambu Allah', 'L', '1979-07-07', '081298765410', 'Jl. Mawar No. 2', '004', '002', 'Taba Pingin', 'Lubuklinggau Timur', 'Karyawan', 'menikah', 5, 'jamaah', '', 'Meminta data tidak ditampilkan lengkap', null],
    ['Siti Khadijah', 'P', '1988-09-23', '081298765403', 'Jl. Anggrek No. 5', '002', '003', 'Taba Pingin', 'Lubuklinggau Timur', 'Bidan', 'menikah', 2, 'relawan', 'Kesehatan', 'Relawan posyandu', null],
    ['Abdul Rahman', 'L', '1975-11-30', '081298765404', 'Jl. Raya Masjid No. 21', '001', '001', 'Taba Pingin', 'Lubuklinggau Timur', 'Pensiunan', 'menikah', 2, 'pengurus', '', 'Ketua takmir', null],
    ['Budi Santoso', 'L', '1991-02-14', '081298765405', 'Jl. Dahlia No. 9', '005', '003', 'Taba Pingin', 'Lubuklinggau Timur', 'Teknisi', 'menikah', 2, 'relawan', 'Audio visual, listrik', 'Petugas sound system', null],
    ['Lina Marlina', 'P', '1994-06-06', '081298765406', 'Jl. Cempaka No. 4', '003', '004', 'Taba Pingin', 'Lubuklinggau Timur', 'Karyawan swasta', 'belum_menikah', 1, 'jamaah', '', '', null],
    ['Muhammad Rizki', 'L', '1993-10-10', '081234567891', 'Jl. Seruni No. 7', '002', '001', 'Taba Pingin', 'Lubuklinggau Timur', 'Guru', 'menikah', 2, 'pengurus', 'Administrasi, media', 'Sekretaris takmir', $userIds['takmir@amin.id']],
    ['Siti Aminah', 'P', '1985-03-21', '081234567892', 'Jl. Merpati No. 14', '004', '004', 'Taba Pingin', 'Lubuklinggau Timur', 'Akuntan', 'menikah', 3, 'pengurus', 'Keuangan, akuntansi', 'Bendahara masjid', $userIds['bendahara@amin.id']],
    ['Hasan Basri', 'L', '1968-08-17', '081367000116', 'Jl. Kutilang No. 3', '001', '002', 'Taba Pingin', 'Lubuklinggau Timur', 'Pedagang', 'menikah', 6, 'jamaah', '', '', null],
    ['Nur Hidayah', 'P', '1990-12-01', '081367000119', 'Jl. Rajawali No. 6', '002', '002', 'Taba Pingin', 'Lubuklinggau Timur', 'Dosen', 'menikah', 2, 'relawan', 'Pendidikan, public speaking', 'Pembina kajian muslimah', null],
    ['Fajar Ramadhan', 'L', '2001-05-19', '081367000120', 'Jl. Bengawan No. 12', '005', '001', 'Taba Pingin', 'Lubuklinggau Timur', 'Mahasiswa', 'belum_menikah', 1, 'relawan', 'Desain, media sosial', 'Tim media remaja masjid', null],
    ['H. Marzuki', 'L', '1958-01-05', '081367000121', 'Jl. Masjid Raya No. 2', '001', '001', 'Taba Pingin', 'Lubuklinggau Timur', 'Pensiunan', 'menikah', 2, 'jamaah', '', '', null],
    ['Dewi Sartika', 'P', '1987-07-15', '081367000122', 'Jl. Flamboyan No. 17', '003', '003', 'Taba Pingin', 'Lubuklinggau Timur', 'Perawat', 'menikah', 2, 'relawan', 'Kesehatan', 'Tim kesehatan masjid', null],
    ['Rudi Hartono', 'L', '1998-03-03', '081367000123', 'Jl. Kenari No. 8', '004', '003', 'Taba Pingin', 'Lubuklinggau Timur', 'Karyawan', 'belum_menikah', 1, 'jamaah', '', '', null],
    ['Yuliana Sari', 'P', '1992-09-09', '081367000124', 'Jl. Cendana No. 5', '005', '004', 'Taba Pingin', 'Lubuklinggau Timur', 'Wirausaha', 'menikah', 3, 'jamaah', '', '', null],
];
$jamaahStmt = $pdo->prepare('INSERT INTO jamaah (full_name, gender, birth_date, phone, address, rt, rw, kelurahan, kecamatan, occupation, marital_status, family_count, member_status, skills, notes, user_id, joined_at, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
foreach ($jamaahData as $j) {
    $jamaahStmt->execute([
        $j[0], $j[1], $j[2], $j[3], $j[4], $j[5], $j[6], $j[7], $j[8], $j[9], $j[10], $j[11], $j[12], $j[13], $j[14], $j[15],
        date('Y-m-d', strtotime('-' . random_int(30, 1500) . ' days')),
    ]);
}

$serviceStmt = $pdo->prepare('INSERT INTO service_requests (type, name, phone, address, subject, details, status, admin_note, user_id, handled_by, handled_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$services = [
    ['jenazah', 'Keluarga Bapak Sulaiman', '081367000125', 'Jl. Masjid Raya No. 9', 'Pemulasaran dan sholat jenazah', 'Mohon bantuan pengurus untuk pemulasaran jenazah Bapak H. Sulaiman Abdullah pada hari ini setelah Ashar.', 'baru', null, null, null, null],
    ['konsultasi', 'Rudi Hartono', '081367000123', 'Jl. Kenari No. 8', 'Konsultasi zakat penghasilan', 'Assalamualaikum, saya ingin bertanya tentang cara menghitung zakat penghasilan bulanan dan nisabnya.', 'diproses', 'Sudah dijadwalkan konsultasi dengan ustadz pendamping pada Jumat ba\'da Maghrib.', null, $userIds['takmir@amin.id'], date('Y-m-d H:i:s', strtotime('-1 day'))],
    ['kurban', 'Keluarga Hasan Basri', '081367000116', 'Jl. Kutilang No. 3', 'Pendaftaran kurban keluarga', 'Kami ingin mendaftar satu share sapi untuk kurban tahun ini. Mohon informasi transfer.', 'selesai', 'Pendaftaran share 6 telah diverifikasi.', null, $userIds['bendahara@amin.id'], date('Y-m-d H:i:s', strtotime('-3 days'))],
    ['lainnya', 'Dewi Sartika', '081367000122', 'Jl. Flamboyan No. 17', 'Permohonan penggunaan aula', 'Kami ingin menggunakan aula masjid untuk kegiatan pemeriksaan kesehatan relawan pada akhir bulan.', 'baru', null, null, null, null],
];
foreach ($services as $service) {
    $serviceStmt->execute($service);
}

log_activity('seed', 'system', 'Data contoh Aplikasi Amin berhasil dimuat');
echo "Seed selesai.\n";
echo "Admin: admin@amin.id / admin123\n";
echo "Takmir: takmir@amin.id / admin123\n";
echo "Bendahara: bendahara@amin.id / admin123\n";
