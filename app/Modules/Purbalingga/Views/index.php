<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= esc($title) ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/purbalingga/styles.css') ?>" />
</head>
<body>
  <!-- Bar Navigasi Integrasi INLISLite & Pengalih 5 Layar -->
  <div class="proto-switcher-bar" role="region" aria-label="Panel Navigasi Layanan Terpadu INLISLite">
    <div class="proto-switcher-group">
      <span class="proto-label">Layanan Terpadu (INLISLite DB):</span>
      <button type="button" class="proto-pill active" data-screen="screen-opac">1. OPAC Publik</button>
      <button type="button" class="proto-pill" data-screen="screen-daftar">2. Daftar Mandiri (16 NIK)</button>
      <button type="button" class="proto-pill" data-screen="screen-peminjaman">3. Loket: Peminjaman &amp; Verifikasi</button>
      <button type="button" class="proto-pill" data-screen="screen-pengembalian">4. Loket: Pengembalian</button>
      <button type="button" class="proto-pill" data-screen="screen-offline">5. Loket: Mode Offline</button>
    </div>
    <div class="proto-switcher-group">
      <a href="<?= base_url('home') ?>" class="proto-pill">🏠 Beranda INLISLite</a>
      <a href="<?= base_url('opac') ?>" class="proto-pill">📚 OPAC Bawaan</a>
      <a href="<?= $loggedIn ? base_url('dashboard') : base_url('login') ?>" class="proto-pill">
        <?= $loggedIn ? '⚙ Dashboard Admin' : '🔐 Login Admin INLISLite' ?>
      </a>
      <button type="button" id="btnTogglePowerOutage" class="proto-pill danger-toggle" aria-pressed="false">
        ⚡ Simulasi Listrik Padam (Offline)
      </button>
      <button type="button" id="btnResetDemo" class="proto-pill">↺ Reset Data MySQL</button>
    </div>
  </div>

  <!-- Banner Peringatan Global Saat Mode Offline Aktif -->
  <div id="offlineGlobalBanner" class="offline-global-banner hidden" role="alert">
    <div class="offline-banner-info">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <div>
        <div class="offline-banner-title">MODE OFFLINE AKTIF: Koneksi Server Lokal Terputus (Daya Baterai Laptop / UPS)</div>
        <div class="offline-banner-sub">Pencatatan sirkulasi dialihkan ke penyimpanan lokal peramban (TRANSAKSI_OFFLINE) agar layanan loket tetap berjalan.</div>
      </div>
    </div>
    <button type="button" id="btnBannerGoOffline" class="btn btn-sm btn-outline">
      Buka Antrean Offline (<span id="bannerOfflineCount">0</span>)
    </button>
  </div>

  <!-- Header Utama Bernuansa INLISLite -->
  <header class="app-header">
    <div class="app-header-inner">
      <div class="brand-wrap">
        <div class="brand-logo" aria-hidden="true">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
            <path d="M4 19.5A2.5 2.5 0 016.5 17H20" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </div>
        <div>
          <div class="brand-title">Dinas Arsip dan Perpustakaan Kabupaten Purbalingga</div>
        </div>
      </div>
      <div class="header-actions">
        <span id="connStatusBadge" class="conn-badge">
          <span class="dot" aria-hidden="true"></span>
          <span id="connStatusText">MySQL INLISLite Terhubung</span>
        </span>
        <button type="button" id="btnSwitchArea" class="btn btn-sm btn-header-light">
          Buka Meja Sirkulasi Petugas →
        </button>
      </div>
    </div>
  </header>

  <!-- Navigasi Kontekstual: Lobi Publik vs 3 Tab Utama Meja Sirkulasi -->
  <nav class="subnav-bar" aria-label="Navigasi Modul Utama">
    <div class="subnav-inner">
      <div id="lobbyNavTabs" class="nav-tabs" role="tablist" aria-label="Menu Lobi Publik">
        <button type="button" class="nav-tab active" data-screen="screen-opac" role="tab" aria-selected="true">
          🔍 Katalog OPAC Publik
        </button>
        <button type="button" class="nav-tab" data-screen="screen-daftar" role="tab" aria-selected="false">
          🪪 Daftar Anggota Mandiri (16 Digit NIK)
        </button>
      </div>

      <div id="staffNavTabs" class="nav-tabs" role="tablist" aria-label="3 Tab Utama Meja Sirkulasi" style="display:none;">
        <button type="button" class="nav-tab active" data-screen="screen-peminjaman" role="tab" aria-selected="true">
          1. Peminjaman &amp; Verifikasi Anggota
          <span id="tabPendingBadge" class="badge badge-warn">0</span>
        </button>
        <button type="button" class="nav-tab" data-screen="screen-pengembalian" role="tab" aria-selected="false">
          2. Pengembalian (Konfirmasi Wajib)
        </button>
        <button type="button" class="nav-tab" data-screen="screen-offline" role="tab" aria-selected="false">
          3. Mode Offline &amp; Sinkronisasi
          <span id="tabOfflineBadge" class="badge badge-danger">0</span>
        </button>
      </div>

      <div id="staffIdentityInfo" class="staff-badge-info" style="display:none;">
        Petugas Loket: <strong><?= esc($staffUser['nama']) ?></strong> (<code><?= esc($staffUser['kode']) ?></code> • Peran: <?= esc($staffUser['peran']) ?>)
      </div>
    </div>
  </nav>

  <main class="main-container">
    <!-- LAYAR 1: KATALOG OPAC PUBLIK -->
    <section id="screen-opac" class="screen active" aria-labelledby="opacHeading">
      <div class="opac-hero">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
          <div>
            <h1 id="opacHeading" style="margin:0; font-size:20px; color:var(--inl-blue-900);">
              Pencarian Katalog Koleksi Buku (OPAC Real-Time MySQL)
            </h1>
            <p style="margin:4px 0 0; font-size:13.5px; color:var(--text-muted);">
              Data langsung membaca tabel <code>catalogs</code>, <code>collections</code>, dan <code>locations</code> pada database INLISLite.
            </p>
          </div>
          <button type="button" id="btnSimulateOverdueBatch" class="btn btn-sm btn-outline">
            ⏱ Jalankan Penandaan Overdue Otomatis
          </button>
        </div>

        <div class="input-row" style="margin-bottom:14px;">
          <label for="opacSearchInput" class="sr-only">Cari judul buku, pengarang, penerbit, nomor panggil, atau kode buku</label>
          <input id="opacSearchInput" type="search" class="form-control" placeholder="Cari judul buku, pengarang, penerbit, nomor panggil, atau kode buku..." />
          <select id="opacRackFilter" class="form-control" style="max-width:240px;" aria-label="Filter Lokasi Rak">
            <option value="">Semua Lokasi Rak</option>
            <option value="Ruang Baca Umum">Ruang Baca Umum</option>
            <option value="Koleksi Referensi">Koleksi Referensi</option>
          </select>
          <button type="button" id="btnOpacSearch" class="btn btn-primary">Cari Koleksi</button>
        </div>

        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
          <div class="chip-group" role="group" aria-label="Filter Status Ketersediaan">
            <button type="button" class="chip-btn active" data-opac-status="">Semua Status</button>
            <button type="button" class="chip-btn" data-opac-status="Tersedia">Tersedia</button>
            <button type="button" class="chip-btn" data-opac-status="Dipinjam">Dipinjam</button>
            <button type="button" class="chip-btn" data-opac-status="Tertahan_Penelusuran">Tertahan / Dalam Penelusuran (Overdue)</button>
            <button type="button" class="chip-btn" data-opac-status="Hilang">Hilang</button>
          </div>
          <div id="opacResultSummary" style="font-size:13px; color:var(--text-muted); font-weight:600;"></div>
        </div>
      </div>

      <div id="opacBookList" class="opac-book-list" aria-live="polite"></div>
    </section>

    <!-- LAYAR 2: FORM PENDAFTARAN MANDIRI 16 DIGIT NIK LOBI + TIKET ANTREAN -->
    <section id="screen-daftar" class="screen" aria-labelledby="regHeading">
      <div class="grid-2col-reg">
        <div id="panel-form-reg" class="card">
          <div class="card-header">
            <div class="card-title-group">
              <div class="card-icon" aria-hidden="true">🪪</div>
              <div>
                <h1 id="regHeading" class="card-title">Formulir Pendaftaran Anggota Mandiri (Lobi Depan)</h1>
                <p class="card-subtitle">Tersimpan langsung ke tabel <code>members</code> INLISLite (status Menunggu/Pending tanpa biaya)</p>
              </div>
            </div>
          </div>
          <div class="card-body">
            <div class="alert alert-info">
              <span>ℹ️</span>
              <div>
                Tanpa integrasi API Disdukcapil. Masukkan tepat <strong>16 digit NIK</strong> agar petugas loket cukup melakukan verifikasi visual dan aktivasi 1-klik.
              </div>
            </div>

            <form id="formSelfRegister" novalidate>
              <div class="form-group">
                <label for="regNik" class="form-label">NIK (Nomor Induk Kependudukan, Wajib 16 Digit Angka) *</label>
                <div class="input-row">
                  <input id="regNik" type="text" inputmode="numeric" maxlength="16" class="form-control" placeholder="Contoh: 3303011508020099" required />
                  <span id="regNikCounter" class="badge badge-neutral" style="min-width:140px; justify-content:center;">0 / 16 digit</span>
                </div>
                <div id="regNikHint" class="field-hint">Masukkan tepat 16 digit angka sesuai KTP atau Kartu Keluarga.</div>
              </div>

              <div class="form-group">
                <label for="regNama" class="form-label">Nama Lengkap (Sesuai Kartu Identitas) *</label>
                <input id="regNama" type="text" maxlength="100" class="form-control" placeholder="Contoh: Raka Pratama" required />
              </div>

              <div class="grid-form-2">
                <div class="form-group">
                  <label for="regKategori" class="form-label">Kategori Pemustaka *</label>
                  <select id="regKategori" class="form-control" required>
                    <option value="Masyarakat_Umum">Masyarakat Umum</option>
                    <option value="Pelajar">Pelajar</option>
                    <option value="Mahasiswa">Mahasiswa</option>
                  </select>
                </div>
                <div class="form-group">
                  <label for="regTelp" class="form-label">No. Telepon / WhatsApp *</label>
                  <input id="regTelp" type="tel" maxlength="15" class="form-control" placeholder="Contoh: 081234567890" required />
                </div>
              </div>

              <div class="form-group">
                <label for="regAlamat" class="form-label">Alamat Domisili Lengkap *</label>
                <textarea id="regAlamat" class="form-control" placeholder="Contoh: Jl. Jenderal Soedirman No. 45, Kec. Purbalingga"></textarea>
              </div>

              <div class="alert alert-warn" style="margin-bottom:18px;">
                <span>📌</span>
                <div>
                  <strong>Aturan Peminjaman Perpustakaan:</strong> Maksimal <strong>2 eksemplar buku</strong> per anggota dengan durasi <strong>7 hari</strong> (dapat diperpanjang). Tidak ada denda uang tunai.
                </div>
              </div>

              <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                <button type="button" id="btnResetRegForm" class="btn btn-outline">Reset Formulir</button>
                <button type="submit" class="btn btn-primary">Kirim &amp; Ambil Nomor Antrean Verifikasi</button>
              </div>
            </form>
          </div>
        </div>

        <aside class="ticket-card" aria-label="Tiket Antrean Verifikasi Loket">
          <div style="text-align:center;">
            <div style="font-size:12px; font-weight:700; color:var(--inl-blue-700); letter-spacing:0.06em;">DINARPUS KAB. PURBALINGGA</div>
            <h2 style="margin:4px 0 2px; font-size:17px; color:var(--text-primary);">TIKET ANTREAN VERIFIKASI LOKET</h2>
            <p style="margin:0; font-size:12.5px; color:var(--text-muted);">Simpan atau cetak nomor antrean ini untuk ditunjukkan ke petugas loket</p>
          </div>

          <div class="ticket-number-box">
            <div style="font-size:11.5px; font-weight:700; color:var(--text-muted);">NOMOR ANTREAN (MemberNo)</div>
            <div id="ticketNumber" class="ticket-code">REG-2026-042</div>
            <span id="ticketStatusBadge" class="badge badge-warn">Status: Pending (Menunggu Verifikasi)</span>
          </div>

          <div class="kv-list" style="margin-bottom:16px;">
            <div class="kv-row"><span class="kv-key">NIK Pemustaka</span><span id="ticketNik" class="kv-val">-</span></div>
            <div class="kv-row"><span class="kv-key">Nama Lengkap</span><span id="ticketNama" class="kv-val">-</span></div>
            <div class="kv-row"><span class="kv-key">Kategori</span><span id="ticketKategori" class="kv-val">-</span></div>
            <div class="kv-row"><span class="kv-key">No. Telepon</span><span id="ticketTelp" class="kv-val">-</span></div>
            <div class="kv-row"><span class="kv-key">Tanggal Daftar</span><span id="ticketTanggal" class="kv-val">-</span></div>
          </div>

          <div style="display:flex; justify-content:center; margin-bottom:12px;" aria-hidden="true">
            <svg width="88" height="88" viewBox="0 0 88 88" fill="none">
              <rect x="2" y="2" width="84" height="84" rx="6" fill="#ffffff" stroke="#1f4b78" stroke-width="2"/>
              <rect x="10" y="10" width="22" height="22" stroke="#1f4b78" stroke-width="3"/>
              <rect x="16" y="16" width="10" height="10" fill="#1f4b78"/>
              <rect x="56" y="10" width="22" height="22" stroke="#1f4b78" stroke-width="3"/>
              <rect x="62" y="16" width="10" height="10" fill="#1f4b78"/>
              <rect x="10" y="56" width="22" height="22" stroke="#1f4b78" stroke-width="3"/>
              <rect x="16" y="62" width="10" height="10" fill="#1f4b78"/>
              <rect x="40" y="40" width="10" height="10" fill="#1f4b78"/>
              <rect x="56" y="42" width="8" height="8" fill="#1f4b78"/>
              <rect x="68" y="54" width="10" height="10" fill="#1f4b78"/>
              <rect x="42" y="62" width="14" height="8" fill="#1f4b78"/>
            </svg>
          </div>

          <p style="font-size:12.5px; color:var(--text-secondary); text-align:center; margin:0 0 14px;">
            Silakan menuju <strong>Meja Sirkulasi</strong> dan tunjukkan KTP/Kartu Pelajar fisik untuk aktivasi 1-klik.
          </p>

          <div class="no-print" style="display:flex; gap:10px;">
            <button type="button" id="btnPrintTicket" class="btn btn-outline" style="flex:1;">🖨 Cetak Tiket</button>
            <button type="button" id="btnGoVerifyFromTicket" class="btn btn-primary" style="flex:1;">Lihat di Loket →</button>
          </div>
        </aside>
      </div>
    </section>

    <!-- LAYAR 3: LOKET SIRKULASI: TAB PEMINJAMAN & VERIFIKASI ANGGOTA -->
    <section id="screen-peminjaman" class="screen" aria-labelledby="loanHeading">
      <div class="grid-2col-circ">
        <div class="card">
          <div class="card-header">
            <div class="card-title-group">
              <div class="card-icon" aria-hidden="true">✓</div>
              <div>
                <h2 class="card-title">Antrean Verifikasi Anggota Mandiri</h2>
                <p class="card-subtitle">Cocokkan identitas fisik lalu klik Aktivasi tanpa ketik ulang</p>
              </div>
            </div>
            <span id="pendingCountPill" class="badge badge-warn">0 Pending</span>
          </div>
          <div class="card-body">
            <div class="form-group">
              <label for="queueFilterInput" class="sr-only">Cari nomor antrean atau NIK</label>
              <input id="queueFilterInput" type="search" class="form-control" placeholder="Cari no. antrean (REG-...) atau 16 digit NIK..." />
            </div>
            <div id="pendingQueueList" aria-live="polite"></div>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <div class="card-title-group">
              <div class="card-icon" aria-hidden="true">📖</div>
              <div>
                <h1 id="loanHeading" class="card-title">Transaksi Peminjaman Buku (Maks. 2 Eksemplar • 7 Hari)</h1>
                <p class="card-subtitle">Menulis ke tabel <code>collectionloans</code> &amp; <code>collectionloanitems</code> tanpa denda uang</p>
              </div>
            </div>
          </div>
          <div class="card-body">
            <div id="loanOfflineLockAlert" class="alert alert-danger" style="display:none;">
              <span>⚡</span>
              <div>
                <strong>Server Lokal Tidak Terjangkau (Mode Offline Aktif):</strong> Form transaksi online dikunci sementara. Gunakan tab <strong>3. Mode Offline &amp; Sinkronisasi</strong>.
              </div>
            </div>

            <div class="form-group">
              <label for="loanNikInput" class="form-label">Langkah 1: Cari Anggota dengan 16 Digit NIK</label>
              <div class="input-row">
                <input id="loanNikInput" type="text" inputmode="numeric" maxlength="16" class="form-control" placeholder="Masukkan 16 digit NIK anggota aktif..." value="3303011205990003" />
                <button type="button" id="btnFindMemberLoan" class="btn btn-primary">Cek Anggota</button>
              </div>
              <div class="field-hint">
                Contoh NIK Aktif:
                <button type="button" class="btn btn-sm btn-outline quick-nik-btn" data-nik="3303011205990003" style="min-height:26px; padding:2px 8px; font-size:11.5px;">Dewi (1/2 pinjaman)</button>
                <button type="button" class="btn btn-sm btn-outline quick-nik-btn" data-nik="3303040101980005" style="min-height:26px; padding:2px 8px; font-size:11.5px;">Agus (Overdue)</button>
              </div>
            </div>

            <div id="loanMemberProfile" class="member-profile-box"></div>

            <div class="form-group">
              <label for="loanBookCodeInput" class="form-label">Langkah 2: Scan Barcode / Pilih Kode Buku (Status: Tersedia)</label>
              <div class="input-row">
                <input id="loanBookCodeInput" type="text" class="form-control" placeholder="Scan atau ketik kode_buku..." />
                <select id="loanBookQuickSelect" class="form-control" style="max-width:260px;" aria-label="Pilih cepat kode buku tersedia"></select>
                <button type="button" id="btnAddBookToLoan" class="btn btn-success">+ Tambah &amp; Simpan Pinjam</button>
              </div>
            </div>

            <div style="margin-bottom:8px; font-size:13.5px; font-weight:700; color:var(--text-primary);">
              Daftar Pinjaman Aktif Anggota (<span id="loanActiveCountLabel">0 / 2 Buku</span>):
            </div>
            <div class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Kode Buku</th>
                    <th>Judul Buku</th>
                    <th>Tgl Pinjam</th>
                    <th>Jatuh Tempo</th>
                    <th>Perpanjangan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody id="loanMemberTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- LAYAR 4: LOKET SIRKULASI: PENGEMBALIAN + MODAL KONFIRMASI WAJIB -->
    <section id="screen-pengembalian" class="screen" aria-labelledby="returnHeading">
      <div class="card">
        <div class="card-header">
          <div class="card-title-group">
            <div class="card-icon" aria-hidden="true">↩️</div>
            <div>
              <h1 id="returnHeading" class="card-title">Layar Pengembalian Buku Ringkas (Maks. 3 Langkah Klik)</h1>
              <p class="card-subtitle">Transaksi InnoDB atomik: wajib lewat Modal Konfirmasi Simpan sebelum status OPAC kembali Tersedia</p>
            </div>
          </div>
        </div>
        <div class="card-body">
          <div class="step-strip" aria-label="Tahapan Pengembalian 3 Langkah">
            <div id="retStep1" class="step-box active"><span class="step-num">1</span> Scan / Pilih Kode Buku</div>
            <div id="retStep2" class="step-box"><span class="step-num">2</span> Periksa Fisik &amp; Catatan Admin</div>
            <div id="retStep3" class="step-box"><span class="step-num">3</span> Konfirmasi Wajib Simpan Permanen</div>
          </div>

          <div id="returnOfflineLockAlert" class="alert alert-danger" style="display:none;">
            <span>⚡</span>
            <div>
              <strong>Server Lokal Tidak Terjangkau:</strong> Catat pengembalian darurat melalui tab <strong>3. Mode Offline &amp; Sinkronisasi</strong>.
            </div>
          </div>

          <div class="form-group">
            <label for="returnBookInput" class="form-label">Langkah 1: Scan Barcode / Ketik <code>kode_buku</code> yang Dikembalikan</label>
            <div class="input-row">
              <input id="returnBookInput" type="text" class="form-control" placeholder="Contoh: BK-2024-014 atau BK-2019-087..." />
              <button type="button" id="btnLookupReturn" class="btn btn-primary">Cari Pinjaman Aktif</button>
            </div>
          </div>

          <div id="returnSelectedPanel" style="display:none; margin-bottom:20px; border:1px solid var(--inl-blue-200); background:var(--inl-blue-50); border-radius:var(--radius-md); padding:18px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
              <div>
                <div id="retBookTitle" style="font-size:16px; font-weight:700; color:var(--inl-blue-900);"></div>
                <div id="retBorrowerMeta" style="font-size:13.5px; color:var(--text-secondary); margin-top:4px;"></div>
              </div>
              <span id="retLateBadge" class="badge"></span>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
              <label for="retAdminNote" class="form-label">Catatan Administratif Non-Uang (<code>keterangan_admin</code>, Opsional)</label>
              <input id="retAdminNote" type="text" maxlength="150" class="form-control" placeholder="Contoh: Buku kembali lengkap; pembinaan lisan keterlambatan (tanpa denda uang)" />
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px;">
              <button type="button" id="btnCancelReturnSelection" class="btn btn-outline">Batal</button>
              <button type="button" id="btnOpenReturnModal" class="btn btn-primary">Proses Pengembalian →</button>
            </div>
          </div>

          <div style="margin-bottom:8px; font-size:13.5px; font-weight:700; color:var(--text-primary);">
            Daftar Koleksi Sedang Dipinjam / Overdue (Klik "Pilih" untuk Mengembalikan):
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>ID Transaksi</th>
                  <th>Kode Buku</th>
                  <th>Judul Buku</th>
                  <th>Peminjam (NIK)</th>
                  <th>Jatuh Tempo</th>
                  <th>Status</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody id="returnActiveLoansBody"></tbody>
            </table>
          </div>
        </div>
      </div>
    </section>

    <!-- LAYAR 5: LOKET SIRKULASI: MODE OFFLINE AKTIF & ANTREAN SINKRONISASI -->
    <section id="screen-offline" class="screen" aria-labelledby="offlineHeading">
      <div class="card" style="margin-bottom:20px;">
        <div class="card-header">
          <div class="card-title-group">
            <div class="card-icon" aria-hidden="true">⚡</div>
            <div>
              <h1 id="offlineHeading" class="card-title">Pencatatan Darurat Mode Offline (Penyimpanan Lokal Peramban)</h1>
              <p class="card-subtitle">Disimpan lokal saat listrik padam dan disinkronkan 1-klik ke tabel MySQL INLISLite saat server menyala</p>
            </div>
          </div>
          <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <span class="badge badge-blue">Penyimpanan Lokal: localStorage / IndexedDB Siap</span>
            <button type="button" id="btnSyncOfflineNow" class="btn btn-success">
              ↻ Sinkronkan Sekarang (<span id="syncBtnCount">0</span>)
            </button>
          </div>
        </div>
        <div class="card-body">
          <form id="formOfflineEntry" class="grid-offline-entry" novalidate>
            <div class="form-group" style="margin-bottom:0;">
              <label for="offJenis" class="form-label">Jenis Transaksi *</label>
              <select id="offJenis" class="form-control">
                <option value="Peminjaman">Peminjaman</option>
                <option value="Pengembalian">Pengembalian</option>
              </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label for="offNik" class="form-label">NIK Peminjam (16 Digit) *</label>
              <input id="offNik" type="text" inputmode="numeric" maxlength="16" class="form-control" placeholder="Contoh: 3303011205990003" required />
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label for="offKodeBuku" class="form-label">Kode Buku / Barcode *</label>
              <input id="offKodeBuku" type="text" class="form-control" placeholder="Contoh: BK-2024-001" required />
            </div>
            <button type="submit" class="btn btn-primary">+ Catat ke Log Lokal</button>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <div class="card-title-group">
            <div class="card-icon" aria-hidden="true">🔄</div>
            <div>
              <h2 class="card-title">Tabel Antrean Sinkronisasi (TRANSAKSI_OFFLINE)</h2>
              <p class="card-subtitle">Gabungan antrean lokal peramban (<code>Belum_Sinkron</code>) dan riwayat tersinkron di MySQL INLISLite</p>
            </div>
          </div>
          <span id="offlinePendingLabel" class="badge badge-danger">0 Belum_Sinkron</span>
        </div>
        <div class="card-body">
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>id_log_offline</th>
                  <th>jenis_transaksi</th>
                  <th>nik_peminjam</th>
                  <th>kode_buku</th>
                  <th>waktu_catat_lokal</th>
                  <th>status_sinkronisasi</th>
                  <th>waktu_sinkronisasi</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody id="offlineQueueTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- MODAL DIALOG KONFIRMASI SIMPAN WAJIB -->
  <div id="modalReturnConfirm" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalConfirmTitle">
    <div class="modal-dialog">
      <div class="modal-header">
        <span aria-hidden="true">⚠️</span>
        <span id="modalConfirmTitle">Konfirmasi Wajib Penyimpanan Pengembalian</span>
      </div>
      <div class="modal-body">
        <div class="alert alert-warn">
          <span>📢</span>
          <div>
            <strong>Pastikan fisik buku telah diterima di meja sirkulasi!</strong><br />
            Transaksi pengembalian <strong>belum tersimpan</strong> dan status katalog OPAC masih <em>Dipinjam</em> apabila jendela ini ditutup tanpa menekan tombol Simpan Permanen.
          </div>
        </div>
        <div class="kv-list" id="modalReturnSummaryList"></div>
      </div>
      <div class="modal-footer">
        <button type="button" id="btnModalCancel" class="btn btn-outline">Batal / Periksa Ulang</button>
        <button type="button" id="btnModalConfirmSave" class="btn btn-success">✓ Ya, Simpan Permanen &amp; Perbarui OPAC</button>
      </div>
    </div>
  </div>

  <div id="toastContainer" class="toast-container" aria-live="polite" aria-atomic="true"></div>

  <script>
    window.PURBALINGGA_CONFIG = {
      baseUrl: <?= json_encode(rtrim(base_url('purbalingga'), '/')) ?>,
      initialTab: <?= json_encode($initialTab) ?>,
      staffCode: <?= json_encode($staffUser['kode']) ?>
    };
  </script>
  <script src="<?= base_url('assets/purbalingga/app.js') ?>"></script>
</body>
</html>
