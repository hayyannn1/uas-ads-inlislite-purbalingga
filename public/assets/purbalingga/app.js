(() => {
  'use strict';

  const CFG = window.PURBALINGGA_CONFIG || {
    baseUrl: '/purbalingga',
    initialTab: 'opac',
    staffCode: 'PTG-02',
  };

  const OFFLINE_STORAGE_KEY = 'dinarpus_pbg_offline_queue_v1';
  const TICKET_STORAGE_KEY = 'dinarpus_pbg_last_ticket_v1';

  const TAB_TO_SCREEN = {
    opac: 'screen-opac',
    daftar: 'screen-daftar',
    peminjaman: 'screen-peminjaman',
    pengembalian: 'screen-pengembalian',
    offline: 'screen-offline',
  };

  const state = {
    isOffline: false,
    activeScreen: TAB_TO_SCREEN[CFG.initialTab] || 'screen-opac',
    selectedLoanNik: '3303011205990003',
    selectedReturnItemId: null,
    today: new Date().toISOString().slice(0, 10),
    anggota: [],
    koleksiBuku: [],
    transaksiSirkulasi: [],
    serverOfflineLog: [],
    localOfflineQueue: loadLocalQueue(),
    lastTicket: loadLastTicket(),
  };

  let opacStatusFilter = '';

  function loadLocalQueue() {
    try {
      const raw = localStorage.getItem(OFFLINE_STORAGE_KEY);
      return raw ? JSON.parse(raw) : [];
    } catch (_) {
      return [];
    }
  }

  function saveLocalQueue() {
    try {
      localStorage.setItem(OFFLINE_STORAGE_KEY, JSON.stringify(state.localOfflineQueue));
    } catch (_) {
      // ignore storage errors
    }
  }

  function loadLastTicket() {
    try {
      const raw = localStorage.getItem(TICKET_STORAGE_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (_) {
      return null;
    }
  }

  function saveLastTicket(ticket) {
    state.lastTicket = ticket;
    try {
      localStorage.setItem(TICKET_STORAGE_KEY, JSON.stringify(ticket));
    } catch (_) {
      // ignore storage errors
    }
  }

  function nowDateTime() {
    const d = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
  }

  function showToast(message, variant = 'info') {
    const container = document.getElementById('toastContainer');
    const el = document.createElement('div');
    el.className = `toast ${variant}`;
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => el.remove(), 4500);
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  async function apiCall(path, method = 'GET', body = null) {
    const opts = {
      method,
      headers: { Accept: 'application/json' },
    };
    if (body !== null) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    const res = await fetch(`${CFG.baseUrl}/${path}`, opts);
    const json = await res.json().catch(() => ({ ok: false, message: 'Respons server tidak valid' }));
    if (!res.ok || !json.ok) {
      throw new Error(json.message || `HTTP ${res.status}`);
    }
    return json;
  }

  function applySnapshot(data) {
    if (!data) return;
    state.anggota = data.anggota || [];
    state.koleksiBuku = data.koleksiBuku || [];
    state.transaksiSirkulasi = data.transaksiSirkulasi || [];
    state.serverOfflineLog = data.transaksiOfflineLog || [];
    if (data.today) state.today = data.today;

    if (!state.lastTicket) {
      const pending = state.anggota.find((a) => a.status_keanggotaan === 'Pending') || state.anggota[0];
      if (pending) {
        state.lastTicket = { ...pending };
      }
    }
  }

  async function bootstrapData() {
    try {
      const res = await apiCall('api/bootstrap');
      applySnapshot(res.data);
      renderAll();
    } catch (err) {
      showToast(`Mode Offline terdeteksi (${err.message})`, 'danger');
      state.isOffline = true;
      renderAll();
    }
  }

  function findBook(kode) {
    return state.koleksiBuku.find((b) => b.kode_buku.toUpperCase() === kode.trim().toUpperCase());
  }

  function findMember(nik) {
    return state.anggota.find((a) => a.nik === nik.trim());
  }

  function getActiveLoansForNik(nik) {
    return state.transaksiSirkulasi.filter(
      (t) => t.nik === nik && t.status_transaksi !== 'Selesai'
    );
  }

  // ---------- Screen & Area Switching ----------
  function switchScreen(screenId) {
    state.activeScreen = screenId;

    document.querySelectorAll('.screen').forEach((s) => {
      s.classList.toggle('active', s.id === screenId);
    });

    document.querySelectorAll('.proto-pill[data-screen]').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.screen === screenId);
    });

    const isLobby = screenId === 'screen-opac' || screenId === 'screen-daftar';
    document.getElementById('lobbyNavTabs').style.display = isLobby ? 'flex' : 'none';
    document.getElementById('staffNavTabs').style.display = isLobby ? 'none' : 'flex';
    document.getElementById('staffIdentityInfo').style.display = isLobby ? 'none' : 'block';

    const switchBtn = document.getElementById('btnSwitchArea');
    switchBtn.textContent = isLobby ? 'Buka Meja Sirkulasi Petugas →' : '← Kembali ke Area Lobi (OPAC)';

    document.querySelectorAll('.nav-tab[data-screen]').forEach((tab) => {
      const active = tab.dataset.screen === screenId;
      tab.classList.toggle('active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });

    renderAll();
  }

  function updateConnectionUI() {
    const offlineCount = state.localOfflineQueue.filter((o) => o.status_sinkronisasi === 'Belum_Sinkron').length;
    const toggleBtn = document.getElementById('btnTogglePowerOutage');
    const banner = document.getElementById('offlineGlobalBanner');
    const connBadge = document.getElementById('connStatusBadge');
    const connText = document.getElementById('connStatusText');

    toggleBtn.classList.toggle('is-offline', state.isOffline);
    toggleBtn.setAttribute('aria-pressed', state.isOffline ? 'true' : 'false');
    toggleBtn.textContent = state.isOffline
      ? '🔌 Pulihkan Listrik & Server (Online)'
      : '⚡ Simulasi Listrik Padam (Offline)';

    banner.classList.toggle('hidden', !state.isOffline);
    document.getElementById('bannerOfflineCount').textContent = offlineCount;

    connBadge.classList.toggle('offline', state.isOffline);
    connText.textContent = state.isOffline ? 'Mode Offline Aktif' : 'MySQL INLISLite Terhubung';

    document.getElementById('loanOfflineLockAlert').style.display = state.isOffline ? 'flex' : 'none';
    document.getElementById('returnOfflineLockAlert').style.display = state.isOffline ? 'flex' : 'none';
    document.getElementById('btnAddBookToLoan').disabled = state.isOffline;
    document.getElementById('btnLookupReturn').disabled = state.isOffline;

    const syncBtn = document.getElementById('btnSyncOfflineNow');
    syncBtn.disabled = state.isOffline || offlineCount === 0;
    document.getElementById('syncBtnCount').textContent = offlineCount;
    document.getElementById('tabOfflineBadge').textContent = offlineCount;
    document.getElementById('offlinePendingLabel').textContent = `${offlineCount} Belum_Sinkron`;
  }

  // ---------- Screen 1: OPAC ----------
  function renderOpac() {
    const query = (document.getElementById('opacSearchInput').value || '').trim().toLowerCase();
    const rack = document.getElementById('opacRackFilter').value;

    const filtered = state.koleksiBuku.filter((b) => {
      const matchQuery =
        !query ||
        b.kode_buku.toLowerCase().includes(query) ||
        b.judul_buku.toLowerCase().includes(query) ||
        b.pengarang.toLowerCase().includes(query) ||
        b.penerbit.toLowerCase().includes(query) ||
        b.nomor_panggil.toLowerCase().includes(query);
      const matchStatus = !opacStatusFilter || b.status_ketersediaan === opacStatusFilter;
      const matchRack = !rack || b.lokasi_rak.includes(rack);
      return matchQuery && matchStatus && matchRack;
    });

    document.getElementById('opacResultSummary').textContent =
      `Menampilkan ${filtered.length} dari ${state.koleksiBuku.length} koleksi`;

    const listEl = document.getElementById('opacBookList');
    if (filtered.length === 0) {
      listEl.innerHTML = `<div class="card"><div class="card-body" style="text-align:center; color:var(--text-muted);">Tidak ditemukan koleksi buku yang sesuai.</div></div>`;
      return;
    }

    listEl.innerHTML = filtered
      .map((b) => {
        let badgeHtml = '';
        let statusNote = '';
        if (b.status_ketersediaan === 'Tersedia') {
          badgeHtml = `<span class="badge badge-success">✓ Tersedia di Rak</span>`;
          statusNote = 'Dapat dipinjam di Meja Sirkulasi (Maks. 2 buku, 7 hari)';
        } else if (b.status_ketersediaan === 'Dipinjam') {
          badgeHtml = `<span class="badge badge-warn">● Sedang Dipinjam</span>`;
          const loan = state.transaksiSirkulasi.find((t) => t.kode_buku === b.kode_buku && t.status_transaksi !== 'Selesai');
          statusNote = loan ? `Estimasi kembali: ${loan.tanggal_jatuh_tempo}` : 'Sedang dalam masa peminjaman';
        } else if (b.status_ketersediaan === 'Tertahan_Penelusuran') {
          badgeHtml = `<span class="badge badge-danger">⚠ Tertahan / Dalam Penelusuran (Overdue)</span>`;
          statusNote = 'Melewati batas toleransi keterlambatan (penandaan otomatis sistem)';
        } else {
          badgeHtml = `<span class="badge badge-neutral">✕ Hilang</span>`;
          statusNote = 'Ditandai hilang oleh Staf Pengolahan Koleksi';
        }

        return `
          <article class="book-card">
            <div class="book-cover-box" aria-hidden="true">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" style="margin-bottom:4px;">
                <path d="M4 19.5A2.5 2.5 0 016.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z" stroke="#2d659e" stroke-width="1.8"/>
              </svg>
              BUKU
            </div>
            <div>
              <h2 class="book-title">${escapeHtml(b.judul_buku)}</h2>
              <div class="book-meta">
                Kode: <strong>${escapeHtml(b.kode_buku)}</strong> &bull;
                Pengarang: ${escapeHtml(b.pengarang)} &bull;
                Penerbit: ${escapeHtml(b.penerbit)} (${escapeHtml(b.tahun_terbit)})
              </div>
              <div class="book-tags">
                <span class="badge badge-neutral">No. Panggil: ${escapeHtml(b.nomor_panggil)}</span>
                <span class="badge badge-blue">📍 ${escapeHtml(b.lokasi_rak)}</span>
              </div>
            </div>
            <div class="book-status-col">
              ${badgeHtml}
              <div style="font-size:12px; color:var(--text-muted);">${escapeHtml(statusNote)}</div>
            </div>
          </article>
        `;
      })
      .join('');
  }

  // ---------- Screen 2: Ticket ----------
  function renderTicket() {
    const t = state.lastTicket;
    if (!t) return;
    const memberObj = findMember(t.nik);
    const currentStatus = memberObj ? memberObj.status_keanggotaan : t.status_keanggotaan;

    document.getElementById('ticketNumber').textContent = t.no_antrean_reg;
    document.getElementById('ticketNik').textContent = t.nik;
    document.getElementById('ticketNama').textContent = t.nama_lengkap;
    document.getElementById('ticketKategori').textContent = t.kategori_pemustaka;
    document.getElementById('ticketTelp').textContent = t.no_telepon;
    document.getElementById('ticketTanggal').textContent = t.tanggal_daftar;

    const badge = document.getElementById('ticketStatusBadge');
    if (currentStatus === 'Aktif') {
      badge.className = 'badge badge-success';
      badge.textContent = 'Status: Aktif (Sudah Diverifikasi Loket)';
    } else {
      badge.className = 'badge badge-warn';
      badge.textContent = 'Status: Pending (Menunggu Verifikasi)';
    }
  }

  // ---------- Screen 3: Pending Queue + Loan ----------
  function renderPendingQueue() {
    const qFilter = (document.getElementById('queueFilterInput').value || '').trim().toLowerCase();
    const pendingAll = state.anggota.filter((a) => a.status_keanggotaan === 'Pending');
    document.getElementById('pendingCountPill').textContent = `${pendingAll.length} Pending`;
    document.getElementById('tabPendingBadge').textContent = pendingAll.length;

    const filtered = pendingAll.filter(
      (a) =>
        !qFilter ||
        a.no_antrean_reg.toLowerCase().includes(qFilter) ||
        a.nik.includes(qFilter) ||
        a.nama_lengkap.toLowerCase().includes(qFilter)
    );

    const listEl = document.getElementById('pendingQueueList');
    if (filtered.length === 0) {
      listEl.innerHTML = `<div class="alert alert-info" style="margin-bottom:0;"><span>✓</span><div>Tidak ada antrean verifikasi anggota yang menunggu.</div></div>`;
      return;
    }

    listEl.innerHTML = filtered
      .map(
        (a) => `
        <div class="queue-item">
          <div class="queue-item-top">
            <span class="badge badge-blue">${escapeHtml(a.no_antrean_reg)}</span>
            <span class="badge badge-warn">Pending</span>
          </div>
          <div style="font-weight:700; font-size:15px; margin-bottom:2px;">${escapeHtml(a.nama_lengkap)}</div>
          <div style="font-size:12.5px; color:var(--text-secondary); margin-bottom:6px;">
            NIK: <code>${escapeHtml(a.nik)}</code> &bull; ${escapeHtml(a.kategori_pemustaka)} &bull; ${escapeHtml(a.no_telepon)}
          </div>
          <div style="font-size:12px; color:var(--text-muted); margin-bottom:10px;">
            Alamat: ${escapeHtml(a.alamat)}
          </div>
          <button type="button" class="btn btn-sm btn-primary btn-activate-member" data-nik="${escapeHtml(a.nik)}" style="width:100%;">
            ✓ Aktivasi Anggota (1-Klik)
          </button>
        </div>
      `
      )
      .join('');
  }

  function renderLoanPanel() {
    const member = findMember(state.selectedLoanNik);
    const profileBox = document.getElementById('loanMemberProfile');
    const tbody = document.getElementById('loanMemberTableBody');
    const quickSelect = document.getElementById('loanBookQuickSelect');

    const availBooks = state.koleksiBuku.filter((b) => b.status_ketersediaan === 'Tersedia');
    quickSelect.innerHTML =
      `<option value="">-- Pilih Cepat Buku Tersedia (${availBooks.length}) --</option>` +
      availBooks.map((b) => `<option value="${escapeHtml(b.kode_buku)}">${escapeHtml(b.kode_buku)} | ${escapeHtml(b.judul_buku.slice(0, 34))}</option>`).join('');

    if (!member) {
      profileBox.innerHTML = `<div style="color:var(--status-danger-text); font-weight:600;">Anggota dengan NIK tersebut tidak ditemukan di tabel members.</div>`;
      document.getElementById('loanActiveCountLabel').textContent = '0 / 2 Buku';
      tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; color:var(--text-muted);">Belum ada anggota dipilih.</td></tr>`;
      return;
    }

    const activeLoans = getActiveLoansForNik(member.nik);
    const quotaFull = activeLoans.length >= 2;
    const isMemberActive = member.status_keanggotaan === 'Aktif';

    profileBox.innerHTML = `
      <div>
        <div style="font-size:16px; font-weight:700; color:var(--inl-blue-900);">
          ${escapeHtml(member.nama_lengkap)} <span style="font-weight:500; font-size:13.5px;">(NIK: <code>${escapeHtml(member.nik)}</code>)</span>
        </div>
        <div style="font-size:13px; color:var(--text-secondary); margin-top:4px;">
          Kategori: <strong>${escapeHtml(member.kategori_pemustaka)}</strong> &bull;
          Status: <span class="badge ${isMemberActive ? 'badge-success' : 'badge-warn'}">${escapeHtml(member.status_keanggotaan)}</span> &bull;
          Sanksi: <strong>Non-Uang (Tanpa Denda Tunai)</strong>
        </div>
      </div>
      <div>
        <span class="badge ${quotaFull ? 'badge-danger' : 'badge-blue'}" style="font-size:13px; padding:7px 14px;">
          Kuota Aktif: ${activeLoans.length} / 2 Buku
        </span>
      </div>
    `;

    document.getElementById('loanActiveCountLabel').textContent = `${activeLoans.length} / 2 Buku`;

    if (activeLoans.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; color:var(--text-muted);">Anggota ini belum memiliki pinjaman aktif.</td></tr>`;
      return;
    }

    tbody.innerHTML = activeLoans
      .map((loan) => {
        const book = findBook(loan.kode_buku);
        const title = book ? book.judul_buku : loan.kode_buku;
        const isOverdue = loan.status_transaksi === 'Overdue';
        return `
          <tr>
            <td><strong>${escapeHtml(loan.kode_buku)}</strong></td>
            <td>${escapeHtml(title)}</td>
            <td>${escapeHtml(loan.tanggal_pinjam)}</td>
            <td><strong>${escapeHtml(loan.tanggal_jatuh_tempo)}</strong></td>
            <td>${loan.jumlah_perpanjangan}x</td>
            <td><span class="badge ${isOverdue ? 'badge-danger' : 'badge-warn'}">${escapeHtml(loan.status_transaksi)}</span></td>
            <td>
              <button type="button" class="btn btn-sm btn-outline btn-extend-loan" data-itemid="${loan.item_id}" ${state.isOffline ? 'disabled' : ''}>
                +7 Hari
              </button>
            </td>
          </tr>
        `;
      })
      .join('');
  }

  // ---------- Screen 4: Return & Modal ----------
  function renderReturnScreen() {
    const activeLoans = state.transaksiSirkulasi.filter((t) => t.status_transaksi !== 'Selesai');
    const tbody = document.getElementById('returnActiveLoansBody');

    if (activeLoans.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; color:var(--text-muted);">Seluruh koleksi pinjaman telah dikembalikan.</td></tr>`;
    } else {
      tbody.innerHTML = activeLoans
        .map((t) => {
          const book = findBook(t.kode_buku);
          const member = findMember(t.nik);
          const isOverdue = t.status_transaksi === 'Overdue';
          return `
            <tr>
              <td><code>${escapeHtml(t.id_transaksi)}</code></td>
              <td><strong>${escapeHtml(t.kode_buku)}</strong></td>
              <td>${escapeHtml(book ? book.judul_buku : '-')}</td>
              <td>${escapeHtml(member ? member.nama_lengkap : '-')} (<code>${escapeHtml(t.nik)}</code>)</td>
              <td>${escapeHtml(t.tanggal_jatuh_tempo)}</td>
              <td><span class="badge ${isOverdue ? 'badge-danger' : 'badge-warn'}">${escapeHtml(t.status_transaksi)}</span></td>
              <td>
                <button type="button" class="btn btn-sm btn-primary btn-pick-return" data-itemid="${t.item_id}" ${state.isOffline ? 'disabled' : ''}>
                  Pilih
                </button>
              </td>
            </tr>
          `;
        })
        .join('');
    }

    const panel = document.getElementById('returnSelectedPanel');
    const step1 = document.getElementById('retStep1');
    const step2 = document.getElementById('retStep2');
    const step3 = document.getElementById('retStep3');

    const selected = state.transaksiSirkulasi.find(
      (t) => t.item_id === state.selectedReturnItemId && t.status_transaksi !== 'Selesai'
    );

    if (!selected) {
      panel.style.display = 'none';
      step1.className = 'step-box active';
      step2.className = 'step-box';
      step3.className = 'step-box';
      return;
    }

    const book = findBook(selected.kode_buku);
    const member = findMember(selected.nik);
    const isLate = selected.tanggal_jatuh_tempo < state.today;

    panel.style.display = 'block';
    step1.className = 'step-box done';
    step2.className = 'step-box active';
    step3.className = 'step-box';

    document.getElementById('retBookTitle').textContent = `${selected.kode_buku} | ${book ? book.judul_buku : ''}`;
    document.getElementById('retBorrowerMeta').textContent =
      `Peminjam: ${member ? member.nama_lengkap : ''} (NIK: ${selected.nik}) • Pinjam: ${selected.tanggal_pinjam} • Jatuh Tempo: ${selected.tanggal_jatuh_tempo}`;

    const lateBadge = document.getElementById('retLateBadge');
    if (isLate) {
      lateBadge.className = 'badge badge-danger';
      lateBadge.textContent = 'Terlambat (Sanksi Administratif Non-Uang, Tanpa Denda Tunai)';
    } else {
      lateBadge.className = 'badge badge-success';
      lateBadge.textContent = 'Tepat Waktu';
    }
    document.getElementById('retAdminNote').value = selected.keterangan_admin || '';
  }

  function openReturnConfirmModal() {
    const selected = state.transaksiSirkulasi.find(
      (t) => t.item_id === state.selectedReturnItemId && t.status_transaksi !== 'Selesai'
    );
    if (!selected) return;

    const book = findBook(selected.kode_buku);
    const member = findMember(selected.nik);
    const note = (document.getElementById('retAdminNote').value || '').trim() || 'Tidak ada catatan khusus (Tanpa Denda Uang)';

    document.getElementById('retStep2').className = 'step-box done';
    document.getElementById('retStep3').className = 'step-box active';

    document.getElementById('modalReturnSummaryList').innerHTML = `
      <div class="kv-row"><span class="kv-key">ID Transaksi</span><span class="kv-val">${escapeHtml(selected.id_transaksi)}</span></div>
      <div class="kv-row"><span class="kv-key">Kode &amp; Judul Buku</span><span class="kv-val">${escapeHtml(selected.kode_buku)} | ${escapeHtml(book ? book.judul_buku : '')}</span></div>
      <div class="kv-row"><span class="kv-key">Peminjam (NIK)</span><span class="kv-val">${escapeHtml(member ? member.nama_lengkap : '')} (${escapeHtml(selected.nik)})</span></div>
      <div class="kv-row"><span class="kv-key">Tanggal Kembali</span><span class="kv-val">${state.today} (Status → Selesai)</span></div>
      <div class="kv-row"><span class="kv-key">Status Baru OPAC</span><span class="kv-val" style="color:var(--status-success-text);">Tersedia (${escapeHtml(book ? book.lokasi_rak : '')})</span></div>
      <div class="kv-row"><span class="kv-key">Catatan Administratif</span><span class="kv-val">${escapeHtml(note)}</span></div>
    `;

    document.getElementById('modalReturnConfirm').classList.add('open');
    document.getElementById('btnModalConfirmSave').focus();
  }

  function closeReturnConfirmModal() {
    document.getElementById('modalReturnConfirm').classList.remove('open');
    renderReturnScreen();
  }

  // ---------- Screen 5: Offline Queue ----------
  function renderOfflineQueue() {
    const tbody = document.getElementById('offlineQueueTableBody');
    const combined = [...state.localOfflineQueue, ...state.serverOfflineLog];

    if (combined.length === 0) {
      tbody.innerHTML = `<tr><td colspan="8" style="text-align:center; color:var(--text-muted);">Belum ada log transaksi offline.</td></tr>`;
      return;
    }

    tbody.innerHTML = combined
      .map((row) => {
        let statusBadge = '';
        if (row.status_sinkronisasi === 'Belum_Sinkron') {
          statusBadge = `<span class="badge badge-danger">Belum_Sinkron</span>`;
        } else if (row.status_sinkronisasi === 'Tersinkron') {
          statusBadge = `<span class="badge badge-success">✓ Tersinkron</span>`;
        } else {
          statusBadge = `<span class="badge badge-warn">Perlu Tinjauan Manual</span>`;
        }

        const canDelete = row.status_sinkronisasi === 'Belum_Sinkron';
        return `
          <tr>
            <td><code>${escapeHtml(row.id_log_offline)}</code></td>
            <td><span class="badge badge-blue">${escapeHtml(row.jenis_transaksi)}</span></td>
            <td><code>${escapeHtml(row.nik_peminjam)}</code></td>
            <td><strong>${escapeHtml(row.kode_buku)}</strong></td>
            <td>${escapeHtml(row.waktu_catat_lokal)}</td>
            <td>
              ${statusBadge}
              ${row.catatan_sinkron ? `<div style="font-size:11px; color:var(--status-warn-text); margin-top:3px;">${escapeHtml(row.catatan_sinkron)}</div>` : ''}
            </td>
            <td>${escapeHtml(row.waktu_sinkronisasi || '-')}</td>
            <td>
              ${
                canDelete
                  ? `<button type="button" class="btn btn-sm btn-outline btn-del-offline" data-offid="${escapeHtml(row.id_log_offline)}">Hapus</button>`
                  : `<span style="font-size:12px; color:var(--text-muted);">✓ Tersimpan di MySQL</span>`
              }
            </td>
          </tr>
        `;
      })
      .join('');
  }

  function renderAll() {
    updateConnectionUI();
    renderOpac();
    renderTicket();
    renderPendingQueue();
    renderLoanPanel();
    renderReturnScreen();
    renderOfflineQueue();
  }

  // =========================================================================
  // EVENT HANDLERS
  // =========================================================================

  document.querySelectorAll('.proto-pill[data-screen], .nav-tab[data-screen]').forEach((btn) => {
    btn.addEventListener('click', () => switchScreen(btn.dataset.screen));
  });

  document.getElementById('btnSwitchArea').addEventListener('click', () => {
    const isLobby = state.activeScreen === 'screen-opac' || state.activeScreen === 'screen-daftar';
    switchScreen(isLobby ? 'screen-peminjaman' : 'screen-opac');
  });

  document.getElementById('btnBannerGoOffline').addEventListener('click', () => switchScreen('screen-offline'));

  document.getElementById('btnTogglePowerOutage').addEventListener('click', () => {
    state.isOffline = !state.isOffline;
    updateConnectionUI();
    renderLoanPanel();
    renderReturnScreen();
    if (state.isOffline) {
      showToast('Listrik padam disimulasikan! Layanan dialihkan ke Mode Offline (localStorage).', 'danger');
      if (state.activeScreen === 'screen-peminjaman' || state.activeScreen === 'screen-pengembalian') {
        switchScreen('screen-offline');
      }
    } else {
      showToast('Server MySQL INLISLite kembali terhubung! Silakan klik Sinkronkan Sekarang.', 'success');
      bootstrapData();
    }
  });

  document.getElementById('btnResetDemo').addEventListener('click', async () => {
    try {
      const res = await apiCall('api/seed-demo', 'POST', {});
      state.localOfflineQueue = [];
      saveLocalQueue();
      state.lastTicket = null;
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'info');
    } catch (err) {
      showToast(`Gagal reset MySQL: ${err.message}`, 'danger');
    }
  });

  // Screen 1: OPAC
  document.getElementById('opacSearchInput').addEventListener('input', renderOpac);
  document.getElementById('opacRackFilter').addEventListener('change', renderOpac);
  document.getElementById('btnOpacSearch').addEventListener('click', renderOpac);

  document.querySelectorAll('.chip-btn[data-opac-status]').forEach((chip) => {
    chip.addEventListener('click', () => {
      document.querySelectorAll('.chip-btn[data-opac-status]').forEach((c) => c.classList.remove('active'));
      chip.classList.add('active');
      opacStatusFilter = chip.dataset.opacStatus;
      renderOpac();
    });
  });

  document.getElementById('btnSimulateOverdueBatch').addEventListener('click', async () => {
    try {
      const res = await apiCall('api/mark-overdue', 'POST', {});
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'warn');
    } catch (err) {
      showToast(`Gagal menjalankan scheduler: ${err.message}`, 'danger');
    }
  });

  // Screen 2: Register
  const regNikInput = document.getElementById('regNik');
  regNikInput.addEventListener('input', () => {
    regNikInput.value = regNikInput.value.replace(/\D/g, '').slice(0, 16);
    const len = regNikInput.value.length;
    const counter = document.getElementById('regNikCounter');
    const hint = document.getElementById('regNikHint');
    counter.textContent = `${len} / 16 digit`;
    if (len === 16) {
      counter.className = 'badge badge-success';
      hint.className = 'field-hint valid';
      hint.textContent = '✓ Panjang 16 digit NIK terpenuhi.';
    } else {
      counter.className = 'badge badge-neutral';
      hint.className = 'field-hint';
      hint.textContent = `Kurang ${16 - len} digit lagi (wajib tepat 16 digit numerik).`;
    }
  });

  document.getElementById('btnResetRegForm').addEventListener('click', () => {
    document.getElementById('formSelfRegister').reset();
    regNikInput.dispatchEvent(new Event('input'));
  });

  document.getElementById('formSelfRegister').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
      nik: regNikInput.value.trim(),
      nama_lengkap: document.getElementById('regNama').value.trim(),
      kategori_pemustaka: document.getElementById('regKategori').value,
      no_telepon: document.getElementById('regTelp').value.trim(),
      alamat: document.getElementById('regAlamat').value.trim(),
    };
    try {
      const res = await apiCall('api/register', 'POST', payload);
      saveLastTicket(res.ticket);
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'success');
    } catch (err) {
      showToast(err.message, 'danger');
    }
  });

  document.getElementById('btnPrintTicket').addEventListener('click', () => window.print());
  document.getElementById('btnGoVerifyFromTicket').addEventListener('click', () => switchScreen('screen-peminjaman'));

  // Screen 3: Verification & Loan
  document.getElementById('queueFilterInput').addEventListener('input', renderPendingQueue);

  document.getElementById('pendingQueueList').addEventListener('click', async (e) => {
    const btn = e.target.closest('.btn-activate-member');
    if (!btn) return;
    if (state.isOffline) {
      showToast('Aktivasi anggota butuh koneksi server lokal.', 'danger');
      return;
    }
    try {
      const res = await apiCall('api/activate-member', 'POST', { nik: btn.dataset.nik });
      state.selectedLoanNik = btn.dataset.nik;
      document.getElementById('loanNikInput').value = btn.dataset.nik;
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'success');
    } catch (err) {
      showToast(err.message, 'danger');
    }
  });

  document.getElementById('btnFindMemberLoan').addEventListener('click', () => {
    state.selectedLoanNik = document.getElementById('loanNikInput').value.trim();
    renderLoanPanel();
  });

  document.querySelectorAll('.quick-nik-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.getElementById('loanNikInput').value = btn.dataset.nik;
      state.selectedLoanNik = btn.dataset.nik;
      renderLoanPanel();
    });
  });

  document.getElementById('loanBookQuickSelect').addEventListener('change', (e) => {
    if (e.target.value) {
      document.getElementById('loanBookCodeInput').value = e.target.value;
    }
  });

  document.getElementById('btnAddBookToLoan').addEventListener('click', async () => {
    if (state.isOffline) return;
    const kodeBuku = document.getElementById('loanBookCodeInput').value.trim();
    try {
      const res = await apiCall('api/loan', 'POST', {
        nik: state.selectedLoanNik,
        kode_buku: kodeBuku,
      });
      document.getElementById('loanBookCodeInput').value = '';
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'success');
    } catch (err) {
      showToast(err.message, 'danger');
    }
  });

  document.getElementById('loanMemberTableBody').addEventListener('click', async (e) => {
    const btn = e.target.closest('.btn-extend-loan');
    if (!btn) return;
    try {
      const res = await apiCall('api/extend', 'POST', { item_id: Number(btn.dataset.itemid) });
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'success');
    } catch (err) {
      showToast(err.message, 'danger');
    }
  });

  // Screen 4: Return
  document.getElementById('btnLookupReturn').addEventListener('click', () => {
    const code = document.getElementById('returnBookInput').value.trim().toUpperCase();
    const trx = state.transaksiSirkulasi.find(
      (t) => t.kode_buku.toUpperCase() === code && t.status_transaksi !== 'Selesai'
    );
    if (!trx) {
      showToast(`Tidak ditemukan transaksi pinjam aktif untuk kode buku "${code}".`, 'warn');
      return;
    }
    state.selectedReturnItemId = trx.item_id;
    renderReturnScreen();
  });

  document.getElementById('returnActiveLoansBody').addEventListener('click', (e) => {
    const btn = e.target.closest('.btn-pick-return');
    if (!btn) return;
    state.selectedReturnItemId = Number(btn.dataset.itemid);
    const trx = state.transaksiSirkulasi.find((t) => t.item_id === state.selectedReturnItemId);
    if (trx) document.getElementById('returnBookInput').value = trx.kode_buku;
    renderReturnScreen();
  });

  document.getElementById('btnCancelReturnSelection').addEventListener('click', () => {
    state.selectedReturnItemId = null;
    renderReturnScreen();
  });

  document.getElementById('btnOpenReturnModal').addEventListener('click', openReturnConfirmModal);
  document.getElementById('btnModalCancel').addEventListener('click', closeReturnConfirmModal);

  document.getElementById('btnModalConfirmSave').addEventListener('click', async () => {
    if (!state.selectedReturnItemId) {
      closeReturnConfirmModal();
      return;
    }
    const note = (document.getElementById('retAdminNote').value || '').trim();
    try {
      const res = await apiCall('api/return', 'POST', {
        item_id: state.selectedReturnItemId,
        keterangan_admin: note,
      });
      state.selectedReturnItemId = null;
      document.getElementById('returnBookInput').value = '';
      closeReturnConfirmModal();
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'success');
    } catch (err) {
      showToast(err.message, 'danger');
    }
  });

  // Screen 5: Offline Local Queue & 1-Click Sync to MySQL
  document.getElementById('formOfflineEntry').addEventListener('submit', (e) => {
    e.preventDefault();
    const jenis = document.getElementById('offJenis').value;
    const nikInput = document.getElementById('offNik');
    const kodeInput = document.getElementById('offKodeBuku');
    const nik = nikInput.value.replace(/\D/g, '').trim();
    const kode = kodeInput.value.trim().toUpperCase();

    if (!/^\d{16}$/.test(nik)) {
      showToast('NIK Peminjam harus berisi 16 digit angka.', 'danger');
      nikInput.focus();
      return;
    }
    if (!kode) {
      showToast('Masukkan Kode Buku / Barcode.', 'danger');
      kodeInput.focus();
      return;
    }

    const logItem = {
      id_log_offline: `OFF-${state.today.replace(/-/g, '')}-${String(Date.now()).slice(-4)}`,
      id_petugas: CFG.staffCode,
      nik_peminjam: nik,
      kode_buku: kode,
      jenis_transaksi: jenis,
      waktu_catat_lokal: nowDateTime(),
      status_sinkronisasi: 'Belum_Sinkron',
      waktu_sinkronisasi: null,
      catatan_sinkron: '',
    };

    state.localOfflineQueue.unshift(logItem);
    saveLocalQueue();
    nikInput.value = '';
    kodeInput.value = '';
    renderAll();
    showToast(`Tercatat di penyimpanan lokal: ${logItem.id_log_offline} (${jenis}).`, 'info');
  });

  document.getElementById('offlineQueueTableBody').addEventListener('click', (e) => {
    const btn = e.target.closest('.btn-del-offline');
    if (!btn) return;
    state.localOfflineQueue = state.localOfflineQueue.filter((o) => o.id_log_offline !== btn.dataset.offid);
    saveLocalQueue();
    renderAll();
  });

  document.getElementById('btnSyncOfflineNow').addEventListener('click', async () => {
    if (state.isOffline) {
      showToast('Server masih offline. Pulihkan koneksi terlebih dahulu.', 'danger');
      return;
    }
    const pendingItems = state.localOfflineQueue.filter((o) => o.status_sinkronisasi === 'Belum_Sinkron');
    if (pendingItems.length === 0) return;

    try {
      const res = await apiCall('api/offline-sync', 'POST', { items: pendingItems });
      state.localOfflineQueue = [];
      saveLocalQueue();
      applySnapshot(res.data);
      renderAll();
      showToast(res.message, 'success');
    } catch (err) {
      showToast(`Sinkronisasi gagal: ${err.message}`, 'danger');
    }
  });

  // Initialize
  switchScreen(state.activeScreen);
  bootstrapData();
})();
