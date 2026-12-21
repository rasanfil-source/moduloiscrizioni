  function reportColumnsWithTimestamps(columns,enabled){
    if(!enabled)return columns;
    const tail=columns.filter(([key])=>key==='code'||key==='order_code');
    const data=columns.filter(([key])=>!['code','order_code','registration_time','cancellation_time'].includes(key));
    return [...data,['registration_time','Iscrizione (data e ora)'],['cancellation_time','Cancellazione (data e ora)'],...tail];
  }
  // Il testo viene impostato esplicitamente: i numeri conservano gli zeri iniziali e il foglio non interpreta il valore come formula.
  function compactReportPeople(people) {
    return people.filter(person=>![person.status,person.booking_status].some(status=>['WAITLISTED','WAITLIST_OFFERED'].includes(status)));
  }
  function compactReportLabels(people) {
    const clean=value=>String(value??'').normalize('NFC').trim().replace(/\s+/gu,' ');
    const entries=compactReportPeople(people).map(person=>({last:clean(person.last_name),first:clean(person.first_name),full:clean(person.name)}));
    const counts=new Map();
    for(const entry of entries){entry.key=entry.last.toLocaleLowerCase('it');counts.set(entry.key,(counts.get(entry.key)||0)+1);}
    const collator = new Intl.Collator('it', {sensitivity:'base'});
    entries.sort((a,b) => collator.compare(a.last,b.last) || collator.compare(a.first,b.first));
    return entries.map(entry=>entry.last?(counts.get(entry.key)>1?[entry.last,entry.first].filter(Boolean).join(' '):entry.last):entry.full||entry.first);
  }
  function compactReportGrid(labels,columns) {
    const height=Math.ceil(labels.length/columns);
    return Array.from({length:height},(_,row)=>Array.from({length:columns},(_,column)=>labels[column*height+row]||''));
  }
  function compactReportRows(people,columns=5) {
    return compactReportGrid(compactReportLabels(people),columns);
  }
  function compactReportLayout(people,title,measure) {
    // Dimensioni in punti: A4 orizzontale, margini 10 mm e un margine di sicurezza verticale.
    const pageWidth=277*72/25.4,pageHeight=190*72/25.4-8;
    const labels=compactReportLabels(people);
    const lines=(text,width,size,bold=false)=>{
      let rest=String(text),count=1;
      while(measure(rest,size,bold)>width&&rest.length>1){
        let low=1,high=rest.length;
        while(low<high){const mid=Math.ceil((low+high)/2);if(measure(rest.slice(0,mid),size,bold)<=width)low=mid;else high=mid-1;}
        const space=rest.lastIndexOf(' ',low),cut=space>0?space:low;
        rest=rest.slice(cut).trimStart();count++;
      }
      return count;
    };
    const titleHeight=lines(title,pageWidth-8,16,true)*19+8;
    let best;
    for(let fontSize=11;fontSize>=6; fontSize-=.5){
      for(let columns=5;columns<=6;columns++){
        const padding=fontSize*.1,columnWidth=pageWidth/columns;
        const rows=compactReportGrid(labels,columns);
        const rowHeights=rows.map(row=>Math.max(...row.map(text=>lines(text,columnWidth-8,fontSize)))*fontSize*1.12+padding*2+1);
        // Oltre 200 persone continua su più fogli, senza ridurre il carattere per l'intero evento.
        const height=titleHeight+rowHeights.slice(0,Math.ceil(Math.min(200,people.length)/columns)).reduce((sum,value)=>sum+value,0);
        const layout={rows,columns,fontSize,padding,columnWidth,rowHeights,titleHeight,pageWidth,pageHeight,onePage:people.length<=200,digitWidth:measure('0',fontSize)};
        if(!best||height<best.height)best={...layout,height};
        if(height<=pageHeight)return layout;
      }
    }
    // Nomi eccezionalmente lunghi: conserva tutto il testo, adattando ulteriormente la scala.
    const scale=(pageHeight-titleHeight)/(best.height-titleHeight);
    return {...best,fontSize:best.fontSize*scale,padding:best.padding*scale,rowHeights:best.rowHeights.map(height=>height*scale),digitWidth:measure('0',best.fontSize*scale)};
  }
  function createCompactReport(people,title) {
    const canvas=document.createElement('canvas'),context=canvas.getContext('2d');
    return compactReportLayout(people,title,(text,size,bold)=>{if(!context)return String(text).length*size*.6;context.font=(bold?'bold ':'')+size+'px Arial';return context.measureText(text).width;});
  }
  function reportWorkbook(rows,{compact=false,layout=null}={}) {
    if(!rows.length||rows.length>1048576||rows.reduce((n,r)=>Math.max(n,r.length),0)>16384)throw new Error('Il rapporto supera i limiti Excel.');
    const xml=v=>String(v??'').replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g,'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&apos;'}[c]));
    const column=n=>{let s='';for(n++;n;n=Math.floor((n-1)/26))s=String.fromCharCode(65+(n-1)%26)+s;return s;};
    const width=rows[0].length,end=column(width-1)+rows.length;
    const sheet='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'+(compact?'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>':'')+'<dimension ref="A1:'+end+'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'+(compact?'<sheetFormatPr defaultRowHeight="32"/>':'')+'<cols>'+rows[0].map((_,i)=>'<col min="'+(i+1)+'" max="'+(i+1)+'" width="'+(compact&&layout?Math.max(1,(layout.columnWidth-3.75)/layout.digitWidth).toFixed(3):24)+'" customWidth="1"/>').join('')+'</cols><sheetData>'+rows.map((row,r)=>'<row r="'+(r+1)+'"'+(compact?' ht="'+(r===0?(layout?.titleHeight||45):(layout?.rowHeights[r-1]||32))+'" customHeight="1"':'')+'>'+row.map((v,c)=>{const ref=column(c)+(r+1),style=compact?(r===0?1:(r-1+c)%2===0?2:3):r===0?1:0;if(typeof v==='number'&&Number.isFinite(v))return '<c r="'+ref+'" s="'+style+'"><v>'+v+'</v></c>';if(String(v??'').length>32767)throw new Error('Un dato supera i 32767 caratteri consentiti da Excel.');return '<c r="'+ref+'" s="'+style+'" t="inlineStr"><is><t xml:space="preserve">'+xml(v)+'</t></is></c>';}).join('')+'</row>').join('')+'</sheetData>'+(compact?'<mergeCells count="1"><mergeCell ref="A1:'+column(width-1)+'1"/></mergeCells><printOptions horizontalCentered="1"/><pageMargins left="0.3937" right="0.3937" top="0.3937" bottom="0.3937" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="'+(layout?.onePage?1:0)+'"/>':'<autoFilter ref="A1:'+end+'"/>')+'</worksheet>';
    const files={
      '[Content_Types].xml':'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
      '_rels/.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
      'xl/workbook.xml':'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Rapporto partecipanti" sheetId="1" r:id="rId1"/></sheets>'+(compact?'<definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">&apos;Rapporto partecipanti&apos;!$1:$1</definedName></definedNames>':'')+'</workbook>',
      'xl/_rels/workbook.xml.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
      'xl/styles.xml':'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE8F1FC"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
      'xl/worksheets/sheet1.xml':sheet
    };
    if(compact){
      files['xl/styles.xml']='<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="'+(layout?.fontSize||11)+'"/><name val="Arial"/></font><font><b/><sz val="16"/><name val="Arial"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border/><border><left style="thin"><color rgb="FFB8BEC6"/></left><right style="thin"><color rgb="FFB8BEC6"/></right><top style="thin"><color rgb="FFD9D9D9"/></top><bottom style="thin"><color rgb="FFD9D9D9"/></bottom></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'+[1,2,3].map(style=>'<xf numFmtId="0" fontId="'+(style===1?1:0)+'" fillId="'+(style===3?3:2)+'" borderId="'+(style===1?0:1)+'" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>').join('')+'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
    const encoder=new TextEncoder(),parts=[],directory=[];let offset=0;
    const header=(size,signature)=>{const bytes=new Uint8Array(size);new DataView(bytes.buffer).setUint32(0,signature,true);return bytes;};
    for(const [name,content] of Object.entries(files)){
      const filename=encoder.encode(name),data=encoder.encode('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+content);let crc=0xffffffff;
      for(const byte of data){crc^=byte;for(let bit=0;bit<8;bit++)crc=(crc>>>1)^((crc&1)?0xedb88320:0);}crc=(crc^0xffffffff)>>>0;
      const local=header(30,0x04034b50),l=new DataView(local.buffer);l.setUint16(4,20,true);l.setUint16(12,33,true);l.setUint32(14,crc,true);l.setUint32(18,data.length,true);l.setUint32(22,data.length,true);l.setUint16(26,filename.length,true);
      const central=header(46,0x02014b50),d=new DataView(central.buffer);d.setUint16(4,20,true);d.setUint16(6,20,true);d.setUint16(14,33,true);d.setUint32(16,crc,true);d.setUint32(20,data.length,true);d.setUint32(24,data.length,true);d.setUint16(28,filename.length,true);d.setUint32(42,offset,true);
      parts.push(local,filename,data);directory.push(central,filename);offset+=local.length+filename.length+data.length;
    }
    const endRecord=header(22,0x06054b50),e=new DataView(endRecord.buffer);e.setUint16(8,6,true);e.setUint16(10,6,true);e.setUint32(12,directory.reduce((n,b)=>n+b.length,0),true);e.setUint32(16,offset,true);
    return new Blob([...parts,...directory,endRecord],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
  }
