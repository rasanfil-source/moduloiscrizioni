  // Sposta la navigazione esistente e i relativi collegamenti autorizzati, senza duplicare le azioni.
  document.querySelectorAll('.mi-portal').forEach((portal, index) => {
    const header=portal.querySelector('.mi-portal-header'), nav=portal.querySelector('.mi-portal-switcher[aria-label="Segreteria eventi"]');
    if(!header||!nav)return;
    if(!portal.dataset.miPortalScope)portal.dataset.miPortalScope='reserved';
    if(portal.dataset.miPortalScope!=='reserved')return;
    const mobile=window.matchMedia('(max-width:760px)'), logout=header.querySelector('.mi-portal-logout');
    const logoutAnchor=document.createComment('portal logout position');
    if(logout)logout.before(logoutAnchor);
    const current=nav.querySelector('.is-active,[aria-current="page"]');
    const section=current?.textContent.trim();
    const toggle=document.createElement('button');toggle.type='button';toggle.className='mi-portal-menu-toggle';
    const menuLabel=document.createElement('span');menuLabel.className='mi-portal-menu-label';
    menuLabel.textContent=section?'Menu · '+section:'Menu';
    toggle.append('☰',menuLabel);
    toggle.setAttribute('aria-label',section?'Menu · '+section:'Menu');
    const actions=header.querySelector('.mi-portal-header__actions')||header;
    nav.id=nav.id||'mi-portal-navigation-'+index;toggle.setAttribute('aria-controls',nav.id);toggle.setAttribute('aria-expanded','false');actions.append(toggle);
    portal.classList.add('mi-portal--responsive-nav');
    const layout=()=>{
      const hadFocus=nav.contains(document.activeElement)||document.activeElement===toggle;
      nav.classList.remove('is-open');toggle.setAttribute('aria-expanded','false');
      if(logout){if(mobile.matches)nav.append(logout);else logoutAnchor.after(logout);}
      if(hadFocus){if(mobile.matches)toggle.focus();else nav.querySelector('.is-active,a')?.focus();}
    };
    toggle.onclick=()=>{const open=nav.classList.toggle('is-open');toggle.setAttribute('aria-expanded',String(open));};
    nav.addEventListener('keydown',event=>{if(event.key==='Escape'&&mobile.matches){nav.classList.remove('is-open');toggle.setAttribute('aria-expanded','false');toggle.focus();}});
    if(mobile.addEventListener)mobile.addEventListener('change',layout);else mobile.addListener(layout);
    layout();
  });
