<?php
declare(strict_types=1);
$flash = get_flash();
?>
    </main>
  </div>
</div>

<?php if ($flash):
  $borderCls = match ($flash['type']) {
      'success' => 'border-emerald-200/90 dark:border-emerald-500/30',
      'error' => 'border-rose-200/90 dark:border-rose-500/30',
      default => 'border-indigo-200/90 dark:border-indigo-500/30',
  };
  $iconWrapCls = match ($flash['type']) {
      'success' => 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
      'error' => 'bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400',
      default => 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400',
  };
  $iconName = match ($flash['type']) {
      'success' => 'check-circle-2',
      'error' => 'alert-circle',
      default => 'info',
  };
?>
<div id="flash-toast" class="fixed bottom-5 right-5 z-[100] max-w-sm w-[calc(100vw-2.5rem)] rounded-2xl border <?= $borderCls ?> bg-white/95 dark:bg-[#141720]/95 backdrop-blur-xl p-3.5 shadow-2xl shadow-slate-900/10 dark:shadow-black/60 transition-all duration-300 flex items-start gap-3">
  <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl <?= $iconWrapCls ?>">
    <i data-lucide="<?= $iconName ?>" class="h-4 w-4"></i>
  </div>
  <div class="flex-1 min-w-0 pt-0.5">
    <p class="text-[13px] font-bold text-slate-900 dark:text-zinc-100 leading-snug"><?= e($flash['title']) ?></p>
    <?php if (!empty($flash['description'])): ?>
      <p class="text-xs text-slate-500 dark:text-zinc-400 mt-0.5 leading-relaxed"><?= e($flash['description']) ?></p>
    <?php endif; ?>
  </div>
  <button type="button" onclick="this.parentElement.remove()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 dark:hover:bg-white/[0.06] hover:text-slate-600 dark:hover:text-zinc-200 transition-colors cursor-pointer">
    <i data-lucide="x" class="h-3.5 w-3.5"></i>
  </button>
</div>
<?php endif; ?>

<script src="assets/js/app.js?v=2"></script>
<script>
  if (window.lucide) {
    lucide.createIcons();
  }
</script>
</body>
</html>
