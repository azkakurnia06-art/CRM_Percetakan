<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/lead_actions.php';

$user = require_auth();
$pdo = get_db();

handle_lead_post_actions($pdo, $user, 'pipeline.php');

$statusFilter = (string) ($_GET['status'] ?? 'all');
$search = trim((string) ($_GET['search'] ?? ''));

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
if ($search !== '') {
    $conds[] = '(l.lead_code LIKE :s1 OR l.lead_title LIKE :s2 OR c.company_name LIKE :s3)';
    $pat = '%' . $search . '%';
    $params[':s1'] = $pat;
    $params[':s2'] = $pat;
    $params[':s3'] = $pat;
}
$whereSql = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$stmt = $pdo->prepare(
    "SELECT l.*, c.contact_person, c.company_name, c.whatsapp, c.phone, u.full_name AS assigned_sales_name,
            (SELECT COUNT(*) FROM followups f WHERE f.lead_id = l.lead_id) AS followups_count
     FROM leads l
     JOIN contacts c ON c.contact_id = l.contact_id
     JOIN users u ON u.user_id = l.assigned_sales_id
     {$whereSql}
     ORDER BY l.updated_at DESC"
);
$stmt->execute($params);
$leads = $stmt->fetchAll();

$byStatus = [];
foreach (PIPELINE_STATUSES as $st) {
    $byStatus[$st] = [];
}
foreach ($leads as $l) {
    $byStatus[$l['pipeline_status']][] = $l;
}

$pageTitle = 'Sales Pipeline';
$activeMenu = 'pipeline';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <div class="flex items-center gap-2.5">
        <h2 class="text-xl font-extrabold text-slate-900 dark:text-white tracking-tight">Sales Pipeline Board</h2>
        <span class="hidden sm:inline-flex items-center gap-1 rounded-full border border-indigo-200/80 dark:border-indigo-500/25 bg-indigo-50 dark:bg-indigo-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">
          <i data-lucide="grip-vertical" class="h-3 w-3"></i>
          Drag &amp; Drop Aktif
        </span>
      </div>
      <p class="text-xs sm:text-sm text-slate-500 dark:text-zinc-400 mt-0.5">Seret kartu antar kolom untuk mengubah status; memindahkan ke <strong class="text-emerald-600 dark:text-emerald-400">Won</strong> otomatis mengubah Contact menjadi <strong>Customer</strong>.</p>
    </div>
    <div class="flex items-center gap-2.5">
      <a href="leads.php" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-white/[0.1] bg-white dark:bg-white/[0.04] px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-zinc-200 hover:bg-slate-50 dark:hover:bg-white/[0.08] transition-colors">
        <i data-lucide="list" class="h-4 w-4"></i>
        Tampilan Tabel
      </a>
      <a href="leads.php?new=1" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2 text-xs sm:text-sm font-semibold text-white shadow-sm shadow-indigo-600/20 transition-all">
        <i data-lucide="plus" class="h-4 w-4"></i>
        Tambah Lead
      </a>
    </div>
  </div>

  <!-- 5-Column Drag & Drop Kanban Board -->
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4 items-start">
    <?php foreach (PIPELINE_STATUSES as $st):
      $colLeads = $byStatus[$st];
      $colTotal = array_sum(array_map(static fn($x) => (float) $x['estimated_value'], $colLeads));
      $color = PIPELINE_META[$st]['color'];
    ?>
      <div
        class="kanban-col saas-card rounded-2xl overflow-hidden flex flex-col transition-all"
        data-stage="<?= e($st) ?>"
      >
        <div class="p-3.5 border-b border-slate-100 dark:border-white/[0.06]" style="border-top: 3px solid <?= $color ?>;">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
              <span class="h-2 w-2 rounded-full" style="background-color:<?= $color ?>"></span>
              <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800 dark:text-zinc-100"><?= e($st) ?></h3>
            </div>
            <span class="rounded-md bg-slate-100 dark:bg-white/[0.07] px-2 py-0.5 text-[11px] font-bold font-mono-num text-slate-700 dark:text-zinc-200"><?= count($colLeads) ?></span>
          </div>
          <p class="mt-1.5 text-xs font-semibold text-slate-500 dark:text-zinc-400 tabular-nums"><?= format_short_rupiah($colTotal) ?></p>
        </div>

        <div class="kanban-dropzone p-2.5 space-y-2.5 bg-slate-50/70 dark:bg-[#0d0f15]/60 min-h-[220px] transition-colors">
          <?php if (!$colLeads): ?>
            <div class="kanban-empty rounded-xl border border-dashed border-slate-200 dark:border-white/[0.08] bg-white/60 dark:bg-white/[0.02] p-5 text-center text-xs text-slate-400">
              Seret kartu ke sini
            </div>
          <?php else: foreach ($colLeads as $lead): ?>
            <div
              draggable="true"
              data-lead-id="<?= (int) $lead['lead_id'] ?>"
              data-lead-title="<?= e($lead['lead_title']) ?>"
              data-current-stage="<?= e($lead['pipeline_status']) ?>"
              class="kanban-card saas-card saas-card-interactive rounded-xl p-3.5 space-y-2.5 cursor-grab active:cursor-grabbing select-none"
            >
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 min-w-0">
                  <i data-lucide="grip-vertical" class="h-3.5 w-3.5 text-slate-300 dark:text-zinc-600 shrink-0"></i>
                  <span class="font-mono-num text-[11px] font-semibold text-slate-400 dark:text-zinc-500 truncate"><?= e($lead['lead_code']) ?></span>
                </div>
                <?= render_priority_badge($lead['priority']) ?>
              </div>

              <div>
                <h4 class="text-[13px] font-bold text-slate-900 dark:text-zinc-100 leading-snug"><?= e($lead['lead_title']) ?></h4>
                <p class="mt-1 text-xs font-medium text-slate-600 dark:text-zinc-400 truncate"><?= e($lead['company_name'] ?: $lead['contact_person']) ?></p>
                <p class="text-[11px] text-slate-400 dark:text-zinc-500 truncate"><?= e($lead['product_or_service']) ?></p>
              </div>

              <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-white/[0.06]">
                <span class="text-xs font-extrabold text-indigo-600 dark:text-indigo-400 tabular-nums"><?= format_short_rupiah($lead['estimated_value']) ?></span>
                <div class="flex items-center gap-1.5">
                  <span class="text-[11px] font-medium text-slate-400 dark:text-zinc-500"><?= (int) $lead['followups_count'] ?> FU</span>
                  <a
                    href="quotation.php?lead_id=<?= (int) $lead['lead_id'] ?>"
                    target="_blank"
                    title="Cetak Quotation / Penawaran PDF"
                    class="rounded-md p-1 text-slate-400 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-600 dark:hover:text-indigo-300 transition-colors"
                  >
                    <i data-lucide="printer" class="h-3.5 w-3.5"></i>
                  </a>
                </div>
              </div>

              <?php if ($lead['pipeline_status'] === 'Lost' && $lead['lost_reason']): ?>
                <p class="rounded-xl bg-rose-50 dark:bg-rose-500/15 px-2.5 py-1.5 text-[11px] text-rose-700 dark:text-rose-300">
                  Alasan: <?= e($lead['lost_reason']) ?>
                </p>
              <?php endif; ?>

              <!-- Fallback Quick Stage Switcher (mobile / keyboard friendly) -->
              <form method="POST" action="pipeline.php" class="pt-0.5">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="move_status">
                <input type="hidden" name="lead_id" value="<?= (int) $lead['lead_id'] ?>">
                <input type="hidden" name="lost_reason" class="lost-reason-hidden" value="">
                <select
                  name="pipeline_status"
                  data-prev-stage="<?= e($lead['pipeline_status']) ?>"
                  data-lead-id="<?= (int) $lead['lead_id'] ?>"
                  data-lead-title="<?= e($lead['lead_title']) ?>"
                  onchange="handlePipelineSelect(this)"
                  class="w-full rounded-lg border border-slate-200/90 dark:border-white/[0.08] bg-slate-50/80 dark:bg-[#0b0d13] px-2.5 py-1.5 text-[11px] font-semibold text-slate-600 dark:text-zinc-300 cursor-pointer"
                >
                  <?php foreach (PIPELINE_STATUSES as $opt): ?>
                    <option value="<?= e($opt) ?>" <?= $lead['pipeline_status'] === $opt ? 'selected' : '' ?>>Tahap: <?= e($opt) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Hidden Form for Drag & Drop Stage Updates -->
<form id="kanban-move-form" method="POST" action="pipeline.php" class="hidden">
  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="action" value="move_status">
  <input type="hidden" id="km-lead-id" name="lead_id" value="">
  <input type="hidden" id="km-stage" name="pipeline_status" value="">
  <input type="hidden" id="km-lost-reason" name="lost_reason" value="">
</form>

<!-- Custom Obsidian/SaaS Modal: Alasan Lead Lost -->
<div id="lost-reason-modal" class="crm-modal hidden fixed inset-0 z-50 flex items-center justify-center p-4">
  <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" onclick="cancelLostModal()"></div>
  <div class="modal-box relative z-10 w-full max-w-md rounded-2xl bg-white dark:bg-[#11131a] border border-slate-200 dark:border-white/[0.1] shadow-2xl overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.07] px-5 py-4 bg-slate-50/80 dark:bg-[#161923]">
      <div class="flex items-center gap-2.5">
        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400">
          <i data-lucide="alert-octagon" class="h-4 w-4"></i>
        </div>
        <div>
          <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tandai Lead sebagai Lost</h3>
          <p id="lrm-lead-name" class="text-[11px] text-slate-500 dark:text-zinc-400 truncate max-w-[260px]"></p>
        </div>
      </div>
      <button type="button" onclick="cancelLostModal()" class="rounded-lg p-1 text-slate-400 hover:text-slate-600 dark:hover:text-zinc-200 cursor-pointer">
        <i data-lucide="x" class="h-4 w-4"></i>
      </button>
    </div>

    <div class="p-5 space-y-4">
      <div>
        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-zinc-500 mb-2">Pilih Cepat Alasan Umum</p>
        <div class="flex flex-wrap gap-1.5">
          <?php foreach ([
            'Anggaran klien di bawah penawaran',
            'Deadline produksi terlalu mendadak',
            'Memilih vendor cetak lain',
            'Proyek cetak dibatalkan klien',
          ] as $preset): ?>
            <button
              type="button"
              onclick="document.getElementById('lrm-input').value='<?= e($preset) ?>'; document.getElementById('lrm-input').focus();"
              class="rounded-lg border border-slate-200 dark:border-white/[0.08] bg-slate-50 dark:bg-white/[0.03] hover:border-rose-300 dark:hover:border-rose-500/40 px-2.5 py-1 text-[11px] font-medium text-slate-600 dark:text-zinc-300 transition-colors cursor-pointer"
            ><?= e($preset) ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <label for="lrm-input" class="block text-xs font-semibold text-slate-700 dark:text-zinc-300 mb-1.5">Alasan Kalah (Wajib diisi) *</label>
        <textarea
          id="lrm-input"
          rows="3"
          placeholder="Contoh: Harga kalah bersaing dengan percetakan lokal tanpa ongkir..."
          class="w-full rounded-xl border border-slate-200 dark:border-white/[0.1] px-3 py-2 text-sm"
        ></textarea>
      </div>

      <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-white/[0.07]">
        <button type="button" onclick="cancelLostModal()" class="rounded-xl border border-slate-200 dark:border-white/[0.1] px-4 py-2 text-xs font-semibold text-slate-600 dark:text-zinc-300 hover:bg-slate-50 dark:hover:bg-white/[0.05] cursor-pointer">Batal</button>
        <button type="button" onclick="confirmLostModal()" class="rounded-xl bg-rose-600 hover:bg-rose-700 px-4 py-2 text-xs font-semibold text-white shadow-xs cursor-pointer">Simpan Status Lost</button>
      </div>
    </div>
  </div>
</div>

<script>
let pendingLostLeadId = null;
let pendingSelectEl = null;

function submitKanbanMove(leadId, targetStage, lostReason) {
  document.getElementById('km-lead-id').value = leadId;
  document.getElementById('km-stage').value = targetStage;
  document.getElementById('km-lost-reason').value = lostReason || '';
  document.getElementById('kanban-move-form').submit();
}

function openLostModal(leadId, leadTitle, selectEl = null) {
  pendingLostLeadId = leadId;
  pendingSelectEl = selectEl;
  document.getElementById('lrm-lead-name').textContent = leadTitle || ('Lead #' + leadId);
  document.getElementById('lrm-input').value = '';
  openModal('lost-reason-modal');
  setTimeout(() => document.getElementById('lrm-input').focus(), 60);
}

function cancelLostModal() {
  if (pendingSelectEl) {
    pendingSelectEl.value = pendingSelectEl.dataset.prevStage;
  }
  pendingLostLeadId = null;
  pendingSelectEl = null;
  closeModal('lost-reason-modal');
}

function confirmLostModal() {
  const reason = document.getElementById('lrm-input').value.trim();
  if (reason.length < 3) {
    document.getElementById('lrm-input').focus();
    return;
  }
  submitKanbanMove(pendingLostLeadId, 'Lost', reason);
}

function handlePipelineSelect(selectEl) {
  const nextStage = selectEl.value;
  if (nextStage === selectEl.dataset.prevStage) return;
  if (nextStage === 'Lost') {
    openLostModal(selectEl.dataset.leadId, selectEl.dataset.leadTitle, selectEl);
    return;
  }
  submitKanbanMove(selectEl.dataset.leadId, nextStage, '');
}

// HTML5 Drag & Drop across Kanban columns
(function () {
  let draggedCard = null;

  document.querySelectorAll('.kanban-card').forEach((card) => {
    card.addEventListener('dragstart', (e) => {
      draggedCard = card;
      card.classList.add('opacity-45', 'scale-[0.98]', 'ring-2', 'ring-indigo-500/50');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', card.dataset.leadId);
    });

    card.addEventListener('dragend', () => {
      card.classList.remove('opacity-45', 'scale-[0.98]', 'ring-2', 'ring-indigo-500/50');
      document.querySelectorAll('.kanban-col').forEach((col) => {
        col.classList.remove('ring-2', 'ring-indigo-500', 'dark:ring-indigo-400');
        col.querySelector('.kanban-dropzone').classList.remove('bg-indigo-50/70', 'dark:bg-indigo-500/[0.08]');
      });
      draggedCard = null;
    });
  });

  document.querySelectorAll('.kanban-col').forEach((col) => {
    const dropzone = col.querySelector('.kanban-dropzone');
    const targetStage = col.dataset.stage;

    col.addEventListener('dragover', (e) => {
      e.preventDefault();
      e.dataTransfer.dropEffect = 'move';
      col.classList.add('ring-2', 'ring-indigo-500', 'dark:ring-indigo-400');
      dropzone.classList.add('bg-indigo-50/70', 'dark:bg-indigo-500/[0.08]');
    });

    col.addEventListener('dragleave', (e) => {
      if (!col.contains(e.relatedTarget)) {
        col.classList.remove('ring-2', 'ring-indigo-500', 'dark:ring-indigo-400');
        dropzone.classList.remove('bg-indigo-50/70', 'dark:bg-indigo-500/[0.08]');
      }
    });

    col.addEventListener('drop', (e) => {
      e.preventDefault();
      col.classList.remove('ring-2', 'ring-indigo-500', 'dark:ring-indigo-400');
      dropzone.classList.remove('bg-indigo-50/70', 'dark:bg-indigo-500/[0.08]');

      if (!draggedCard) return;
      const leadId = draggedCard.dataset.leadId;
      const currentStage = draggedCard.dataset.currentStage;
      const leadTitle = draggedCard.dataset.leadTitle;

      if (targetStage === currentStage) return;

      // Optimistic visual move for instant snappy feel
      const emptyPlaceholder = dropzone.querySelector('.kanban-empty');
      if (emptyPlaceholder) emptyPlaceholder.remove();
      dropzone.prepend(draggedCard);

      if (targetStage === 'Lost') {
        openLostModal(leadId, leadTitle, null);
      } else {
        submitKanbanMove(leadId, targetStage, '');
      }
    });
  });
})();
</script>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
