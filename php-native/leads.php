<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/lead_actions.php';

$user = require_auth();
$pdo = get_db();

handle_lead_post_actions($pdo, $user, 'leads.php');

$salesOptions = get_active_sales_users($pdo);

// Ambil daftar contacts untuk dropdown form lead
$cSql = 'SELECT contact_id, contact_code, company_name, contact_person, lifecycle_status FROM contacts'
    . ($user['role'] === 'Sales' ? ' WHERE assigned_sales_id = :uid' : '')
    . ' ORDER BY company_name ASC, contact_person ASC';
$cStmt = $pdo->prepare($cSql);
$cStmt->execute($user['role'] === 'Sales' ? [':uid' => (int) $user['user_id']] : []);
$contactsList = $cStmt->fetchAll();

// Filter
$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? 'all');
$priorityFilter = (string) ($_GET['priority'] ?? 'all');
$serviceFilter = (string) ($_GET['service'] ?? 'all');

$conds = [];
$params = [];
if ($user['role'] === 'Sales') {
    $conds[] = 'l.assigned_sales_id = :uid';
    $params[':uid'] = (int) $user['user_id'];
}
if ($statusFilter !== 'all' && in_array($statusFilter, PIPELINE_STATUSES, true)) {
    $conds[] = 'l.pipeline_status = :st';
    $params[':st'] = $statusFilter;
}
if ($priorityFilter !== 'all' && in_array($priorityFilter, PRIORITY_OPTIONS, true)) {
    $conds[] = 'l.priority = :pr';
    $params[':pr'] = $priorityFilter;
}
if ($serviceFilter !== 'all' && $serviceFilter !== '') {
    $conds[] = 'l.product_or_service = :srv';
    $params[':srv'] = $serviceFilter;
}
if ($search !== '') {
    $conds[] = '(l.lead_code LIKE :s1 OR l.lead_title LIKE :s2 OR l.product_or_service LIKE :s3 OR c.company_name LIKE :s4 OR c.contact_person LIKE :s5)';
    $pat = '%' . $search . '%';
    for ($i = 1; $i <= 5; $i++) {
        $params[":s{$i}"] = $pat;
    }
}

$whereSql = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
$stmt = $pdo->prepare(
    "SELECT l.*, c.contact_code, c.contact_person, c.company_name, c.lifecycle_status AS contact_lifecycle,
            u.full_name AS assigned_sales_name,
            (SELECT COUNT(*) FROM followups f WHERE f.lead_id = l.lead_id) AS followups_count
     FROM leads l
     JOIN contacts c ON c.contact_id = l.contact_id
     JOIN users u ON u.user_id = l.assigned_sales_id
     {$whereSql}
     ORDER BY l.updated_at DESC"
);
$stmt->execute($params);
$leads = $stmt->fetchAll();

$autoOpenNew = isset($_GET['new']) || isset($_GET['newForContact']);
$preselectContactId = (int) ($_GET['newForContact'] ?? 0);

$pageTitle = 'Leads';
$activeMenu = 'leads';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <h2 class="text-xl font-extrabold text-slate-900">Daftar Leads Percetakan</h2>
      <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Kelola peluang order cetak, spesifikasi bahan, dan estimasi nilainya.</p>
    </div>
    <div class="flex items-center gap-2.5">
      <a href="pipeline.php" class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50">
        <i data-lucide="kanban" class="h-4 w-4"></i>
        Lihat Board Pipeline
      </a>
      <button type="button" onclick="openCreateLead(<?= $preselectContactId ?>)" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-indigo-600/20 transition-all cursor-pointer">
        <i data-lucide="plus" class="h-4 w-4"></i>
        Tambah Lead
      </button>
    </div>
  </div>

  <!-- Filter Bar -->
  <form method="GET" action="leads.php" class="rounded-2xl bg-white p-4 border border-slate-200/80 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari kode, judul, perusahaan..." class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
    <select name="status" class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
      <option value="all">Semua Pipeline</option>
      <?php foreach (PIPELINE_STATUSES as $st): ?>
        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="priority" class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
      <option value="all">Semua Prioritas</option>
      <?php foreach (PRIORITY_OPTIONS as $pr): ?>
        <option value="<?= e($pr) ?>" <?= $priorityFilter === $pr ? 'selected' : '' ?>><?= e($pr) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="service" class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
      <option value="all">Semua Layanan Cetak</option>
      <?php foreach (PRINTING_SERVICES as $srv): ?>
        <option value="<?= e($srv) ?>" <?= $serviceFilter === $srv ? 'selected' : '' ?>><?= e($srv) ?></option>
      <?php endforeach; ?>
    </select>
    <div class="flex gap-2">
      <button type="submit" class="flex-1 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-3 py-2 text-xs font-semibold text-white transition-colors cursor-pointer">Filter</button>
      <a href="leads.php" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-600 flex items-center">Reset</a>
    </div>
  </form>

  <!-- Leads Table -->
  <div class="rounded-3xl bg-white border border-slate-200/80 shadow-sm overflow-hidden">
    <?php if (!$leads): ?>
      <div class="p-10 text-center text-sm text-slate-500">Tidak ada lead yang sesuai filter.</div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500 border-b border-slate-100">
            <tr>
              <th class="px-5 py-3.5 font-semibold">Lead & Layanan Cetak</th>
              <th class="px-4 py-3.5 font-semibold">Contact</th>
              <th class="px-4 py-3.5 font-semibold">Nilai Estimasi</th>
              <th class="px-4 py-3.5 font-semibold">Prioritas</th>
              <th class="px-4 py-3.5 font-semibold">Pipeline</th>
              <th class="px-4 py-3.5 font-semibold">Target Tutup</th>
              <th class="px-4 py-3.5 font-semibold text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($leads as $l): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-5 py-3.5">
                  <div class="font-bold text-slate-900"><?= e($l['lead_title']) ?></div>
                  <div class="text-xs text-slate-500 mt-0.5"><?= e($l['lead_code']) ?> • <?= e($l['product_or_service']) ?></div>
                </td>
                <td class="px-4 py-3.5">
                  <div class="font-medium text-slate-800"><?= e($l['company_name'] ?: $l['contact_person']) ?></div>
                  <div class="text-xs text-slate-500"><?= e($l['contact_person']) ?> • <?= e($l['assigned_sales_name']) ?></div>
                </td>
                <td class="px-4 py-3.5 font-extrabold text-slate-900 whitespace-nowrap"><?= format_rupiah($l['estimated_value']) ?></td>
                <td class="px-4 py-3.5"><?= render_priority_badge($l['priority']) ?></td>
                <td class="px-4 py-3.5"><?= render_pipeline_badge($l['pipeline_status']) ?></td>
                <td class="px-4 py-3.5 text-xs text-slate-600 whitespace-nowrap"><?= format_date_id($l['expected_close_date']) ?></td>
                <td class="px-4 py-3.5">
                  <div class="flex items-center justify-end gap-1">
                    <a href="quotation.php?lead_id=<?= (int) $l['lead_id'] ?>" target="_blank" class="rounded-lg p-1.5 text-slate-500 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-600 dark:hover:text-indigo-300" title="Cetak Quotation / Penawaran PDF">
                      <i data-lucide="printer" class="h-4 w-4"></i>
                    </a>
                    <button type="button" onclick="openLeadDetail(<?= (int) $l['lead_id'] ?>)" class="rounded-lg p-1.5 text-slate-500 hover:bg-blue-50 hover:text-blue-600 cursor-pointer" title="Detail & Follow-up">
                      <i data-lucide="eye" class="h-4 w-4"></i>
                    </button>
                    <button type="button" onclick='openEditLead(<?= json_encode($l, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="rounded-lg p-1.5 text-slate-500 hover:bg-amber-50 hover:text-amber-600 cursor-pointer" title="Edit">
                      <i data-lucide="pencil" class="h-4 w-4"></i>
                    </button>
                    <form method="POST" action="leads.php" onsubmit="return confirm('Hapus lead ini beserta riwayat follow-up-nya?')">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete_lead">
                      <input type="hidden" name="lead_id" value="<?= (int) $l['lead_id'] ?>">
                      <button type="submit" class="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600 cursor-pointer" title="Hapus">
                        <i data-lucide="trash-2" class="h-4 w-4"></i>
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Create / Edit Lead -->
<div id="lead-form-modal" class="crm-modal hidden fixed inset-0 z-50 flex items-center justify-center p-3">
  <div class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px]" onclick="closeModal('lead-form-modal')"></div>
  <div class="modal-box relative z-10 w-full max-w-3xl max-h-[92vh] flex flex-col rounded-2xl bg-white dark:bg-[#11131a] border border-slate-200 dark:border-white/[0.1] shadow-2xl overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.07] px-5 py-4 bg-slate-50/80 dark:bg-[#161923]">
      <div>
        <h3 id="lf-title" class="text-lg font-extrabold text-slate-900 dark:text-white">Input Lead Cetak Baru</h3>
        <p class="text-xs text-slate-500">Relasikan ke Contact master; status Won otomatis mengkonversi Contact ke Customer.</p>
      </div>
      <button type="button" onclick="closeModal('lead-form-modal')" class="p-1.5 text-slate-400"><i data-lucide="x" class="h-5 w-5"></i></button>
    </div>
    <form method="POST" action="leads.php" class="overflow-y-auto p-5 space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" id="lf-action" name="action" value="create_lead">
      <input type="hidden" id="lf-id" name="lead_id" value="">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Pilih Contact *</label>
          <select id="lf-contact" name="contact_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="">-- Pilih Contact --</option>
            <?php foreach ($contactsList as $cl): ?>
              <option value="<?= (int) $cl['contact_id'] ?>">
                <?= e($cl['contact_code']) ?> — <?= e($cl['company_name'] ?: $cl['contact_person']) ?> (<?= e($cl['contact_person']) ?> • <?= e($cl['lifecycle_status']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Judul Peluang / Order Cetak *</label>
          <input id="lf-lead-title" name="lead_title" type="text" required placeholder="Contoh: Cetak 5.000 pcs Box Skincare + Foil Emas" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Produk / Layanan Percetakan *</label>
          <select id="lf-service" name="product_or_service" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <?php foreach (PRINTING_SERVICES as $srv): ?><option value="<?= e($srv) ?>"><?= e($srv) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Estimasi Nilai (Rp) *</label>
          <input id="lf-value" name="estimated_value" type="number" min="0" step="50000" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Status Pipeline *</label>
          <select id="lf-status" name="pipeline_status" onchange="toggleLostReasonField()" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <?php foreach (PIPELINE_STATUSES as $st): ?><option value="<?= e($st) ?>"><?= e($st) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Prioritas *</label>
          <select id="lf-priority" name="priority" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <?php foreach (PRIORITY_OPTIONS as $pr): ?><option value="<?= e($pr) ?>"><?= e($pr) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Sumber Lead</label>
          <select id="lf-source" name="lead_source" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <?php foreach (LEAD_SOURCES as $src): ?><option value="<?= e($src) ?>"><?= e($src) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Target Tanggal Close</label>
          <input id="lf-close" name="expected_close_date" type="date" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <?php if ($user['role'] === 'Admin'): ?>
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-600 mb-1">Sales Penanggung Jawab</label>
            <select id="lf-sales" name="assigned_sales_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
              <?php foreach ($salesOptions as $so): ?>
                <option value="<?= (int) $so['user_id'] ?>"><?= e($so['full_name']) ?> (<?= e($so['role']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Spesifikasi & Kebutuhan Cetak (Requirement)</label>
          <textarea id="lf-req" name="requirement" rows="3" placeholder="Bahan kertas, ukuran, QTY, laminasi/finishing, deadline..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
        </div>
        <div id="lf-lost-wrap" class="hidden sm:col-span-2">
          <label class="block text-xs font-semibold text-rose-600 mb-1">Alasan Kalah (lost_reason) *</label>
          <textarea id="lf-lost" name="lost_reason" rows="2" class="w-full rounded-xl border border-rose-300 px-3 py-2 text-sm"></textarea>
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
        <button type="button" onclick="closeModal('lead-form-modal')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 cursor-pointer">Batal</button>
        <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-5 py-2 text-sm font-semibold text-white shadow-xs transition-colors cursor-pointer">Simpan Lead</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Detail Lead + Follow-ups + Quick Status & Follow-up -->
<div id="lead-detail-modal" class="crm-modal hidden fixed inset-0 z-50 flex items-center justify-center p-3">
  <div class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px]" onclick="closeModal('lead-detail-modal')"></div>
  <div class="modal-box relative z-10 w-full max-w-3xl max-h-[92vh] flex flex-col rounded-2xl bg-white dark:bg-[#11131a] border border-slate-200 dark:border-white/[0.1] shadow-2xl overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.07] px-5 py-4 bg-slate-50/80 dark:bg-[#161923]">
      <h3 id="ld-title" class="text-lg font-extrabold text-slate-900 dark:text-white">Detail Lead</h3>
      <button type="button" onclick="closeModal('lead-detail-modal')" class="p-1.5 text-slate-400"><i data-lucide="x" class="h-5 w-5"></i></button>
    </div>
    <div id="ld-body" class="overflow-y-auto p-5 text-sm">Memuat...</div>
  </div>
</div>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;

function toggleLostReasonField() {
  const isLost = document.getElementById('lf-status').value === 'Lost';
  document.getElementById('lf-lost-wrap').classList.toggle('hidden', !isLost);
  document.getElementById('lf-lost').required = isLost;
}

function openCreateLead(contactId = 0) {
  document.getElementById('lf-title').textContent = 'Input Lead Cetak Baru';
  document.getElementById('lf-action').value = 'create_lead';
  document.getElementById('lf-id').value = '';
  document.getElementById('lf-lead-title').value = '';
  document.getElementById('lf-value').value = '';
  document.getElementById('lf-status').value = 'New';
  document.getElementById('lf-priority').value = 'Medium';
  document.getElementById('lf-close').value = '';
  document.getElementById('lf-req').value = '';
  document.getElementById('lf-lost').value = '';
  if (contactId) document.getElementById('lf-contact').value = String(contactId);
  toggleLostReasonField();
  openModal('lead-form-modal');
}

function openEditLead(l) {
  document.getElementById('lf-title').textContent = 'Edit Lead ' + l.lead_code;
  document.getElementById('lf-action').value = 'update_lead';
  document.getElementById('lf-id').value = l.lead_id;
  document.getElementById('lf-contact').value = l.contact_id;
  document.getElementById('lf-lead-title').value = l.lead_title || '';
  document.getElementById('lf-service').value = l.product_or_service || '';
  document.getElementById('lf-value').value = l.estimated_value || 0;
  document.getElementById('lf-status').value = l.pipeline_status || 'New';
  document.getElementById('lf-priority').value = l.priority || 'Medium';
  document.getElementById('lf-source').value = l.lead_source || '';
  document.getElementById('lf-close').value = l.expected_close_date || '';
  document.getElementById('lf-req').value = l.requirement || '';
  document.getElementById('lf-lost').value = l.lost_reason || '';
  const salesEl = document.getElementById('lf-sales');
  if (salesEl) salesEl.value = l.assigned_sales_id;
  toggleLostReasonField();
  openModal('lead-form-modal');
}

async function openLeadDetail(id) {
  const body = document.getElementById('ld-body');
  body.innerHTML = '<p class="text-center py-8 text-slate-500">Memuat detail lead...</p>';
  openModal('lead-detail-modal');
  const res = await fetch('api/lead_detail.php?id=' + id);
  const data = await res.json();
  if (!data.lead) { body.innerHTML = '<p class="text-rose-600">Gagal memuat data.</p>'; return; }
  const l = data.lead;
  const fus = data.followups || [];
  document.getElementById('ld-title').textContent = l.lead_code + ' — ' + l.lead_title;

  const statuses = ['New', 'Contacted', 'Qualified', 'Won', 'Lost'];
  const stageBtns = statuses.map(st => {
    const active = l.pipeline_status === st;
    if (st === 'Lost') {
      return `<button type="button" onclick="const r = prompt('Alasan Lead Lost (wajib diisi):'); if(r && r.trim()){ submitMoveStage(${l.lead_id},'Lost',r.trim()); }" class="rounded-xl px-3 py-1.5 text-xs font-bold border ${active ? 'bg-rose-600 text-white border-rose-600' : 'bg-rose-50 text-rose-700 border-rose-200'} cursor-pointer">${st}</button>`;
    }
    return `<button type="button" ${active ? 'disabled' : ''} onclick="submitMoveStage(${l.lead_id},'${st}','')" class="rounded-xl px-3 py-1.5 text-xs font-semibold border transition-colors ${active ? 'bg-indigo-600 dark:bg-indigo-500 text-white border-indigo-600 dark:border-indigo-500' : 'bg-white dark:bg-white/[0.04] text-slate-700 dark:text-zinc-200 border-slate-200 dark:border-white/[0.1] hover:bg-slate-100 dark:hover:bg-white/[0.08]'} cursor-pointer">${st}</button>`;
  }).join('');

  const fuHtml = fus.length
    ? fus.map(f => `<div class="rounded-xl border border-slate-200 dark:border-white/[0.08] p-3 space-y-1"><div class="flex justify-between text-xs"><span class="font-semibold text-indigo-600 dark:text-indigo-400">${f.channel} • ${f.activity_datetime}</span><span class="text-slate-400">oleh ${f.created_by_name}</span></div><p class="text-sm">${f.activity_summary}</p>${f.followup_result ? `<p class="text-xs text-slate-500"><strong>Hasil:</strong> ${f.followup_result}</p>` : ''}${f.next_action ? `<p class="text-xs text-indigo-600 dark:text-indigo-400"><strong>Next:</strong> ${f.next_action} ${f.next_followup_at ? '(' + f.next_followup_at + ')' : ''}</p>` : ''}</div>`).join('')
    : '<p class="text-xs text-slate-400 text-center py-4">Belum ada riwayat follow-up.</p>';

  body.innerHTML = `
    <div class="space-y-4">
      <div class="rounded-2xl bg-slate-50 dark:bg-[#0f232d] p-4 flex flex-wrap justify-between gap-3">
        <div>
          <span class="rounded-full bg-blue-100 text-blue-800 px-2.5 py-0.5 text-xs font-bold">${l.pipeline_status}</span>
          <span class="rounded-full bg-emerald-100 text-emerald-800 px-2.5 py-0.5 text-xs font-bold ml-1">${l.contact_lifecycle}</span>
          <p class="mt-2 font-bold">${l.company_name || l.contact_person} (PIC: ${l.contact_person})</p>
          <p class="text-xs text-slate-500">${l.product_or_service} • Sales: ${l.assigned_sales_name}</p>
        </div>
        <div class="text-right space-y-1.5">
          <div>
            <p class="text-xs text-slate-400">Estimasi Nilai</p>
            <p class="text-xl font-extrabold text-indigo-600 dark:text-indigo-400 tabular-nums">Rp ${Number(l.estimated_value).toLocaleString('id-ID')}</p>
          </div>
          <div class="flex items-center justify-end gap-1.5">
            <a href="quotation.php?lead_id=${l.lead_id}" target="_blank" class="inline-flex items-center gap-1 rounded-lg border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50 dark:bg-indigo-500/15 px-2.5 py-1 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100">
              Cetak Quotation PDF
            </a>
            ${(l.contact_whatsapp || l.contact_phone) ? `<a href="https://wa.me/${String(l.contact_whatsapp || l.contact_phone).replace(/\D+/g,'').replace(/^0/,'62')}?text=${encodeURIComponent('Halo ' + l.contact_person + ', kami dari VellumFlow Print Studio ingin menindaklanjuti pesanan: ' + l.lead_title + '.')}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-white">Chat WA</a>` : ''}
          </div>
        </div>
      </div>

      <div>
        <p class="text-xs font-bold uppercase text-slate-400 mb-2">Pindah Tahapan Pipeline</p>
        <div class="flex flex-wrap gap-2">${stageBtns}</div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-white/[0.08] p-4">
        <p class="text-xs font-bold uppercase text-slate-400 mb-1">Spesifikasi Cetak</p>
        <p class="text-sm whitespace-pre-line">${l.requirement || '-'}</p>
        ${l.lost_reason ? `<p class="mt-2 rounded-xl bg-rose-50 p-2.5 text-xs text-rose-700"><strong>Alasan Lost:</strong> ${l.lost_reason}</p>` : ''}
      </div>

      <div>
        <h4 class="text-xs font-extrabold uppercase text-slate-500 mb-2">Catat Follow-up Cepat</h4>
        <form method="POST" action="leads.php" class="rounded-2xl border border-indigo-200/80 dark:border-indigo-500/25 bg-indigo-50/30 dark:bg-indigo-500/[0.06] p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <input type="hidden" name="csrf_token" value="${CSRF_TOKEN}">
          <input type="hidden" name="action" value="quick_followup">
          <input type="hidden" name="lead_id" value="${l.lead_id}">
          <input type="datetime-local" name="activity_datetime" required value="<?= e(to_input_datetime()) ?>" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
          <select name="channel" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"><option>WhatsApp</option><option>Phone</option><option>Email</option><option>Meeting</option></select>
          <textarea name="activity_summary" rows="2" required placeholder="Ringkasan komunikasi..." class="sm:col-span-2 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"></textarea>
          <input type="text" name="followup_result" placeholder="Hasil follow-up" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
          <input type="datetime-local" name="next_followup_at" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
          <input type="text" name="next_action" placeholder="Rencana tindak lanjut berikutnya" class="sm:col-span-2 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
          <div class="sm:col-span-2 flex justify-end"><button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 text-white px-4 py-1.5 text-xs font-semibold cursor-pointer">Simpan Follow-up</button></div>
        </form>
      </div>

      <div>
        <h4 class="text-xs font-extrabold uppercase text-slate-500 mb-2">Riwayat Follow-up (${fus.length})</h4>
        <div class="space-y-2">${fuHtml}</div>
      </div>
    </div>`;
}

function submitMoveStage(leadId, status, lostReason) {
  const f = document.createElement('form');
  f.method = 'POST';
  f.action = 'leads.php';
  f.innerHTML = `<input type="hidden" name="csrf_token" value="${CSRF_TOKEN}"><input type="hidden" name="action" value="move_status"><input type="hidden" name="lead_id" value="${leadId}"><input type="hidden" name="pipeline_status" value="${status}"><input type="hidden" name="lost_reason" value="${lostReason.replace(/"/g, '&quot;')}">`;
  document.body.appendChild(f);
  f.submit();
}

<?php if ($autoOpenNew): ?>
window.addEventListener('DOMContentLoaded', () => openCreateLead(<?= $preselectContactId ?>));
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
