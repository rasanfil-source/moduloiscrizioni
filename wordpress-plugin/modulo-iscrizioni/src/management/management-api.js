    const attendanceRetries=new Map();
    async function request(operation,data={}) {
      const attendanceKey=operation==='attendance_bulk'?event+'|'+data.data:null;
      if(attendanceKey){
        if(!attendanceRetries.has(attendanceKey))attendanceRetries.set(attendanceKey,requestId());
        data={...data,request_id:attendanceRetries.get(attendanceKey)};
      }
      const abort=new AbortController(),timeout=setTimeout(()=>abort.abort(),operation==='open_sheet'?240000:90000);
      try{const json=await managementResponse(root.dataset.endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',signal:abort.signal,body:new URLSearchParams({action:'mi_portal_management',nonce:root.dataset.nonce,event_id:event,order_code:order,operation,...data})});

      if(attendanceKey){
        const savedIds=new Set(JSON.parse(data.data).map(person=>Number(person.id)));
        for(const key of attendanceRetries.keys()){
          const separator=key.indexOf('|');
          if(key.slice(0,separator)===String(event)&&JSON.parse(key.slice(separator+1)).some(person=>savedIds.has(Number(person.id))))attendanceRetries.delete(key);
        }
      }
      const sheetLink=root.querySelector('[data-open-sheet]');
      if(sheetLink&&Object.hasOwn(json.data||{},'sheet_url')){const url=json.data?.sheet_url||'';let valid=false;try{const link=new URL(url,location.href);valid=!!url&&link.origin===location.origin&&link.searchParams.has('mi_open_sheet');}catch(error){}sheetLink.hidden=!valid;if(!sheetLink.hidden)sheetLink.href=url;else sheetLink.removeAttribute('href');}
      if(['participant','room_save','room_delete','change_options','change_accommodation','identity_link','adjust_due','attendance','attendance_bulk','request_review','cancel','cancel_registration','travel_move','travel_crew_action','travel_mode','travel_link_replace','sheet_save','room_swap','room_assign','event_room_save','event_room_delete'].includes(operation)&&json.data?.saved!==false)document.dispatchEvent(new Event('mi:operational-saved'));
      return json.data;}finally{clearTimeout(timeout);}
    }
