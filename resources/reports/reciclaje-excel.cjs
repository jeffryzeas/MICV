#!/usr/bin/env node
'use strict';
// Excel de reciclaje: portada con la marca, hojas con tabla filtrable, totales con fórmula y listo para imprimir.
const ExcelJS=require('exceljs');
(async()=>{
 let entrada='';for await(const p of process.stdin)entrada+=p;
 const d=JSON.parse(entrada);const salida=process.argv[2];
 const azul=(d.color||'0B3C74').replace('#',''),oro=(d.color2||'C9971F').replace('#',''),gris='66758A',tinta='1F2A37';
 const wb=new ExcelJS.Workbook();wb.creator=d.negocio;wb.company=d.negocio;wb.title=d.titulo;wb.created=new Date();wb.calcProperties.fullCalcOnLoad=true;
 const letra=n=>{let s='';while(n>0){const m=(n-1)%26;s=String.fromCharCode(65+m)+s;n=Math.floor((n-1)/26);}return s;};
 const formato={fecha:'dd/mm/yyyy',entero:'#,##0',decimal:'#,##0.00',peso:'#,##0.00 "kg"',si:'@',texto:'@'};
 for(const [i,h] of d.hojas.entries()){
  const cols=h.columnas,n=cols.length,ini=6;
  const s=wb.addWorksheet(h.nombre.slice(0,31),{views:[{state:'frozen',ySplit:ini-1,showGridLines:false}],properties:{defaultRowHeight:20,tabColor:{argb:'FF'+(i===0?oro:azul)}},
   pageSetup:{paperSize:1,orientation:n>7?'landscape':'portrait',fitToPage:true,fitToWidth:1,fitToHeight:0,printTitlesRow:`${ini-1}:${ini-1}`,margins:{left:.4,right:.4,top:.5,bottom:.6,header:.2,footer:.3}}});
  s.columns=cols.map(c=>({width:c.ancho||16}));
  // Encabezado con la marca
  for(let r=1;r<=3;r++)s.mergeCells(r,1,r,n);
  const a1=s.getCell('A1');a1.value=d.negocio;a1.font={name:'Calibri',size:18,bold:true,color:{argb:'FFFFFFFF'}};a1.alignment={vertical:'middle',indent:1};
  for(let c=1;c<=n;c++){s.getRow(1).getCell(c).fill={type:'pattern',pattern:'solid',fgColor:{argb:'FF'+azul}};s.getRow(2).getCell(c).border={bottom:{style:'medium',color:{argb:'FF'+oro}}};}
  s.getRow(1).height=32;
  const a2=s.getCell('A2');a2.value=d.titulo+' · '+h.nombre;a2.font={name:'Calibri',size:13,bold:true,color:{argb:'FF'+azul}};a2.alignment={vertical:'middle',indent:1};s.getRow(2).height=24;
  const a3=s.getCell('A3');a3.value=(d.periodo?'Período: '+d.periodo+'   ·   ':'')+(h.nota||'')+'   ·   Generado: '+d.generado;a3.font={name:'Calibri',size:9.5,italic:true,color:{argb:'FF'+gris}};a3.alignment={vertical:'middle',wrapText:true,indent:1};s.getRow(3).height=28;
  const filas=h.filas||[];
  if(filas.length){
   s.addTable({name:'T'+(i+1)+h.nombre.replace(/[^A-Za-z]/g,'').slice(0,20),ref:`A${ini-1}`,headerRow:true,totalsRow:!!h.totales,style:{theme:'TableStyleMedium2',showRowStripes:true},
    columns:cols.map((c,k)=>({name:c.nombre,filterButton:true,...(h.totales?(k===0?{totalsRowLabel:'TOTAL'}:(c.total?{totalsRowFunction:'sum'}:{})):{})})),
    rows:filas.map(f=>f.map((v,k)=>v===null||v===''?null:(cols[k].tipo==='fecha'&&typeof v==='string'?new Date(v+'T00:00:00Z'):v)))});
  }else{
   s.getRow(ini-1).values=cols.map(c=>c.nombre);s.mergeCells(ini,1,ini,n);const v=s.getCell(`A${ini}`);v.value='Sin registros para este período.';v.font={italic:true,color:{argb:'FF'+gris}};
  }
  const cab=s.getRow(ini-1);cab.height=36;for(let k=1;k<=n;k++){const c=cab.getCell(k);c.font={name:'Calibri',bold:true,color:{argb:'FFFFFFFF'}};c.fill={type:'pattern',pattern:'solid',fgColor:{argb:'FF'+azul}};c.alignment={vertical:'middle',horizontal:'center',wrapText:true};}
  // Formato solo en las celdas de datos (el encabezado conserva su estilo)
  const ultima=ini+filas.length-1+(h.totales&&filas.length?1:0);
  for(let r=ini;r<=ultima;r++){const row=s.getRow(r);const total=h.totales&&r===ultima;
   cols.forEach((c,k)=>{const cell=row.getCell(k+1);cell.numFmt=formato[c.tipo]||'@';
    cell.alignment={vertical:'middle',wrapText:!!c.ajustar,horizontal:['entero','decimal','peso'].includes(c.tipo)?'right':(c.centrar?'center':'left')};
    cell.font=total?{name:'Calibri',size:11,bold:true,color:{argb:'FF'+azul}}:{name:'Calibri',size:10.5,color:{argb:'FF'+tinta}};
    if(total)cell.border={top:{style:'double',color:{argb:'FF'+azul}}};});}
  // Resaltes: columnas «Sí»
  if(h.resaltar)for(let r=ini;r<ini+filas.length;r++)for(const k of h.resaltar){const c=s.getRow(r).getCell(k+1);if(c.value==='Sí')c.font={bold:true,color:{argb:'FF15803D'}};}
  s.headerFooter.oddFooter=`&L&8${h.nombre}&C&8${d.negocio}&R&8Página &P de &N`;
 }
 await wb.xlsx.writeFile(salida);
})().catch(e=>{process.stderr.write(String(e&&e.message||e));process.exitCode=1;});
