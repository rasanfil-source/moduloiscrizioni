  const bindPanelIntent = (link, preload) => {
    let timer;
    const cancel = () => clearTimeout(timer);
    const schedule = () => {
      cancel();
      const connection = navigator.connection;
      if (document.hidden || connection?.saveData || /(^|-)2g$/.test(connection?.effectiveType || '')) return;
      timer = setTimeout(() => preload().catch(() => {}), 120);
    };
    link.addEventListener('pointerenter', schedule, { passive: true });
    link.addEventListener('focus', schedule);
    link.addEventListener('pointerleave', cancel, { passive: true });
    link.addEventListener('blur', cancel);
    link.addEventListener('click', cancel);
  };
