-- ============================================================================
-- CetakPro CRM — Mini CRM Percetakan (PHP Native + MySQL / MariaDB)
-- Struktur Data Standar Mini CRM (Slide 3) — Tanpa Redundansi Data
-- Siap langsung di-import via phpMyAdmin, TablePlus, atau MySQL CLI
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `cetakpro_crm`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `cetakpro_crm`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `followups`;
DROP TABLE IF EXISTS `leads`;
DROP TABLE IF EXISTS `contacts`;
DROP TABLE IF EXISTS `users`;

-- 1. Users (Akun pengguna aplikasi: Admin & Sales)
CREATE TABLE `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('Admin', 'Sales') NOT NULL DEFAULT 'Sales',
  `phone` VARCHAR(30) DEFAULT NULL,
  `account_status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  `last_login` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Contacts (Data master prospect & customer — Satu kali simpan, tidak duplikasi)
CREATE TABLE `contacts` (
  `contact_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `contact_code` VARCHAR(30) NOT NULL,
  `contact_type` ENUM('Individual', 'Company') NOT NULL DEFAULT 'Company',
  `company_name` VARCHAR(150) DEFAULT NULL,
  `contact_person` VARCHAR(120) NOT NULL,
  `job_title` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `whatsapp` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `province` VARCHAR(100) DEFAULT NULL,
  `postal_code` VARCHAR(20) DEFAULT NULL,
  `country` VARCHAR(80) NOT NULL DEFAULT 'Indonesia',
  `website` VARCHAR(200) DEFAULT NULL,
  `industry` VARCHAR(100) DEFAULT NULL,
  `source` VARCHAR(100) DEFAULT NULL,
  `lifecycle_status` ENUM('Prospect', 'Customer') NOT NULL DEFAULT 'Prospect',
  `assigned_sales_id` INT UNSIGNED NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`contact_id`),
  UNIQUE KEY `uq_contacts_code` (`contact_code`),
  UNIQUE KEY `uq_contacts_email` (`email`),
  KEY `idx_contacts_sales` (`assigned_sales_id`),
  KEY `idx_contacts_lifecycle` (`lifecycle_status`),
  CONSTRAINT `fk_contacts_sales`
    FOREIGN KEY (`assigned_sales_id`) REFERENCES `users` (`user_id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Leads (Peluang penjualan / sales opportunity — Bukan duplikasi data contact)
CREATE TABLE `leads` (
  `lead_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lead_code` VARCHAR(30) NOT NULL,
  `contact_id` INT UNSIGNED NOT NULL,
  `lead_title` VARCHAR(180) NOT NULL,
  `product_or_service` VARCHAR(150) NOT NULL,
  `requirement` TEXT DEFAULT NULL,
  `lead_source` VARCHAR(100) DEFAULT NULL,
  `estimated_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `priority` ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium',
  `pipeline_status` ENUM('New', 'Contacted', 'Qualified', 'Won', 'Lost') NOT NULL DEFAULT 'New',
  `assigned_sales_id` INT UNSIGNED NOT NULL,
  `expected_close_date` DATE DEFAULT NULL,
  `lost_reason` TEXT DEFAULT NULL,
  `closed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`lead_id`),
  UNIQUE KEY `uq_leads_code` (`lead_code`),
  KEY `idx_leads_contact` (`contact_id`),
  KEY `idx_leads_sales` (`assigned_sales_id`),
  KEY `idx_leads_status` (`pipeline_status`),
  CONSTRAINT `fk_leads_contact`
    FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_leads_sales`
    FOREIGN KEY (`assigned_sales_id`) REFERENCES `users` (`user_id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Follow-ups (Riwayat aktivitas tindak lanjut pada setiap Lead)
CREATE TABLE `followups` (
  `followup_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lead_id` INT UNSIGNED NOT NULL,
  `activity_datetime` DATETIME NOT NULL,
  `channel` ENUM('Phone', 'WhatsApp', 'Email', 'Meeting') NOT NULL DEFAULT 'WhatsApp',
  `activity_summary` TEXT NOT NULL,
  `followup_result` TEXT DEFAULT NULL,
  `next_action` VARCHAR(500) DEFAULT NULL,
  `next_followup_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`followup_id`),
  KEY `idx_followups_lead` (`lead_id`),
  KEY `idx_followups_next` (`next_followup_at`),
  KEY `idx_followups_created_by` (`created_by`),
  CONSTRAINT `fk_followups_lead`
    FOREIGN KEY (`lead_id`) REFERENCES `leads` (`lead_id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_followups_user`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- DATA AWAL (SEED) TEMA PERCETAKAN — Password semua akun demo: password123
-- ============================================================================

INSERT INTO `users` (`user_id`, `full_name`, `username`, `email`, `password_hash`, `role`, `phone`, `account_status`, `last_login`, `created_at`, `updated_at`) VALUES
(1, 'Budi Santoso', 'admin', 'admin@cetakpro.id', '$2y$12$IkfCbQzJuWfH18we8QLZBunO0th9Y5GbsdrDA16tTysOVJDPM7Zsm', 'Admin', '0811-2233-4455', 'aktif', NOW(), DATE_SUB(NOW(), INTERVAL 45 DAY), NOW()),
(2, 'Rina Kusuma', 'rina.sales', 'rina@cetakpro.id', '$2y$12$IkfCbQzJuWfH18we8QLZBunO0th9Y5GbsdrDA16tTysOVJDPM7Zsm', 'Sales', '0812-3456-7890', 'aktif', NOW(), DATE_SUB(NOW(), INTERVAL 40 DAY), NOW()),
(3, 'Dimas Pratama', 'dimas.sales', 'dimas@cetakpro.id', '$2y$12$IkfCbQzJuWfH18we8QLZBunO0th9Y5GbsdrDA16tTysOVJDPM7Zsm', 'Sales', '0813-9876-5432', 'aktif', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 38 DAY), NOW()),
(4, 'Sari Wulandari', 'sari.sales', 'sari@cetakpro.id', '$2y$12$IkfCbQzJuWfH18we8QLZBunO0th9Y5GbsdrDA16tTysOVJDPM7Zsm', 'Sales', '0815-7788-9900', 'nonaktif', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 60 DAY), NOW());

INSERT INTO `contacts` (`contact_id`, `contact_code`, `contact_type`, `company_name`, `contact_person`, `job_title`, `email`, `phone`, `whatsapp`, `address`, `city`, `province`, `postal_code`, `country`, `website`, `industry`, `source`, `lifecycle_status`, `assigned_sales_id`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'CNT-001', 'Company', 'PT Kopi Nusantara Sejahtera', 'Hendra Wijaya', 'Procurement Manager', 'hendra@kopinusantara.co.id', '021-5541-8890', '6281288901122', 'Jl. Kemang Raya No. 45', 'Jakarta Selatan', 'DKI Jakarta', '12730', 'Indonesia', 'https://kopinusantara.co.id', 'F&B / Kuliner', 'Website Form', 'Customer', 2, 'Pelanggan tetap cetak kemasan kopi & paper cup sleeve bulanan.', DATE_SUB(NOW(), INTERVAL 35 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY)),
(2, 'CNT-002', 'Company', 'CV Cantika Glow Indonesia', 'Nadia Putri', 'Brand Manager', 'nadia@cantikaglow.id', '022-4231-7765', '6281322446688', 'Jl. Ir. H. Juanda No. 112', 'Bandung', 'Jawa Barat', '40132', 'Indonesia', 'https://cantikaglow.id', 'UMKM & Kosmetik', 'Instagram Ads', 'Customer', 2, 'Sering order box skincare dengan finishing hotprint emas & emboss.', DATE_SUB(NOW(), INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 'CNT-003', 'Company', 'PT Maju Bersama Konstruksi', 'Arif Rahman', 'Corporate Communication', 'arif.rahman@majubersama.co.id', '021-7988-3310', '6281199887766', 'Jl. Gatot Subroto Kav. 21', 'Jakarta Selatan', 'DKI Jakarta', '12930', 'Indonesia', 'https://majubersama.co.id', 'Properti & Konstruksi', 'LinkedIn / B2B Outreach', 'Prospect', 2, 'Membutuhkan company profile hardcover dan kalender korporat akhir tahun.', DATE_SUB(NOW(), INTERVAL 18 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(4, 'CNT-004', 'Company', 'Universitas Teknologi Harapan', 'Dr. Ratna Dewi', 'Kepala Humas & Admisi', 'humas@uth.ac.id', '0274-5123-400', '6281567890123', 'Jl. Kaliurang KM 7,5', 'Sleman', 'DI Yogyakarta', '55281', 'Indonesia', 'https://uth.ac.id', 'Pendidikan & Kampus', 'Referral Pelanggan', 'Customer', 3, 'Order rutin brosur PMB, map ijazah, dan buku panduan mahasiswa.', DATE_SUB(NOW(), INTERVAL 28 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY)),
(5, 'CNT-005', 'Company', 'CV Sukses Abadi Event', 'Bagus Setiawan', 'Production Director', 'bagus@suksesabadievent.com', '031-5342-9901', '6281733221100', 'Jl. Basuki Rahmat No. 88', 'Surabaya', 'Jawa Timur', '60271', 'Indonesia', 'https://suksesabadievent.com', 'Event Organizer', 'WhatsApp Inquiry', 'Prospect', 3, 'Sering butuh pengerjaan ekspres backdrop, lanyard, dan ID card pameran.', DATE_SUB(NOW(), INTERVAL 14 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 'CNT-006', 'Individual', 'Dapur Kue Ibu Lilis', 'Lilis Suryani', 'Owner', 'lilis.bakery@gmail.com', '0856-9123-4455', '6285691234455', 'Jl. Margonda Raya No. 210', 'Depok', 'Jawa Barat', '16424', 'Indonesia', NULL, 'F&B / Kuliner', 'Walk-in Workshop', 'Customer', 2, 'Order dus kue window mika dan stiker segel brand.', DATE_SUB(NOW(), INTERVAL 22 DAY), DATE_SUB(NOW(), INTERVAL 6 DAY)),
(7, 'CNT-007', 'Company', 'Moda Batik Heritage', 'Fajar Nugroho', 'Creative Lead', 'fajar@modabatik.id', '0271-6455-210', '6281900223344', 'Jl. Slamet Riyadi No. 304', 'Surakarta', 'Jawa Tengah', '57141', 'Indonesia', 'https://modabatik.id', 'Fashion & Retail', 'Instagram Ads', 'Prospect', 3, 'Tertarik paper bag kraft tali kur + hangtag eksklusif untuk koleksi Lebaran.', DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(8, 'CNT-008', 'Company', 'Klinik Sehat Sentosa', 'dr. Yoga Mahendra', 'Operational Manager', 'yoga@kliniksentosa.id', '021-8890-4411', '6281211003344', 'Jl. Ahmad Yani No. 19', 'Bekasi', 'Jawa Barat', '17141', 'Indonesia', 'https://kliniksentosa.id', 'Kesehatan & Farmasi', 'Website Form', 'Prospect', 2, 'Butuh amplop rekam medis, kartu berobat, dan brosur layanan klinik.', DATE_SUB(NOW(), INTERVAL 8 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(9, 'CNT-009', 'Individual', 'Sembako & Snack Berkah', 'Rudi Hartono', 'Pemilik Usaha', 'rudi.berkahsnack@gmail.com', '0878-5544-3322', '6287855443322', 'Jl. Raya Bogor KM 28', 'Jakarta Timur', 'DKI Jakarta', '13710', 'Indonesia', NULL, 'UMKM & Kosmetik', 'WhatsApp Inquiry', 'Prospect', 3, 'Menanyakan cetak stiker vinyl anti air untuk kemasan keripik.', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(10, 'CNT-010', 'Company', 'PT Digital Kreatif Nusantara', 'Tania Larasati', 'Marketing Head', 'tania@digitalkreatif.id', '021-2900-5566', '6281899001122', 'SCBD Lot 14, Jl. Jend. Sudirman', 'Jakarta Selatan', 'DKI Jakarta', '12190', 'Indonesia', 'https://digitalkreatif.id', 'Korporat & Perkantoran', 'Pameran / Expo', 'Prospect', 2, 'Rencana order merchandise onboarding kit (notebook custom & tote bag).', DATE_SUB(NOW(), INTERVAL 3 DAY), NOW());

INSERT INTO `leads` (`lead_id`, `lead_code`, `contact_id`, `lead_title`, `product_or_service`, `requirement`, `lead_source`, `estimated_value`, `priority`, `pipeline_status`, `assigned_sales_id`, `expected_close_date`, `lost_reason`, `closed_at`, `created_at`, `updated_at`) VALUES
(1, 'LD-2026-001', 1, 'Cetak 10.000 pcs Box Kemasan Kopi Drip Bag', 'Kemasan & Box Custom (Packaging Offset)', 'Bahan Ivory 350gsm, cetak full color CMYK + spot UV logo, laminasi doff, pond lipat otomatis. Target kirim 2 minggu.', 'Website Form', 28500000.00, 'High', 'Won', 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), NULL, DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 32 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY)),
(2, 'LD-2026-002', 2, 'Packaging Box Serum 5.000 pcs + Foil Emas', 'Kemasan & Box Custom (Packaging Offset)', 'Art Carton 310gsm, finishing laminasi soft touch, hotprint gold foil di logo + emboss. Wajib proof warna sebelum produksi massal.', 'Instagram Ads', 19750000.00, 'High', 'Won', 2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), NULL, DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 25 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 'LD-2026-003', 4, 'Cetak Brosur PMB 15.000 eks & Map Ijazah 1.200 pcs', 'Brosur, Flyer & Katalog Produk', 'Brosur A4 lipat 3 Art Paper 150gsm full color bolak-balik; Map ijazah hardcover hotprint perak.', 'Referral Pelanggan', 34200000.00, 'High', 'Won', 3, DATE_SUB(CURDATE(), INTERVAL 6 DAY), NULL, DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 26 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY)),
(4, 'LD-2026-004', 6, 'Dus Kue Window Mika 2.000 pcs & Stiker Segel', 'Kemasan & Box Custom (Packaging Offset)', 'Kraft liner 310gsm ukuran 22x22x8cm + jendela mika bening, ditambah 2.000 pcs stiker chromo cutting bulat 5cm.', 'Walk-in Workshop', 6800000.00, 'Medium', 'Won', 2, DATE_SUB(CURDATE(), INTERVAL 7 DAY), NULL, DATE_SUB(NOW(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 6 DAY)),
(5, 'LD-2026-005', 3, 'Company Profile Hardcover 500 eks & Kalender 2027', 'Buku, Majalah & Company Profile', 'Company profile 48 halaman Art Paper 150gsm, cover hardcover laminasi doff + spot UV; Kalender meja 1.000 pcs spiral kawat.', 'LinkedIn / B2B Outreach', 42000000.00, 'High', 'Qualified', 2, DATE_ADD(CURDATE(), INTERVAL 7 DAY), NULL, NULL, DATE_SUB(NOW(), INTERVAL 16 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 'LD-2026-006', 5, 'Paket Cetak Expo: Backdrop 12m, X-Banner & 800 Lanyard', 'Spanduk, Banner & Large Format', 'Backdrop flexi korea 440gsm anti silau, 20 unit Roll-up Banner 85x200cm, 800 lanyard printing tissue 2cm + ID card PVC.', 'WhatsApp Inquiry', 23500000.00, 'High', 'Qualified', 3, DATE_ADD(CURDATE(), INTERVAL 5 DAY), NULL, NULL, DATE_SUB(NOW(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(7, 'LD-2026-007', 7, 'Paper Bag Eksklusif 3.000 pcs & Hangtag Batik', 'Paper Bag, Tote Bag & Merchandise', 'Art Carton 260gsm laminasi doff, tali pita satin coklat tua, ukuran 30x40x12cm + hangtag lubang eyelet emas.', 'Instagram Ads', 16500000.00, 'Medium', 'Contacted', 3, DATE_ADD(CURDATE(), INTERVAL 12 DAY), NULL, NULL, DATE_SUB(NOW(), INTERVAL 9 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(8, 'LD-2026-008', 8, 'Stationery Korporat: Amplop, Kop Surat & Kartu Pasien', 'Kartu Nama, Kop Surat & Stationery', 'Kop surat HVS 100gsm 10 rim, amplop kabinet berjendela 5.000 pcs, kartu pasien Art Carton 260gsm 3.000 pcs.', 'Website Form', 9400000.00, 'Medium', 'Contacted', 2, DATE_ADD(CURDATE(), INTERVAL 14 DAY), NULL, NULL, DATE_SUB(NOW(), INTERVAL 7 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(9, 'LD-2026-009', 9, 'Stiker Label Vinyl Anti Air 5.000 pcs (4 Varian Rasa)', 'Stiker Label Kemasan & Cutting Sticker', 'Vinyl glossy laminasi, kiss-cut lembaran A3+, ukuran 7x10cm dibagi 4 desain varian rasa.', 'WhatsApp Inquiry', 4250000.00, 'Low', 'New', 3, DATE_ADD(CURDATE(), INTERVAL 18 DAY), NULL, NULL, DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(10, 'LD-2026-010', 10, 'Onboarding Kit: 300 Notebook Hardcover & Tote Bag Kanvas', 'Paper Bag, Tote Bag & Merchandise', 'Notebook A5 cover kulit sintetis deboss logo + 100 lembar bergaris custom; Tote bag kanvas tebal sablon DTF full color.', 'Pameran / Expo', 21000000.00, 'High', 'New', 2, DATE_ADD(CURDATE(), INTERVAL 20 DAY), NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY), NOW()),
(11, 'LD-2026-011', 1, 'Repeat Order: Stiker Label Cold Brew 8.000 pcs', 'Stiker Label Kemasan & Cutting Sticker', 'Bahan vinyl transparan waterproof untuk botol kaca 250ml, cetak tinta putih + CMYK, gulungan roll untuk mesin labeling.', 'Referral Pelanggan', 11200000.00, 'Medium', 'Qualified', 2, DATE_ADD(CURDATE(), INTERVAL 6 DAY), NULL, NULL, DATE_SUB(NOW(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(12, 'LD-2026-012', 5, 'Cetak Tiket Gelang Konser 10.000 pcs (Express 2 Hari)', 'ID Card, Lanyard & Perlengkapan Event', 'Bahan Tyvek anti sobek + numbering seri & barcode unik, deadline 48 jam.', 'WhatsApp Inquiry', 14500000.00, 'High', 'Lost', 3, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'Deadline produksi terlalu mendadak (48 jam) saat kapasitas mesin offset penuh.', DATE_SUB(NOW(), INTERVAL 9 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY), DATE_SUB(NOW(), INTERVAL 9 DAY)),
(13, 'LD-2026-013', 7, 'Katalog Lookbook Musim Semi 1.000 eks', 'Brosur, Flyer & Katalog Produk', 'Art Paper 150gsm 32 halaman jilid jahit kawat, full color.', 'Instagram Ads', 12800000.00, 'Low', 'Lost', 3, DATE_SUB(CURDATE(), INTERVAL 8 DAY), 'Anggaran klien di bawah penawaran (memilih vendor cetak lokal Solo tanpa ongkir).', DATE_SUB(NOW(), INTERVAL 7 DAY), DATE_SUB(NOW(), INTERVAL 18 DAY), DATE_SUB(NOW(), INTERVAL 7 DAY));

INSERT INTO `followups` (`followup_id`, `lead_id`, `activity_datetime`, `channel`, `activity_summary`, `followup_result`, `next_action`, `next_followup_at`, `created_by`, `created_at`) VALUES
(1, 1, DATE_SUB(NOW(), INTERVAL 15 DAY), 'Meeting', 'Presentasi dummy box kopi Ivory 350gsm dan uji lipatan di kantor PT Kopi Nusantara.', 'Klien puas dengan kekokohan kertas, minta revisi ukuran margin logo 2mm.', 'Kirim ulang file proof digital & quotation final', DATE_SUB(NOW(), INTERVAL 10 DAY), 2, DATE_SUB(NOW(), INTERVAL 15 DAY)),
(2, 1, DATE_SUB(NOW(), INTERVAL 4 DAY), 'Email', 'Kirim proforma invoice DP 50% dan persetujuan akhir proof cetak.', 'PO resmi diterima dan DP 50% sudah ditransfer. Deal Won!', 'Handover ke tim produksi offset', NULL, 2, DATE_SUB(NOW(), INTERVAL 4 DAY)),
(3, 2, DATE_SUB(NOW(), INTERVAL 8 DAY), 'WhatsApp', 'Kirim foto hasil uji cetak hotprint emas & laminasi soft touch untuk box serum.', 'Brand manager setuju dengan tone emasnya, minta konfirmasi jadwal kirim.', 'Kirim invoice & jadwal pengiriman Bandung', NULL, 2, DATE_SUB(NOW(), INTERVAL 8 DAY)),
(4, 5, DATE_SUB(NOW(), INTERVAL 2 DAY), 'Meeting', 'Meeting pembahasan spesifikasi Company Profile 48 hal + contoh sampel kalender meja.', 'Klien meminta 2 opsi penawaran (Art Paper 150gsm vs Matte Paper 150gsm).', 'Follow-up penawaran revisi & minta persetujuan direksi PT Maju Bersama', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '14:00:00'), 2, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(5, 6, DATE_SUB(NOW(), INTERVAL 1 DAY), 'Phone', 'Konfirmasi ketersediaan stok lanyard tissue 2cm dan jadwal cetak backdrop 12 meter.', 'Harga sudah cocok, klien sedang finalisasi layout desain dari sponsor utama.', 'Meeting pengecekan file siap cetak & DP produksi bersama Bagus', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00'), 3, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 7, DATE_SUB(NOW(), INTERVAL 2 DAY), 'WhatsApp', 'Kirim katalog contoh paper bag tali pita & daftar estimasi harga untuk 3.000 pcs.', 'Sudah dibaca, klien tertarik melihat sampel fisik sebelum memutuskan.', 'Kirim paket sampel kertas Art Carton & tali satin via kurir', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '15:00:00'), 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(7, 8, DATE_SUB(NOW(), INTERVAL 2 DAY), 'Email', 'Mengirimkan surat penawaran paket stationery klinik lengkap dengan diskon bundling 10%.', 'Menunggu review bagian keuangan Klinik Sehat Sentosa.', 'Telepon dr. Yoga untuk konfirmasi hasil review penawaran', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '11:00:00'), 2, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(8, 11, DATE_SUB(NOW(), INTERVAL 1 DAY), 'WhatsApp', 'Kirim estimasi harga stiker vinyl transparan roll 8.000 pcs untuk botol Cold Brew.', 'Harga disetujui secara lisan, tinggal menunggu revisi komposisi nutrisi di desain.', 'Follow-up file final desain label & terbitkan PO', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '14:30:00'), 2, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(9, 10, NOW(), 'WhatsApp', 'Perkenalan awal pasca pameran dan menanyakan target deadline onboarding kit.', 'Ibu Tania meminta jadwal call singkat untuk diskusi opsi cover notebook.', 'Call konsultasi spesifikasi notebook & tote bag', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '10:00:00'), 2, NOW()),
(10, 9, DATE_SUB(NOW(), INTERVAL 1 DAY), 'Phone', 'Menanyakan ukuran kemasan keripik dan apakah sudah memiliki desain siap cetak.', 'Belum ada file vektor, klien tertarik paket sekalian bantu setting layout.', 'Kirim penawaran cetak stiker + biaya setting desain via WA', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '13:30:00'), 3, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(11, 12, DATE_SUB(NOW(), INTERVAL 9 DAY), 'Phone', 'Konfirmasi kapasitas mesin cetak untuk pengerjaan tiket gelang 48 jam.', 'Antrean produksi tidak mencukupi deadline klien; deal ditandai Lost sebagai riwayat.', 'Tetap jaga relasi untuk kebutuhan event berikutnya', NULL, 3, DATE_SUB(NOW(), INTERVAL 9 DAY)),
(12, 3, DATE_SUB(NOW(), INTERVAL 5 DAY), 'Meeting', 'Penandatanganan SPK cetak brosur PMB & map ijazah bersama tim Humas kampus.', 'SPK ditandatangani, status berubah ke Won.', 'Koordinasi proof cetak pertama dengan tim pracetak', NULL, 1, DATE_SUB(NOW(), INTERVAL 5 DAY));
