  async function managementResponse(url,options) {
    let response, json;
    try {
      response=await fetch(url,options);
      json=await response.json();
    } catch(error) {
      if(error.name==='AbortError') throw new Error('Il server tarda a rispondere.');
      if(error.name==='SyntaxError') throw new Error('Il server ha restituito una risposta non leggibile.');
      throw new Error('Connessione interrotta. Verifica la connessione.');
    }
    globalThis.miPortalSession?.(response,json);
    if(!response.ok || !json?.success) throw Object.assign(new Error(json?.data?.message || 'Operazione non riuscita.'), {conflict:json?.data?.conflict===true});
    return json;
  }
