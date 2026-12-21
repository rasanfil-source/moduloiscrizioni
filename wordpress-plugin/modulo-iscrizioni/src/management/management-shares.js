    content.addEventListener('input', event => {
      const field = event.target.closest('input[name^="option:"]');
      const form = field?.closest('form[data-change-options="0"]');
      if (!form?.dataset.sharesReady) return;
      delete form.dataset.sharesReady;
      form.querySelector('button[type=submit]').textContent='Verifica e salva servizi';
      form.querySelector('[data-common-shares]')?.remove();
    });
    function checkShares(form){
      const editor=form.querySelector('[data-common-shares]');
      const fields=[...editor.querySelectorAll('[data-share]')];
      const values=fields.map(input=>managementCents(input.value));
      const remaining=Number(editor.dataset.total)-values.reduce((sum,n)=>sum+n,0);
      const invalid=values.includes(null);
      editor.querySelector('output').textContent=invalid?'Controlla gli importi.':
        (remaining<0?'In eccesso: ':'Da ripartire: ')+money(Math.abs(remaining));
      return !invalid && remaining===0;
    }
    content.addEventListener('input',e=>{
      if(e.target.matches('[data-share]'))checkShares(e.target.form);
    });
    function readAmount(field) {
      const cents=managementCents(field.value);
      if(cents===null){
        field.setAttribute('aria-invalid','true');
        field.addEventListener('input',()=>field.removeAttribute('aria-invalid'),{once:true});
        say('Inserisci un importo da 0 a 1.000.000 € con al massimo due decimali, per esempio 1.200,50.', 'error');
        field.focus();
      }
      return cents;
    }
