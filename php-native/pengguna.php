<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_admin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_user' || $action === 'update_user') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = in_array($_POST['role'] ?? 'Sales', ['Admin', 'Sales'], true) ? (string) $_POST['role'] : 'Sales';
        $phone = null_if_empty($_POST['phone'] ?? null);
        $status = in_array($_POST['account_status'] ?? 'aktif', ['aktif', 'nonaktif'], true) ? (string) $_POST['account_status'] : 'aktif';

        if (mb_strlen($fullName) < 2 || mb_strlen($username) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Input tidak valid', 'Nama lengkap, username (min. 3 karakter), dan email valid wajib diisi.');
            redirect('pengguna.php');
        }

        if ($action === 'create_user' && mb_strlen($password) < 6) {
            set_flash('error', 'Password minimal 6 karakter.');
            redirect('pengguna.php');
        }

        if ($action === 'update_user' && $targetId === (int) $user['user_id'] && $status === 'nonaktif') {
            set_flash('error', 'Tidak dapat menonaktifkan akun Anda sendiri.');
            redirect('pengguna.php');
        }

        // Cek duplikasi username/email
        $dupSql = $action === 'update_user'
            ? 'SELECT user_id FROM users WHERE (LOWER(username) = LOWER(:u) OR LOWER(email) = LOWER(:e)) AND user_id != :id LIMIT 1'
            : 'SELECT user_id FROM users WHERE LOWER(username) = LOWER(:u) OR LOWER(email) = LOWER(:e) LIMIT 1';
        $dupStmt = $pdo->prepare($dupSql);
        $dupParams = [':u' => $username, ':e' => $email];
        if ($action === 'update_user') {
            $dupParams[':id'] = $targetId;
        }
        $dupStmt->execute($dupParams);
        if ($dupStmt->fetch()) {
            set_flash('error', 'Username atau email sudah terdaftar.');
            redirect('pengguna.php');
        }

        if ($action === 'create_user') {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, username, email, password_hash, role, phone, account_status)
                 VALUES (:fn, :u, :e, :h, :r, :p, :s)'
            );
            $stmt->execute([':fn' => $fullName, ':u' => $username, ':e' => $email, ':h' => $hash, ':r' => $role, ':p' => $phone, ':s' => $status]);
            set_flash('success', 'Pengguna berhasil ditambahkan', $fullName . ' (@' . $username . ')');
        } else {
            if ($password !== '') {
                if (mb_strlen($password) < 6) {
                    set_flash('error', 'Password baru minimal 6 karakter.');
                    redirect('pengguna.php');
                }
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare(
                    'UPDATE users SET full_name=:fn, username=:u, email=:e, password_hash=:h, role=:r, phone=:p, account_status=:s, updated_at=NOW() WHERE user_id=:id'
                );
                $stmt->execute([':id' => $targetId, ':fn' => $fullName, ':u' => $username, ':e' => $email, ':h' => $hash, ':r' => $role, ':p' => $phone, ':s' => $status]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users SET full_name=:fn, username=:u, email=:e, role=:r, phone=:p, account_status=:s, updated_at=NOW() WHERE user_id=:id'
                );
                $stmt->execute([':id' => $targetId, ':fn' => $fullName, ':u' => $username, ':e' => $email, ':r' => $role, ':p' => $phone, ':s' => $status]);
            }
            set_flash('success', 'Akun pengguna diperbarui', $fullName);
        }
        redirect('pengguna.php');
    }

    if ($action === 'toggle_status') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        if ($targetId === (int) $user['user_id']) {
            set_flash('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
            redirect('pengguna.php');
        }
        $next = $_POST['next_status'] === 'nonaktif' ? 'nonaktif' : 'aktif';
        $pdo->prepare('UPDATE users SET account_status = :s, updated_at = NOW() WHERE user_id = :id')
            ->execute([':s' => $next, ':id' => $targetId]);
        set_flash('success', 'Status akun diubah menjadi ' . $next);
        redirect('pengguna.php');
    }

    if ($action === 'delete_user') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        if ($targetId === (int) $user['user_id']) {
            set_flash('error', 'Anda tidak dapat menghapus akun sendiri.');
            redirect('pengguna.php');
        }
        $refStmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM contacts WHERE assigned_sales_id = :id1) AS c,
                    (SELECT COUNT(*) FROM leads WHERE assigned_sales_id = :id2) AS l,
                    (SELECT COUNT(*) FROM followups WHERE created_by = :id3) AS f'
        );
        $refStmt->execute([':id1' => $targetId, ':id2' => $targetId, ':id3' => $targetId]);
        $refs = $refStmt->fetch();
        if (($refs['c'] ?? 0) > 0 || ($refs['l'] ?? 0) > 0 || ($refs['f'] ?? 0) > 0) {
            set_flash('error', 'Pengguna masih memiliki relasi data', 'Ubah status akun menjadi nonaktif saja agar riwayat tetap terjaga.');
            redirect('pengguna.php');
        }
        $pdo->prepare('DELETE FROM users WHERE user_id = :id')->execute([':id' => $targetId]);
        set_flash('info', 'Pengguna dihapus');
        redirect('pengguna.php');
    }
}

$users = $pdo->query(
    "SELECT u.user_id, u.full_name, u.username, u.email, u.role, u.phone, u.account_status, u.last_login,
            (SELECT COUNT(*) FROM contacts c WHERE c.assigned_sales_id = u.user_id) AS contacts_count,
            (SELECT COUNT(*) FROM leads l WHERE l.assigned_sales_id = u.user_id) AS leads_count,
            (SELECT COUNT(*) FROM leads l WHERE l.assigned_sales_id = u.user_id AND l.pipeline_status = 'Won') AS won_count
     FROM users u
     ORDER BY u.role ASC, u.user_id ASC"
)->fetchAll();

$pageTitle = 'Pengguna';
$activeMenu = 'pengguna';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <h2 class="text-xl font-extrabold text-slate-900">Manajemen Pengguna (Admin & Sales)</h2>
      <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Kelola akun tim penjualan percetakan, hak akses role, dan status aktif/nonaktif.</p>
    </div>
    <button type="button" onclick="openCreateUser()" class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-indigo-600/20 transition-all cursor-pointer">
      <i data-lucide="plus" class="h-4 w-4"></i>
      Tambah Pengguna
    </button>
  </div>

  <div class="rounded-3xl bg-white border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
          <tr>
            <th class="px-5 py-3.5">Nama & Username</th>
            <th class="px-4 py-3.5">Email & Telepon</th>
            <th class="px-4 py-3.5">Role</th>
            <th class="px-4 py-3.5">Status</th>
            <th class="px-4 py-3.5">Statistik</th>
            <th class="px-4 py-3.5">Login Terakhir</th>
            <th class="px-4 py-3.5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="px-5 py-3.5">
                <div class="font-bold text-slate-900"><?= e($u['full_name']) ?></div>
                <div class="text-xs text-slate-500">@<?= e($u['username']) ?></div>
              </td>
              <td class="px-4 py-3.5 text-xs">
                <div class="text-slate-800"><?= e($u['email']) ?></div>
                <div class="text-slate-400"><?= e($u['phone'] ?: '-') ?></div>
              </td>
              <td class="px-4 py-3.5">
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $u['role'] === 'Admin' ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-cyan-50 text-cyan-700 border border-cyan-200' ?>"><?= e($u['role']) ?></span>
              </td>
              <td class="px-4 py-3.5">
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $u['account_status'] === 'aktif' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-300' ?>">
                  <?= $u['account_status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-600">
                <div><?= (int) $u['contacts_count'] ?> contact • <?= (int) $u['leads_count'] ?> lead</div>
                <div class="text-emerald-700 dark:text-emerald-400 font-semibold"><?= (int) $u['won_count'] ?> Won</div>
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500 whitespace-nowrap"><?= format_datetime_id($u['last_login']) ?></td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1">
                  <form method="POST" action="pengguna.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                    <input type="hidden" name="next_status" value="<?= $u['account_status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                    <button type="submit" class="rounded-lg p-1.5 hover:bg-slate-100 cursor-pointer" title="<?= $u['account_status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>">
                      <i data-lucide="<?= $u['account_status'] === 'aktif' ? 'user-x' : 'user-check' ?>" class="h-4 w-4 <?= $u['account_status'] === 'aktif' ? 'text-amber-600' : 'text-emerald-600' ?>"></i>
                    </button>
                  </form>
                  <button type="button" onclick='openEditUser(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="rounded-lg p-1.5 text-slate-500 hover:bg-amber-50 hover:text-amber-600 cursor-pointer"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                  <form method="POST" action="pengguna.php" onsubmit="return confirm('Hapus akun pengguna ini?')">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                    <button type="submit" class="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600 cursor-pointer"><i data-lucide="trash-2" class="h-4 w-4"></i></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal User -->
<div id="user-modal" class="crm-modal hidden fixed inset-0 z-50 flex items-center justify-center p-3">
  <div class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px]" onclick="closeModal('user-modal')"></div>
  <div class="modal-box relative z-10 w-full max-w-xl max-h-[92vh] flex flex-col rounded-2xl bg-white dark:bg-[#11131a] border border-slate-200 dark:border-white/[0.1] shadow-2xl overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.07] px-5 py-4 bg-slate-50/80 dark:bg-[#161923]">
      <h3 id="uf-title" class="text-lg font-extrabold text-slate-900 dark:text-white">Tambah Akun Pengguna</h3>
      <button type="button" onclick="closeModal('user-modal')" class="p-1.5 text-slate-400"><i data-lucide="x" class="h-5 w-5"></i></button>
    </div>
    <form method="POST" action="pengguna.php" class="overflow-y-auto p-5 space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" id="uf-action" name="action" value="create_user">
      <input type="hidden" id="uf-id" name="user_id" value="">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Lengkap *</label>
          <input id="uf-name" name="full_name" type="text" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Username *</label>
          <input id="uf-username" name="username" type="text" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Email *</label>
          <input id="uf-email" name="email" type="email" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Role *</label>
          <select id="uf-role" name="role" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="Sales">Sales</option>
            <option value="Admin">Admin</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Status Akun *</label>
          <select id="uf-status" name="account_status" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="aktif">Aktif</option>
            <option value="nonaktif">Nonaktif</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Telepon</label>
          <input id="uf-phone" name="phone" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label id="uf-pass-label" class="block text-xs font-semibold text-slate-600 mb-1">Password *</label>
          <input id="uf-pass" name="password" type="password" minlength="6" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
        <button type="button" onclick="closeModal('user-modal')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 cursor-pointer">Batal</button>
        <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-5 py-2 text-sm font-semibold text-white shadow-xs transition-colors cursor-pointer">Simpan Pengguna</button>
      </div>
    </form>
  </div>
</div>

<script>
function openCreateUser() {
  document.getElementById('uf-title').textContent = 'Tambah Akun Pengguna Baru';
  document.getElementById('uf-action').value = 'create_user';
  document.getElementById('uf-id').value = '';
  ['uf-name','uf-username','uf-email','uf-phone','uf-pass'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('uf-role').value = 'Sales';
  document.getElementById('uf-status').value = 'aktif';
  document.getElementById('uf-pass').required = true;
  document.getElementById('uf-pass-label').textContent = 'Password *';
  openModal('user-modal');
}

function openEditUser(u) {
  document.getElementById('uf-title').textContent = 'Edit Akun ' + u.full_name;
  document.getElementById('uf-action').value = 'update_user';
  document.getElementById('uf-id').value = u.user_id;
  document.getElementById('uf-name').value = u.full_name || '';
  document.getElementById('uf-username').value = u.username || '';
  document.getElementById('uf-email').value = u.email || '';
  document.getElementById('uf-role').value = u.role || 'Sales';
  document.getElementById('uf-status').value = u.account_status || 'aktif';
  document.getElementById('uf-phone').value = u.phone || '';
  document.getElementById('uf-pass').value = '';
  document.getElementById('uf-pass').required = false;
  document.getElementById('uf-pass-label').textContent = 'Password Baru (Opsional)';
  openModal('user-modal');
}
</script>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
