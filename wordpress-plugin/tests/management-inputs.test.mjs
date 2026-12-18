import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const js=readFileSync(new URL('../modulo-iscrizioni/assets/portal-management.js',import.meta.url),'utf8');

test('Rettifica e servizi comuni leggono centesimi interi e distinguono zero da input non valido',()=>{
 const parser=vm.runInNewContext(js.slice(js.indexOf('function managementCents('),js.indexOf('const money = n'))+';managementCents');
 for(const [text,expected] of [['1.200,50',120050],['1200.5',120050],['1.200',120000],['0',0],['0,01',1],['1.000.000,00',100000000],[' 19,90 ',1990]])assert.equal(parser(text),expected);
 for(const text of ['',' ','1,200','12,3,4','1.20,00','12abc','-4','1e3','1.000.000,01','NaN'])assert.equal(parser(text),null,text);
 assert.match(js,/readAmount\(f\.elements\.namedItem\('total'\)\);if\(cents===null\)return/);
 assert.match(js,/readAmount\(el\);\s*if\(cents===null\)return/);
});

test('Scambi di singole, spostamenti e capienza delle camere con occupanti filtrati',()=>{
 const admitted=[{id:1,room:'S1'},{id:2,room:'S2'},{id:3,room:'D1'},{id:4,room:'D1'},{id:5,room:''}];
 const field=(id,type,value)=>({dataset:{roomPerson:String(id),roomType:type},value,setCustomValidity(s){this.error=s;}});
 const fields=[field(1,'single','2'),field(2,'single','2'),field(3,'double','1'),field(5,'double','1')];
 const validate=vm.runInNewContext(js.slice(js.indexOf('const roomValue=el=>'),js.indexOf('const assignedType=p=>'))+js.slice(js.indexOf('const validateRooms=()=>'),js.indexOf('const updateAssignmentStatus='))+'validateRooms',{
  stocked:false,admitted,rooms:[{code:'D1',capacity:2,occupied:2},{code:'S3',capacity:1,occupied:1}],form:{querySelectorAll:()=>fields},types:{single:{prefix:'S',capacity:1},double:{prefix:'D',capacity:2}}
 });
 validate();
 assert.ok(fields.every(f=>f.error));
 fields[1].value='1';
 fields[2].value='';
 validate();
 assert.ok(fields.every(f=>!f.error));
 fields[2].value='1';
 validate();
 assert.ok(fields[3].error,'Non ignorare la persona esclusa dal filtro');
 fields[0].value='3';
 validate();
 assert.ok(fields[0].error,'Rispettare anche le occupazioni presenti solo in inventario');
});
