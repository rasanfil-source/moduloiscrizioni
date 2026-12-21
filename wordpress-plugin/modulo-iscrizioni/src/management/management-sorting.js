  const registrationSortOptions=[['name','Cognome','A–Z'],['created_at','Data iscrizione','Più recenti prima']];
  const registrationSortStorageKey='mi-registration-sort';
  const readRegistrationSort=()=>{try{const value=localStorage.getItem(registrationSortStorageKey);return registrationSortOptions.some(option=>option[0]===value)?value:'created_at';}catch(error){return 'created_at';}};
  const saveRegistrationSort=value=>{try{localStorage.setItem(registrationSortStorageKey,value);}catch(error){/* La scelta resta valida per la sessione corrente. */}};
  function applyAttendanceSort(context,available){
    const enabled=!!available;
    if(context.attendanceAvailable!==enabled&&(enabled||context.attendanceAvailable===true)){
      context.sort=enabled?'name':readRegistrationSort();
      context.direction=context.sort==='created_at'?'desc':'asc';
      context.shown=30;
    }
    context.attendanceAvailable=enabled;
  }
  function initialContext(context) {
    if (context.view !== 'people' || context.filter !== 'all' || context.includeClosed ||
        !['name','created_at'].includes(context.sort) ||
        ['query','state','orderService','requests','deadline','room','service','deposit'].some(key => context[key])) return null;
    const direction = context.sort === 'name' ? 'asc' : 'desc';
    if (context.direction && context.direction !== direction) return null;
    return {view:'people',sort:context.sort,direction};
  }
  function initialPage(page,context) {
    const expected = initialContext(context);
    if (!expected || context.shown !== 30 || !page?.version || !page.fingerprint ||
        page.offset !== 0 || page.limit !== 30 || !Array.isArray(page.rows) ||
        page.rows.length !== Math.min(page.total,30)) return null;
    return JSON.stringify(expected) === JSON.stringify(page.context) ? page : null;
  }
  function registrationSortMenu(root, current, onChange) {
    const menu = panelFragment(root, 'sort-menu').firstElementChild;
    const choice = panelFragment(root, 'sort-choice').firstElementChild.outerHTML;
    menu.querySelector('div').innerHTML = registrationSortOptions.map(([key,label,hint]) =>
      fillPanel(choice, {key,label,hint})
    ).join('');
    menu.sync=key=>{menu.querySelectorAll('[data-order-choice]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.orderChoice===key)));menu.querySelector('summary').title='Ordina: '+(registrationSortOptions.find(option=>option[0]===key)?.[1]||'Personalizzato');};
    menu.sync(current);
    menu.addEventListener('click',e=>{const choice=e.target.closest('[data-order-choice]');if(!choice)return;menu.sync(choice.dataset.orderChoice);menu.open=false;menu.querySelector('summary').focus();onChange(choice.dataset.orderChoice);});
    menu.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();menu.open=false;menu.querySelector('summary').focus();}});
    return menu;
  }
  document.addEventListener('click',e=>document.querySelectorAll('[data-order-menu][open]').forEach(menu=>{if(!menu.contains(e.target))menu.open=false;}));
  // Minimal OOXML workbook, packaged locally as a standard uncompressed ZIP.
