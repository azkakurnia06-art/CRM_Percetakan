<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$pdo = get_db();
$salesOptions = get_active_sales_users($pdo);

// Handle POST Actions (Create, Update, Delete Contact)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_contact' || $action === 'update_contact') {
        $contactId = (int) ($_POST['contact_id'] ?? 0);
        $contactType = in_array($_POST['contact_type'] ?? 'Company', CONTACT_TYPE_OPTIONS, true) ? (string) $_POST['contact_type'] : 'Company';
        $companyName = null_if_empty($_POST['company_name'] ?? null);
        $contactPerson = trim((string) ($_POST['contact_person'] ?? ''));
        $jobTitle = null_if_empty($_POST['job_title'] ?? null);
        $email = null_if_empty($_POST['email'] ?? null);
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $whatsapp = null_if_empty($_POST['whatsapp'] ?? null);
        $address = null_if_empty($_POST['address'] ?? null);
        $city = null_if_empty($_POST['city'] ?? null);
        $province = null_if_empty($_POST['province'] ?? null);
        $postalCode = null_if_empty($_POST['postal_code'] ?? null);
        $country = trim((string) ($_POST['country'] ?? 'Indonesia')) ?: 'Indonesia';
        $website = null_if_empty($_POST['website'] ?? null);
        $industry = null_if_empty($_POST['industry'] ?? null);
        $source = null_if_empty($_POST['source'] ?? null);
        $lifecycle = in_array($_POST['lifecycle_status'] ?? 'Prospect', LIFECYCLE_OPTIONS, true) ? (string) $_POST['lifecycle_status'] : 'Prospect';
        $notes = null_if_empty($_POST['notes'] ?? null);

        if (mb_strlen($contactPerson) < 2 || mb_strlen($phone) < 6) {
            set_flash('error', 'Input tidak valid', 'Nama PIC (min. 2 karakter) dan nomor telepon (min. 6 karakter) wajib diisi.');
            redirect('contacts.php');
        }

        // Anti-duplikasi email
        if ($email) {
            $dupSql = $action === 'update_contact'
                ? 'SELECT contact_code FROM contacts WHERE LOWER(email) = LOWER(:em) AND contact_id != :id LIMIT 1'
                : 'SELECT contact_code FROM contacts WHERE LOWER(email) = LOWER(:em) LIMIT 1';
            $dupStmt = $pdo->prepare($dupSql);
            $dupParams = [':em' => $email];
            if ($action === 'update_contact') {
                $dupParams[':id'] = $contactId;
            }
            $dupStmt->execute($dupParams);
            $dup = $dupStmt->fetch();
            if ($dup) {
                set_flash('error', 'Email sudah terdaftar', 'Email tersebut sudah digunakan oleh Contact ' . $dup['contact_code'] . '.');
                redirect('contacts.php');
            }
        }

        $assignedSalesId = $user['role'] === 'Sales'
            ? (int) $user['user_id']
            : ((int) ($_POST['assigned_sales_id'] ?? 0) ?: (int) $user['user_id']);

        if ($action === 'create_contact') {
            $code = generate_contact_code($pdo);
            $stmt = $pdo->prepare(
                'INSERT INTO contacts (
                    contact_code, contact_type, company_name, contact_person, job_title,
                    email, phone, whatsapp, address, city, province, postal_code, country,
                    website, industry, source, lifecycle_status, assigned_sales_id, notes
                ) VALUES (
                    :code, :ctype, :comp, :pic, :job,
                    :email, :phone, :wa, :addr, :city, :prov, :pos, :country,
                    :web, :ind, :src, :life, :sales, :notes
                )'
            );
            $stmt->execute([
                ':code' => $code, ':ctype' => $contactType, ':comp' => $companyName,
                ':pic' => $contactPerson, ':job' => $jobTitle, ':email' => $email,
                ':phone' => $phone, ':wa' => $whatsapp, ':addr' => $address,
                ':city' => $city, ':prov' => $province, ':pos' => $postalCode,
                ':country' => $country, ':web' => $website, ':ind' => $industry,
                ':src' => $source, ':life' => $lifecycle, ':sales' => $assignedSalesId, ':notes' => $notes,
            ]);
            set_flash('success', 'Contact berhasil ditambahkan', $code . ' — ' . ($companyName ?: $contactPerson));
        } else {
            $check = $pdo->prepare('SELECT assigned_sales_id FROM contacts WHERE contact_id = :id LIMIT 1');
            $check->execute([':id' => $contactId]);
            $existing = $check->fetch();
            if (!$existing || ($user['role'] === 'Sales' && (int) $existing['assigned_sales_id'] !== (int) $user['user_id'])) {
                set_flash('error', 'Akses ditolak');
                redirect('contacts.php');
            }

            $stmt = $pdo->prepare(
                'UPDATE contacts SET
                    contact_type = :ctype, company_name = :comp, contact_person = :pic, job_title = :job,
                    email = :email, phone = :phone, whatsapp = :wa, address = :addr, city = :city,
                    province = :prov, postal_code = :pos, country = :country, website = :web,
                    industry = :ind, source = :src, lifecycle_status = :life, assigned_sales_id = :sales,
                    notes = :notes, updated_at = NOW()
                 WHERE contact_id = :id'
            );
            $stmt->execute([
                ':id' => $contactId, ':ctype' => $contactType, ':comp' => $companyName,
                ':pic' => $contactPerson, ':job' => $jobTitle, ':email' => $email,
                ':phone' => $phone, ':wa' => $whatsapp, ':addr' => $address,
                ':city' => $city, ':prov' => $province, ':pos' => $postalCode,
                ':country' => $country, ':web' => $website, ':ind' => $industry,
                ':src' => $source, ':life' => $lifecycle, ':sales' => $assignedSalesId, ':notes' => $notes,
            ]);
            set_flash('success', 'Data Contact diperbarui', $companyName ?: $contactPerson);
        }
        redirect('contacts.php');
    }

    if ($action === 'delete_contact') {
        $contactId = (int) ($_POST['contact_id'] ?? 0);
        $check = $pdo->prepare('SELECT contact_code, assigned_sales_id FROM contacts WHERE contact_id = :id LIMIT 1');
        $check->execute([':id' => $contactId]);
        $existing = $check->fetch();
        if ($existing && ($user['role'] === 'Admin' || (int) $existing['assigned_sales_id'] === (int) $user['user_id'])) {
            $pdo->prepare('DELETE FROM contacts WHERE contact_id = :id')->execute([':id' => $contactId]);
            set_flash('info', 'Contact dihapus', $existing['contact_code'] . ' telah dihapus.');
        }
        redirect('contacts.php');
    }
}

// Filters
$search = trim((string) ($_GET['search'] ?? ''));
$lifecycleFilter = (string) ($_GET['lifecycle'] ?? 'all');
$typeFilter = (string) ($_GET['contact_type'] ?? 'all');
$industryFilter = (string) ($_GET['industry'] ?? 'all');

$conds = [];
$params = [];
if ($user['role'] === 'Sales') {
    $conds[] = 'c.assigned_sales_id = :uid';
    $params[':uid'] = (int) $user['user_id'];
}
if ($lifecycleFilter !== 'all' && in_array($lifecycleFilter, LIFECYCLE_OPTIONS, true)) {
    $conds[] = 'c.lifecycle_status = :life';
    $params[':life'] = $lifecycleFilter;
}
if ($typeFilter !== 'all' && in_array($typeFilter, CONTACT_TYPE_OPTIONS, true)) {
    $conds[] = 'c.contact_type = :ctype';
    $params[':ctype'] = $typeFilter;
}
if ($industryFilter !== 'all' && $industryFilter !== '') {
    $conds[] = 'c.industry = :ind';
    $params[':ind'] = $industryFilter;
}
if ($search !== '') {
    $conds[] = '(c.contact_code LIKE :s1 OR c.company_name LIKE :s2 OR c.contact_person LIKE :s3 OR c.email LIKE :s4 OR c.phone LIKE :s5 OR c.city LIKE :s6)';
    $pat = '%' . $search . '%';
    for ($i = 1; $i <= 6; $i++) {
        $params[":s{$i}"] = $pat;
    }
}

$whereSql = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
$stmt = $pdo->prepare(
    "SELECT c.*, u.full_name AS assigned_sales_name,
            (SELECT COUNT(*) FROM leads l WHERE l.contact_id = c.contact_id) AS leads_count
     FROM contacts c
     JOIN users u ON u.user_id = c.assigned_sales_id
     {$whereSql}
     ORDER BY c.updated_at DESC"
);
$stmt->execute($params);
$contacts = $stmt->fetchAll();

$totalProspect = count(array_filter($contacts, static fn($c) => $c['lifecycle_status'] === 'Prospect'));
$totalCustomer = count(array_filter($contacts, static fn($c) => $c['lifecycle_status'] === 'Customer'));

$pageTitle = 'Contacts';
$activeMenu = 'contacts';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="space-y-5">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <h2 class="text-xl font-extrabold text-slate-900">Data Master Contacts (Prospect & Customer)</h2>
      <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Satu kali simpan tanpa duplikasi — otomatis berubah ke Customer saat Lead Won.</p>
    </div>
    <button type="button" onclick="openCreateContact()" class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-indigo-600/20 transition-all cursor-pointer">
      <i data-lucide="plus" class="h-4 w-4"></i>
      Tambah Contact
    </button>
  </div>

  <!-- Quick Summary Pills -->
  <div class="grid grid-cols-3 gap-3 max-w-xl">
    <div class="rounded-2xl bg-white border border-slate-200/80 px-4 py-3">
      <p class="text-[11px] font-semibold uppercase text-slate-500">Total</p>
      <p class="text-xl font-extrabold text-slate-900 mt-0.5"><?= count($contacts) ?></p>
    </div>
    <div class="rounded-2xl bg-white border border-sky-200/80 px-4 py-3">
      <p class="text-[11px] font-semibold uppercase text-sky-600">Prospect</p>
      <p class="text-xl font-extrabold text-sky-700 dark:text-sky-400 mt-0.5"><?= $totalProspect ?></p>
    </div>
    <div class="rounded-2xl bg-white border border-emerald-200/80 px-4 py-3">
      <p class="text-[11px] font-semibold uppercase text-emerald-600">Customer</p>
      <p class="text-xl font-extrabold text-emerald-700 dark:text-emerald-400 mt-0.5"><?= $totalCustomer ?></p>
    </div>
  </div>

  <!-- Filter Form -->
  <form method="GET" action="contacts.php" class="rounded-2xl bg-white p-4 border border-slate-200/80 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari kode, perusahaan, PIC, kota..." class="rounded-xl border border-slate-300 px-3 py-2 text-sm">
    <select name="lifecycle" class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
      <option value="all">Semua Lifecycle</option>
      <?php foreach (LIFECYCLE_OPTIONS as $opt): ?>
        <option value="<?= e($opt) ?>" <?= $lifecycleFilter === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="contact_type" class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
      <option value="all">Semua Tipe</option>
      <?php foreach (CONTACT_TYPE_OPTIONS as $opt): ?>
        <option value="<?= e($opt) ?>" <?= $typeFilter === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="industry" class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
      <option value="all">Semua Industri</option>
      <?php foreach (PRINTING_INDUSTRIES as $ind): ?>
        <option value="<?= e($ind) ?>" <?= $industryFilter === $ind ? 'selected' : '' ?>><?= e($ind) ?></option>
      <?php endforeach; ?>
    </select>
    <div class="flex gap-2">
      <button type="submit" class="flex-1 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-3 py-2 text-xs font-semibold text-white transition-colors cursor-pointer">Filter</button>
      <a href="contacts.php" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-600 flex items-center">Reset</a>
    </div>
  </form>

  <!-- Contacts Table -->
  <div class="rounded-3xl bg-white border border-slate-200/80 shadow-sm overflow-hidden">
    <?php if (!$contacts): ?>
      <div class="p-10 text-center text-sm text-slate-500">Tidak ada contact yang sesuai filter.</div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500 border-b border-slate-100">
            <tr>
              <th class="px-5 py-3.5 font-semibold">Contact / Perusahaan</th>
              <th class="px-4 py-3.5 font-semibold">Kontak & Kota</th>
              <th class="px-4 py-3.5 font-semibold">Industri</th>
              <th class="px-4 py-3.5 font-semibold">Lifecycle</th>
              <th class="px-4 py-3.5 font-semibold">Leads</th>
              <th class="px-4 py-3.5 font-semibold">Sales</th>
              <th class="px-4 py-3.5 font-semibold text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($contacts as $c): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-5 py-3.5">
                  <div class="font-bold text-slate-900"><?= e($c['company_name'] ?: $c['contact_person']) ?></div>
                  <div class="text-xs text-slate-500"><?= e($c['contact_code']) ?> • <?= e($c['contact_person']) ?><?= $c['job_title'] ? ' (' . e($c['job_title']) . ')' : '' ?></div>
                </td>
                <td class="px-4 py-3.5 text-xs space-y-0.5">
                  <div class="font-medium text-slate-800"><?= e($c['phone']) ?></div>
                  <?php if ($c['email']): ?><div class="text-slate-500"><?= e($c['email']) ?></div><?php endif; ?>
                  <?php if ($c['city']): ?><div class="text-slate-400"><?= e($c['city']) ?></div><?php endif; ?>
                </td>
                <td class="px-4 py-3.5 text-xs text-slate-700">
                  <div><?= e($c['industry'] ?: '-') ?></div>
                  <div class="text-slate-400"><?= e($c['source'] ?: '-') ?></div>
                </td>
                <td class="px-4 py-3.5"><?= render_lifecycle_badge($c['lifecycle_status']) ?></td>
                <td class="px-4 py-3.5">
                  <span class="inline-flex rounded-lg bg-slate-100 px-2.5 py-0.5 text-xs font-bold text-slate-700"><?= (int) $c['leads_count'] ?> lead</span>
                </td>
                <td class="px-4 py-3.5 text-xs font-medium text-slate-600"><?= e($c['assigned_sales_name']) ?></td>
                <td class="px-4 py-3.5">
                  <div class="flex items-center justify-end gap-1">
                    <?php
                    $waUrl = whatsapp_url(
                        $c['whatsapp'] ?: $c['phone'],
                        'Halo ' . $c['contact_person'] . ', saya dari VellumFlow Print Studio. Apakah ada kebutuhan cetak atau kemasan yang bisa kami bantu?'
                    );
                    if ($waUrl): ?>
                      <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener" class="rounded-lg p-1.5 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-500/15" title="Chat WhatsApp">
                        <i data-lucide="message-circle" class="h-4 w-4"></i>
                      </a>
                    <?php endif; ?>
                    <button type="button" onclick="openContactDetail(<?= (int) $c['contact_id'] ?>)" class="rounded-lg p-1.5 text-slate-500 hover:bg-blue-50 hover:text-blue-600 cursor-pointer" title="Detail & Leads">
                      <i data-lucide="eye" class="h-4 w-4"></i>
                    </button>
                    <button type="button" onclick='openEditContact(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="rounded-lg p-1.5 text-slate-500 hover:bg-amber-50 hover:text-amber-600 cursor-pointer" title="Edit">
                      <i data-lucide="pencil" class="h-4 w-4"></i>
                    </button>
                    <form method="POST" action="contacts.php" onsubmit="return confirm('Hapus contact ini beserta seluruh lead & follow-up terkait?')">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete_contact">
                      <input type="hidden" name="contact_id" value="<?= (int) $c['contact_id'] ?>">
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

<!-- Modal Form Contact -->
<div id="contact-form-modal" class="crm-modal hidden fixed inset-0 z-50 flex items-center justify-center p-3">
  <div class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px]" onclick="closeModal('contact-form-modal')"></div>
  <div class="modal-box relative z-10 w-full max-w-3xl max-h-[92vh] flex flex-col rounded-2xl bg-white dark:bg-[#11131a] border border-slate-200 dark:border-white/[0.1] shadow-2xl overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.07] px-5 py-4 bg-slate-50/80 dark:bg-[#161923]">
      <div>
        <h3 id="cf-title" class="text-lg font-extrabold text-slate-900 dark:text-white">Tambah Contact Baru</h3>
        <p class="text-xs text-slate-500">Data master prospect/customer percetakan tanpa duplikasi.</p>
      </div>
      <button type="button" onclick="closeModal('contact-form-modal')" class="p-1.5 text-slate-400 hover:text-slate-600"><i data-lucide="x" class="h-5 w-5"></i></button>
    </div>
    <form method="POST" action="contacts.php" class="overflow-y-auto p-5 space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" id="cf-action" name="action" value="create_contact">
      <input type="hidden" id="cf-id" name="contact_id" value="">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Tipe Contact *</label>
          <select id="cf-type" name="contact_type" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <?php foreach (CONTACT_TYPE_OPTIONS as $t): ?><option value="<?= e($t) ?>"><?= e($t) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Lifecycle Status *</label>
          <select id="cf-life" name="lifecycle_status" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <?php foreach (LIFECYCLE_OPTIONS as $l): ?><option value="<?= e($l) ?>"><?= e($l) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Perusahaan / Brand</label>
          <input id="cf-company" name="company_name" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Contact Person (PIC) *</label>
          <input id="cf-pic" name="contact_person" type="text" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Jabatan</label>
          <input id="cf-job" name="job_title" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Email (Unik)</label>
          <input id="cf-email" name="email" type="email" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Telepon *</label>
          <input id="cf-phone" name="phone" type="text" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">WhatsApp</label>
          <input id="cf-wa" name="whatsapp" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Industri</label>
          <select id="cf-ind" name="industry" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="">-- Pilih Industri --</option>
            <?php foreach (PRINTING_INDUSTRIES as $ind): ?><option value="<?= e($ind) ?>"><?= e($ind) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Sumber</label>
          <select id="cf-src" name="source" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="">-- Pilih Sumber --</option>
            <?php foreach (LEAD_SOURCES as $src): ?><option value="<?= e($src) ?>"><?= e($src) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Alamat</label>
          <input id="cf-addr" name="address" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Kota</label>
          <input id="cf-city" name="city" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Provinsi</label>
          <input id="cf-prov" name="province" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Kode Pos</label>
          <input id="cf-pos" name="postal_code" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Website</label>
          <input id="cf-web" name="website" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>
        <?php if ($user['role'] === 'Admin'): ?>
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-600 mb-1">Sales Penanggung Jawab</label>
            <select id="cf-sales" name="assigned_sales_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
              <?php foreach ($salesOptions as $so): ?>
                <option value="<?= (int) $so['user_id'] ?>"><?= e($so['full_name']) ?> (<?= e($so['role']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Catatan</label>
          <textarea id="cf-notes" name="notes" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
        <button type="button" onclick="closeModal('contact-form-modal')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 cursor-pointer">Batal</button>
        <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400 px-5 py-2 text-sm font-semibold text-white shadow-xs transition-colors cursor-pointer">Simpan Contact</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Detail Contact -->
<div id="contact-detail-modal" class="crm-modal hidden fixed inset-0 z-50 flex items-center justify-center p-3">
  <div class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px]" onclick="closeModal('contact-detail-modal')"></div>
  <div class="modal-box relative z-10 w-full max-w-2xl max-h-[90vh] flex flex-col rounded-2xl bg-white dark:bg-[#11131a] border border-slate-200 dark:border-white/[0.1] shadow-2xl overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.07] px-5 py-4 bg-slate-50/80 dark:bg-[#161923]">
      <h3 id="cd-title" class="text-lg font-extrabold text-slate-900 dark:text-white">Detail Contact</h3>
      <button type="button" onclick="closeModal('contact-detail-modal')" class="p-1.5 text-slate-400 hover:text-slate-600"><i data-lucide="x" class="h-5 w-5"></i></button>
    </div>
    <div id="cd-body" class="overflow-y-auto p-5 text-sm">Memuat...</div>
  </div>
</div>

<script>
function openCreateContact() {
  document.getElementById('cf-title').textContent = 'Tambah Contact Baru';
  document.getElementById('cf-action').value = 'create_contact';
  document.getElementById('cf-id').value = '';
  ['cf-company','cf-pic','cf-job','cf-email','cf-phone','cf-wa','cf-addr','cf-city','cf-prov','cf-pos','cf-web','cf-notes'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('cf-type').value = 'Company';
  document.getElementById('cf-life').value = 'Prospect';
  openModal('contact-form-modal');
}

function openEditContact(c) {
  document.getElementById('cf-title').textContent = 'Edit Contact ' + c.contact_code;
  document.getElementById('cf-action').value = 'update_contact';
  document.getElementById('cf-id').value = c.contact_id;
  document.getElementById('cf-type').value = c.contact_type || 'Company';
  document.getElementById('cf-life').value = c.lifecycle_status || 'Prospect';
  document.getElementById('cf-company').value = c.company_name || '';
  document.getElementById('cf-pic').value = c.contact_person || '';
  document.getElementById('cf-job').value = c.job_title || '';
  document.getElementById('cf-email').value = c.email || '';
  document.getElementById('cf-phone').value = c.phone || '';
  document.getElementById('cf-wa').value = c.whatsapp || '';
  document.getElementById('cf-ind').value = c.industry || '';
  document.getElementById('cf-src').value = c.source || '';
  document.getElementById('cf-addr').value = c.address || '';
  document.getElementById('cf-city').value = c.city || '';
  document.getElementById('cf-prov').value = c.province || '';
  document.getElementById('cf-pos').value = c.postal_code || '';
  document.getElementById('cf-web').value = c.website || '';
  document.getElementById('cf-notes').value = c.notes || '';
  const salesEl = document.getElementById('cf-sales');
  if (salesEl) salesEl.value = c.assigned_sales_id;
  openModal('contact-form-modal');
}

async function openContactDetail(id) {
  const body = document.getElementById('cd-body');
  body.innerHTML = '<p class="text-center py-8 text-slate-500">Memuat detail contact...</p>';
  openModal('contact-detail-modal');
  const res = await fetch('api/contact_detail.php?id=' + id);
  const data = await res.json();
  if (!data.contact) { body.innerHTML = '<p class="text-rose-600">Gagal memuat data.</p>'; return; }
  const c = data.contact;
  const leads = data.leads || [];
  document.getElementById('cd-title').textContent = (c.company_name || c.contact_person) + ' (' + c.contact_code + ')';
  let leadsHtml = leads.length
    ? leads.map(l => `<div class="rounded-xl border border-slate-200 dark:border-white/[0.08] p-3 flex justify-between gap-2"><div><div class="text-xs font-bold text-slate-400">${l.lead_code} • ${l.pipeline_status}</div><div class="font-bold">${l.lead_title}</div><div class="text-xs text-slate-500">${l.product_or_service}</div></div><div class="text-right font-extrabold text-sm tabular-nums">Rp ${Number(l.estimated_value).toLocaleString('id-ID')}</div></div>`).join('')
    : '<p class="text-xs text-slate-400 text-center py-4">Belum ada lead untuk contact ini.</p>';

  body.innerHTML = `
    <div class="space-y-4">
      <div class="flex flex-wrap justify-between items-center gap-2 rounded-2xl bg-slate-50 dark:bg-[#0f232d] p-4">
        <div>
          <span class="rounded-full bg-blue-100 text-blue-800 px-2.5 py-0.5 text-xs font-bold">${c.lifecycle_status}</span>
          <p class="mt-1 font-bold">PIC: ${c.contact_person} ${c.job_title ? '(' + c.job_title + ')' : ''}</p>
          <p class="text-xs text-slate-500">${c.phone} • ${c.email || '-'} • Sales: ${c.assigned_sales_name}</p>
        </div>
        <div class="flex items-center gap-2">
          ${(c.whatsapp || c.phone) ? `<a href="https://wa.me/${String(c.whatsapp || c.phone).replace(/\D+/g,'').replace(/^0/,'62')}?text=${encodeURIComponent('Halo ' + c.contact_person + ', saya dari VellumFlow Print Studio. Ada kebutuhan cetak yang bisa kami bantu?')}" target="_blank" rel="noopener" class="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-2 text-xs font-semibold transition-colors">Chat WhatsApp</a>` : ''}
          <a href="leads.php?newForContact=${c.contact_id}" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white px-3.5 py-2 text-xs font-semibold transition-colors">+ Buat Lead Baru</a>
        </div>
      </div>
      <div>
        <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-500 mb-2">Riwayat Leads (${leads.length})</h4>
        <div class="space-y-2">${leadsHtml}</div>
      </div>
    </div>`;
}
</script>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
