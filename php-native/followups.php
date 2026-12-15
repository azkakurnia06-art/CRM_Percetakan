<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$pdo = get_db();

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_followup' || $action === 'update_followup') {
        $fuId = (int) ($_POST['followup_id'] ?? 0);
        $leadId = (int) ($_POST['lead_id'] ?? 0);
        $actDt = to_mysql_datetime($_POST['activity_datetime'] ?? null) ?: date('Y-m-d H:i:s');
        $channel = in_array($_POST['channel'] ?? 'WhatsApp', CHANNEL_OPTIONS, true) ? (string) $_POST['channel'] : 'WhatsApp';
        $summary = trim((string) ($_POST['activity_summary'] ?? ''));
        $result = null_if_empty($_POST['followup_result'] ?? null);
        $nextAction = null_if_empty($_POST['next_action'] ?? null);
        $nextAt = to_mysql_datetime($_POST['next_followup_at'] ?? null);

        if ($leadId <= 0 || mb_strlen($summary) < 3) {
            set_flash('error', 'Input tidak valid', 'Lead dan ringkasan aktivitas (min. 3 karakter) wajib diisi.');
            redirect('followups.php');
        }

        $lStmt = $pdo->prepare('SELECT lead_id, assigned_sales_id, pipeline_status FROM leads WHERE lead_id = :id LIMIT 1');
        $lStmt->execute([':id' => $leadId]);
        $lead = $lStmt->fetch();
        if (!$lead || ($user['role'] === 'Sales' && (int) $lead['assigned_sales_id'] !== (int) $user['user_id'])) {
            set_flash('error', 'Lead tidak ditemukan atau akses ditolak.');
            redirect('followups.php');
        }

        if ($action === 'create_followup') {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO followups (lead_id, activity_datetime, channel, activity_summary, followup_result, next_action, next_followup_at, created_by)
                     VALUES (:lid, :dt, :ch, :sum, :res, :na, :nat, :cb)'
                );
                $stmt->execute([
                    ':lid' => $leadId, ':dt' => $actDt, ':ch' => $channel, ':sum' => $summary,
                    ':res' => $result, ':na' => $nextAction, ':nat' => $nextAt, ':cb' => (int) $user['user_id'],
                ]);
                $promoted = false;
                if ($lead['pipeline_status'] === 'New') {
                    $pdo->prepare("UPDATE leads SET pipeline_status = 'Contacted', updated_at = NOW() WHERE lead_id = :id")
                        ->execute([':id' => $leadId]);
                    $promoted = true;
                }
                $pdo->commit();
                set_flash('success', 'Follow-up berhasil dicatat', $promoted ? 'Status lead otomatis naik dari New → Contacted.' : '');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', 'Gagal menyimpan follow-up', $e->getMessage());
            }
        } else {
            $check = $pdo->prepare(
                'SELECT f.followup_id, l.assigned_sales_id FROM followups f JOIN leads l ON l.lead_id = f.lead_id WHERE f.followup_id = :id LIMIT 1'
            );
            $check->execute([':id' => $fuId]);
            $existing = $check->fetch();
            if (!$existing || ($user['role'] === 'Sales' && (int) $existing['assigned_sales_id'] !== (int) $user['user_id'])) {
                set_flash('error', 'Akses ditolak.');
                redirect('followups.php');
            }
            $stmt = $pdo->prepare(
                'UPDATE followups SET lead_id = :lid, activity_datetime = :dt, channel = :ch,
                    activity_summary = :sum, followup_result = :res, next_action = :na, next_followup_at = :nat
                 WHERE followup_id = :id'
            );
            $stmt->execute([
                ':id' => $fuId, ':lid' => $leadId, ':dt' => $actDt, ':ch' => $channel,
                ':sum' => $summary, ':res' => $result, ':na' => $nextAction, ':nat' => $nextAt,
            ]);
            set_flash('success', 'Follow-up diperbarui');
        }
        redirect('followups.php');
    }

    if ($action === 'delete_followup') {
        $fuId = (int) ($_POST['followup_id'] ?? 0);
        $check = $pdo->prepare(
            'SELECT f.followup_id, l.assigned_sales_id FROM followups f JOIN leads l ON l.lead_id = f.lead_id WHERE f.followup_id = :id LIMIT 1'
        );
        $check->execute([':id' => $fuId]);
        $existing = $check->fetch();
        if ($existing && ($user['role'] === 'Admin' || (int) $existing['assigned_sales_id'] === (int) $user['user_id'])) {
            $pdo->prepare('DELETE FROM followups WHERE followup_id = :id')->execute([':id' => $fuId]);
            set_flash('info', 'Follow-up dihapus');
        }
        redirect('followups.php');
    }
}

// Leads dropdown
$lSql = 'SELECT l.lead_id, l.lead_code, l.lead_title, l.pipeline_status, c.company_name, c.contact_person
         FROM leads l JOIN contacts c ON c.contact_id = l.contact_id'
    . ($user['role'] === 'Sales' ? ' WHERE l.assigned_sales_id = :uid' : '')
    . ' ORDER BY l.updated_at DESC';
$lStmt = $pdo->prepare($lSql);
$lStmt->execute($user['role'] === 'Sales' ? [':uid' => (int) $user['user_id']] : []);
$leadsList = $lStmt->fetchAll();

// Filters
$tab = (string) ($_GET['tab'] ?? 'all');
$channelFilter = (string) ($_GET['channel'] ?? 'all');
$search = trim((string) ($_GET['search'] ?? ''));

$conds = [];
$params = [];
if ($user['role'] === 'Sales') {
    $conds[] = 'l.assigned_sales_id = :uid';
    $params[':uid'] = (int) $user['user_id'];
}
if ($tab === 'upcoming') {
    $conds[] = "f.next_followup_at IS NOT NULL AND l.pipeline_status NOT IN ('Won', 'Lost')";
}
if ($channelFilter !== 'all' && in_array($channelFilter, CHANNEL_OPTIONS, true)) {
    $conds[] = 'f.channel = :ch';
    $params[':ch'] = $channelFilter;
}
if ($search !== '') {
    $conds[] = '(l.lead_code LIKE :s1 OR l.lead_title LIKE :s2 OR c.company_name LIKE :s3 OR f.activity_summary LIKE :s4)';
    $pat = '%' . $search . '%';
    for ($i = 1; $i <= 4; $i++) {
        $params[":s{$i}"] = $pat;
    }
}
$whereSql = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
$orderSql = $tab === 'upcoming' ? 'ORDER BY f.next_followup_at ASC' : 'ORDER BY f.activity_datetime DESC';

$stmt = $pdo->prepare(
    "SELECT f.*, l.lead_code, l.lead_title, l.pipeline_status, c.contact_person, c.company_name, c.whatsapp AS contact_whatsapp, c.phone AS contact_phone, u.full_name AS created_by_name
     FROM followups f
     JOIN leads l ON l.lead_id = f.lead_id
     JOIN contacts c ON c.contact_id = l.contact_id
     JOIN users u ON u.user_id = f.created_by
     {$whereSql}
     {$orderSql}"
);
$stmt->execute($params);
$followups = $stmt->fetchAll();

$pageTitle = 'Follow-up';
$activeMenu = 'followups';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <h2 class="text-xl font-extrabold text-slate-900">Follow-up Management</h2>
      <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Catat penawaran harga cetak, pengiriman sampel kertas, negosiasi, dan jadwal tindak lanjut.</p>
    </div>
    <button type="button" onclick="openCreateFollowup()" class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-indigo-600/20 transition-all cursor-pointer">
      <i data-lucide="plus" class="h-4 w-4"></i>
      Catat Follow-up
    </button>
  </div>

  <!-- Tabs + Filter -->
  <form method="GET" action="followups.php" class="rounded-2xl bg-white p-4 border border-slate-200/80 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-3">
    <div class="inline-flex rounded-xl bg-slate-100 p-1 self-start">
      <a href="followups.php?tab=all" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold <?= $tab !== 'upcoming' ? 'bg-white dark:bg-indigo-500 text-indigo-600 dark:text-white shadow-xs' : 'text-slate-500 dark:text-zinc-400' ?>">Semua Riwayat</a>
      <a href="followups.php?tab=upcoming" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold <?= $tab === 'upcoming' ? 'bg-white dark:bg-indigo-500 text-indigo-600 dark:text-white shadow-xs' : 'text-slate-500 dark:text-zinc-400' ?>">Jadwal Mendatang</a>
    </div>

    <div class="flex flex-col sm:flex-row gap-2.5 flex-1 lg:max-w-xl">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari lead, perusahaan, aktivitas..." class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm">
      <select name="channel" class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
        <option value="all">Semua Channel</option>
        <?php foreach (CHANNEL_OPTIONS as $ch): ?>
          <option value="<?= e($ch) ?>" <?= $channelFilter === $ch ? 'selected' : '' ?>><?= e($ch) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2 text-xs font-semibold text-white transition-colors cursor-pointer">Filter</button>
    </div>
  </form>

  <!-- Follow-up Cards -->
  <?php if (!$followups): ?>
    <div class="rounded-3xl bg-white border border-slate-200/80 p-12 text-center text-sm text-slate-500">
      Belum ada catatan aktivitas follow-up.
    </div>
  <?php else: ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <?php foreach ($followups as $f): ?>
        <div class="rounded-3xl bg-white border border-slate-200/80 p-5 shadow-sm flex flex-col justify-between gap-3">
          <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <?= render_channel_badge($f['channel']) ?>
                <?= render_pipeline_badge($f['pipeline_status']) ?>
              </div>
              <span class="text-xs font-medium text-slate-500"><?= format_datetime_id($f['activity_datetime']) ?></span>
            </div>

            <div>
              <p class="text-xs font-semibold text-indigo-600 dark:text-indigo-400"><?= e($f['lead_code']) ?> • <?= e($f['company_name'] ?: $f['contact_person']) ?></p>
              <h3 class="text-sm font-extrabold text-slate-900 mt-0.5"><?= e($f['lead_title']) ?></h3>
            </div>

            <div class="rounded-2xl bg-slate-50 p-3 space-y-1.5 text-xs">
              <p class="text-slate-800"><strong>Aktivitas:</strong> <?= e($f['activity_summary']) ?></p>
              <?php if ($f['followup_result']): ?>
                <p class="text-slate-600"><strong>Hasil:</strong> <?= e($f['followup_result']) ?></p>
              <?php endif; ?>
            </div>

            <?php if ($f['next_action'] || $f['next_followup_at']): ?>
              <div class="rounded-2xl bg-blue-50/70 dark:bg-teal-500/10 border border-blue-100 dark:border-teal-500/20 px-3.5 py-2.5 text-xs text-blue-900 dark:text-teal-200">
                <div class="font-bold">Jadwal Berikutnya: <?= $f['next_followup_at'] ? format_datetime_id($f['next_followup_at']) : 'Belum ditentukan' ?></div>
                <?php if ($f['next_action']): ?><p class="mt-1 opacity-90"><?= e($f['next_action']) ?></p><?php endif; ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs">
            <span class="text-slate-500">Dicatat oleh <strong class="text-slate-700"><?= e($f['created_by_name']) ?></strong></span>
            <div class="flex items-center gap-1">
              <?php
              $fuWaUrl = whatsapp_url(
                  $f['contact_whatsapp'] ?: $f['contact_phone'],
                  'Halo ' . $f['contact_person'] . ', kami dari VellumFlow Print Studio ingin follow-up terkait: ' . $f['lead_title'] . ($f['next_action'] ? ' (' . $f['next_action'] . ')' : '') . '.'
              );
              if ($fuWaUrl): ?>
                <a href="<?= e($fuWaUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200/80 dark:border-emerald-500/25 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-500/25 transition-colors mr-1" title="Follow-up via WhatsApp">
                  <i data-lucide="message-circle" class="h-3.5 w-3.5"></i>
                  <span>Chat WA</span>
                </a>
              <?php endif; ?>
              <button type="button" onclick='openEditFollowup(<?= json_encode($f, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="rounded-lg p-1.5 text-slate-500 hover:bg-amber-50 hover:text-amber-600 cursor-pointer"><i data-lucide="pencil" class="h-4 w-4"></i></button>
              <form method="POST" action="followups.php" onsubmit="return confirm('Hapus catatan follow-up ini?')">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete_followup">
                <input type="hidden" name="followup_id" value="<?= (int) $f['followup_id'] ?>">
                <button type="submit" class="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600 cursor-pointer"><i data-lucide="trash-2" class="h-4 w-4"></i></button>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- Modal Follow-up -->
<div id="followup-modal" class="crm-modal hidden fixed inset-0 z-50 flex items-center justify-center p-3">
  <div class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px]" onclick="closeModal('followup-modal')"></div>
  <div class="modal-box relative z-10 w-full max-w-2xl max-h-[92vh] flex flex-col rounded-2xl bg-white dark:bg-[#11131a] border border-slate-200 dark:border-white/[0.1] shadow-2xl overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.07] px-5 py-4 bg-slate-50/80 dark:bg-[#161923]">
      <h3 id="ff-title" class="text-lg font-extrabold text-slate-900 dark:text-white">Catat Aktivitas Follow-up</h3>
      <button type="button" onclick="closeModal('followup-modal')" class="p-1.5 text-slate-400"><i data-lucide="x" class="h-5 w-5"></i></button>
    </div>
    <form method="POST" action="followups.php" class="overflow-y-auto p-5 space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" id="ff-action" name="action" value="create_followup">
      <input type="hidden" id="ff-id" name="followup_id" value="">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Pilih Lead *</label>
          <select id="ff-lead" name="lead_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="">-- Pilih Lead --</option>
            <?php foreach ($leadsList as $ll): ?>
              <option value="<?= (int) $ll['lead_id'] ?>"><?= e($ll['lead_code']) ?> — <?= e($ll['lead_title']) ?> (<?= e($ll['company_name'] ?: $ll['contact_person']) ?>) [<?= e($ll['pipeline_status']) ?>]</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Tanggal & Waktu Aktivitas *</label>
          <input id="ff-dt" name="activity_datetime" type="datetime-local" required value="<?= e(to_input_datetime()) ?>" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Channel *</label>
          <select id="ff-ch" name="channel" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <?php foreach (CHANNEL_OPTIONS as $ch): ?><option value="<?= e($ch) ?>"><?= e($ch) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Ringkasan Aktivitas *</label>
          <textarea id="ff-sum" name="activity_summary" rows="3" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Hasil Follow-up</label>
          <textarea id="ff-res" name="followup_result" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Tindak Lanjut Berikutnya</label>
          <input id="ff-next" name="next_action" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Jadwal Follow-up Berikutnya</label>
          <input id="ff-next-at" name="next_followup_at" type="datetime-local" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
        <button type="button" onclick="closeModal('followup-modal')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 cursor-pointer">Batal</button>
        <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-5 py-2 text-sm font-semibold text-white shadow-xs transition-colors cursor-pointer">Simpan Follow-up</button>
      </div>
    </form>
  </div>
</div>

<script>
function openCreateFollowup() {
  document.getElementById('ff-title').textContent = 'Catat Aktivitas Follow-up';
  document.getElementById('ff-action').value = 'create_followup';
  document.getElementById('ff-id').value = '';
  document.getElementById('ff-sum').value = '';
  document.getElementById('ff-res').value = '';
  document.getElementById('ff-next').value = '';
  document.getElementById('ff-next-at').value = '';
  openModal('followup-modal');
}

function openEditFollowup(f) {
  document.getElementById('ff-title').textContent = 'Edit Aktivitas Follow-up';
  document.getElementById('ff-action').value = 'update_followup';
  document.getElementById('ff-id').value = f.followup_id;
  document.getElementById('ff-lead').value = f.lead_id;
  document.getElementById('ff-dt').value = (f.activity_datetime || '').replace(' ', 'T').slice(0, 16);
  document.getElementById('ff-ch').value = f.channel || 'WhatsApp';
  document.getElementById('ff-sum').value = f.activity_summary || '';
  document.getElementById('ff-res').value = f.followup_result || '';
  document.getElementById('ff-next').value = f.next_action || '';
  document.getElementById('ff-next-at').value = f.next_followup_at ? f.next_followup_at.replace(' ', 'T').slice(0, 16) : '';
  openModal('followup-modal');
}
</script>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
