<?php

namespace Purbalingga\Controllers;

use Base\Controllers\BaseController;

class Purbalingga extends BaseController
{
    protected $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect('data');
    }

    public function index()
    {
        $this->ensureSchemaSupport();
        $this->ensureDemoSeedIfEmpty();

        $loggedIn = (bool) session()->get('logged_in');
        $staffUser = null;
        if ($loggedIn && function_exists('user') && user()) {
            $u = user();
            $staffUser = [
                'id'       => (int) ($u->id ?? 1),
                'kode'     => 'PTG-' . str_pad((string) ($u->id ?? 1), 2, '0', STR_PAD_LEFT),
                'nama'     => trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->username ?? 'Petugas Sirkulasi'),
                'username' => $u->username ?? 'petugas',
                'peran'    => 'Sirkulasi',
            ];
        } else {
            $staffUser = [
                'id'       => 1,
                'kode'     => 'PTG-02',
                'nama'     => 'Rina Wijaya (Mode Demo Loket)',
                'username' => 'admin',
                'peran'    => 'Sirkulasi',
            ];
        }

        return view('Purbalingga\Views\index', [
            'title'      => 'Layanan Terpadu Dinarpus Kab. Purbalingga (INLISLite)',
            'loggedIn'   => $loggedIn,
            'staffUser'  => $staffUser,
            'initialTab' => (string) ($this->request->getGet('tab') ?? 'opac'),
        ]);
    }

    public function apiBootstrap()
    {
        try {
            $this->ensureSchemaSupport();
            $this->ensureDemoSeedIfEmpty();

            return $this->response->setJSON([
                'ok'   => true,
                'data' => $this->buildSnapshot(),
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'ok'      => false,
                'message' => 'Gagal memuat data INLISLite: ' . $e->getMessage(),
            ]);
        }
    }

    public function apiSeedDemo()
    {
        try {
            $this->ensureSchemaSupport();
            $this->resetAndSeedDemo();

            return $this->response->setJSON([
                'ok'      => true,
                'message' => 'Data demo Dinarpus Purbalingga berhasil disegarkan di database MySQL INLISLite.',
                'data'    => $this->buildSnapshot(),
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'ok'      => false,
                'message' => 'Gagal mereset data demo: ' . $e->getMessage(),
            ]);
        }
    }

    public function apiRegister()
    {
        $payload = $this->getJsonBody();
        $nik = preg_replace('/\D/', '', (string) ($payload['nik'] ?? ''));
        $nama = trim((string) ($payload['nama_lengkap'] ?? ''));
        $kategori = (string) ($payload['kategori_pemustaka'] ?? 'Masyarakat_Umum');
        $telp = trim((string) ($payload['no_telepon'] ?? ''));
        $alamat = trim((string) ($payload['alamat'] ?? ''));

        if (!preg_match('/^\d{16}$/', $nik)) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => 'NIK wajib tepat 16 digit angka.',
            ]);
        }
        if ($nama === '' || $telp === '' || $alamat === '') {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => 'Nama lengkap, nomor telepon, dan alamat wajib diisi.',
            ]);
        }

        $exists = $this->db->table('members')->where('IdentityNo', $nik)->get()->getRowArray();
        if ($exists) {
            return $this->response->setStatusCode(409)->setJSON([
                'ok'      => false,
                'message' => "NIK {$nik} sudah terdaftar pada tabel members INLISLite.",
            ]);
        }

        $jenisMap = [
            'Pelajar'         => 13,
            'Mahasiswa'       => 12,
            'Masyarakat_Umum' => 2,
        ];
        $jenisId = $jenisMap[$kategori] ?? 2;

        $countMembers = (int) $this->db->table('members')->countAllResults();
        $noAntrean = 'REG-' . date('Y') . '-' . str_pad((string) ($countMembers + 41), 3, '0', STR_PAD_LEFT);
        $now = date('Y-m-d H:i:s');

        $this->db->table('members')->insert([
            'MemberNo'               => $noAntrean,
            'Fullname'               => $nama,
            'Address'                => $alamat,
            'AddressNow'             => $alamat,
            'Phone'                  => $telp,
            'NoHp'                   => $telp,
            'IdentityType_id'        => 1, // KTP / NIK
            'IdentityNo'             => $nik,
            'RegisterDate'           => $now,
            'EndDate'                => date('Y-m-d H:i:s', strtotime('+1 year')),
            'JenisPermohonan_id'     => 1,
            'JenisAnggota_id'        => $jenisId,
            'StatusAnggota_id'       => 2, // Menunggu (Pending)
            'IsLunasBiayaPendaftaran'=> 1,
            'BiayaPendaftaran'       => 0,
            'CreateDate'             => $now,
            'UpdateDate'             => $now,
            'active'                 => 1,
            'IsOnlineActive'         => 0,
        ]);

        return $this->response->setJSON([
            'ok'      => true,
            'message' => "Pendaftaran berhasil! Nomor antrean {$noAntrean} tersimpan ke tabel members (Pending).",
            'ticket'  => [
                'no_antrean_reg'     => $noAntrean,
                'nik'                => $nik,
                'nama_lengkap'       => $nama,
                'kategori_pemustaka' => $kategori,
                'no_telepon'         => $telp,
                'tanggal_daftar'     => date('Y-m-d'),
                'status_keanggotaan' => 'Pending',
            ],
            'data'    => $this->buildSnapshot(),
        ]);
    }

    public function apiActivateMember()
    {
        $payload = $this->getJsonBody();
        $nik = preg_replace('/\D/', '', (string) ($payload['nik'] ?? ''));

        $member = $this->db->table('members')->where('IdentityNo', $nik)->get()->getRowArray();
        if (!$member) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'      => false,
                'message' => 'Data anggota tidak ditemukan.',
            ]);
        }

        $staffId = $this->currentStaffNumericId();
        $this->db->table('members')
            ->where('ID', $member['ID'])
            ->update([
                'StatusAnggota_id' => 3, // Aktif
                'UpdateBy'         => $staffId,
                'UpdateDate'       => date('Y-m-d H:i:s'),
                'IsOnlineActive'   => 1,
            ]);

        return $this->response->setJSON([
            'ok'      => true,
            'message' => "Anggota {$member['Fullname']} ({$member['MemberNo']}) berhasil diaktivasi dalam 1-klik.",
            'data'    => $this->buildSnapshot(),
        ]);
    }

    public function apiLoan()
    {
        $payload = $this->getJsonBody();
        $nik = preg_replace('/\D/', '', (string) ($payload['nik'] ?? ''));
        $kodeBuku = trim((string) ($payload['kode_buku'] ?? ''));

        $member = $this->db->table('members')->where('IdentityNo', $nik)->get()->getRowArray();
        if (!$member) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'      => false,
                'message' => 'Anggota dengan NIK tersebut tidak ditemukan.',
            ]);
        }
        if ((int) $member['StatusAnggota_id'] !== 3) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => 'Anggota belum berstatus Aktif. Lakukan aktivasi 1-klik terlebih dahulu.',
            ]);
        }

        $activeCount = $this->db->table('collectionloanitems')
            ->where('member_id', $member['ID'])
            ->where('ActualReturn IS NULL', null, false)
            ->where('active', 1)
            ->countAllResults();

        if ($activeCount >= 2) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => 'Ditolak: Batas maksimal peminjaman adalah 2 eksemplar buku per anggota.',
            ]);
        }

        $collection = $this->db->table('collections')
            ->where('NomorBarcode', $kodeBuku)
            ->get()
            ->getRowArray();

        if (!$collection) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'      => false,
                'message' => "Kode buku {$kodeBuku} tidak ditemukan pada tabel collections.",
            ]);
        }
        if ((int) $collection['Status_id'] !== 1) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => "Koleksi {$kodeBuku} tidak berstatus Tersedia.",
            ]);
        }

        $staffId = $this->currentStaffNumericId();
        $now = date('Y-m-d H:i:s');
        $dueDate = date('Y-m-d H:i:s', strtotime('+7 days'));

        $this->db->transBegin();
        try {
            $this->db->table('collectionloans')->insert([
                'CollectionCount' => 1,
                'LateCount'       => 0,
                'ExtendCount'     => 0,
                'LoanCount'       => 1,
                'ReturnCount'     => 0,
                'Member_id'       => $member['ID'],
                'Branch_id'       => 1,
                'CreateBy'        => $staffId,
                'CreateDate'      => $now,
                'UpdateBy'        => $staffId,
                'UpdateDate'      => $now,
                'active'          => 1,
            ]);
            $loanId = $this->db->insertID();

            $this->db->table('collectionloanitems')->insert([
                'CollectionLoan_id' => $loanId,
                'LoanDate'          => $now,
                'DueDate'           => $dueDate,
                'ActualReturn'      => null,
                'LateDays'          => 0,
                'LoanStatus'        => 'Dipinjam',
                'Collection_id'     => $collection['ID'],
                'member_id'         => $member['ID'],
                'CreateBy'          => $staffId,
                'CreateDate'        => $now,
                'UpdateBy'          => $staffId,
                'UpdateDate'        => $now,
                'active'            => 1,
            ]);

            $this->db->table('collections')
                ->where('ID', $collection['ID'])
                ->update([
                    'Status_id'  => 5, // Dipinjam
                    'UpdateBy'   => $staffId,
                    'UpdateDate' => $now,
                ]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            return $this->response->setStatusCode(500)->setJSON([
                'ok'      => false,
                'message' => 'Gagal menyimpan peminjaman: ' . $e->getMessage(),
            ]);
        }

        return $this->response->setJSON([
            'ok'      => true,
            'message' => "Peminjaman {$kodeBuku} berhasil disimpan ke MySQL (jatuh tempo " . substr($dueDate, 0, 10) . ').',
            'data'    => $this->buildSnapshot(),
        ]);
    }

    public function apiExtend()
    {
        $payload = $this->getJsonBody();
        $itemId = (int) ($payload['item_id'] ?? 0);

        $item = $this->db->table('collectionloanitems')->where('ID', $itemId)->get()->getRowArray();
        if (!$item || $item['ActualReturn'] !== null) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'      => false,
                'message' => 'Item peminjaman aktif tidak ditemukan.',
            ]);
        }

        $baseDue = substr((string) $item['DueDate'], 0, 10);
        if ($baseDue < date('Y-m-d')) {
            $baseDue = date('Y-m-d');
        }
        $newDue = date('Y-m-d H:i:s', strtotime($baseDue . ' +7 days'));
        $now = date('Y-m-d H:i:s');
        $staffId = $this->currentStaffNumericId();

        $this->db->transBegin();
        try {
            $this->db->table('collectionloanitems')
                ->where('ID', $item['ID'])
                ->update([
                    'DueDate'    => $newDue,
                    'LoanStatus' => 'Dipinjam',
                    'UpdateBy'   => $staffId,
                    'UpdateDate' => $now,
                ]);

            $this->db->table('collectionloanextends')->insert([
                'CollectionLoan_id'     => $item['CollectionLoan_id'],
                'CollectionLoanItem_id' => $item['ID'],
                'Collection_id'         => $item['Collection_id'],
                'Member_id'             => $item['member_id'],
                'DateExtend'            => $now,
                'DueDateExtend'         => $newDue,
                'CreateBy'              => $staffId,
                'CreateDate'            => $now,
                'active'                => 1,
            ]);

            $this->db->table('collections')
                ->where('ID', $item['Collection_id'])
                ->update(['Status_id' => 5, 'UpdateDate' => $now]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            return $this->response->setStatusCode(500)->setJSON([
                'ok'      => false,
                'message' => 'Gagal memperpanjang peminjaman: ' . $e->getMessage(),
            ]);
        }

        return $this->response->setJSON([
            'ok'      => true,
            'message' => 'Perpanjangan +7 hari tersimpan. Jatuh tempo baru: ' . substr($newDue, 0, 10),
            'data'    => $this->buildSnapshot(),
        ]);
    }

    public function apiReturn()
    {
        $payload = $this->getJsonBody();
        $itemId = (int) ($payload['item_id'] ?? 0);
        $note = trim((string) ($payload['keterangan_admin'] ?? ''));

        $item = $this->db->table('collectionloanitems')->where('ID', $itemId)->get()->getRowArray();
        if (!$item || $item['ActualReturn'] !== null) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'      => false,
                'message' => 'Transaksi pinjam aktif tidak ditemukan.',
            ]);
        }

        $now = date('Y-m-d H:i:s');
        $staffId = $this->currentStaffNumericId();
        $dueTs = strtotime((string) $item['DueDate']);
        $lateDays = $dueTs && time() > $dueTs ? (int) floor((time() - $dueTs) / 86400) : 0;

        $this->db->transBegin();
        try {
            $this->db->table('collectionloanitems')
                ->where('ID', $item['ID'])
                ->update([
                    'ActualReturn' => $now,
                    'LateDays'     => $lateDays,
                    'LoanStatus'   => 'Selesai',
                    'UpdateBy'     => $staffId,
                    'UpdateDate'   => $now,
                ]);

            $this->db->table('collectionloans')
                ->where('ID', $item['CollectionLoan_id'])
                ->update([
                    'ReturnCount' => 1,
                    'LateCount'   => $lateDays > 0 ? 1 : 0,
                    'UpdateBy'    => $staffId,
                    'UpdateDate'  => $now,
                ]);

            $this->db->table('collections')
                ->where('ID', $item['Collection_id'])
                ->update([
                    'Status_id'       => 1, // Tersedia
                    'Keterangan_Sumber' => $note !== '' ? mb_substr($note, 0, 255) : null,
                    'UpdateBy'        => $staffId,
                    'UpdateDate'      => $now,
                ]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            return $this->response->setStatusCode(500)->setJSON([
                'ok'      => false,
                'message' => 'Gagal menyimpan pengembalian: ' . $e->getMessage(),
            ]);
        }

        return $this->response->setJSON([
            'ok'      => true,
            'message' => 'Pengembalian berhasil dikonfirmasi & disimpan permanen! Status katalog OPAC langsung kembali Tersedia.',
            'data'    => $this->buildSnapshot(),
        ]);
    }

    public function apiMarkOverdue()
    {
        $this->ensureSchemaSupport();
        $now = date('Y-m-d H:i:s');
        $todayStart = date('Y-m-d 00:00:00');

        $overdueItems = $this->db->table('collectionloanitems')
            ->where('ActualReturn IS NULL', null, false)
            ->where('DueDate <', $todayStart)
            ->where('active', 1)
            ->get()
            ->getResultArray();

        $updated = 0;
        foreach ($overdueItems as $item) {
            $this->db->table('collectionloanitems')
                ->where('ID', $item['ID'])
                ->update([
                    'LoanStatus' => 'Overdue',
                    'UpdateDate' => $now,
                ]);

            $col = $this->db->table('collections')->where('ID', $item['Collection_id'])->get()->getRowArray();
            if ($col && (int) $col['Status_id'] === 5) {
                $this->db->table('collections')
                    ->where('ID', $col['ID'])
                    ->update([
                        'Status_id'  => 12, // Tertahan / Dalam Penelusuran
                        'UpdateDate' => $now,
                    ]);
                $updated++;
            }
        }

        return $this->response->setJSON([
            'ok'      => true,
            'updated' => $updated,
            'message' => $updated > 0
                ? "Scheduler selesai: {$updated} koleksi melewati jatuh tempo ditandai Tertahan / Dalam Penelusuran pada OPAC."
                : 'Scheduler selesai: status seluruh koleksi overdue sudah mutakhir.',
            'data'    => $this->buildSnapshot(),
        ]);
    }

    public function apiOfflineSync()
    {
        $this->ensureSchemaSupport();
        $payload = $this->getJsonBody();
        $items = $payload['items'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => 'Tidak ada item antrean offline untuk disinkronkan.',
            ]);
        }

        $staffId = $this->currentStaffNumericId();
        $now = date('Y-m-d H:i:s');
        $okCount = 0;
        $warnCount = 0;
        $results = [];

        foreach ($items as $row) {
            $logId = trim((string) ($row['id_log_offline'] ?? ''));
            $nik = preg_replace('/\D/', '', (string) ($row['nik_peminjam'] ?? ''));
            $kodeBuku = trim((string) ($row['kode_buku'] ?? ''));
            $jenis = (string) ($row['jenis_transaksi'] ?? 'Peminjaman');
            $waktuCatat = trim((string) ($row['waktu_catat_lokal'] ?? $now));

            $member = $this->db->table('members')->where('IdentityNo', $nik)->get()->getRowArray();
            $collection = $this->db->table('collections')->where('NomorBarcode', $kodeBuku)->get()->getRowArray();

            $syncStatus = 'Tersinkron';
            $catatan = '';

            if (!$member || (int) $member['StatusAnggota_id'] !== 3 || !$collection) {
                $syncStatus = 'Perlu_Tinjauan_Manual';
                $catatan = 'NIK belum aktif / kode buku tidak ditemukan di server';
                $warnCount++;
            } elseif ($jenis === 'Peminjaman') {
                $activeCount = $this->db->table('collectionloanitems')
                    ->where('member_id', $member['ID'])
                    ->where('ActualReturn IS NULL', null, false)
                    ->where('active', 1)
                    ->countAllResults();

                if ($activeCount >= 2 || (int) $collection['Status_id'] !== 1) {
                    $syncStatus = 'Perlu_Tinjauan_Manual';
                    $catatan = $activeCount >= 2 ? 'Kuota maks. 2 buku terlewati' : 'Buku tidak berstatus Tersedia';
                    $warnCount++;
                } else {
                    $due = date('Y-m-d H:i:s', strtotime(substr($waktuCatat, 0, 10) . ' +7 days'));
                    $this->db->table('collectionloans')->insert([
                        'CollectionCount' => 1,
                        'LoanCount'       => 1,
                        'Member_id'       => $member['ID'],
                        'Branch_id'       => 1,
                        'CreateBy'        => $staffId,
                        'CreateDate'      => $waktuCatat,
                        'UpdateDate'      => $now,
                        'active'          => 1,
                    ]);
                    $loanId = $this->db->insertID();
                    $this->db->table('collectionloanitems')->insert([
                        'CollectionLoan_id' => $loanId,
                        'LoanDate'          => $waktuCatat,
                        'DueDate'           => $due,
                        'LoanStatus'        => 'Dipinjam',
                        'Collection_id'     => $collection['ID'],
                        'member_id'         => $member['ID'],
                        'CreateBy'          => $staffId,
                        'CreateDate'        => $waktuCatat,
                        'UpdateDate'        => $now,
                        'active'            => 1,
                    ]);
                    $this->db->table('collections')->where('ID', $collection['ID'])->update(['Status_id' => 5, 'UpdateDate' => $now]);
                    $okCount++;
                }
            } else {
                $loanItem = $this->db->table('collectionloanitems')
                    ->where('Collection_id', $collection['ID'])
                    ->where('member_id', $member['ID'])
                    ->where('ActualReturn IS NULL', null, false)
                    ->where('active', 1)
                    ->get()
                    ->getRowArray();

                if (!$loanItem) {
                    $syncStatus = 'Perlu_Tinjauan_Manual';
                    $catatan = 'Transaksi pinjam aktif tidak cocok';
                    $warnCount++;
                } else {
                    $this->db->table('collectionloanitems')
                        ->where('ID', $loanItem['ID'])
                        ->update([
                            'ActualReturn' => $waktuCatat,
                            'LoanStatus'   => 'Selesai',
                            'UpdateBy'     => $staffId,
                            'UpdateDate'   => $now,
                        ]);
                    $this->db->table('collections')->where('ID', $collection['ID'])->update(['Status_id' => 1, 'UpdateDate' => $now]);
                    $okCount++;
                }
            }

            $existingLog = $this->db->table('transaksi_offline')->where('id_log_offline', $logId)->get()->getRowArray();
            $logRecord = [
                'id_log_offline'      => $logId,
                'id_petugas'          => 'PTG-' . str_pad((string) $staffId, 2, '0', STR_PAD_LEFT),
                'nik_peminjam'        => $nik,
                'kode_buku'           => $kodeBuku,
                'jenis_transaksi'     => $jenis,
                'waktu_catat_lokal'   => $waktuCatat,
                'status_sinkronisasi' => $syncStatus,
                'waktu_sinkronisasi'  => $syncStatus === 'Tersinkron' ? $now : null,
                'catatan_sinkron'     => $catatan,
            ];

            if ($existingLog) {
                $this->db->table('transaksi_offline')->where('id_log_offline', $logId)->update($logRecord);
            } else {
                $this->db->table('transaksi_offline')->insert($logRecord);
            }

            $results[] = $logRecord;
        }

        return $this->response->setJSON([
            'ok'      => true,
            'message' => "Sinkronisasi ke MySQL selesai: {$okCount} berhasil masuk tabel sirkulasi, {$warnCount} ditandai Perlu Tinjauan Manual.",
            'results' => $results,
            'data'    => $this->buildSnapshot(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Internal Helpers: Schema Support, Demo Seeding & Snapshot Builder
    // -------------------------------------------------------------------------

    private function getJsonBody(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json)) {
            return $json;
        }
        return $this->request->getPost() ?: [];
    }

    private function currentStaffNumericId(): int
    {
        if (function_exists('user_id') && user_id()) {
            return (int) user_id();
        }
        return 1;
    }

    private function ensureSchemaSupport(): void
    {
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `transaksi_offline` (
                `id_log_offline` VARCHAR(25) NOT NULL,
                `id_petugas` VARCHAR(15) NOT NULL,
                `nik_peminjam` CHAR(16) NOT NULL,
                `kode_buku` VARCHAR(25) NOT NULL,
                `jenis_transaksi` ENUM('Peminjaman','Pengembalian') NOT NULL,
                `waktu_catat_lokal` DATETIME NOT NULL,
                `status_sinkronisasi` ENUM('Belum_Sinkron','Tersinkron','Perlu_Tinjauan_Manual') NOT NULL DEFAULT 'Belum_Sinkron',
                `waktu_sinkronisasi` DATETIME NULL DEFAULT NULL,
                `catatan_sinkron` VARCHAR(150) NULL DEFAULT NULL,
                PRIMARY KEY (`id_log_offline`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $status12 = $this->db->table('collectionstatus')->where('ID', 12)->get()->getRowArray();
        if (!$status12) {
            $this->db->table('collectionstatus')->insert([
                'ID'         => 12,
                'Name'       => 'Tertahan / Dalam Penelusuran',
                'CreateDate' => date('Y-m-d H:i:s'),
                'Branch_id'  => 20986,
                'active'     => 1,
            ]);
        }
    }

    private function ensureDemoSeedIfEmpty(): void
    {
        $hasCatalogs = $this->db->table('catalogs')->countAllResults() > 0;
        $hasMembers = $this->db->table('members')->countAllResults() > 0;
        if (!$hasCatalogs || !$hasMembers) {
            $this->resetAndSeedDemo();
        }
    }

    private function resetAndSeedDemo(): void
    {
        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        $this->db->table('transaksi_offline')->truncate();
        $this->db->table('collectionloanextends')->truncate();
        $this->db->table('collectionloanitems')->truncate();
        $this->db->table('collectionloans')->truncate();
        $this->db->table('collections')->truncate();
        $this->db->table('catalogs')->truncate();
        $this->db->table('members')->truncate();
        $this->db->query('SET FOREIGN_KEY_CHECKS = 1');

        // 1. Seed Members (tabel fisik `members`)
        $membersSeed = [
            [
                'MemberNo' => 'REG-2026-031', 'Fullname' => 'Dewi Lestari',
                'Address' => 'Jl. Komisaris Noto Sumarsono No. 12, Purbalingga', 'Phone' => '085611223344', 'NoHp' => '085611223344',
                'IdentityType_id' => 1, 'IdentityNo' => '3303011205990003',
                'RegisterDate' => date('Y-m-d H:i:s', strtotime('-34 days')), 'EndDate' => date('Y-m-d H:i:s', strtotime('+331 days')),
                'JenisAnggota_id' => 12, 'StatusAnggota_id' => 3, 'UpdateBy' => 1, 'CreateDate' => $now, 'UpdateDate' => $now, 'active' => 1,
            ],
            [
                'MemberNo' => 'REG-2026-028', 'Fullname' => 'Agus Pratama',
                'Address' => 'Desa Kalimanah Wetan RT 02/03, Kalimanah', 'Phone' => '081398765432', 'NoHp' => '081398765432',
                'IdentityType_id' => 1, 'IdentityNo' => '3303040101980005',
                'RegisterDate' => date('Y-m-d H:i:s', strtotime('-55 days')), 'EndDate' => date('Y-m-d H:i:s', strtotime('+310 days')),
                'JenisAnggota_id' => 2, 'StatusAnggota_id' => 3, 'UpdateBy' => 1, 'CreateDate' => $now, 'UpdateDate' => $now, 'active' => 1,
            ],
            [
                'MemberNo' => 'REG-2026-042', 'Fullname' => 'Budi Santoso',
                'Address' => 'Jl. Jenderal Soedirman No. 45, Purbalingga Lor', 'Phone' => '081234567890', 'NoHp' => '081234567890',
                'IdentityType_id' => 1, 'IdentityNo' => '3303011508020004',
                'RegisterDate' => $now, 'EndDate' => date('Y-m-d H:i:s', strtotime('+365 days')),
                'JenisAnggota_id' => 2, 'StatusAnggota_id' => 2, 'UpdateBy' => null, 'CreateDate' => $now, 'UpdateDate' => $now, 'active' => 1,
            ],
            [
                'MemberNo' => 'REG-2026-041', 'Fullname' => 'Siti Aminah',
                'Address' => 'Jl. MT Haryono No. 18, Karangsentul, Padamara', 'Phone' => '085722334455', 'NoHp' => '085722334455',
                'IdentityType_id' => 1, 'IdentityNo' => '3303056204050001',
                'RegisterDate' => $now, 'EndDate' => date('Y-m-d H:i:s', strtotime('+365 days')),
                'JenisAnggota_id' => 13, 'StatusAnggota_id' => 2, 'UpdateBy' => null, 'CreateDate' => $now, 'UpdateDate' => $now, 'active' => 1,
            ],
        ];
        foreach ($membersSeed as $m) {
            $this->db->table('members')->insert($m);
        }

        // 2. Seed Catalogs & Collections (`catalogs` + `collections`)
        $booksSeed = [
            ['BK-2024-001', 'Analisis dan Desain Sistem Informasi: Pendekatan Terstruktur & Berorientasi Objek', 'Jogiyanto H.M.', 'Penerbit Andi', '2023', '004.21 JOG a', 466, 1],
            ['BK-2024-014', 'Sejarah Kabupaten Purbalingga dan Perkembangan Pemerintahan Daerah', 'Tim Penyusun Daerah', 'Dinarpus Press', '2022', '959.82 TIM s', 468, 5],
            ['BK-2019-087', 'Pengantar Basis Data Relasional dan Implementasi SQL', 'Fathansyah', 'Informatika Bandung', '2019', '005.74 FAT p', 466, 12],
            ['BK-2023-045', 'Metode Penelitian Kualitatif untuk Ilmu Sosial dan Humaniora', 'Lexy J. Moleong', 'Remaja Rosdakarya', '2023', '001.42 MOL m', 466, 5],
            ['BK-2022-055', 'Pemrograman Web Modern dengan CodeIgniter dan Basis Data Relasional', 'R. Hidayat', 'Elex Media', '2022', '005.27 HID p', 466, 1],
            ['BK-2021-112', 'Teknik Pengolahan dan Pelestarian Arsip Dinamis Daerah', 'S. Hendrawan', 'Pustaka Ilmu', '2021', '025.1 HEN t', 466, 8],
        ];

        $collectionIds = [];
        foreach ($booksSeed as $idx => $b) {
            $ctrl = 'CTRL-PBG-' . str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT);
            $this->db->table('catalogs')->insert([
                'ControlNumber' => $ctrl,
                'BIBID'         => 'BIB-PBG-' . str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                'Title'         => $b[1],
                'Author'        => $b[2],
                'Publisher'     => $b[3],
                'PublishYear'   => $b[4],
                'CallNumber'    => $b[5],
                'Location_id'   => $b[6],
                'Worksheet_id'  => 1,
                'IsOPAC'        => 1,
                'CreateDate'    => $now,
                'UpdateDate'    => $now,
                'active'        => 1,
            ]);
            $catId = $this->db->insertID();

            $this->db->table('collections')->insert([
                'NomorBarcode'     => $b[0],
                'NoInduk'          => 'IND-' . ($idx + 1),
                'CallNumber'       => $b[5],
                'Catalog_id'       => $catId,
                'Location_id'      => $b[6],
                'Status_id'        => $b[7],
                'TanggalPengadaan' => $now,
                'ISOPAC'           => 1,
                'CreateDate'       => $now,
                'UpdateDate'       => $now,
                'active'           => 1,
            ]);
            $collectionIds[$b[0]] = $this->db->insertID();
        }

        // 3. Seed Active & Overdue Circulation (`collectionloans` + `collectionloanitems`)
        $dewi = $this->db->table('members')->where('IdentityNo', '3303011205990003')->get()->getRowArray();
        $agus = $this->db->table('members')->where('IdentityNo', '3303040101980005')->get()->getRowArray();

        $loans = [
            [$dewi['ID'], $collectionIds['BK-2023-045'], date('Y-m-d H:i:s', strtotime('-4 days')), date('Y-m-d H:i:s', strtotime('+3 days')), 'Dipinjam'],
            [$agus['ID'], $collectionIds['BK-2024-014'], date('Y-m-d H:i:s', strtotime('-9 days')), date('Y-m-d H:i:s', strtotime('-2 days')), 'Overdue'],
            [$agus['ID'], $collectionIds['BK-2019-087'], '2025-04-10 09:00:00', '2025-04-17 09:00:00', 'Overdue'],
        ];

        foreach ($loans as $l) {
            $this->db->table('collectionloans')->insert([
                'CollectionCount' => 1,
                'LoanCount'       => 1,
                'Member_id'       => $l[0],
                'Branch_id'       => 1,
                'CreateBy'        => 1,
                'CreateDate'      => $l[2],
                'UpdateDate'      => $now,
                'active'          => 1,
            ]);
            $loanId = $this->db->insertID();
            $this->db->table('collectionloanitems')->insert([
                'CollectionLoan_id' => $loanId,
                'LoanDate'          => $l[2],
                'DueDate'           => $l[3],
                'LoanStatus'        => $l[4],
                'Collection_id'     => $l[1],
                'member_id'         => $l[0],
                'CreateBy'          => 1,
                'CreateDate'        => $l[2],
                'UpdateDate'        => $now,
                'active'            => 1,
            ]);
        }

        // 4. Seed 1 archived offline log
        $this->db->table('transaksi_offline')->insert([
            'id_log_offline'      => 'OFF-' . date('Ymd') . '-000',
            'id_petugas'          => 'PTG-01',
            'nik_peminjam'        => '3303011205990003',
            'kode_buku'           => 'BK-2022-055',
            'jenis_transaksi'     => 'Pengembalian',
            'waktu_catat_lokal'   => $today . ' 10:15:00',
            'status_sinkronisasi' => 'Tersinkron',
            'waktu_sinkronisasi'  => $today . ' 10:42:10',
            'catatan_sinkron'     => '',
        ]);
    }

    private function buildSnapshot(): array
    {
        $anggotaRows = $this->db->table('members m')
            ->select('m.ID, m.MemberNo, m.Fullname, m.Address, m.Phone, m.NoHp, m.IdentityNo, m.RegisterDate, m.JenisAnggota_id, m.StatusAnggota_id, m.UpdateBy')
            ->where('m.active', 1)
            ->orderBy('m.ID', 'DESC')
            ->get()
            ->getResultArray();

        $jenisLabel = [13 => 'Pelajar', 12 => 'Mahasiswa', 2 => 'Masyarakat_Umum'];
        $statusAnggotaLabel = [1 => 'Pending', 2 => 'Pending', 3 => 'Aktif', 4 => 'Nonaktif', 5 => 'Nonaktif'];

        $anggota = array_map(function ($r) use ($jenisLabel, $statusAnggotaLabel) {
            $nik = trim((string) ($r['IdentityNo'] ?? ''));
            if ($nik === '') {
                $nik = str_pad((string) $r['ID'], 16, '0', STR_PAD_LEFT);
            }
            return [
                'id'                 => (int) $r['ID'],
                'nik'                => $nik,
                'id_petugas'         => $r['UpdateBy'] ? 'PTG-' . str_pad((string) $r['UpdateBy'], 2, '0', STR_PAD_LEFT) : null,
                'no_antrean_reg'     => (string) $r['MemberNo'],
                'nama_lengkap'       => (string) $r['Fullname'],
                'alamat'             => (string) ($r['Address'] ?? '-'),
                'no_telepon'         => (string) ($r['NoHp'] ?: ($r['Phone'] ?? '-')),
                'kategori_pemustaka' => $jenisLabel[(int) $r['JenisAnggota_id']] ?? 'Masyarakat_Umum',
                'tanggal_daftar'     => substr((string) ($r['RegisterDate'] ?? date('Y-m-d')), 0, 10),
                'status_keanggotaan' => $statusAnggotaLabel[(int) $r['StatusAnggota_id']] ?? 'Pending',
            ];
        }, $anggotaRows);

        $bookRows = $this->db->table('collections col')
            ->select('col.ID, col.NomorBarcode, col.CallNumber, col.Status_id, col.Keterangan_Sumber, cat.Title, cat.Author, cat.Publisher, cat.PublishYear, cat.CallNumber AS CatCallNumber, loc.Name AS LocationName')
            ->join('catalogs cat', 'cat.ID = col.Catalog_id', 'left')
            ->join('locations loc', 'loc.ID = col.Location_id', 'left')
            ->where('col.active', 1)
            ->orderBy('col.ID', 'ASC')
            ->get()
            ->getResultArray();

        $statusBukuMap = [
            1  => 'Tersedia',
            5  => 'Dipinjam',
            8  => 'Hilang',
            12 => 'Tertahan_Penelusuran',
            2  => 'Tertahan_Penelusuran',
        ];

        $koleksiBuku = array_map(function ($r) use ($statusBukuMap) {
            return [
                'id'                  => (int) $r['ID'],
                'kode_buku'           => (string) $r['NomorBarcode'],
                'judul_buku'          => (string) ($r['Title'] ?? 'Tanpa Judul'),
                'pengarang'           => (string) ($r['Author'] ?? '-'),
                'penerbit'            => (string) ($r['Publisher'] ?? '-'),
                'tahun_terbit'        => (string) ($r['PublishYear'] ?? '-'),
                'nomor_panggil'       => (string) ($r['CallNumber'] ?: ($r['CatCallNumber'] ?? '-')),
                'lokasi_rak'          => (string) ($r['LocationName'] ?: 'Ruang Baca Umum'),
                'status_ketersediaan' => $statusBukuMap[(int) $r['Status_id']] ?? 'Tersedia',
                'keterangan_sumber'   => (string) ($r['Keterangan_Sumber'] ?? ''),
            ];
        }, $bookRows);

        $loanRows = $this->db->table('collectionloanitems cli')
            ->select('cli.ID, cli.CollectionLoan_id, cli.LoanDate, cli.DueDate, cli.ActualReturn, cli.LoanStatus, cli.CreateBy, col.NomorBarcode, col.Keterangan_Sumber, m.IdentityNo, (SELECT COUNT(*) FROM collectionloanextends cle WHERE cle.CollectionLoanItem_id = cli.ID) AS ExtendCount', false)
            ->join('collections col', 'col.ID = cli.Collection_id', 'left')
            ->join('members m', 'm.ID = cli.member_id', 'left')
            ->where('cli.active', 1)
            ->orderBy('cli.ID', 'DESC')
            ->get()
            ->getResultArray();

        $transaksiSirkulasi = array_map(function ($r) {
            $status = $r['ActualReturn'] !== null ? 'Selesai' : ((string) $r['LoanStatus'] === 'Overdue' ? 'Overdue' : 'Dipinjam');
            return [
                'item_id'             => (int) $r['ID'],
                'id_transaksi'        => 'TRX-' . str_pad((string) $r['CollectionLoan_id'], 5, '0', STR_PAD_LEFT),
                'nik'                 => (string) ($r['IdentityNo'] ?? ''),
                'kode_buku'           => (string) ($r['NomorBarcode'] ?? ''),
                'id_petugas'          => $r['CreateBy'] ? 'PTG-' . str_pad((string) $r['CreateBy'], 2, '0', STR_PAD_LEFT) : 'PTG-01',
                'tanggal_pinjam'      => substr((string) $r['LoanDate'], 0, 10),
                'tanggal_jatuh_tempo' => substr((string) $r['DueDate'], 0, 10),
                'jumlah_perpanjangan' => (int) ($r['ExtendCount'] ?? 0),
                'tanggal_kembali'     => $r['ActualReturn'] ? substr((string) $r['ActualReturn'], 0, 10) : null,
                'status_transaksi'    => $status,
                'keterangan_admin'    => (string) ($r['Keterangan_Sumber'] ?? ''),
            ];
        }, $loanRows);

        $offlineRows = $this->db->table('transaksi_offline')
            ->orderBy('waktu_catat_lokal', 'DESC')
            ->get()
            ->getResultArray();

        return [
            'anggota'             => $anggota,
            'koleksiBuku'         => $koleksiBuku,
            'transaksiSirkulasi'  => $transaksiSirkulasi,
            'transaksiOfflineLog' => $offlineRows,
            'today'               => date('Y-m-d'),
        ];
    }
}
