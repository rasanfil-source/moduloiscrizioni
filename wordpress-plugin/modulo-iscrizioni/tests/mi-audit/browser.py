"""Eseguire dalla radice del plugin con Python e Playwright."""
from pathlib import Path
import re, shutil
from playwright.sync_api import sync_playwright

def template(name):
    return re.sub(r'<\?php.*?\?>', '', Path('templates/'+name+'.php').read_text(),flags=re.S)

def management(page,base):
    page.set_content("""<section class="mi-management mi-management--compact" data-mi-management data-management-url="/gestione" data-endpoint="/ajax" data-event="9" data-order="X">
    <select data-event-select><option value="9">Test</option></select>
    <button data-refresh></button><button data-print></button><p data-management-status></p><div data-management-content></div>"""+template('portal-management-panels')+'</section>')
    page.evaluate("""() => {
      window.calls=[];window.paid=0;
      window.MIDialog={confirm:async()=>true};
      window.fetch=async(_,config)=>{
        const req=Object.fromEntries(config.body);calls.push(req);
        const person={number:1,id:1,status:'ACTIVE',first_name:'Anna',last_name:'Rossi',room:'S1',fields:{},options:[{code:'singola',quantity:1}]};
        const booking={registration_id:3,order_code:'X',status:'CONFIRMED',version:'v'+calls.length,
          participants:[person,{...person,id:2,number:2,first_name:'Lia'}],fields:[],buyer:{},can_change_options:true,
          option_definitions:[{scope:'TICKET',code:'singola',name:'Singola'},{scope:'TICKET',code:'doppia',name:'Doppia'},{scope:'ORDER',code:'taxi',name:'Taxi'}],
          room_types:{singola:{},doppia:{}},accommodations:[{code:'S1',available:0,compatible_types:['singola']},{code:'D2',available:0,compatible_types:['doppia']},{code:'D3',available:1,compatible_types:['doppia']}],
          paid_cents:paid,total_cents:10000,deposit_plan:true,deposit_due:2000,deposit_missing:Math.max(0,2000-paid),
          movements:paid?[{tipo:'INCASSO',importo:paid}]:[],
          individual:{payments_known:true,quotes_known:true,people:[{id:1,total:10000,paid,balance:10000-paid,credit:Math.max(0,paid-10000)}]}};
        const data=req.operation==='detail'?booking:req.operation==='options_preview'?{allocations:{1:500,2:500},before_total:null,delta:1000}:{saved:false,rejected:true,conflict:!!window.conflict,message:'Prova'};
        return Response.json({success:true,data});
      };
    }""")
    page.add_style_tag(path=base+'portal-management.css')
    page.add_script_tag(path=base+'portal-management.js')
    page.evaluate("document.dispatchEvent(new Event('DOMContentLoaded'))")
    page.wait_for_timeout(80)
    assert page.locator('[data-management-url] a[href="/gestione"]').count()==2,page.locator('[data-management-status]').inner_text()
    page.locator('[data-person-services-editor] summary').click()
    room=page.locator('select[name=room]')
    kind=page.locator('select[name=accommodation_type]')
    assert room.input_value()=='S1'
    kind.select_option('')
    assert room.is_disabled() and not room.input_value()
    kind.select_option('doppia')
    assert room.locator('[value=S1]').count()==0 and room.locator('[value=D2]').is_disabled()
    room.select_option('D3')
    page.locator('[data-change-options="1"] button').click()
    page.wait_for_function("calls.length===3")
    assert room.input_value()=='D3'
    page.evaluate('window.conflict=true')
    page.locator('[data-change-options="1"] button').click()
    page.wait_for_function("calls.length===6")
    assert room.input_value()=='D3'
    page.evaluate("paid=12000;document.dispatchEvent(new CustomEvent('mi:payment-committed',{detail:3}))")
    page.wait_for_function("document.querySelector('.mi-booking-totals').textContent.includes('INCASSO')")
    assert 'Credito' in page.locator('.mi-person-economic').inner_text() and room.input_value()=='D3'
    page.locator('[data-change-options="0"] button').click()
    page.wait_for_selector('[data-share]')
    assert page.evaluate("document.activeElement.dataset.share")== '1'
    page.locator('[data-share="1"]').fill('4,99')
    n=page.evaluate('calls.length')
    page.locator('[data-change-options="0"] button').click()
    assert page.evaluate('calls.length')==n
    assert '0,01' in page.locator('output').inner_text()

def balance(page,base):
    page.set_content(template('public-balance'))
    page.add_style_tag(path=base+'public-balance.css')
    page.evaluate("""() => {
      window.MIBalance={endpoint:'/test',methods:[],deadlines:{}};
      window.writes=[];
      window.fetch=async(url,o)=>{
        const r=JSON.parse(o.body);
        const result={success:true,total:10,paid:0,balance:10,people:[{row:1,name:'A',lines:[]}],fingerprint:'abc',versions:{1:'v2'}};
        if(r.action==='salvaTransfer'){writes.push(r.requestId);if(writes.length===1)throw Error('offline');}
        return Response.json(result);
      }
    }""")
    page.add_script_tag(path=base+'public-balance.js')
    page.evaluate("""() => {
      Object.assign(persone[0],{loaded:true,row:1,nome:'A',cognome:'B',model:{token:'t',version:'v',services:[]}});
      emailInput.value='a@example.com';
      setCalcButtons({display:'block',disabled:false});
      confermaEInvia();confermaEInvia();
    }""")
    page.wait_for_selector('#confirmModal.active')
    assert page.evaluate("document.activeElement.closest('#confirmModal')!==null")
    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth")
    page.locator('#confirmOkBtn').click()
    page.wait_for_function("writes.length===1&&!_calcInProgress")
    page.evaluate("confermaEInvia()")
    assert page.evaluate("writes.length===2 && writes[0]===writes[1] && !!lastCalcResult && !_pendingBalanceSave")
    page.evaluate("confermaEInvia()")
    assert page.evaluate("writes.length===2")

with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=None if Path(pw.chromium.executable_path).exists() else shutil.which('chromium'))
    for base in ('assets/','assets/min/'):
        for fn in (management,balance):
            page=browser.new_page(viewport={'width':375,'height':650})
            page.set_default_timeout(2500)
            errors=[]
            page.on('pageerror',lambda err:errors.append(str(err)))
            page.route('**/*',lambda route:route.fulfill(body='<!doctype html>',content_type='text/html'))
            page.goto('https://test.invalid/')
            try:
                fn(page,base)
                assert not errors,errors
                print(base,fn.__name__,'OK')
            finally:
                if errors:print(errors)
                page.close()
    browser.close()
