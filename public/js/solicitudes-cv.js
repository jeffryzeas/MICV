(() => {
    'use strict';
    const form = document.getElementById('scv-form');
    if (!form) return;
    const move = (selector, target) => document.querySelectorAll(selector).forEach(el => document.getElementById(target).append(el));
    move('#sec-contacto', 'scv-contacto');
    move('#sec-trabajo, #scv-campos > .jz-seccion[data-titulo="Datos laborales"], #sec-perfil', 'scv-perfil');
    move('#bloque-estudios', 'scv-estudios'); move('#bloque-experiencias', 'scv-experiencia');
    move('#bloque-habilidades, #bloque-idiomas', 'scv-habilidades');
    move('#bloque-referencias', 'scv-referencias');
    document.getElementById('scv-referencias').append(document.getElementById('scv-foto'));
    const paises = JSON.parse(document.getElementById('scv-paises').textContent), pais = document.getElementById('fPais'), tipo = document.getElementById('scv-tipo');
    function nacimientoSegunDocumento() {
        const manual = tipo.value !== 'cedula';
        document.getElementById('camposExtra').classList.toggle('hidden', !manual);
        ['fFN', 'fMuni', 'fDepto'].forEach(id => {
            document.getElementById(id).required = manual;
            document.getElementById(id).disabled = !manual;
        });
        const ayuda = document.getElementById('scv-documento-manual');
        ayuda.hidden = !manual;
        ayuda.textContent = tipo.value === 'pasaporte'
            ? 'El pasaporte no completa automáticamente su fecha y lugar de nacimiento. Escríbalos en los campos siguientes.'
            : 'Complete la fecha y el lugar de nacimiento indicados en su documento.';
    }
    function documentos() {
        const anterior = tipo.value || tipo.dataset.actual;
        tipo.replaceChildren(...Object.entries(paises[pais.value] || {}).map(([k,n]) => new Option(n,k,false,k===anterior)));
        window.jzAplicarPais?.(pais.value, true);
        nacimientoSegunDocumento();
    }
    tipo.addEventListener('change', nacimientoSegunDocumento);
    pais.addEventListener('change', documentos); documentos();
    const telefono = form.elements.telefono; if (telefono) telefono.required = true;
    const pasos = [...form.querySelectorAll('[data-scv-step]')], nav = document.getElementById('scv-progress'), previo = document.getElementById('scv-prev'), siguiente = document.getElementById('scv-next'), enviar = document.getElementById('scv-send');
    let paso = 0, maximo = 0, vencido = false;
    const limite = performance.now() + Math.max(0,Number(form.dataset.restante))*1000;
    const botones = pasos.map((seccion,i) => {
        const b = document.createElement('button'); b.type = 'button'; b.className='btn btn-sec shrink-0'; b.textContent = `${i+1}. ${seccion.dataset.scvStep}`;
        b.addEventListener('click', () => { if (i <= paso || validarPaso()) mostrar(i); }); nav.append(b); return b;
    });
    function validarPaso() {
        const invalido = [...pasos[paso].querySelectorAll('input,textarea,select')].find(el => !el.checkValidity());
        if (invalido) { invalido.reportValidity(); invalido.focus(); return false; } return true;
    }
    const resumen = document.getElementById('scv-resumen');
    const nombres = {diseno:'Diseño elegido',paleta:'Colores',idioma:'Idioma',pais:'País del documento',tipo_documento:'Tipo de documento',numero_documento:'Número de documento',primer_nombre:'Primer nombre',segundo_nombre:'Segundo nombre',primer_apellido:'Primer apellido',segundo_apellido:'Segundo apellido',nacionalidad:'Nacionalidad',fecha_nacimiento:'Fecha de nacimiento',pais_nacimiento:'País de nacimiento',sexo:'Sexo',municipio_nacimiento:'Municipio / cantón de nacimiento',departamento_nacimiento:'Departamento / provincia de nacimiento',numero_hijos:'Número de hijos',estado_civil:'Estado civil',telefono:'Celular',telefono_codigo_pais:'Código de país del teléfono',telefono_red:'Compañía telefónica',telefono_whatsapp:'Tiene WhatsApp',telefono_secundario:'Teléfono adicional',telefono_secundario_red:'Compañía del teléfono adicional',correo:'Correo electrónico',direccion:'Dirección',profesion:'Profesión u oficio',perfil_profesional:'Perfil profesional',profesion_en:'Profesión u oficio en inglés',perfil_en:'Perfil en inglés',pais_residencia:'País de residencia',autorizacion_laboral:'Situación / autorización laboral',disponibilidad:'Disponibilidad',cualidades:'Cualidades',inss_nss:'Seguro social',nombre_padre:'Nombre del padre',nombre_madre:'Nombre de la madre',linkedin:'LinkedIn',sitio_web:'Sitio web',github:'GitHub',foto:'Fotografía',nivel:'Nivel',titulo:'Título o curso',institucion:'Institución',anio:'Año',periodo:'Período',detalle:'Detalle',cargo:'Cargo',empresa:'Empresa',descripcion:'Descripción',fecha_inicio:'Fecha de inicio',fecha_fin:'Fecha de finalización',ubicacion:'Ubicación',jornada:'Jornada',duracion:'Duración',tratamiento:'Tratamiento',nombre:'Nombre',habilidades:'Habilidad'};
    function etiqueta(el) {
        if (nombres[el.name]) return nombres[el.name];
        const raiz=el.name.split('[')[0], parte=el.name.match(/\[([a-z_]+)\]$/)?.[1];
        if (parte && nombres[parte]) return nombres[parte];
        if (nombres[raiz]) return nombres[raiz];
        const label=el.labels?.[0] || el.closest('.jz-campo')?.querySelector('label');
        if (label) {const copia=label.cloneNode(true);copia.querySelectorAll('select,input,textarea,svg,button').forEach(n=>n.remove());return copia.textContent.replace(/\s+/g,' ').trim().slice(0,100);}
        return el.name.replace(/\[\d+\]/g,'').replace(/[\[\]_]/g,' ');
    }
    function resumir() {
        resumen.replaceChildren();
        pasos.slice(0,-1).forEach((seccion,i) => {
            const caja = document.createElement('div'), titulo = document.createElement('h4'), editar = document.createElement('button');
            caja.className='border border-gray-200 rounded-lg overflow-hidden';titulo.className='bg-gray-50 border-b border-gray-200 p-3 text-sm font-semibold text-azul-800 flex items-center justify-between gap-3';titulo.textContent = seccion.dataset.scvStep; editar.type='button'; editar.className='text-xs font-normal text-azul-800 underline';editar.textContent='Corregir'; editar.addEventListener('click',()=>mostrar(i)); titulo.append(editar);const lista=document.createElement('dl');caja.append(titulo,lista);
            const vistos = new Set();
            seccion.querySelectorAll('input,select,textarea').forEach(el => {
                if (!el.name || el.disabled || (el.type==='radio' && !el.checked) || !el.value || (vistos.has(el.name) && !el.name.endsWith('[]'))) return;
                if (el.name === 'recaptcha_token' || (el.type==='hidden' && el.name!=='nacionalidad')) return;
                if(el.name.startsWith('idiomas[') && el.name.endsWith('[nivel]') && !form.elements.namedItem(el.name.replace('[nivel]','[idioma]'))?.value.trim())return;
                vistos.add(el.name);
                const fila=document.createElement('div');fila.className='px-4 py-3 border-b last:border-0 border-gray-100';const dt = document.createElement('dt'), dd = document.createElement('dd');dt.className='text-xs text-gray-500';dd.className='mt-1 text-sm text-gray-900 whitespace-pre-line break-words';dt.textContent = etiqueta(el);
                dd.textContent = el.type==='file' ? (el.files[0]?.name || 'Sin foto') : el.tagName==='SELECT' ? el.selectedOptions[0]?.textContent : el.type==='checkbox' ? (el.checked?'Sí':'No') : el.value;
                if (el.name==='diseno') dd.textContent=el.closest('label').querySelector('strong').textContent;
                fila.append(dt,dd);lista.append(fila);
            });
            resumen.append(caja);
        });
    }
    function mostrar(i, foco=true) {
        paso=i; maximo=Math.max(maximo,i);
        pasos.forEach((p,j)=>p.hidden=j!==i);
        botones.forEach((b,j)=>{b.disabled=j>maximo+1;b.setAttribute('aria-current',j===i?'step':'false');b.classList.toggle('btn-pri',j===i);b.classList.toggle('btn-sec',j!==i);});
        previo.hidden=i===0;siguiente.hidden=i===pasos.length-1;enviar.hidden=i!==pasos.length-1;
        nav.scrollLeft=Math.max(0,botones[i].offsetLeft-nav.offsetLeft-16);
        document.getElementById('scv-step-count').textContent=`Paso ${i+1} de ${pasos.length}`;
        if (i===pasos.length-1) resumir();
        if (foco) { pasos[i].querySelector('h3').focus({preventScroll:true}); form.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth',block:'start'}); }
    }
    previo.addEventListener('click',()=>mostrar(Math.max(0,paso-1)));
    siguiente.addEventListener('click',()=>{if(validarPaso())mostrar(Math.min(pasos.length-1,paso+1));});
    form.addEventListener('submit', e=>{
        const invalido=[...form.elements].find(el=>el.willValidate && !el.checkValidity());
        if (vencido || invalido || paso!==pasos.length-1) {
            e.preventDefault(); e.stopImmediatePropagation();
            if (invalido) {const i=pasos.findIndex(s=>s.contains(invalido));if(i>=0)mostrar(i);invalido.reportValidity();}
            else if(!vencido && validarPaso())mostrar(Math.min(pasos.length-1,paso+1));
        }
    },true);
    form.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.tagName==='INPUT'&& !['checkbox','radio','file','button','submit'].includes(e.target.type)){e.preventDefault();}});
    mostrar(0,false);
    if (form.dataset.pasoError==='1') { maximo=pasos.length-1; const errores=JSON.parse(document.getElementById('scv-errors').textContent); const nombre=errores.find(k=>!["seguridad","general"].includes(k)); const campo=nombre ? form.elements.namedItem(nombre.replace(/\.([^.]*)/g,'[$1]')) : null; const destino=campo ? pasos.findIndex(s=>s.contains(campo)) : pasos.length-1; mostrar(Math.max(0,destino),false); document.getElementById('scv-status').textContent='Hay datos que revisar. Su información escrita se conserva; si adjuntó una foto, selecciónela de nuevo.'; }
    function vigencia(){const segundos=Math.max(0,Math.ceil((limite-performance.now())/1000)), horas=Math.floor(segundos/3600), minutos=Math.floor(segundos%3600/60); document.getElementById('scv-remaining').textContent=`Quedan ${horas ? horas+' h ' : ''}${minutos} min`;if(performance.now()>=limite&&!vencido){vencido=true;enviar.disabled=true;siguiente.disabled=true;document.getElementById('scv-status').textContent='El enlace ha vencido. No se puede enviar. Solicite un nuevo enlace al negocio.';}}
    setInterval(vigencia,1000);vigencia();
    const defaults=JSON.parse(document.getElementById('scv-default-palettes').textContent), colores=document.getElementById('scv-paleta'), seleccionado=document.getElementById('scv-selected');
    function seleccion(){form.querySelectorAll('[name=diseno]').forEach(r=>{r.closest('article').classList.toggle('ring-2',r.checked);r.closest('article').classList.toggle('ring-azul-800',r.checked);});const el=form.querySelector('[name=diseno]:checked');seleccionado.textContent='Diseño elegido: '+el.closest('label').querySelector('strong').textContent;}
    form.querySelectorAll('[name=diseno]').forEach(el=>el.addEventListener('change',()=>{if(defaults[el.value])colores.value=defaults[el.value];seleccion();})); seleccion();
    document.getElementById('scv-search').addEventListener('input',e=>{const q=e.target.value.trim().toLocaleLowerCase();form.querySelectorAll('[data-design-title]').forEach(el=>el.hidden=!el.dataset.designTitle.toLocaleLowerCase().includes(q));});
    const dialog=document.getElementById('scv-dialog'), frame=document.getElementById('scv-frame');let abierto='';
    function escala(){const scale=Math.min(1,(dialog.clientWidth-32)/816);frame.style.transform=`scale(${scale})`;frame.parentElement.style.height=`${1056*scale}px`;}
    new ResizeObserver(escala).observe(dialog);
    form.querySelectorAll('[data-ampliar]').forEach(b=>b.addEventListener('click',()=>{abierto=b.dataset.ampliar;document.getElementById('scv-dialog-title').textContent=b.dataset.nombre;const u=new URL(form.dataset.ejemplo.replace('DISENO',abierto),location.origin);u.searchParams.set('paleta',defaults[abierto]||colores.value);frame.src=u.href;dialog.showModal();escala();}));
    document.getElementById('scv-close').addEventListener('click',()=>dialog.close());
    document.getElementById('scv-use').addEventListener('click',()=>{const r=form.querySelector(`[name=diseno][value="${abierto}"]`);r.checked=true;r.dispatchEvent(new Event('change',{bubbles:true}));dialog.close();r.closest('article').scrollIntoView({block:'center'});});
    dialog.addEventListener('close',()=>frame.removeAttribute('src'));
})();
