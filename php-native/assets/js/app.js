// CetakPro CRM (PHP Native) — Theme Toggle, Sidebar Mode, Cmd+K Global Search & Modals
(function () {
  // 1. Light / Obsidian Dark Toggle
  const themeBtn = document.getElementById('theme-toggle-btn');
  const themeKnob = document.getElementById('theme-toggle-knob');

  function syncThemeUI() {
    const isDark = document.documentElement.classList.contains('dark');
    if (themeKnob) {
      themeKnob.style.transform = isDark ? 'translateX(24px)' : 'translateX(0px)';
    }
    window.dispatchEvent(new CustomEvent('cetakpro:theme', { detail: { isDark } }));
  }

  if (themeBtn) {
    syncThemeUI();
    themeBtn.addEventListener('click', function () {
      const nextDark = !document.documentElement.classList.contains('dark');
      document.documentElement.classList.toggle('dark', nextDark);
      localStorage.setItem('cetakpro_theme', nextDark ? 'dark' : 'light');
      syncThemeUI();
    });
  }

  // 2. Sidebar Expand / Compact Icon Rail Toggle
  const sidebarToggle = document.getElementById('sidebar-mode-toggle');
  if (localStorage.getItem('cetakpro_sidebar') === 'compact') {
    document.body.classList.add('sidebar-compact');
  }
  if (sidebarToggle) {
    sidebarToggle.addEventListener('click', function () {
      const isCompact = document.body.classList.toggle('sidebar-compact');
      localStorage.setItem('cetakpro_sidebar', isCompact ? 'compact' : 'expanded');
    });
  }

  // 3. Mobile Drawer
  const mobileOpenBtn = document.getElementById('mobile-menu-open');
  const mobileCloseBtn = document.getElementById('mobile-menu-close');
  const mobileDrawer = document.getElementById('mobile-drawer');
  const mobileBackdrop = document.getElementById('mobile-backdrop');

  function setMobileDrawer(open) {
    if (!mobileDrawer) return;
    mobileDrawer.classList.toggle('hidden', !open);
  }
  if (mobileOpenBtn) mobileOpenBtn.addEventListener('click', () => setMobileDrawer(true));
  if (mobileCloseBtn) mobileCloseBtn.addEventListener('click', () => setMobileDrawer(false));
  if (mobileBackdrop) mobileBackdrop.addEventListener('click', () => setMobileDrawer(false));

  // 4. Global Live Search (AJAX to api/search.php) + Cmd/Ctrl+K shortcut
  const searchInput = document.getElementById('global-search-input');
  const searchDropdown = document.getElementById('global-search-dropdown');
  let searchTimer = null;

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  document.addEventListener('keydown', function (e) {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k' && searchInput) {
      e.preventDefault();
      searchInput.focus();
      searchInput.select();
    }
  });

  if (searchInput && searchDropdown) {
    searchInput.addEventListener('input', function () {
      const q = searchInput.value.trim();
      clearTimeout(searchTimer);
      if (q.length < 2) {
        searchDropdown.classList.add('hidden');
        searchDropdown.innerHTML = '';
        return;
      }

      searchDropdown.classList.remove('hidden');
      searchDropdown.innerHTML =
        '<div class="p-4 text-center text-xs text-slate-500">Mencari "' + escapeHtml(q) + '"...</div>';

      searchTimer = setTimeout(async () => {
        try {
          const res = await fetch('api/search.php?q=' + encodeURIComponent(q));
          const data = await res.json();
          const contacts = data.contacts || [];
          const leads = data.leads || [];
          if (!contacts.length && !leads.length) {
            searchDropdown.innerHTML =
              '<div class="p-5 text-center text-xs text-slate-500">Tidak ditemukan contact atau lead yang cocok.</div>';
            return;
          }

          let html = '<div class="max-h-80 overflow-y-auto divide-y divide-slate-100 dark:divide-white/[0.06]">';
          if (contacts.length) {
            html += '<div class="p-2"><p class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400">Contacts</p>';
            contacts.forEach((c) => {
              const title = c.company_name || c.contact_person;
              html +=
                '<a href="contacts.php?search=' + encodeURIComponent(c.contact_code) + '" class="flex items-center justify-between gap-2 rounded-xl px-2.5 py-2 hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">' +
                '<div class="min-w-0"><p class="text-xs font-semibold text-slate-800 dark:text-zinc-100 truncate">' + escapeHtml(title) + '</p>' +
                '<p class="text-[11px] text-slate-400 truncate">' + escapeHtml(c.contact_code) + ' &bull; ' + escapeHtml(c.contact_person) + '</p></div>' +
                '<span class="rounded-full bg-slate-100 dark:bg-white/[0.08] px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:text-zinc-300 shrink-0">' + escapeHtml(c.lifecycle_status) + '</span></a>';
            });
            html += '</div>';
          }
          if (leads.length) {
            html += '<div class="p-2"><p class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400">Leads Cetak</p>';
            leads.forEach((l) => {
              html +=
                '<a href="leads.php?search=' + encodeURIComponent(l.lead_code) + '" class="flex items-center justify-between gap-2 rounded-xl px-2.5 py-2 hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">' +
                '<div class="min-w-0"><p class="text-xs font-semibold text-slate-800 dark:text-zinc-100 truncate">' + escapeHtml(l.lead_title) + '</p>' +
                '<p class="text-[11px] text-slate-400 truncate">' + escapeHtml(l.lead_code) + ' &bull; ' + escapeHtml(l.company_name || l.contact_person) + '</p></div>' +
                '<span class="rounded-full bg-indigo-50 dark:bg-indigo-500/20 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 dark:text-indigo-300 shrink-0">' + escapeHtml(l.pipeline_status) + '</span></a>';
            });
            html += '</div>';
          }
          html += '</div>';
          searchDropdown.innerHTML = html;
        } catch {
          searchDropdown.innerHTML =
            '<div class="p-4 text-center text-xs text-rose-500">Gagal memuat hasil pencarian.</div>';
        }
      }, 200);
    });

    document.addEventListener('click', function (ev) {
      if (!searchInput.contains(ev.target) && !searchDropdown.contains(ev.target)) {
        searchDropdown.classList.add('hidden');
      }
    });
  }

  // 5. Global Modal Open/Close helpers
  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
  };

  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('hidden');
    document.body.style.overflow = '';
  };

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.crm-modal:not(.hidden)').forEach((m) => {
        m.classList.add('hidden');
      });
      if (searchDropdown) searchDropdown.classList.add('hidden');
      document.body.style.overflow = '';
    }
  });

  // 6. Auto-dismiss Flash Toast
  const flashToast = document.getElementById('flash-toast');
  if (flashToast) {
    setTimeout(() => {
      flashToast.style.opacity = '0';
      flashToast.style.transform = 'translateY(6px)';
      setTimeout(() => flashToast.remove(), 300);
    }, 4800);
  }
})();
