function onGlobalEnterShortcut(e) {
  if (e.key !== 'Enter' || e.defaultPrevented) return;
  if (e.target.closest('button, a, input, select, textarea, [contenteditable], [role="button"]')) return;
  if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
  if (_activeModal) return;
  if (!persone.some(p => p.loaded)) return;

  const activeCalcBtn = calcButtons.find(btn => {
    if (!btn || btn.disabled) return false;
    if (btn.offsetParent === null) return false;
    return getComputedStyle(btn).display !== 'none';
  });

  if (!activeCalcBtn) return;
  e.preventDefault();
  activeCalcBtn.click();
}
