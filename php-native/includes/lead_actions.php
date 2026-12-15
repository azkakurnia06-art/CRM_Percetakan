<?php
declare(strict_types=1);

/**
 * Handler POST bersama untuk Leads (leads.php) & Sales Pipeline (pipeline.php)
 * Menangani: create_lead, update_lead, move_status (Won -> auto Customer!), delete_lead, quick_followup
 */
function handle_lead_post_actions(PDO $pdo, array $user, string $redirectBack): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_lead' || $action === 'update_lead') {
        $leadId = (int) ($_POST['lead_id'] ?? 0);
        $contactId = (int) ($_POST['contact_id'] ?? 0);
        $leadTitle = trim((string) ($_POST['lead_title'] ?? ''));
        $service = trim((string) ($_POST['product_or_service'] ?? ''));
        $requirement = null_if_empty($_POST['requirement'] ?? null);
        $leadSource = null_if_empty($_POST['lead_source'] ?? null);
        $estimatedValue = max(0.0, (float) ($_POST['estimated_value'] ?? 0));
        $priority = in_array($_POST['priority'] ?? 'Medium', PRIORITY_OPTIONS, true) ? (string) $_POST['priority'] : 'Medium';
        $status = in_array($_POST['pipeline_status'] ?? 'New', PIPELINE_STATUSES, true) ? (string) $_POST['pipeline_status'] : 'New';
        $expectedClose = null_if_empty($_POST['expected_close_date'] ?? null);
        $lostReason = null_if_empty($_POST['lost_reason'] ?? null);

        if ($contactId <= 0 || mb_strlen($leadTitle) < 3 || $service === '') {
            set_flash('error', 'Input tidak lengkap', 'Contact, judul lead (min. 3 karakter), dan layanan cetak wajib diisi.');
            redirect($redirectBack);
        }

        if ($status === 'Lost' && !$lostReason) {
            set_flash('error', 'Alasan Lost wajib diisi', 'Mohon isi lost_reason agar riwayat evaluasi tercatat.');
            redirect($redirectBack);
        }

        $cStmt = $pdo->prepare('SELECT contact_id, assigned_sales_id, lifecycle_status, company_name, contact_person FROM contacts WHERE contact_id = :cid LIMIT 1');
        $cStmt->execute([':cid' => $contactId]);
        $contact = $cStmt->fetch();

        if (!$contact) {
            set_flash('error', 'Contact tidak ditemukan');
            redirect($redirectBack);
        }
        if ($user['role'] === 'Sales' && (int) $contact['assigned_sales_id'] !== (int) $user['user_id']) {
            set_flash('error', 'Akses ditolak', 'Anda hanya dapat mengelola lead untuk contact milik Anda.');
            redirect($redirectBack);
        }

        $assignedSalesId = $user['role'] === 'Sales'
            ? (int) $user['user_id']
            : ((int) ($_POST['assigned_sales_id'] ?? 0) ?: (int) $contact['assigned_sales_id']);

        $isClosed = ($status === 'Won' || $status === 'Lost');
        $contactConverted = false;

        $pdo->beginTransaction();
        try {
            if ($action === 'create_lead') {
                $code = generate_lead_code($pdo);
                $stmt = $pdo->prepare(
                    'INSERT INTO leads (
                        lead_code, contact_id, lead_title, product_or_service, requirement,
                        lead_source, estimated_value, priority, pipeline_status, assigned_sales_id,
                        expected_close_date, lost_reason, closed_at
                    ) VALUES (
                        :code, :cid, :title, :srv, :req,
                        :src, :val, :prio, :st, :sales,
                        :exp, :lost, ' . ($isClosed ? 'NOW()' : 'NULL') . '
                    )'
                );
                $stmt->execute([
                    ':code' => $code,
                    ':cid' => $contactId,
                    ':title' => $leadTitle,
                    ':srv' => $service,
                    ':req' => $requirement,
                    ':src' => $leadSource,
                    ':val' => $estimatedValue,
                    ':prio' => $priority,
                    ':st' => $status,
                    ':sales' => $assignedSalesId,
                    ':exp' => $expectedClose,
                    ':lost' => $status === 'Lost' ? $lostReason : null,
                ]);
            } else {
                $oldStmt = $pdo->prepare('SELECT assigned_sales_id, closed_at FROM leads WHERE lead_id = :id LIMIT 1');
                $oldStmt->execute([':id' => $leadId]);
                $old = $oldStmt->fetch();
                if (!$old || ($user['role'] === 'Sales' && (int) $old['assigned_sales_id'] !== (int) $user['user_id'])) {
                    $pdo->rollBack();
                    set_flash('error', 'Lead tidak ditemukan atau akses ditolak.');
                    redirect($redirectBack);
                }

                $closedExpr = $isClosed ? 'COALESCE(closed_at, NOW())' : 'NULL';
                $stmt = $pdo->prepare(
                    "UPDATE leads SET
                        contact_id = :cid,
                        lead_title = :title,
                        product_or_service = :srv,
                        requirement = :req,
                        lead_source = :src,
                        estimated_value = :val,
                        priority = :prio,
                        pipeline_status = :st,
                        assigned_sales_id = :sales,
                        expected_close_date = :exp,
                        lost_reason = :lost,
                        closed_at = {$closedExpr},
                        updated_at = NOW()
                     WHERE lead_id = :id"
                );
                $stmt->execute([
                    ':id' => $leadId,
                    ':cid' => $contactId,
                    ':title' => $leadTitle,
                    ':srv' => $service,
                    ':req' => $requirement,
                    ':src' => $leadSource,
                    ':val' => $estimatedValue,
                    ':prio' => $priority,
                    ':st' => $status,
                    ':sales' => $assignedSalesId,
                    ':exp' => $expectedClose,
                    ':lost' => $status === 'Lost' ? $lostReason : null,
                ]);
            }

            // LOGIKA KONVERSI OTOMATIS (Slide 3 & 4): Lead Won -> Contact lifecycle_status = Customer
            if ($status === 'Won' && $contact['lifecycle_status'] !== 'Customer') {
                $updC = $pdo->prepare("UPDATE contacts SET lifecycle_status = 'Customer', updated_at = NOW() WHERE contact_id = :cid");
                $updC->execute([':cid' => $contactId]);
                $contactConverted = true;
            }

            $pdo->commit();

            if ($contactConverted) {
                $label = $contact['company_name'] ?: $contact['contact_person'];
                set_flash('success', 'Deal Won! Contact otomatis menjadi Customer', "{$label} berhasil dikonversi dari Prospect menjadi Customer aktif.");
            } else {
                set_flash('success', $action === 'create_lead' ? 'Lead berhasil ditambahkan' : 'Lead berhasil diperbarui', $leadTitle);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Gagal menyimpan lead', $e->getMessage());
        }
        redirect($redirectBack);
    }

    if ($action === 'move_status') {
        $leadId = (int) ($_POST['lead_id'] ?? 0);
        $nextStatus = (string) ($_POST['pipeline_status'] ?? '');
        $lostReason = null_if_empty($_POST['lost_reason'] ?? null);

        if (!in_array($nextStatus, PIPELINE_STATUSES, true)) {
            set_flash('error', 'Status pipeline tidak valid');
            redirect($redirectBack);
        }
        if ($nextStatus === 'Lost' && !$lostReason) {
            set_flash('error', 'Alasan kalah wajib diisi untuk status Lost.');
            redirect($redirectBack);
        }

        $stmt = $pdo->prepare(
            'SELECT l.lead_id, l.lead_code, l.contact_id, l.assigned_sales_id, c.lifecycle_status, c.company_name, c.contact_person
             FROM leads l JOIN contacts c ON c.contact_id = l.contact_id
             WHERE l.lead_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $leadId]);
        $lead = $stmt->fetch();

        if (!$lead || ($user['role'] === 'Sales' && (int) $lead['assigned_sales_id'] !== (int) $user['user_id'])) {
            set_flash('error', 'Lead tidak ditemukan atau akses ditolak');
            redirect($redirectBack);
        }

        $isClosed = ($nextStatus === 'Won' || $nextStatus === 'Lost');
        $contactConverted = false;

        $pdo->beginTransaction();
        try {
            $closedExpr = $isClosed ? 'NOW()' : 'NULL';
            $upd = $pdo->prepare(
                "UPDATE leads SET pipeline_status = :st, lost_reason = :lr, closed_at = {$closedExpr}, updated_at = NOW() WHERE lead_id = :id"
            );
            $upd->execute([
                ':st' => $nextStatus,
                ':lr' => $nextStatus === 'Lost' ? $lostReason : null,
                ':id' => $leadId,
            ]);

            if ($nextStatus === 'Won' && $lead['lifecycle_status'] !== 'Customer') {
                $updC = $pdo->prepare("UPDATE contacts SET lifecycle_status = 'Customer', updated_at = NOW() WHERE contact_id = :cid");
                $updC->execute([':cid' => (int) $lead['contact_id']]);
                $contactConverted = true;
            }
            $pdo->commit();

            if ($contactConverted) {
                $label = $lead['company_name'] ?: $lead['contact_person'];
                set_flash('success', 'Deal Won! Otomatis jadi Customer', "Contact {$label} berubah dari Prospect → Customer.");
            } elseif ($nextStatus === 'Lost') {
                set_flash('info', 'Lead ditandai Lost', 'Data lead tetap disimpan sebagai riwayat evaluasi.');
            } else {
                set_flash('success', "Status pipeline → {$nextStatus}", $lead['lead_code'] . ' berhasil diperbarui.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Gagal memperbarui status', $e->getMessage());
        }
        redirect($redirectBack);
    }

    if ($action === 'delete_lead') {
        $leadId = (int) ($_POST['lead_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT lead_code, assigned_sales_id FROM leads WHERE lead_id = :id LIMIT 1');
        $stmt->execute([':id' => $leadId]);
        $lead = $stmt->fetch();
        if ($lead && ($user['role'] === 'Admin' || (int) $lead['assigned_sales_id'] === (int) $user['user_id'])) {
            $del = $pdo->prepare('DELETE FROM leads WHERE lead_id = :id');
            $del->execute([':id' => $leadId]);
            set_flash('info', 'Lead dihapus', $lead['lead_code'] . ' beserta riwayat follow-up-nya telah dihapus.');
        }
        redirect($redirectBack);
    }

    if ($action === 'quick_followup') {
        $leadId = (int) ($_POST['lead_id'] ?? 0);
        $actDt = to_mysql_datetime($_POST['activity_datetime'] ?? null) ?: date('Y-m-d H:i:s');
        $channel = in_array($_POST['channel'] ?? 'WhatsApp', CHANNEL_OPTIONS, true) ? (string) $_POST['channel'] : 'WhatsApp';
        $summary = trim((string) ($_POST['activity_summary'] ?? ''));
        $result = null_if_empty($_POST['followup_result'] ?? null);
        $nextAction = null_if_empty($_POST['next_action'] ?? null);
        $nextAt = to_mysql_datetime($_POST['next_followup_at'] ?? null);

        if ($leadId <= 0 || mb_strlen($summary) < 3) {
            set_flash('error', 'Ringkasan aktivitas follow-up wajib diisi.');
            redirect($redirectBack);
        }

        $lStmt = $pdo->prepare('SELECT lead_id, assigned_sales_id, pipeline_status FROM leads WHERE lead_id = :id LIMIT 1');
        $lStmt->execute([':id' => $leadId]);
        $lead = $lStmt->fetch();
        if (!$lead || ($user['role'] === 'Sales' && (int) $lead['assigned_sales_id'] !== (int) $user['user_id'])) {
            set_flash('error', 'Lead tidak ditemukan atau akses ditolak.');
            redirect($redirectBack);
        }

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare(
                'INSERT INTO followups (lead_id, activity_datetime, channel, activity_summary, followup_result, next_action, next_followup_at, created_by)
                 VALUES (:lid, :dt, :ch, :sum, :res, :na, :nat, :cb)'
            );
            $ins->execute([
                ':lid' => $leadId,
                ':dt' => $actDt,
                ':ch' => $channel,
                ':sum' => $summary,
                ':res' => $result,
                ':na' => $nextAction,
                ':nat' => $nextAt,
                ':cb' => (int) $user['user_id'],
            ]);

            $promoted = false;
            if ($lead['pipeline_status'] === 'New') {
                $pdo->prepare("UPDATE leads SET pipeline_status = 'Contacted', updated_at = NOW() WHERE lead_id = :id")
                    ->execute([':id' => $leadId]);
                $promoted = true;
            }
            $pdo->commit();
            set_flash(
                'success',
                'Follow-up berhasil dicatat',
                $promoted ? 'Status lead otomatis naik dari New → Contacted.' : ''
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Gagal mencatat follow-up', $e->getMessage());
        }
        redirect($redirectBack);
    }
}
