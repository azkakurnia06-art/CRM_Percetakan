<?php
declare(strict_types=1);

const PIPELINE_STATUSES = ['New', 'Contacted', 'Qualified', 'Won', 'Lost'];

const PIPELINE_META = [
    'New' => [
        'color' => '#6366f1',
        'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200/80 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/25',
        'dot' => 'bg-indigo-500',
    ],
    'Contacted' => [
        'color' => '#06b6d4',
        'badge' => 'bg-cyan-50 text-cyan-700 border-cyan-200/80 dark:bg-cyan-500/15 dark:text-cyan-300 dark:border-cyan-500/25',
        'dot' => 'bg-cyan-500',
    ],
    'Qualified' => [
        'color' => '#f59e0b',
        'badge' => 'bg-amber-50 text-amber-700 border-amber-200/80 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25',
        'dot' => 'bg-amber-500',
    ],
    'Won' => [
        'color' => '#10b981',
        'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25',
        'dot' => 'bg-emerald-500',
    ],
    'Lost' => [
        'color' => '#f43f5e',
        'badge' => 'bg-rose-50 text-rose-700 border-rose-200/80 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/25',
        'dot' => 'bg-rose-500',
    ],
];

const PRIORITY_OPTIONS = ['Low', 'Medium', 'High'];

const PRIORITY_META = [
    'Low' => 'bg-slate-100 text-slate-600 border-slate-200/80 dark:bg-white/[0.06] dark:text-zinc-300 dark:border-white/[0.1]',
    'Medium' => 'bg-indigo-50 text-indigo-700 border-indigo-200/80 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/25',
    'High' => 'bg-rose-50 text-rose-700 border-rose-200/80 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/25',
];

const CHANNEL_OPTIONS = ['WhatsApp', 'Phone', 'Email', 'Meeting'];
const CONTACT_TYPE_OPTIONS = ['Company', 'Individual'];
const LIFECYCLE_OPTIONS = ['Prospect', 'Customer'];

const PRINTING_SERVICES = [
    'Kemasan & Box Custom (Packaging Offset)',
    'Brosur, Flyer & Katalog Produk',
    'Spanduk, Banner & Large Format',
    'Buku, Majalah & Company Profile',
    'Stiker Label Kemasan & Cutting Sticker',
    'Kartu Nama, Kop Surat & Stationery',
    'Paper Bag, Tote Bag & Merchandise',
    'Kalender Meja & Dinding Custom',
    'ID Card, Lanyard & Perlengkapan Event',
];

const PRINTING_INDUSTRIES = [
    'F&B / Kuliner',
    'UMKM & Kosmetik',
    'Fashion & Retail',
    'Pendidikan & Kampus',
    'Event Organizer',
    'Korporat & Perkantoran',
    'Kesehatan & Farmasi',
    'Properti & Konstruksi',
    'Lainnya',
];

const LEAD_SOURCES = [
    'WhatsApp Inquiry',
    'Instagram Ads',
    'Website Form',
    'Walk-in Workshop',
    'Referral Pelanggan',
    'Pameran / Expo',
    'LinkedIn / B2B Outreach',
];
