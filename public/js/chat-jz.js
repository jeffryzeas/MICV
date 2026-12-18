/* SMS JZ — Chat de Mi CV con la misma experiencia de WhatsApp Web (con los colores del sistema).
   Todo el contenido de los mensajes se pinta con textContent / nodos DOM: nunca innerHTML con datos. */
(() => {
    "use strict";
    const app = document.getElementById("jz-chat");
    if (!app) return;
    const $ = (id) => document.getElementById("jzc-" + id);
    const boot = JSON.parse($("boot").textContent);
    const base = app.dataset.base;
    const plantilla = $("icons").content;
    const NS = "http://www.w3.org/2000/svg";

    // ───────────────────────── utilidades
    function ic(nombre, cl) {
        const s = plantilla.querySelector(`[data-icon="${nombre}"] svg`);
        const n = s ? s.cloneNode(true) : document.createElementNS(NS, "svg");
        n.classList.add("ic");
        if (cl) n.classList.add(...cl.split(" "));
        return n;
    }
    function svg(vb, d, cl) {
        const s = document.createElementNS(NS, "svg");
        s.setAttribute("viewBox", vb);
        s.setAttribute("aria-hidden", "true");
        s.setAttribute("class", "ic " + (cl || ""));
        for (const p of [].concat(d)) {
            const path = document.createElementNS(NS, "path");
            path.setAttribute("d", p);
            path.setAttribute("fill", "currentColor");
            s.append(path);
        }
        return s;
    }
    const TICK = "M10.9.7 4.6 8.1 1.8 5.4.6 6.6l4.1 4 7.4-8.6z";
    const TICK2 = ["M15.1.7 8.8 8.1l-.9-.9-1.2 1.2 2.2 2.2 7.4-8.6z", "M10.9.7 4.6 8.1 1.8 5.4.6 6.6l4.1 4 7.4-8.6z"];
    const tickIcon = (estado) => {
        if (estado === "pendiente") return ic("clock", "wa-tick pend");
        if (estado === "error") return ic("circle-alert", "wa-tick err");
        const s = estado === "enviado" ? svg("0 0 16 11", TICK, "wa-tick") : svg("0 0 17 11", TICK2, "wa-tick" + (estado === "leido" ? " leido" : ""));
        s.setAttribute("aria-label", { enviado: "Enviado", entregado: "Entregado", leido: "Leído" }[estado] || "");
        s.setAttribute("role", "img");
        return s;
    };
    function vezIcon(abierto) {
        const s = document.createElementNS(NS, "svg");
        s.setAttribute("viewBox", "0 0 24 24");
        s.setAttribute("class", "ic wa-vez" + (abierto ? " abierto" : ""));
        s.setAttribute("aria-hidden", "true");
        s.innerHTML = '<circle cx="12" cy="12" r="9.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-dasharray="' + (abierto ? "3 2.4" : "48 12") + '"/><path fill="currentColor" d="M12.9 7.2v9.6h-1.8V9.4l-1.9.7V8.5l3.5-1.3z"/>';
        return s;
    }
    const el = (tag, cl, texto) => {
        const e = document.createElement(tag);
        if (cl) e.className = cl;
        if (texto !== undefined && texto !== null) e.textContent = texto;
        return e;
    };
    const boton = (cl, contenido, accion, etiqueta) => {
        const b = el("button", cl);
        b.type = "button";
        for (const c of [].concat(contenido)) b.append(typeof c === "string" ? document.createTextNode(c) : c);
        if (etiqueta) {
            b.setAttribute("aria-label", etiqueta);
            b.title = etiqueta;
        }
        if (accion) b.onclick = accion;
        return b;
    };
    const uuid = () =>
        crypto.randomUUID
            ? crypto.randomUUID()
            : "10000000-1000-4000-8000-100000000000".replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));
    const guardado = (k, d) => {
        try {
            const v = localStorage.getItem(k);
            return v === null ? d : JSON.parse(v);
        } catch {
            return d;
        }
    };
    const guardar = (k, v) => {
        try {
            localStorage.setItem(k, JSON.stringify(v));
        } catch {
            /* sin almacenamiento */
        }
    };
    const fmtHora = new Intl.DateTimeFormat("es-CR", { hour: "numeric", minute: "2-digit" });
    const fmtDia = new Intl.DateTimeFormat("es-CR", { weekday: "long" });
    const fmtFecha = new Intl.DateTimeFormat("es-CR", { day: "numeric", month: "numeric", year: "numeric" });
    const fmtFechaLarga = new Intl.DateTimeFormat("es-CR", { day: "numeric", month: "long", year: "numeric" });
    const hora = (iso) => fmtHora.format(new Date(iso)).replace(/\s/g, " ").replace("p. m.", "p. m.");
    const mismoDia = (a, b) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
    function diaDe(d) {
        const hoy = new Date(), ayer = new Date();
        ayer.setDate(hoy.getDate() - 1);
        if (mismoDia(d, hoy)) return "Hoy";
        if (mismoDia(d, ayer)) return "Ayer";
        if (hoy - d < 6 * 864e5) return fmtDia.format(d).replace(/^./, (c) => c.toUpperCase());
        return fmtFechaLarga.format(d);
    }
    function fechaLista(iso) {
        if (!iso) return "";
        const d = new Date(iso), hoy = new Date(), ayer = new Date();
        ayer.setDate(hoy.getDate() - 1);
        if (mismoDia(d, hoy)) return hora(iso);
        if (mismoDia(d, ayer)) return "Ayer";
        if (hoy - d < 6 * 864e5) return fmtDia.format(d);
        return fmtFecha.format(d);
    }
    function vistoTexto(iso) {
        if (!iso) return "";
        const d = new Date(iso), dia = diaDe(d);
        return "últ. vez " + (dia === "Hoy" ? "hoy" : dia === "Ayer" ? "ayer" : dia.length > 12 ? "el " + fmtFecha.format(d) : "el " + dia.toLowerCase()) + " a la(s) " + hora(iso);
    }
    const duracion = (s) => {
        s = Math.max(0, Math.round(s || 0));
        const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
        return (h ? h + ":" + String(m).padStart(2, "0") : m) + ":" + String(x).padStart(2, "0");
    };
    function peso(b) {
        if (b == null) return "";
        const u = ["B", "KB", "MB", "GB"];
        let i = 0;
        while (b >= 1024 && i < u.length - 1) {
            b /= 1024;
            i++;
        }
        return (i === 0 ? b : b.toFixed(b < 10 ? 1 : 0)).toString().replace(".", ",") + " " + u[i];
    }
    const extDe = (n) => ((n || "").match(/\.([a-z0-9]{1,6})$/i) || [, ""])[1].toUpperCase();

    // Texto con formato de WhatsApp: *negrita* _cursiva_ ~tachado~ ```monoespaciado``` y enlaces. Todo con nodos de texto.
    const RE = /(```[\s\S]+?```)|(\*[^*\n]+\*)|(_[^_\n]+_)|(~[^~\n]+~)|(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])|(www\.[^\s<]+[^\s<.,;:!?)\]'"])/g;
    function textoRico(t, destino) {
        let i = 0, m;
        const re = new RegExp(RE.source, "g"); // propia en cada llamada: la recursión no debe reiniciar la búsqueda de afuera
        while ((m = re.exec(t))) {
            const antes = t[m.index - 1];
            if (!m[5] && !m[6] && m.index > 0 && /[\w]/.test(antes)) continue;
            if (m.index > i) destino.append(document.createTextNode(t.slice(i, m.index)));
            const s = m[0];
            if (m[1]) destino.append(el("code", "wa-mono", s.slice(3, -3)));
            else if (m[2]) textoRico(s.slice(1, -1), destino.appendChild(el("strong")));
            else if (m[3]) textoRico(s.slice(1, -1), destino.appendChild(el("em")));
            else if (m[4]) textoRico(s.slice(1, -1), destino.appendChild(el("s")));
            else {
                const a = el("a", "wa-link", s);
                a.href = (m[6] ? "https://" : "") + s;
                a.target = "_blank";
                a.rel = "noopener noreferrer nofollow";
                destino.append(a);
            }
            i = m.index + s.length;
        }
        if (i < t.length) destino.append(document.createTextNode(t.slice(i)));
    }
    const soloEmojis = (t) => {
        const s = (t || "").trim();
        if (!s || s.length > 24) return 0;
        if (!/^(\p{Extended_Pictographic}|\p{Emoji_Component}|‍|️|\s)+$/u.test(s)) return 0;
        const n = [...new Intl.Segmenter("es", { granularity: "grapheme" }).segment(s)].filter((x) => x.segment.trim()).length;
        return n <= 3 ? n : 0;
    };

    // ───────────────────────── estado
    let me = boot.me,
        actual = 0,
        otro = null,
        temporal = 0,
        ultimo = 0,
        primero = 0,
        hayMas = false,
        version = 0,
        chats = [],
        soloNoLeidos = false,
        respondiendo = null,
        editando = null,
        leidoEnviado = 0,
        nuevosAbajo = 0,
        divisorNoLeidos = 0,
        escribiendoEn = 0,
        cargando = false;
    const msgs = new Map(); // id → { m, el, firma }
    const pendientes = new Map(); // clave → { el, ... }

    // ───────────────────────── red
    let esperaHasta = 0;
    async function api(ruta, metodo = "GET", cuerpo, externa) {
        const h = { Accept: "application/json", "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content, "X-Requested-With": "XMLHttpRequest" };
        if (cuerpo && !(cuerpo instanceof FormData)) {
            h["Content-Type"] = "application/json";
            cuerpo = JSON.stringify(cuerpo);
        }
        const r = await fetch(externa ? ruta : base + ruta, { method: metodo, headers: h, body: cuerpo, cache: "no-store", credentials: "same-origin" });
        let j = {};
        try {
            j = await r.json();
        } catch {
            if (r.status !== 429 && r.status !== 413) throw Object.assign(Error("La sesión terminó o no hay conexión. Recargue la página."), { status: r.status });
        }
        if (r.status === 419 && j.token) document.querySelector("meta[name=csrf-token]").content = j.token;
        if (r.status === 429) {
            const s = Math.max(1, Number(r.headers.get("Retry-After")) || 20);
            esperaHasta = Date.now() + s * 1000;
            throw Object.assign(Error("Demasiadas acciones seguidas. Espere " + s + " s."), { status: 429 });
        }
        if (r.status === 413) throw Object.assign(Error("El servidor rechazó el tamaño (413)."), { status: 413 });
        if (!r.ok) throw Object.assign(Error(Object.values(j.errors || {}).flat().join(" ") || j.message || "No se pudo completar la acción."), { status: r.status, datos: j });
        return j;
    }
    let toastT;
    function toast(t, error) {
        const n = $("toast");
        n.textContent = t;
        n.classList.toggle("error", !!error);
        n.hidden = false;
        clearTimeout(toastT);
        toastT = setTimeout(() => (n.hidden = true), error ? 6000 : 3200);
    }

    // ───────────────────────── altura en el celular (teclado)
    function ajustar() {
        const v = window.visualViewport;
        document.documentElement.style.setProperty("--app-h", Math.round(v ? v.height : innerHeight) + "px");
    }
    window.visualViewport?.addEventListener("resize", ajustar);
    addEventListener("resize", ajustar);
    ajustar();

    // ───────────────────────── avatares
    function avatar(p, cl = "") {
        const a = el("span", "wa-av " + cl);
        if (p?.foto) {
            const i = new Image();
            i.src = p.foto;
            i.alt = "";
            i.decoding = "async";
            i.onerror = () => {
                i.remove();
                letras(a, p);
            };
            a.append(i);
        } else letras(a, p);
        return a;
    }
    function letras(a, p) {
        if (p?.plataforma || !p?.nombre) {
            a.classList.add("wa-av-vacio");
            a.append(ic("user-round"));
            return;
        }
        a.classList.add("wa-av-letra");
        a.textContent = p.nombre.trim().split(/\s+/).slice(0, 2).map((s) => s[0]).join("").toUpperCase();
    }
    const verificado = (p) => {
        if (!p?.verificado) return null;
        const v = ic("badge-check", "wa-verif");
        v.setAttribute("role", "img");
        v.setAttribute("aria-label", p.verificacion_tipo || "Verificado");
        v.removeAttribute("aria-hidden");
        return v;
    };
    function pintarMe() {
        $("me").replaceChildren(avatar(me, "sm"));
    }
    pintarMe();

    // ───────────────────────── menús desplegables
    function alternar(menu, boton) {
        const abrir = menu.hidden;
        cerrarMenus();
        menu.hidden = !abrir;
        boton?.setAttribute("aria-expanded", String(abrir));
    }
    function cerrarMenus() {
        for (const m of app.querySelectorAll(".wa-menu, .wa-attach")) m.hidden = true;
        $("emojis").hidden = true;
        cerrarContexto();
    }
    document.addEventListener("click", (e) => {
        if (!e.target.closest(".wa-menu-wrap, .wa-ctx, .wa-reac-bar, #jzc-emojis, #jzc-emoji-btn")) cerrarMenus();
    });
    document.addEventListener("keydown", (e) => {
        if (e.key !== "Escape") return;
        if (document.querySelector(".wa-visor, .wa-modal")) return;
        if (!$("preview").hidden) return cerrarPreview();
        if (respondiendo || editando) return quitarBarra();
        cerrarMenus();
    });
    $("menu-btn").onclick = () => alternar($("menu"), $("menu-btn"));
    $("conv-menu-btn").onclick = () => alternar($("conv-menu"), $("conv-menu-btn"));
    $("attach").onclick = () => actual && alternar($("attach-menu"), $("attach"));

    // ───────────────────────── tema
    function pintarTema() {
        const oscuro = document.documentElement.dataset.theme === "dark";
        $("tema").textContent = oscuro ? "Tema claro" : "Tema oscuro";
        $("rail-tema").replaceChildren(ic(oscuro ? "sun" : "moon"));
    }
    function cambiarTema() {
        const oscuro = document.documentElement.dataset.theme !== "dark";
        document.documentElement.dataset.theme = oscuro ? "dark" : "light";
        guardar("jz-tema", oscuro ? "oscuro" : "claro");
        localStorage.setItem("jz-tema", oscuro ? "oscuro" : "claro");
        pintarTema();
        cerrarMenus();
    }
    $("tema").onclick = cambiarTema;
    $("rail-tema").onclick = cambiarTema;
    pintarTema();

    // ───────────────────────── lista de chats
    const ICONO_TIPO = { voz: "mic", foto: "camera", video: "video", audio: "headphones", documento: "file-text", driver: "hard-drive", eliminado: "ban" };
    function filaChat(c, nuevo = false) {
        const p = c.perfil || c;
        const b = el("button", "wa-item" + (!nuevo && actual === c.id ? " activo" : "") + (c.nuevos ? " sin-leer" : ""));
        b.type = "button";
        b.setAttribute("role", "listitem");
        const av = avatar(p, "md");
        if (c.temporal) {
            const t = el("span", "wa-av-timer");
            t.append(ic("timer"));
            av.append(t);
        }
        b.append(av);
        const cuerpo = el("span", "wa-item-cuerpo"),
            arriba = el("span", "wa-item-arriba"),
            nombre = el("span", "wa-item-nombre");
        nombre.append(el("span", "wa-trunc", p.nombre || c.nombre));
        const v = verificado(p);
        if (v) nombre.append(v);
        arriba.append(nombre);
        if (!nuevo && c.fecha) arriba.append(el("span", "wa-item-hora", fechaLista(c.fecha)));
        const abajo = el("span", "wa-item-abajo"),
            prev = el("span", "wa-item-prev");
        if (nuevo) prev.textContent = p.info || p.rol || "";
        else if (c.estado) {
            prev.classList.add("wa-escribiendo");
            prev.textContent = c.estado === "grabando" ? "grabando audio…" : "escribiendo…";
        } else {
            if (c.ultimo_mio && c.ultimo_estado) prev.append(tickIcon(c.ultimo_estado));
            const t = c.ultimo_tipo;
            if (t === "una_vez") prev.append(vezIcon(false));
            else if (ICONO_TIPO[t]) prev.append(ic(ICONO_TIPO[t], t === "eliminado" ? "wa-ban" : ""));
            else if (t === "evento") prev.append(ic("timer"));
            prev.append(el("span", "wa-trunc" + (t === "eliminado" ? " wa-cursiva" : ""), c.ultimo || (nuevo ? "" : "")));
        }
        abajo.append(prev);
        if (c.nuevos) abajo.append(el("span", "wa-badge", c.nuevos > 99 ? "99+" : c.nuevos));
        cuerpo.append(arriba, abajo);
        b.append(cuerpo);
        b.onclick = async () => {
            try {
                let id = c.id;
                if (nuevo) id = (await api("/abrir", "POST", { user_id: p.id })).id;
                cerrarDrawer();
                $("buscar").value = "";
                $("buscar-x").hidden = true;
                $("resultados").hidden = true;
                $("lista").hidden = false;
                const existente = chats.find((x) => x.id === id);
                await abrir(existente || { ...c, id, perfil: p, nuevos: 0 });
            } catch (e) {
                toast(e.message, true);
            }
        };
        return b;
    }
    function pintarLista() {
        const q = $("buscar").value.trim().toLocaleLowerCase();
        const filas = chats.filter((c) => (!soloNoLeidos || c.nuevos) && (!q || c.nombre.toLocaleLowerCase().includes(q)));
        $("lista").replaceChildren(...filas.map((c) => filaChat(c)));
        if (!filas.length) {
            const v = el("div", "wa-vacio");
            v.append(ic("messages-square"), el("p", "", soloNoLeidos ? "No hay chats sin leer." : q ? "Ningún chat coincide." : "Todavía no tiene chats. Pulse el ícono de nuevo chat para empezar."));
            $("lista").append(v);
        }
    }
    async function lista() {
        const j = await api("/lista");
        chats = j.chats;
        const t = j.total || 0;
        $("rail-total").hidden = !t;
        $("rail-total").textContent = t > 99 ? "99+" : t;
        document.title = (t ? "(" + t + ") " : "") + "SMS JZ";
        pintarLista();
        if (otro) {
            const c = chats.find((x) => x.id === actual);
            if (c) {
                otro = c.perfil;
                temporal = c.temporal;
                pintarCabecera();
            }
        }
    }
    $("todos").onclick = () => filtrarNoLeidos(false);
    $("no-leidos").onclick = () => filtrarNoLeidos(true);
    $("rail-chats").onclick = () => {
        cerrarDrawer();
        app.dataset.view = "list";
    };
    function filtrarNoLeidos(v) {
        soloNoLeidos = v;
        for (const [id, on] of [["todos", !v], ["no-leidos", v]]) {
            $(id).classList.toggle("activo", on);
            $(id).setAttribute("aria-selected", String(on));
        }
        pintarLista();
    }
    async function contactos(q, caja) {
        const j = await api("/contactos?q=" + encodeURIComponent(q));
        caja.replaceChildren(...j.map((c) => filaChat(c, true)));
        if (!j.length) caja.append(el("p", "wa-vacio-txt", "No se encontraron contactos."));
    }
    let tBuscar;
    $("buscar").oninput = () => {
        clearTimeout(tBuscar);
        const q = $("buscar").value.trim();
        $("buscar-x").hidden = !q;
        pintarLista();
        if (!q) {
            $("resultados").hidden = true;
            $("lista").hidden = false;
            return;
        }
        tBuscar = setTimeout(async () => {
            try {
                const caja = $("resultados");
                caja.replaceChildren();
                const propios = chats.filter((c) => c.nombre.toLocaleLowerCase().includes(q.toLocaleLowerCase()));
                if (propios.length) {
                    caja.append(el("h3", "wa-seccion", "Chats"), ...propios.map((c) => filaChat(c)));
                }
                const otros = el("div");
                caja.append(el("h3", "wa-seccion", "Contactos"), otros);
                caja.hidden = false;
                $("lista").hidden = true;
                await contactos(q, otros);
            } catch (e) {
                toast(e.message, true);
            }
        }, 250);
    };
    $("buscar-x").onclick = () => {
        $("buscar").value = "";
        $("buscar").oninput();
        $("buscar").focus();
    };

    // ───────────────────────── paneles deslizables de la izquierda (nuevo chat, perfil)
    function drawer(titulo) {
        const box = $("sheet");
        box.replaceChildren();
        const head = el("header", "wa-drawer-head");
        head.append(boton("wa-ib", ic("arrow-left"), cerrarDrawer, "Volver"), el("h2", "", titulo));
        const cuerpo = el("div", "wa-drawer-cuerpo");
        box.append(head, cuerpo);
        box.hidden = false;
        requestAnimationFrame(() => box.classList.add("abierto"));
        return cuerpo;
    }
    function cerrarDrawer() {
        const box = $("sheet");
        box.classList.remove("abierto");
        box.hidden = true;
        box.replaceChildren();
    }
    $("nuevo").onclick = () => {
        const c = drawer("Nuevo chat");
        const s = el("label", "wa-search-box");
        const inp = el("input");
        inp.type = "search";
        inp.placeholder = "Buscar un nombre";
        inp.setAttribute("aria-label", "Buscar un nombre");
        s.append(ic("search"), inp);
        const wrap = el("div", "wa-search");
        wrap.append(s);
        const caja = el("div", "wa-list");
        c.append(wrap, el("h3", "wa-seccion", "Contactos disponibles"), caja);
        let t;
        inp.oninput = () => {
            clearTimeout(t);
            t = setTimeout(() => contactos(inp.value, caja).catch((e) => toast(e.message, true)), 200);
        };
        contactos("", caja).catch((e) => toast(e.message, true));
        inp.focus();
    };
    function perfilPropio() {
        cerrarMenus();
        const c = drawer("Perfil");
        const hero = el("div", "wa-perfil-hero"),
            marco = el("div", "wa-perfil-foto");
        const foto = boton("wa-perfil-ver", avatar(me, "xxl"), () => me.foto && visorSimple(me.foto, me.nombre), "Ver foto");
        const cam = el("label", "wa-perfil-cam");
        cam.title = "Cambiar foto";
        const file = el("input");
        file.type = "file";
        file.accept = "image/jpeg,image/png,image/webp";
        file.hidden = true;
        cam.append(ic("camera"), el("span", "", "Cambiar foto"), file);
        marco.append(foto, cam);
        hero.append(marco);
        c.append(hero);
        const form = el("form", "wa-perfil-form");
        const campo = (etq, input, ayuda) => {
            const l = el("label", "wa-campo");
            l.append(el("small", "", etq), input);
            if (ayuda) l.append(el("span", "wa-ayuda", ayuda));
            return l;
        };
        const nombre = el("input");
        nombre.value = me.nombre;
        nombre.maxLength = 150;
        nombre.disabled = me.cliente || me.plataforma;
        const info = el("textarea");
        info.rows = 2;
        info.maxLength = 200;
        info.value = me.info || "";
        form.append(
            campo("Su nombre", nombre, me.cliente ? "Su nombre se toma de su CV. Cámbielo en Mis datos." : me.plataforma ? "Es el nombre del negocio." : "Este nombre lo verán sus contactos."),
            campo("Info.", info),
        );
        const user = el("p", "wa-ayuda", "Usuario: " + me.usuario + " · " + me.rol);
        const guardarB = el("button", "wa-btn primario", "Guardar");
        guardarB.type = "submit";
        const out = el("p", "wa-ayuda");
        form.append(user, guardarB, out);
        c.append(form);
        const links = el("div", "wa-perfil-links");
        const a = el("a", "", "Seguridad y contraseña");
        a.href = boot.perfil;
        a.prepend(ic("shield-check"));
        links.append(a);
        if (me.cliente) {
            const d = el("a", "", "Mis datos del CV");
            d.href = boot.datos;
            d.prepend(ic("user-round"));
            links.append(d);
        }
        c.append(links);
        async function actualizar(d) {
            guardarB.disabled = true;
            out.textContent = "Guardando…";
            try {
                me = await api("/perfil", "POST", d);
                pintarMe();
                toast("Perfil actualizado");
                perfilPropio();
            } catch (e) {
                out.textContent = e.message;
                out.classList.add("error");
            } finally {
                guardarB.disabled = false;
            }
        }
        form.onsubmit = (e) => {
            e.preventDefault();
            const d = new FormData();
            d.append("info", info.value);
            if (!me.cliente && !me.plataforma) d.append("nombre", nombre.value);
            actualizar(d);
        };
        file.onchange = () => {
            const f = file.files[0];
            if (!f) return;
            const d = new FormData();
            d.append("foto", f);
            actualizar(d);
        };
        if (me.foto)
            hero.append(
                boton("wa-link-btn", "Quitar foto", () => {
                    const d = new FormData();
                    d.append("quitar_foto", "1");
                    actualizar(d);
                }),
            );
    }
    $("me").onclick = perfilPropio;
    $("menu-perfil").onclick = perfilPropio;

    // ───────────────────────── conversación
    function pintarCabecera() {
        if (!otro) return;
        const n = $("nombre");
        n.replaceChildren(el("span", "wa-trunc", otro.nombre));
        const v = verificado(otro);
        if (v) n.append(v);
        const av = avatar(otro, "sm");
        if (temporal) {
            const t = el("span", "wa-av-timer");
            t.append(ic("timer"));
            av.append(t);
        }
        $("avatar").replaceChildren(av);
        pintarSub();
    }
    let estadoOtro = null, enLinea = false, visto = null;
    function pintarSub() {
        const s = $("sub");
        s.classList.toggle("wa-escribiendo", !!estadoOtro);
        s.textContent = estadoOtro === "grabando" ? "grabando audio…" : estadoOtro === "escribiendo" ? "escribiendo…" : enLinea ? "en línea" : visto ? vistoTexto(visto) : "toca aquí para ver la info. del contacto";
    }
    async function abrir(c) {
        if (grabacion) return toast("Termine o elimine la nota de voz antes de cambiar de chat.", true);
        version++;
        actual = c.id;
        otro = c.perfil;
        temporal = c.temporal || 0;
        ultimo = primero = 0;
        leidoEnviado = 0;
        nuevosAbajo = 0;
        divisorNoLeidos = c.nuevos || 0;
        estadoOtro = c.estado || null;
        enLinea = !!otro.online;
        visto = null;
        msgs.clear();
        pendientes.clear();
        $("items").replaceChildren();
        quitarBarra();
        cerrarPreview();
        $("texto").value = "";
        crecer();
        $("empty").hidden = true;
        $("conv").hidden = false;
        $("info-panel").hidden = true;
        app.classList.remove("con-info");
        app.dataset.view = "chat";
        $("texto").disabled = false;
        botonesEnvio();
        pintarCabecera();
        pintarLista();
        await cargar(true);
        if (!matchMedia("(pointer:coarse)").matches) $("texto").focus();
        lista().catch(() => {});
    }
    function cerrarChat() {
        version++;
        actual = 0;
        otro = null;
        msgs.clear();
        $("conv").hidden = true;
        $("empty").hidden = false;
        $("info-panel").hidden = true;
        app.classList.remove("con-info");
        app.dataset.view = "list";
        cerrarMenus();
        pintarLista();
    }
    $("volver").onclick = cerrarChat;
    $("m-cerrar").onclick = cerrarChat;

    // ───────────────────────── cargar y sincronizar mensajes
    const historial = $("historial");
    const cercaDelFinal = () => historial.scrollHeight - historial.scrollTop - historial.clientHeight < 120;
    const alFinal = (suave) => historial.scrollTo({ top: historial.scrollHeight, behavior: suave ? "smooth" : "auto" });

    async function cargar(inicial = false, anteriores = false) {
        if (!actual || (cargando && !inicial)) return;
        cargando = true;
        const v = version, cid = actual;
        try {
            const q = anteriores ? "?antes=" + primero : !inicial && ultimo ? "?despues=" + ultimo : "";
            const j = await api("/" + cid + "/historial" + q);
            if (v !== version) return;
            estadoOtro = j.estado;
            enLinea = j.en_linea;
            visto = j.visto;
            if (temporal !== j.temporal) {
                temporal = j.temporal;
                pintarCabecera();
            } else pintarSub();
            const abajo = cercaDelFinal();
            const altoAntes = historial.scrollHeight, arribaAntes = historial.scrollTop;
            let entrantes = 0;
            for (const m of j.mensajes) {
                if (!msgs.has(m.id) && !m.mio && !inicial && !anteriores) entrantes++;
                poner(m);
            }
            if (anteriores || inicial) {
                hayMas = !!j.mas;
                $("anteriores").hidden = !hayMas;
            }
            if (j.mensajes.length) {
                const ids = j.mensajes.map((m) => m.id);
                ultimo = Math.max(ultimo, ...ids);
                primero = primero ? Math.min(primero, ...ids) : Math.min(...ids);
            }
            ordenar();
            if (inicial) {
                const div = $("items").querySelector(".wa-no-leidos");
                if (div) div.scrollIntoView({ block: "start" });
                else alFinal();
            } else if (anteriores) historial.scrollTop = arribaAntes + (historial.scrollHeight - altoAntes);
            else if (entrantes) {
                if (abajo) alFinal(true);
                else {
                    nuevosAbajo += entrantes;
                    pintarBajar();
                }
            } else if (abajo && j.mensajes.length) alFinal(true);
            if (!inicial && !anteriores) await sincronizar(v);
            marcarLeido();
        } finally {
            if (v === version) cargando = false;
            else cargando = false;
        }
    }
    async function sincronizar(v) {
        const ids = [...msgs.keys()].sort((a, b) => b - a).slice(0, 200);
        if (!ids.length) return;
        const j = await api("/" + actual + "/sincronizar", "POST", { ids });
        if (v !== version) return;
        for (const m of j.mensajes) poner(m);
        for (const id of j.quitar || []) quitar(id);
        if ((j.quitar || []).length) ordenar();
    }
    function quitar(id) {
        const x = msgs.get(id);
        if (!x) return;
        x.el.remove();
        msgs.delete(id);
    }
    function marcarLeido() {
        if (!actual || document.hidden || !ultimo || ultimo <= leidoEnviado) return;
        if (!cercaDelFinal() && nuevosAbajo) return;
        leidoEnviado = ultimo;
        api("/" + actual + "/leer", "POST", { hasta: ultimo }).catch(() => (leidoEnviado = 0));
    }
    historial.addEventListener("scroll", () => {
        if (cercaDelFinal()) {
            nuevosAbajo = 0;
            marcarLeido();
        }
        pintarBajar();
        fechaFlotante();
        if (historial.scrollTop < 80 && hayMas && !cargando) cargar(false, true).catch(() => {});
    });
    $("anteriores").onclick = () => cargar(false, true).catch((e) => toast(e.message, true));
    function pintarBajar() {
        const lejos = !cercaDelFinal();
        $("scroll").hidden = !lejos;
        $("scroll-n").hidden = !nuevosAbajo;
        $("scroll-n").textContent = nuevosAbajo;
    }
    $("scroll").onclick = () => {
        nuevosAbajo = 0;
        alFinal(true);
    };
    let tFecha;
    function fechaFlotante() {
        const f = $("fecha-flotante");
        const top = historial.getBoundingClientRect().top + 8;
        let dia = null;
        for (const d of $("items").querySelectorAll(".wa-dia")) {
            if (d.getBoundingClientRect().top <= top + 4) dia = d.textContent;
            else break;
        }
        if (!dia || historial.scrollTop < 40) return (f.hidden = true);
        f.textContent = dia;
        f.hidden = false;
        clearTimeout(tFecha);
        tFecha = setTimeout(() => (f.hidden = true), 1400);
    }

    // Inserta o actualiza un mensaje sin recrear lo que no cambió (así no se corta un audio que suena).
    function poner(m) {
        if (m.oculto) return quitar(m.id);
        const firma = JSON.stringify({ ...m, estado: 0, leido: 0, reacciones: 0, escuchado: m.mio ? m.escuchado : 0, hora: 0, expira: 0 });
        const x = msgs.get(m.id);
        if (x && x.firma === firma) {
            x.m = m;
            parchar(x);
            return;
        }
        const nodo = dibujar(m);
        if (x) {
            const voz = x.el.querySelector(".wa-voz");
            const vozNueva = nodo.querySelector(".wa-voz");
            if (voz && vozNueva && x.m.archivo === m.archivo) vozNueva.replaceWith(voz); // conserva el reproductor
            x.el.replaceWith(nodo);
        } else $("items").append(nodo);
        msgs.set(m.id, { m, el: nodo, firma });
        parchar(msgs.get(m.id));
    }
    function parchar(x) {
        const { m, el: n } = x;
        const t = n.querySelector(".wa-meta .wa-tick");
        if (m.mio && t && !m.eliminado) t.replaceWith(tickIcon(m.estado));
        const r = n.querySelector(".wa-reacciones");
        const nueva = reacciones(m);
        if (r) r.replaceWith(nueva);
        else n.querySelector(".wa-burbuja")?.after(nueva);
        n.classList.toggle("con-reac", !!m.reacciones.length);
    }
    // Ordena por id, agrupa como WhatsApp (cola solo en el primero) y pone las fechas y el aviso de no leídos.
    function ordenar() {
        const caja = $("items");
        const lista_ = [...msgs.values()].sort((a, b) => a.m.id - b.m.id);
        caja.querySelectorAll(".wa-dia, .wa-no-leidos").forEach((d) => d.remove());
        let antes = null, primeroNoLeido = null;
        const noLeidos = divisorNoLeidos ? lista_.filter((x) => !x.m.mio && x.m.tipo !== "evento").slice(-divisorNoLeidos)[0]?.m.id : null;
        const frag = document.createDocumentFragment();
        for (const x of lista_) {
            const d = new Date(x.m.hora);
            if (!antes || !mismoDia(new Date(antes.m.hora), d)) frag.append(el("div", "wa-dia", diaDe(d)));
            if (noLeidos && x.m.id === noLeidos && !primeroNoLeido) {
                primeroNoLeido = el("div", "wa-no-leidos", divisorNoLeidos === 1 ? "1 mensaje no leído" : divisorNoLeidos + " mensajes no leídos");
                frag.append(primeroNoLeido);
            }
            const cola = !antes || antes.m.mio !== x.m.mio || antes.m.tipo === "evento" || x.m.tipo === "evento" || !mismoDia(new Date(antes.m.hora), d) || (primeroNoLeido && x.m.id === noLeidos);
            x.el.classList.toggle("cola", cola);
            x.el.classList.toggle("sigue", !cola);
            frag.append(x.el);
            antes = x;
        }
        for (const p of pendientes.values()) frag.append(p.el);
        caja.replaceChildren(frag);
    }

    // ───────────────────────── dibujar un mensaje
    function meta(m, sobre) {
        const s = el("span", "wa-meta" + (sobre ? " sobre" : ""));
        if (m.expira) s.append(ic("timer", "wa-meta-ic"));
        if (m.editado && !m.eliminado) s.append(el("span", "wa-editado", "Editado"));
        s.append(el("time", "", hora(m.hora)));
        if (m.mio && !m.eliminado && m.tipo !== "evento") s.append(tickIcon(m.estado));
        s.querySelector("time").dateTime = m.hora;
        s.querySelector("time").title = fmtFechaLarga.format(new Date(m.hora)) + " " + hora(m.hora);
        return s;
    }
    function reacciones(m) {
        const r = el("div", "wa-reacciones");
        if (!m.reacciones?.length) {
            r.hidden = true;
            return r;
        }
        const total = m.reacciones.reduce((a, x) => a + x.n, 0);
        const b = boton("wa-reac-pill", m.reacciones.slice(0, 3).map((x) => el("span", "", x.emoji)), () => detalleReacciones(m), "Reacciones");
        if (total > 1) b.append(el("small", "", String(total)));
        r.append(b);
        return r;
    }
    function detalleReacciones(m) {
        const mia = m.reacciones.find((x) => x.mia);
        const c = modal("Reacciones");
        for (const x of m.reacciones) {
            const f = el("div", "wa-reac-fila");
            f.append(el("span", "wa-reac-emoji", x.emoji), el("span", "", x.mia ? (x.n > 1 ? "Usted y " + otro.nombre : "Usted") : otro.nombre));
            if (x.mia) f.append(boton("wa-link-btn", "Quitar", () => reaccionar(m, null).then(cerrarModal)));
            c.append(f);
        }
        if (!mia) c.append(el("p", "wa-ayuda", "Toque y mantenga presionado (o pase el cursor) sobre un mensaje para reaccionar."));
    }
    function cita(r, propia) {
        const q = el("div", "wa-cita" + (r.mio ? " mia" : ""));
        const t = el("div", "wa-cita-txt");
        t.append(el("strong", "", r.nombre));
        const l = el("span", "wa-cita-linea");
        if (r.tipo === "una_vez") l.append(vezIcon(false));
        else if (ICONO_TIPO[r.tipo]) l.append(ic(ICONO_TIPO[r.tipo]));
        l.append(el("span", "wa-trunc", r.texto || ""));
        t.append(l);
        q.append(t);
        if (r.mini) {
            const i = new Image();
            i.src = r.mini;
            i.alt = "";
            i.className = "wa-cita-mini";
            q.append(i);
        }
        if (!propia && r.id) {
            q.tabIndex = 0;
            q.onclick = (e) => {
                e.stopPropagation();
                irA(r.id);
            };
        }
        return q;
    }
    async function irA(id) {
        let x = msgs.get(id);
        let intentos = 0;
        while (!x && hayMas && intentos++ < 15) {
            await cargar(false, true);
            x = msgs.get(id);
        }
        if (!x) return toast("Ese mensaje ya no está disponible.");
        x.el.scrollIntoView({ block: "center", behavior: "smooth" });
        x.el.classList.remove("destello");
        void x.el.offsetWidth;
        x.el.classList.add("destello");
    }

    function dibujar(m) {
        const art = el("article", "wa-msg " + (m.mio ? "out" : "in"));
        art.dataset.id = m.id;
        if (m.tipo === "evento") {
            art.className = "wa-msg evento";
            const chip = el("div", "wa-evento");
            chip.append(ic("timer"), el("span", "", m.texto));
            art.append(chip);
            return art;
        }
        const b = el("div", "wa-burbuja");
        art.append(b);
        if (m.sistema) b.append(el("div", "wa-aviso-sistema", "Aviso de Sistema JZ"));
        if (m.eliminado) {
            art.classList.add("eliminado");
            const t = el("div", "wa-texto wa-cursiva");
            t.append(ic("ban", "wa-ban"), document.createTextNode(m.mio ? "Eliminaste este mensaje." : "Se eliminó este mensaje."));
            b.append(t, meta(m));
            interacciones(art, m);
            return art;
        }
        if (m.reenviado) {
            const f = el("div", "wa-reenviado");
            f.append(ic("forward"), document.createTextNode("Reenviado"));
            b.append(f);
        }
        if (m.respuesta) b.append(cita(m.respuesta));
        const tipo = m.una_vez ? "una_vez" : m.tipo;
        if (tipo === "una_vez") cuerpoUnaVez(m, b, art);
        else if (tipo === "foto" || tipo === "video") cuerpoMedio(m, b, art);
        else if (tipo === "voz" || tipo === "audio") cuerpoAudio(m, b, art);
        else if (tipo === "documento") cuerpoDoc(m, b, art);
        else if (tipo === "driver") cuerpoDriver(m, b, art);
        else {
            const grande = soloEmojis(m.texto);
            if (grande) {
                art.classList.add("emoji-grande", "e" + grande);
                b.append(el("div", "wa-emoji-grande", m.texto.trim()), meta(m));
            } else {
                const t = el("div", "wa-texto");
                textoRico(m.texto || "", t);
                t.append(espacio(m));
                b.append(t, meta(m));
            }
        }
        interacciones(art, m);
        return art;
    }
    // Reserva el lugar de la hora (y «Editado», temporizador y palomitas) al final del texto, como WhatsApp.
    function espacio(m) {
        const e = el("span", "wa-espacio");
        e.style.width = 54 + (m.mio ? 20 : 0) + (m.editado ? 48 : 0) + (m.expira ? 16 : 0) + "px";
        return e;
    }
    function leyenda(m, b) {
        if (!m.texto) return false;
        const t = el("div", "wa-texto");
        textoRico(m.texto, t);
        t.append(espacio(m));
        b.append(t, meta(m));
        return true;
    }
    function dimensiones(m) {
        const w = m.meta?.ancho || 4, h = m.meta?.alto || 3;
        const ancho = Math.min(330, w >= h ? 330 : 260);
        const alto = Math.max(110, Math.min(420, Math.round((ancho * h) / w)));
        return [ancho, alto];
    }
    function cuerpoMedio(m, b, art) {
        art.classList.add("medio");
        const [w, h] = dimensiones(m);
        const caja = boton("wa-media", [], () => abrirGaleria(m.id), m.tipo === "video" ? "Ver video" : "Ver foto");
        caja.style.width = w + "px";
        caja.style.aspectRatio = w + " / " + h;
        if (m.miniatura) {
            const i = new Image();
            i.src = m.miniatura;
            i.alt = m.tipo === "video" ? "Video" : "Foto";
            i.decoding = "async";
            caja.append(i);
        } else caja.append(ic(m.tipo === "video" ? "video" : "image", "wa-media-ph"));
        if (m.tipo === "video") {
            if (m.meta?.procesando) {
                const p = el("span", "wa-media-centro procesando");
                p.append(ic("loader-circle", "girar"));
                caja.append(p, el("span", "wa-media-nota", "Preparando video…"));
            } else {
                const p = el("span", "wa-media-centro");
                p.append(ic("play"));
                caja.append(p);
            }
            const d = el("span", "wa-media-dur");
            d.append(ic("video"), document.createTextNode(duracion(m.meta?.duracion)));
            caja.append(d);
        }
        b.append(caja);
        if (!leyenda(m, b)) {
            caja.append(meta(m, true));
            art.classList.add("sin-leyenda");
        }
    }
    function cuerpoUnaVez(m, b) {
        const abierto = m.abierto || (!m.mio && !m.puede_abrir);
        const f = el("div", "wa-unavez" + (abierto ? " abierto" : ""));
        f.append(vezIcon(abierto));
        const etq = m.tipo === "video" ? "Video" : "Foto";
        f.append(el("span", "", abierto ? "Abierto" : etq));
        if (!m.mio && m.puede_abrir) {
            f.tabIndex = 0;
            f.setAttribute("role", "button");
            f.setAttribute("aria-label", "Abrir " + etq.toLowerCase() + " de ver una vez");
            f.onclick = () => verUnaVez(m);
            f.onkeydown = (e) => e.key === "Enter" && verUnaVez(m);
        } else if (m.mio && !abierto) f.title = "Por privacidad, no puede volver a abrir lo que envió para ver una vez.";
        b.append(f, meta(m));
    }

    // Nota de voz / audio con onda, velocidad y avance (como WhatsApp).
    const reproductores = new Set();
    function ondasDe(m) {
        const o = m.meta?.ondas;
        if (o && o.length >= 8) {
            const out = [];
            for (let i = 0; i < 40; i++) out.push(o[Math.floor((i * o.length) / 40)]);
            const max = Math.max(10, ...out);
            return out.map((v) => Math.max(8, Math.round((v / max) * 100)));
        }
        let s = m.id * 9301 + 49297;
        return Array.from({ length: 40 }, () => ((s = (s * 9301 + 49297) % 233280), 15 + Math.round((s / 233280) * 70)));
    }
    function cuerpoAudio(m, b, art) {
        art.classList.add("con-audio");
        const voz = m.tipo === "voz";
        const r = el("div", "wa-voz" + (voz ? "" : " archivo-audio"));
        const lado = el("span", "wa-voz-av");
        if (voz) {
            lado.append(avatar(m.mio ? me : otro, "sm"));
            const mic = el("span", "wa-voz-mic" + (m.escuchado ? " escuchado" : m.mio ? "" : " nuevo"));
            mic.append(ic("mic"));
            lado.append(mic);
        } else {
            lado.classList.add("audio");
            lado.append(ic("headphones"));
        }
        const play = boton("wa-voz-play", ic("play"), null, "Reproducir");
        const centro = el("div", "wa-voz-centro");
        const onda = el("div", "wa-onda");
        onda.setAttribute("role", "slider");
        onda.setAttribute("aria-label", "Avance");
        onda.tabIndex = 0;
        for (const h of ondasDe(m)) {
            const barra = el("i");
            barra.style.height = h + "%";
            onda.append(barra);
        }
        const punto = el("span", "wa-onda-punto");
        onda.append(punto);
        const pie = el("div", "wa-voz-pie");
        const tiempo = el("span", "wa-voz-t", duracion(m.meta?.duracion));
        const vel = boton("wa-voz-vel", "1×", null, "Velocidad");
        vel.hidden = true;
        pie.append(tiempo, vel);
        centro.append(onda, pie);
        if (!voz && m.nombre) centro.prepend(el("div", "wa-voz-nombre wa-trunc", m.nombre));
        if (m.mio) r.append(play, centro, lado);
        else r.append(lado, play, centro);
        b.append(r);
        if (!leyenda(m, b)) b.append(meta(m));
        if (!m.archivo) return;
        let audio = null, velocidad = 1;
        const total = () => (audio && isFinite(audio.duration) && audio.duration) || m.meta?.duracion || 0;
        const pintar = () => {
            const p = audio ? audio.currentTime / (total() || 1) : 0;
            onda.style.setProperty("--p", Math.min(1, p));
            const barras = onda.children, n = Math.round(Math.min(1, p) * 40);
            for (let i = 0; i < 40; i++) barras[i]?.classList.toggle("on", i < n);
            onda.setAttribute("aria-valuenow", Math.round(p * 100));
            tiempo.textContent = duracion(audio && (audio.currentTime > 0 || !audio.paused) ? audio.currentTime : total());
        };
        const crear = () => {
            if (audio) return audio;
            audio = new Audio();
            audio.preload = "metadata";
            audio.src = m.archivo;
            audio.playbackRate = velocidad;
            audio.ontimeupdate = pintar;
            audio.onloadedmetadata = pintar;
            audio.onplay = () => {
                for (const o of reproductores) if (o !== control) o.pausar();
                play.replaceChildren(ic("pause"));
                play.setAttribute("aria-label", "Pausar");
                vel.hidden = false;
                lado.classList.add("sonando");
                if (!m.mio && voz && !m.escuchado) {
                    m.escuchado = true;
                    r.querySelector(".wa-voz-mic")?.classList.replace("nuevo", "escuchado");
                    api("/mensaje/" + m.id + "/escuchado", "POST").catch(() => {});
                }
            };
            audio.onpause = () => {
                play.replaceChildren(ic("play"));
                play.setAttribute("aria-label", "Reproducir");
                lado.classList.remove("sonando");
            };
            audio.onended = () => {
                audio.currentTime = 0;
                vel.hidden = true;
                pintar();
                // Como WhatsApp: sigue con la siguiente nota de voz recibida seguida.
                const sig = art.nextElementSibling;
                if (voz && sig?.classList.contains("con-audio")) sig.querySelector(".wa-voz-play")?.click();
            };
            audio.onerror = () => {
                tiempo.textContent = "No disponible";
                r.classList.add("error");
            };
            return audio;
        };
        const control = { pausar: () => audio && !audio.paused && audio.pause() };
        reproductores.add(control);
        play.onclick = (e) => {
            e.stopPropagation();
            const a = crear();
            a.paused ? a.play().catch((er) => toast("No se pudo reproducir: " + er.message, true)) : a.pause();
        };
        vel.onclick = (e) => {
            e.stopPropagation();
            velocidad = velocidad === 1 ? 1.5 : velocidad === 1.5 ? 2 : 1;
            vel.textContent = String(velocidad).replace(".", ",") + "×";
            if (audio) audio.playbackRate = velocidad;
        };
        const buscar = (x) => {
            const a = crear();
            const rc = onda.getBoundingClientRect();
            const p = Math.min(1, Math.max(0, (x - rc.left) / rc.width));
            const ir = () => {
                a.currentTime = p * total();
                pintar();
            };
            a.readyState >= 1 ? ir() : a.addEventListener("loadedmetadata", ir, { once: true });
            a.load && a.readyState === 0 && a.load();
        };
        onda.addEventListener("pointerdown", (e) => {
            e.stopPropagation();
            onda.setPointerCapture(e.pointerId);
            buscar(e.clientX);
            onda.onpointermove = (ev) => buscar(ev.clientX);
            onda.onpointerup = () => (onda.onpointermove = null);
        });
        onda.onkeydown = (e) => {
            if (!audio && !["ArrowLeft", "ArrowRight", " "].includes(e.key)) return;
            const a = crear();
            if (e.key === "ArrowRight") a.currentTime = Math.min(total(), a.currentTime + 5);
            if (e.key === "ArrowLeft") a.currentTime = Math.max(0, a.currentTime - 5);
            if (e.key === " ") {
                e.preventDefault();
                play.click();
            }
        };
    }
    const COLOR_DOC = { PDF: "#e5252a", DOC: "#2b579a", DOCX: "#2b579a", XLS: "#217346", XLSX: "#217346", CSV: "#217346", PPT: "#d24726", PPTX: "#d24726", TXT: "#5f6b7a" };
    function iconoDoc(ext) {
        const d = el("span", "wa-doc-ic");
        d.style.setProperty("--c", COLOR_DOC[ext] || "#5f6b7a");
        d.append(ic(ext === "XLSX" || ext === "CSV" ? "sheet" : ext === "PPTX" ? "presentation" : "file-text"));
        d.append(el("b", "", ext || "DOC"));
        return d;
    }
    function cuerpoDoc(m, b, art) {
        art.classList.add("con-doc");
        const ext = extDe(m.nombre);
        const c = el("a", "wa-doc");
        c.href = m.descarga || m.archivo;
        c.setAttribute("download", m.nombre || "");
        c.title = "Descargar " + (m.nombre || "");
        const t = el("span", "wa-doc-txt");
        t.append(el("span", "wa-doc-nombre", m.nombre || "Documento"), el("small", "", [ext, peso(m.bytes)].filter(Boolean).join(" · ")));
        const d = el("span", "wa-doc-bajar");
        d.append(ic("download"));
        c.append(iconoDoc(ext), t, d);
        b.append(c);
        if (!leyenda(m, b)) b.append(meta(m));
    }
    function cuerpoDriver(m, b, art) {
        art.classList.add("con-doc");
        const d = m.driver || {};
        const c = el(d.acceso ? "a" : "div", "wa-doc wa-drv" + (d.acceso ? "" : " sin-acceso"));
        if (d.acceso) {
            c.href = d.url;
            c.target = "_blank";
            c.rel = "noopener";
        }
        if (d.mini) {
            const i = new Image();
            i.src = d.mini;
            i.alt = "";
            i.className = "wa-drv-mini";
            c.append(i);
        } else {
            const x = el("span", "wa-doc-ic");
            x.style.setProperty("--c", d.tipo === "carpeta" ? "#f0a020" : "var(--brand)");
            x.append(ic(d.tipo === "carpeta" ? "folder" : "hard-drive"));
            if (d.tipo !== "carpeta" && d.ext) x.append(el("b", "", String(d.ext).toUpperCase()));
            c.append(x);
        }
        const t = el("span", "wa-doc-txt");
        t.append(el("span", "wa-doc-nombre", d.nombre || "Archivo"), el("small", "", d.acceso ? (d.tipo === "carpeta" ? "Carpeta del Driver" : "Driver · " + peso(d.tamano)) : "Sin acceso · pídalo al administrador"));
        c.append(t);
        if (d.acceso) {
            const x = el("span", "wa-doc-bajar");
            x.append(ic("external-link"));
            c.append(x);
        }
        b.append(c);
        if (d.acceso) {
            const pie = el("a", "wa-drv-abrir", "Abrir en Driver");
            pie.href = d.url;
            pie.target = "_blank";
            pie.rel = "noopener";
            b.append(pie);
        }
        if (!leyenda(m, b)) b.append(meta(m));
    }

    // ───────────────────────── menú del mensaje, reacciones y deslizar para responder
    const RAPIDAS = ["👍", "❤️", "😂", "😮", "😢", "🙏"];
    let ctx = null;
    function cerrarContexto() {
        ctx?.remove();
        ctx = null;
        app.querySelectorAll(".wa-msg.marcado").forEach((x) => x.classList.remove("marcado"));
    }
    function interacciones(art, m) {
        const b = art.querySelector(".wa-burbuja");
        if (!m.eliminado) {
            const flecha = boton("wa-flecha", ic("chevron-down"), (e) => {
                e.stopPropagation();
                menuMensaje(m, art, flecha);
            }, "Opciones del mensaje");
            b.append(flecha);
            const reac = boton("wa-reac-btn", ic("smile"), (e) => {
                e.stopPropagation();
                barraReacciones(m, art, reac);
            }, "Reaccionar");
            art.append(reac);
        } else {
            const flecha = boton("wa-flecha", ic("chevron-down"), (e) => {
                e.stopPropagation();
                menuMensaje(m, art, flecha);
            }, "Opciones del mensaje");
            b.append(flecha);
        }
        b.addEventListener("contextmenu", (e) => {
            if (e.target.closest("a")) return;
            e.preventDefault();
            menuMensaje(m, art, null, e.clientX, e.clientY);
        });
        // Celular: mantener presionado abre reacciones + menú; deslizar a la derecha responde.
        let t0 = null, x0 = 0, y0 = 0, dx = 0, largo = null;
        b.addEventListener("pointerdown", (e) => {
            if (e.pointerType === "mouse" || e.target.closest(".wa-onda, .wa-voz-play, .wa-voz-vel")) return;
            t0 = Date.now();
            x0 = e.clientX;
            y0 = e.clientY;
            dx = 0;
            largo = setTimeout(() => {
                largo = null;
                navigator.vibrate?.(15);
                menuMensaje(m, art, null, x0, y0, true);
            }, 480);
        });
        b.addEventListener("pointermove", (e) => {
            if (t0 === null) return;
            const mx = e.clientX - x0, my = e.clientY - y0;
            if (Math.abs(my) > 12 || Math.abs(mx) > 10) {
                clearTimeout(largo);
                largo = null;
            }
            if (m.eliminado || Math.abs(my) > 30) return;
            dx = Math.max(0, Math.min(80, mx));
            art.style.transform = dx > 4 ? "translateX(" + dx + "px)" : "";
            art.classList.toggle("deslizando", dx > 4);
        });
        const fin = () => {
            clearTimeout(largo);
            if (t0 !== null && dx > 60) responder(m);
            art.style.transform = "";
            art.classList.remove("deslizando");
            t0 = null;
            dx = 0;
        };
        b.addEventListener("pointerup", fin);
        b.addEventListener("pointercancel", fin);
        art.addEventListener("dblclick", (e) => {
            if (m.eliminado || e.target.closest("a, button, .wa-onda")) return;
            if (matchMedia("(pointer:coarse)").matches) reaccionar(m, "❤️");
        });
    }
    function colocar(nodo, x, y, ancla) {
        document.body.append(nodo);
        const r = nodo.getBoundingClientRect();
        if (ancla) {
            const a = ancla.getBoundingClientRect();
            x = a.right - r.width;
            y = a.bottom + 4;
            if (x < 8) x = a.left;
        }
        x = Math.min(Math.max(8, x), innerWidth - r.width - 8);
        if (y + r.height > innerHeight - 8) y = Math.max(8, (ancla ? ancla.getBoundingClientRect().top : y) - r.height - 4);
        nodo.style.left = x + "px";
        nodo.style.top = y + "px";
    }
    function barraReacciones(m, art, ancla, x, y) {
        cerrarContexto();
        const bar = el("div", "wa-reac-bar");
        bar.setAttribute("role", "menu");
        const mia = m.reacciones.find((r) => r.mia)?.emoji;
        for (const e of RAPIDAS) {
            const b = boton("wa-reac-op" + (mia === e ? " activa" : ""), e, () => {
                cerrarContexto();
                reaccionar(m, mia === e ? null : e);
            }, "Reaccionar con " + e);
            bar.append(b);
        }
        bar.append(
            boton("wa-reac-op mas", ic("plus"), () => {
                cerrarContexto();
                selectorEmoji((e) => reaccionar(m, e));
            }, "Más reacciones"),
        );
        ctx = bar;
        art.classList.add("marcado");
        if (ancla) colocar(bar, 0, 0, null), posBarra(bar, art);
        else colocar(bar, x - 140, y - 60);
        return bar;
    }
    function posBarra(bar, art) {
        const b = art.querySelector(".wa-burbuja").getBoundingClientRect();
        const r = bar.getBoundingClientRect();
        let x = art.classList.contains("out") ? b.right - r.width : b.left;
        let y = b.top - r.height - 6;
        if (y < 60) y = b.bottom + 6;
        bar.style.left = Math.min(Math.max(8, x), innerWidth - r.width - 8) + "px";
        bar.style.top = y + "px";
    }
    async function reaccionar(m, emoji) {
        try {
            await api("/mensaje/" + m.id + "/reaccion", "POST", { emoji });
            await sincronizar(version);
        } catch (e) {
            toast(e.message, true);
        }
    }
    function menuMensaje(m, art, ancla, x, y, tactil) {
        cerrarContexto();
        let bar = null;
        if (!m.eliminado && tactil) {
            bar = barraReacciones(m, art, null, x, y);
            ctx = null;
        }
        const menu = el("div", "wa-ctx");
        menu.setAttribute("role", "menu");
        const op = (txt, icono, f) => {
            const b = boton("", [ic(icono), txt], () => {
                cerrarContexto();
                f();
            });
            b.setAttribute("role", "menuitem");
            menu.append(b);
        };
        if (!m.eliminado) {
            op("Responder", "reply", () => responder(m));
            if (!tactil) op("Reaccionar", "smile", () => barraReacciones(m, art, art.querySelector(".wa-burbuja")));
            if (m.texto && !m.una_vez) op("Copiar", "copy", () => navigator.clipboard?.writeText(m.texto).then(() => toast("Mensaje copiado")));
            if (!m.una_vez && !m.meta?.procesando) op("Reenviar", "forward", () => reenviar([m]));
            if (m.archivo && !m.una_vez) op("Descargar", "download", () => descargar(m));
            const minutos = (Date.now() - new Date(m.hora)) / 60000;
            if (m.mio && !m.una_vez && ["texto", "foto", "video", null, undefined].includes(m.tipo) && minutos < 15 && (m.texto || m.tipo === "texto")) op("Editar", "pencil", () => editar(m));
        }
        op("Eliminar", "trash-2", () => eliminar(m));
        art.classList.add("marcado");
        if (ancla) colocar(menu, 0, 0, ancla);
        else colocar(menu, x, y + (bar ? 10 : 0));
        ctx = bar ? { remove: () => (menu.remove(), bar.remove()) } : menu;
    }
    function descargar(m) {
        const a = el("a");
        a.href = m.descarga || m.archivo + "?descargar=1";
        a.download = m.nombre || "archivo";
        document.body.append(a);
        a.click();
        a.remove();
    }

    // ───────────────────────── responder / editar (barra sobre el escritorio)
    function barra(titulo, r, onX) {
        const bar = $("bar");
        bar.replaceChildren();
        const q = el("div", "wa-bar-cita" + (r.mio ? " mia" : ""));
        q.append(cita({ ...r, nombre: titulo }, true));
        bar.append(q, boton("wa-ib", ic("x"), onX, "Cancelar"));
        bar.hidden = false;
    }
    function resumenDe(m) {
        if (m.una_vez) return { tipo: "una_vez", texto: m.tipo === "video" ? "Video" : "Foto" };
        const t = {
            voz: "Nota de voz (" + duracion(m.meta?.duracion) + ")",
            foto: m.texto || "Foto",
            video: m.texto || "Video",
            audio: m.nombre || "Audio",
            documento: m.nombre || "Documento",
            driver: m.driver?.nombre || "Driver",
        }[m.tipo];
        return { tipo: m.tipo, texto: t || m.texto };
    }
    function responder(m) {
        if (m.eliminado) return;
        editando = null;
        respondiendo = m;
        const r = resumenDe(m);
        barra(m.mio ? "Usted" : otro.nombre, { ...r, mio: m.mio, mini: m.miniatura }, quitarBarra);
        $("texto").focus();
    }
    function editar(m) {
        respondiendo = null;
        editando = m;
        barra("Editar mensaje", { tipo: "texto", texto: m.texto, mio: true }, () => {
            quitarBarra();
            $("texto").value = "";
            crecer();
            botonesEnvio();
        });
        $("texto").value = m.texto;
        crecer();
        botonesEnvio();
        $("texto").focus();
    }
    function quitarBarra() {
        respondiendo = null;
        editando = null;
        $("bar").hidden = true;
        $("bar").replaceChildren();
    }
    function eliminar(m) {
        const c = modal(m.eliminado ? "¿Quitar este aviso?" : "¿Eliminar mensaje?");
        const acciones = el("div", "wa-modal-acciones vertical");
        const horas = (Date.now() - new Date(m.hora)) / 36e5;
        if (m.mio && !m.eliminado && horas < 60)
            acciones.append(boton("wa-btn texto", "Eliminar para todos", () => borrar(m, "todos")));
        acciones.append(boton("wa-btn texto", "Eliminar para mí", () => borrar(m, "mi")), boton("wa-btn texto", "Cancelar", cerrarModal));
        c.append(acciones);
    }
    async function borrar(m, para) {
        cerrarModal();
        try {
            await api("/mensaje/" + m.id, "DELETE", { para });
            if (para === "mi") {
                quitar(m.id);
                ordenar();
            } else await sincronizar(version);
            toast(para === "mi" ? "Mensaje eliminado para usted" : "Mensaje eliminado para todos");
            lista().catch(() => {});
        } catch (e) {
            toast(e.message, true);
        }
    }

    // ───────────────────────── ventanas modales
    let modalAbierto = null;
    function modal(titulo, clase = "") {
        cerrarModal();
        const fondo = el("div", "wa-modal-fondo");
        const box = el("div", "wa-modal " + clase);
        box.setAttribute("role", "dialog");
        box.setAttribute("aria-modal", "true");
        box.setAttribute("aria-label", titulo);
        if (titulo) box.append(el("h2", "wa-modal-titulo", titulo));
        const cuerpo = el("div", "wa-modal-cuerpo");
        box.append(cuerpo);
        fondo.append(box);
        fondo.addEventListener("mousedown", (e) => e.target === fondo && cerrarModal());
        document.body.append(fondo);
        const esc = (e) => e.key === "Escape" && cerrarModal();
        document.addEventListener("keydown", esc);
        modalAbierto = { fondo, esc, previo: document.activeElement };
        setTimeout(() => (box.querySelector("input, button") || box).focus?.(), 30);
        return cuerpo;
    }
    function cerrarModal() {
        if (!modalAbierto) return;
        modalAbierto.fondo.remove();
        document.removeEventListener("keydown", modalAbierto.esc);
        modalAbierto.previo?.focus?.();
        modalAbierto = null;
    }

    // ───────────────────────── reenviar
    async function reenviar(lista_) {
        const c = modal("Reenviar mensaje a", "wa-modal-lista");
        const s = el("label", "wa-search-box");
        const inp = el("input");
        inp.type = "search";
        inp.placeholder = "Buscar un nombre";
        s.append(ic("search"), inp);
        const caja = el("div", "wa-pick");
        const pie = el("div", "wa-pick-pie");
        const nombres = el("span", "wa-trunc");
        const enviarB = el("button", "wa-send");
        enviarB.type = "button";
        enviarB.setAttribute("aria-label", "Enviar");
        enviarB.append(ic("send-horizontal"));
        pie.append(nombres, enviarB);
        pie.hidden = true;
        c.append(s, caja);
        c.parentElement.append(pie);
        const elegidos = new Map();
        const recientes = chats.map((x) => x.perfil);
        const pintar = (gente) => {
            caja.replaceChildren();
            const vistos = new Set();
            for (const p of gente) {
                if (vistos.has(p.id)) continue;
                vistos.add(p.id);
                const f = el("label", "wa-pick-fila");
                const cb = el("input");
                cb.type = "checkbox";
                cb.className = "wa-check";
                cb.checked = elegidos.has(p.id);
                cb.onchange = () => {
                    if (cb.checked && elegidos.size >= 5) {
                        cb.checked = false;
                        return toast("Puede reenviar a 5 chats como máximo.", true);
                    }
                    cb.checked ? elegidos.set(p.id, p) : elegidos.delete(p.id);
                    pie.hidden = !elegidos.size;
                    nombres.textContent = [...elegidos.values()].map((x) => x.nombre).join(", ");
                };
                const t = el("span", "wa-pick-txt");
                t.append(el("strong", "wa-trunc", p.nombre), el("small", "wa-trunc", p.info || p.rol || ""));
                f.append(cb, avatar(p, "md"), t);
                caja.append(f);
            }
            if (!caja.children.length) caja.append(el("p", "wa-vacio-txt", "Sin resultados."));
        };
        pintar(recientes);
        api("/contactos?q=").then((j) => !inp.value.trim() && pintar([...recientes, ...j])).catch(() => {});
        let t;
        inp.oninput = () => {
            clearTimeout(t);
            t = setTimeout(async () => {
                try {
                    const q = inp.value.trim();
                    const j = await api("/contactos?q=" + encodeURIComponent(q));
                    pintar([...recientes.filter((p) => !q || p.nombre.toLocaleLowerCase().includes(q.toLocaleLowerCase())), ...j]);
                } catch (e) {
                    toast(e.message, true);
                }
            }, 220);
        };
        enviarB.onclick = async () => {
            enviarB.disabled = true;
            try {
                const r = await api("/reenviar", "POST", { mensajes: lista_.map((m) => m.id), destinos: [...elegidos.keys()] });
                cerrarModal();
                toast(r.enviados === 1 ? "Mensaje reenviado" : r.enviados + " mensajes reenviados");
                await lista();
                if (elegidos.has(otro?.id)) cargar().catch(() => {});
            } catch (e) {
                toast(e.message, true);
                enviarB.disabled = false;
            }
        };
    }

    // ───────────────────────── escribir y enviar
    const texto = $("texto");
    function crecer() {
        texto.style.height = "auto";
        texto.style.height = Math.min(texto.scrollHeight, 140) + "px";
    }
    function botonesEnvio() {
        const hay = texto.value.trim() !== "";
        $("enviar").hidden = !hay && !editando;
        $("record").hidden = hay || !!editando;
    }
    texto.addEventListener("input", () => {
        crecer();
        botonesEnvio();
        if (!actual || !texto.value.trim()) return;
        if (Date.now() - escribiendoEn > 4000) {
            escribiendoEn = Date.now();
            api("/" + actual + "/estado", "POST", { estado: "escribiendo" }).catch(() => {});
        }
        guardar("jzc:borrador:" + actual, texto.value);
    });
    texto.addEventListener("keydown", (e) => {
        if (e.key === "Enter" && !e.shiftKey && !e.isComposing && !matchMedia("(pointer:coarse)").matches) {
            e.preventDefault();
            $("form").requestSubmit();
        }
        if (e.key === "ArrowUp" && !texto.value && !editando) {
            const mio = [...msgs.values()].reverse().find((x) => x.m.mio && !x.m.eliminado && x.m.tipo === "texto");
            if (mio && Date.now() - new Date(mio.m.hora) < 15 * 60000) {
                e.preventDefault();
                editar(mio.m);
            }
        }
    });
    texto.addEventListener("paste", (e) => {
        const files = [...(e.clipboardData?.files || [])];
        if (files.length) {
            e.preventDefault();
            preparar(files);
        }
    });
    $("form").onsubmit = async (e) => {
        e.preventDefault();
        const t = texto.value.trim();
        if (!actual) return;
        if (editando) {
            const m = editando;
            if (!t) return;
            try {
                await api("/mensaje/" + m.id, "PATCH", { texto: t });
                quitarBarra();
                texto.value = "";
                crecer();
                botonesEnvio();
                await sincronizar(version);
            } catch (er) {
                toast(er.message, true);
            }
            return;
        }
        if (!t) return;
        texto.value = "";
        guardar("jzc:borrador:" + actual, "");
        crecer();
        botonesEnvio();
        const r = respondiendo;
        quitarBarra();
        escribiendoEn = 0;
        await enviarTexto(t, r);
    };
    function pendiente(m) {
        const art = dibujar({ id: 0, mio: true, tipo: "texto", texto: "", hora: new Date().toISOString(), estado: "pendiente", reacciones: [], meta: {}, ...m });
        art.classList.add("pendiente", "cola");
        art.querySelectorAll(".wa-flecha, .wa-reac-btn").forEach((x) => x.remove());
        return art;
    }
    async function enviarTexto(t, r, clave = uuid()) {
        const cid = actual;
        const art = pendiente({ texto: t, respuesta: r ? { ...resumenDe(r), id: r.id, mio: r.mio, nombre: r.mio ? "Usted" : otro.nombre } : null });
        pendientes.set(clave, { el: art });
        $("items").append(art);
        alFinal();
        const d = { clave, texto: t };
        if (r) d.respuesta_id = r.id;
        if (boot.admin && $("sistema")?.checked) d.sistema = 1;
        try {
            await api("/" + cid + "/enviar", "POST", d);
            if (cid === actual) await cargar();
            pendientes.delete(clave);
            art.remove();
            lista().catch(() => {});
        } catch (e) {
            art.querySelector(".wa-tick")?.replaceWith(tickIcon("error"));
            art.classList.add("fallido");
            art.title = e.message + " · Toque para reintentar";
            art.onclick = () => {
                art.remove();
                pendientes.delete(clave);
                if (cid === actual) enviarTexto(t, r, clave);
            };
            toast(e.message, true);
        }
    }
    // Borrador por chat (como WhatsApp).
    const abrirOriginal = abrir;
    abrir = async (c) => {
        await abrirOriginal(c);
        const b = guardado("jzc:borrador:" + c.id, "");
        if (b) {
            texto.value = b;
            crecer();
            botonesEnvio();
        }
    };

    // ───────────────────────── emojis
    const EMOJIS = {
        "😀": "😀😃😄😁😆😅🤣😂🙂🙃😉😊😇🥰😍🤩😘😗☺️😚😙🥲😋😛😜🤪😝🤑🤗🤭🤫🤔🤐🤨😐😑😶😏😒🙄😬🤥😌😔😪🤤😴😷🤒🤕🤢🤮🥵🥶🥴😵🤯🤠🥳🥸😎🤓🧐😕😟🙁☹️😮😯😲😳🥺😦😧😨😰😥😢😭😱😖😣😞😓😩😫🥱😤😡😠🤬😈👿💀💩🤡👻👽🤖😺😸😹😻😼😽🙀😿😾",
        "👋": "👋🤚🖐️✋🖖👌🤌🤏✌️🤞🤟🤘🤙👈👉👆🖕👇☝️👍👎✊👊🤛🤜👏🙌👐🤲🤝🙏✍️💅🤳💪🦾🦵🦶👂🦻👃🧠👀👁️👅👄👶🧒👦👧🧑👱👨🧔👩🧓👴👵🙍🙎🙅🙆💁🙋🧏🙇🤦🤷👮🕵️💂👷🤴👸👳👲🧕🤵👰🤰🤱👼🎅🤶🦸🦹🧙🧚🧛🧜🧝🧞🧟💆💇🚶🧍🧎🏃💃🕺👯🧖🧗🤺🏇⛷️🏂🏌️🏄🚣🏊⛹️🏋️🚴🚵🤸🤼🤽🤾🤹🧘🛀🛌👭👫👬💏💑👪",
        "❤️": "❤️🧡💛💚💙💜🖤🤍🤎💔❣️💕💞💓💗💖💘💝💟☮️✝️☪️🕉️☸️✡️🔯🕎☯️☦️🛐⛎♈♉♊♋♌♍♎♏♐♑♒♓🆔⚛️✅☑️✔️❌❎➕➖➗➰➿〽️✳️✴️❇️‼️⁉️❓❔❕❗💯🔥✨⭐🌟💫💥💢💦💨🕳️💬💭💤",
        "🐶": "🐶🐱🐭🐹🐰🦊🐻🐼🐨🐯🦁🐮🐷🐽🐸🐵🙈🙉🙊🐒🐔🐧🐦🐤🐣🐥🦆🦅🦉🦇🐺🐗🐴🦄🐝🐛🦋🐌🐞🐜🦟🦗🕷️🦂🐢🐍🦎🦖🦕🐙🦑🦐🦞🦀🐡🐠🐟🐬🐳🐋🦈🐊🐅🐆🦓🦍🦧🐘🦛🦏🐪🐫🦒🦘🐃🐂🐄🐎🐖🐏🐑🦙🐐🦌🐕🐩🦮🐈🐓🦃🦚🦜🦢🦩🕊️🐇🦝🦨🦡🦦🦥🐁🐀🐿️🦔🌵🎄🌲🌳🌴🌱🌿☘️🍀🎍🎋🍃🍂🍁🍄🐚🌾💐🌷🌹🥀🌺🌸🌼🌻🌞🌝🌛🌜🌚🌕🌙🌎🪐💫⭐🌟✨⚡☄️💥🔥🌪️🌈☀️🌤️⛅🌥️☁️🌦️🌧️⛈️🌩️🌨️❄️☃️⛄🌬️💨💧💦☔☂️🌊",
        "🍎": "🍏🍎🍐🍊🍋🍌🍉🍇🍓🫐🍈🍒🍑🥭🍍🥥🥝🍅🍆🥑🥦🥬🥒🌶️🌽🥕🧄🧅🥔🍠🥐🥯🍞🥖🥨🧀🥚🍳🧈🥞🧇🥓🥩🍗🍖🌭🍔🍟🍕🥪🥙🧆🌮🌯🥗🥘🥫🍝🍜🍲🍛🍣🍱🥟🦪🍤🍙🍚🍘🍥🥠🥮🍢🍡🍧🍨🍦🥧🧁🍰🎂🍮🍭🍬🍫🍿🍩🍪🌰🥜🍯🥛🍼☕🍵🧃🥤🍶🍺🍻🥂🍷🥃🍸🍹🧉🍾🧊🥄🍴🍽️",
        "⚽": "⚽🏀🏈⚾🥎🎾🏐🏉🥏🎱🪀🏓🏸🏒🏑🥍🏏🥅⛳🪁🏹🎣🤿🥊🥋🎽🛹🛼🛷⛸️🥌🎿🏆🥇🥈🥉🏅🎖️🏵️🎗️🎫🎟️🎪🎭🩰🎨🎬🎤🎧🎼🎹🥁🎷🎺🎸🪕🎻🎲♟️🎯🎳🎮🎰🧩🚗🚕🚙🚌🏎️🚓🚑🚒🚐🛻🚚🚛🚜🛵🏍️🛺🚲🛴✈️🚀🛸🚁⛵🚤🛳️🚢⚓🗺️🏠🏡🏢🏥🏦🏨🏪🏫⛪🕌⛺🌋🏖️🏝️🏞️",
        "💡": "⌚📱💻⌨️🖥️🖨️🖱️💽💾💿📀📷📸📹🎥📞☎️📺📻⏰⏳⌛📡🔋🔌💡🔦🕯️🧯💸💵💴💶💷💰💳💎⚖️🧰🔧🔨⚒️🛠️⛏️🔩⚙️🧱⛓️🧲🔫💣🧨🪓🔪🗡️⚔️🛡️🔮📿💈⚗️🔭🔬🩹🩺💊💉🧬🦠🧫🧪🌡️🧹🧺🧻🚽🚰🚿🛁🧼🪒🧽🧴🛎️🔑🗝️🚪🪑🛋️🛏️🧸🖼️🛍️🛒🎁🎈🎏🎀🎊🎉🎎🏮🎐🧧✉️📩📨📧💌📥📤📦🏷️📪📫📬📭📮📯📜📃📄📑🧾📊📈📉🗒️🗓️📆📅🗑️📇🗃️🗳️🗄️📋📁📂🗂️🗞️📰📓📔📒📕📗📘📙📚📖🔖🧷🔗📎🖇️📐📏🧮📌📍✂️🖊️🖋️✒️🖌️🖍️📝✏️🔍🔎🔏🔐🔒🔓",
    };
    const NOMBRE_CAT = { "😀": "Caritas", "👋": "Personas", "❤️": "Símbolos", "🐶": "Naturaleza", "🍎": "Comida", "⚽": "Actividades", "💡": "Objetos" };
    const seg = new Intl.Segmenter("es", { granularity: "grapheme" });
    function rejillaEmojis(alElegir) {
        const caja = el("div", "wa-emo");
        const tabs = el("div", "wa-emo-tabs");
        const grid = el("div", "wa-emo-grid");
        const recientes = guardado("jzc:emojis", []);
        const mostrar = (cat) => {
            grid.replaceChildren();
            const lista_ = cat === "rec" ? recientes : [...seg.segment(EMOJIS[cat])].map((s) => s.segment).filter((s) => s.trim());
            if (!lista_.length) grid.append(el("p", "wa-vacio-txt", "Aquí aparecerán los emojis que use."));
            for (const e of lista_)
                grid.append(
                    boton("wa-emo-op", e, (ev) => {
                        ev.stopPropagation();
                        const r = guardado("jzc:emojis", []).filter((x) => x !== e);
                        r.unshift(e);
                        guardar("jzc:emojis", r.slice(0, 32));
                        alElegir(e);
                    }),
                );
            tabs.querySelectorAll("button").forEach((b) => b.classList.toggle("activo", b.dataset.cat === cat));
        };
        const tab = (cat, etq, contenido) => {
            const b = boton("", contenido, (ev) => {
                ev.stopPropagation();
                mostrar(cat);
            }, etq);
            b.dataset.cat = cat;
            tabs.append(b);
        };
        tab("rec", "Recientes", ic("clock"));
        for (const k of Object.keys(EMOJIS)) tab(k, NOMBRE_CAT[k], k);
        caja.append(tabs, grid);
        mostrar(recientes.length ? "rec" : "😀");
        return caja;
    }
    $("emoji-btn").onclick = (e) => {
        e.stopPropagation();
        const p = $("emojis");
        if (!p.hidden) return (p.hidden = true);
        p.replaceChildren(
            rejillaEmojis((emo) => {
                const s = texto.selectionStart ?? texto.value.length, f = texto.selectionEnd ?? s;
                texto.value = texto.value.slice(0, s) + emo + texto.value.slice(f);
                texto.selectionStart = texto.selectionEnd = s + emo.length;
                texto.dispatchEvent(new Event("input"));
                texto.focus();
            }),
        );
        p.hidden = false;
    };
    function selectorEmoji(alElegir) {
        const c = modal("Reaccionar", "wa-modal-emoji");
        c.append(
            rejillaEmojis((e) => {
                cerrarModal();
                alElegir(e);
            }),
        );
    }

    // ───────────────────────── adjuntar: vista previa como WhatsApp (leyenda, ver una vez, varios archivos)
    const ACEPTA = {
        doc: ".pdf,.docx,.xlsx,.pptx,.txt,.csv",
        media: "image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm,video/3gpp,.m4v,.mov",
        audio: ".mp3,.m4a,.ogg,.opus,.wav,.webm,audio/*",
    };
    const MAX_MB = { foto: 30, video: 1024, audio: 100, documento: 100 };
    function tipoArchivo(f) {
        const e = extDe(f.name).toLowerCase();
        if (/^(jpe?g|png|webp)$/.test(e)) return "foto";
        if (/^(mp4|m4v|mov|3gp)$/.test(e) || (e === "webm" && f.type.startsWith("video"))) return "video";
        if (/^(mp3|m4a|ogg|opus|wav|webm)$/.test(e)) return "audio";
        if (/^(pdf|docx|xlsx|pptx|txt|csv)$/.test(e)) return "documento";
        return null;
    }
    for (const b of app.querySelectorAll("[data-pick]"))
        b.onclick = () => {
            cerrarMenus();
            const k = b.dataset.pick;
            if (k === "camara") return $("camera").click();
            if (k === "driver") return elegirDriver();
            $("file").accept = ACEPTA[k];
            $("file").dataset.tipo = k;
            $("file").click();
        };
    $("file").onchange = () => {
        preparar([...$("file").files]);
        $("file").value = "";
    };
    $("camera").onchange = () => {
        preparar([...$("camera").files]);
        $("camera").value = "";
    };
    // Arrastrar y soltar archivos sobre la conversación.
    const conv = $("conv");
    conv.addEventListener("dragover", (e) => {
        if (!actual || ![...(e.dataTransfer?.types || [])].includes("Files")) return;
        e.preventDefault();
        conv.classList.add("soltar");
    });
    conv.addEventListener("dragleave", (e) => e.target === conv || !conv.contains(e.relatedTarget) ? conv.classList.remove("soltar") : null);
    conv.addEventListener("drop", (e) => {
        conv.classList.remove("soltar");
        if (!actual || !e.dataTransfer?.files?.length) return;
        e.preventDefault();
        preparar([...e.dataTransfer.files]);
    });

    let previa = null; // { items: [{file, tipo, url, leyenda, unaVez}], idx }
    function preparar(files) {
        if (!actual || !files.length) return;
        const items = previa?.items || [];
        for (const f of files) {
            const tipo = tipoArchivo(f);
            if (!tipo) {
                toast("«" + f.name + "» no se puede enviar. Use fotos, videos, audio, PDF, Office o texto.", true);
                continue;
            }
            if (f.size > MAX_MB[tipo] * 1024 * 1024) {
                toast("«" + f.name + "» supera el máximo (" + (MAX_MB[tipo] >= 1024 ? "1 GB" : MAX_MB[tipo] + " MB") + ").", true);
                continue;
            }
            if (items.length >= 30) {
                toast("Puede enviar 30 archivos a la vez como máximo.", true);
                break;
            }
            items.push({ file: f, tipo, url: tipo === "foto" || tipo === "video" ? URL.createObjectURL(f) : null, leyenda: "", unaVez: false });
        }
        if (!items.length) return;
        previa = { items, idx: previa ? previa.idx : 0 };
        if (!previa.items[previa.idx]) previa.idx = 0;
        pintarPreview();
    }
    function cerrarPreview() {
        if (previa) for (const it of previa.items) it.url && URL.revokeObjectURL(it.url);
        previa = null;
        $("preview").hidden = true;
        $("preview").replaceChildren();
        $("composer").hidden = false;
    }
    function pintarPreview() {
        const p = $("preview");
        const it = previa.items[previa.idx];
        p.replaceChildren();
        const head = el("header", "wa-prev-head");
        head.append(boton("wa-ib", ic("x"), cerrarPreview, "Cerrar"), el("span", "wa-trunc", it.file.name));
        const esc = el("div", "wa-prev-escena");
        if (it.tipo === "foto") {
            const i = new Image();
            i.src = it.url;
            i.alt = it.file.name;
            esc.append(i);
        } else if (it.tipo === "video") {
            const v = el("video");
            v.src = it.url;
            v.controls = true;
            v.playsInline = true;
            esc.append(v);
        } else {
            const d = el("div", "wa-prev-doc");
            d.append(it.tipo === "audio" ? (() => { const s = el("span", "wa-doc-ic grande"); s.style.setProperty("--c", "#fa6533"); s.append(ic("headphones")); return s; })() : iconoDoc(extDe(it.file.name)));
            d.append(el("strong", "", it.file.name), el("small", "", peso(it.file.size) + " · " + (extDe(it.file.name) || "Archivo")));
            if (it.tipo !== "documento") {
                const a = el("audio");
                a.controls = true;
                a.src = URL.createObjectURL(it.file);
                d.append(a);
            } else d.append(el("p", "wa-ayuda", "Sin vista previa disponible"));
            esc.append(d);
        }
        const pie = el("div", "wa-prev-pie");
        const fila = el("div", "wa-prev-leyenda");
        const inp = el("input");
        inp.placeholder = "Añade un comentario";
        inp.maxLength = 6000;
        inp.value = it.leyenda;
        inp.setAttribute("aria-label", "Comentario");
        inp.oninput = () => (it.leyenda = inp.value);
        inp.onkeydown = (e) => {
            if (e.key === "Enter" && !e.isComposing) {
                e.preventDefault();
                enviarPreview();
            }
        };
        fila.append(inp);
        if (it.tipo === "foto" || it.tipo === "video") {
            const vez = boton("wa-vez-btn" + (it.unaVez ? " activo" : ""), vezIcon(false), () => {
                it.unaVez = !it.unaVez;
                vez.classList.toggle("activo", it.unaVez);
                vez.setAttribute("aria-pressed", String(it.unaVez));
                if (it.unaVez) toast("Ver una vez: la otra persona podrá abrirlo una sola vez y no podrá descargarlo ni reenviarlo.");
            }, "Ver una vez");
            vez.setAttribute("aria-pressed", String(it.unaVez));
            fila.append(vez);
        }
        const tiras = el("div", "wa-prev-tiras");
        previa.items.forEach((x, k) => {
            const t = boton("wa-prev-mini" + (k === previa.idx ? " activo" : ""), [], () => {
                previa.idx = k;
                pintarPreview();
            }, x.file.name);
            if (x.tipo === "foto") {
                const i = new Image();
                i.src = x.url;
                i.alt = "";
                t.append(i);
            } else if (x.tipo === "video") {
                const v = el("video");
                v.src = x.url;
                v.muted = true;
                t.append(v);
            } else t.append(ic(x.tipo === "audio" ? "headphones" : "file-text"));
            const q = boton("wa-prev-quitar", ic("x"), (e) => {
                e.stopPropagation();
                x.url && URL.revokeObjectURL(x.url);
                previa.items.splice(k, 1);
                if (!previa.items.length) return cerrarPreview();
                previa.idx = Math.min(previa.idx, previa.items.length - 1);
                pintarPreview();
            }, "Quitar");
            t.append(q);
            tiras.append(t);
        });
        const mas = boton("wa-prev-mas", ic("plus"), () => {
            $("file").accept = ACEPTA.media + "," + ACEPTA.doc + "," + ACEPTA.audio;
            $("file").click();
        }, "Agregar archivo");
        tiras.append(mas);
        const env = boton("wa-send grande", ic("send-horizontal"), enviarPreview, "Enviar");
        if (previa.items.length > 1) env.append(el("span", "wa-send-n", String(previa.items.length)));
        const abajo = el("div", "wa-prev-abajo");
        abajo.append(tiras, env);
        pie.append(fila, abajo);
        p.append(head, esc, pie);
        p.hidden = false;
        $("composer").hidden = true;
        setTimeout(() => inp.focus(), 30);
    }
    function enviarPreview() {
        if (!previa) return;
        const items = previa.items.map((x) => ({ ...x, url: null, vista: x.url }));
        const r = respondiendo;
        previa.items.forEach((x) => (x.url = null)); // las URL pasan a las burbujas pendientes
        cerrarPreview();
        quitarBarra();
        items.forEach((it, k) => subirYEnviar(it.file, { texto: it.leyenda.trim(), una_vez: it.unaVez, tipo: it.tipo, vista: it.vista, respuesta: k === 0 ? r : null }));
    }

    // Subida por partes (adapta el tamaño si Nginx responde 413) con burbuja de progreso.
    const MIN_TROZO = 256 * 1024;
    async function subirYEnviar(file, o) {
        const cid = actual, clave = uuid();
        const ondas = o.ondas;
        const m0 = { tipo: o.tipo, texto: o.texto, nombre: file.name, bytes: file.size, una_vez: !!o.una_vez, meta: { duracion: o.duracion || 0, ondas: o.ondas }, miniatura: o.vista && o.tipo === "foto" ? o.vista : null, puede_abrir: false };
        const art = pendiente(m0);
        if (o.una_vez) art.querySelector(".wa-unavez span").textContent = o.tipo === "video" ? "Video" : "Foto";
        const prog = el("div", "wa-progreso");
        const anillo = document.createElementNS(NS, "svg");
        anillo.setAttribute("viewBox", "0 0 36 36");
        anillo.innerHTML = '<circle cx="18" cy="18" r="16" fill="none" stroke-width="2.5" pathLength="100" stroke-dasharray="0 100"/>';
        const ctrl = { cancelado: false, xhr: null, subida: null };
        const x = boton("wa-progreso-x", [anillo, ic("x")], () => {
            ctrl.cancelado = true;
            ctrl.xhr?.abort();
            if (ctrl.subida) api("/subidas/" + ctrl.subida, "DELETE").catch(() => {});
            pendientes.delete(clave);
            art.remove();
            o.vista && URL.revokeObjectURL(o.vista);
        }, "Cancelar envío");
        prog.append(x);
        const txtProg = el("small", "wa-progreso-txt", peso(file.size));
        prog.append(txtProg);
        (art.querySelector(".wa-media") || art.querySelector(".wa-doc") || art.querySelector(".wa-voz") || art.querySelector(".wa-unavez") || art.querySelector(".wa-burbuja")).append(prog);
        if (o.tipo === "video" && o.vista) {
            const v = el("video", "wa-media-vid");
            v.src = o.vista;
            v.muted = true;
            v.preload = "metadata";
            art.querySelector(".wa-media")?.prepend(v);
        }
        const circulo = anillo.querySelector("circle");
        const pintar = (n) => {
            circulo.setAttribute("stroke-dasharray", Math.max(2, Math.round((n / file.size) * 100)) + " 100");
            txtProg.textContent = peso(n) + " de " + peso(file.size);
        };
        pendientes.set(clave, { el: art });
        if (cid === actual) {
            $("items").append(art);
            alFinal(true);
        }
        try {
            const ini = await api("/" + cid + "/subidas", "POST", { nombre: file.name, tamano: file.size });
            ctrl.subida = ini.subida;
            let trozo = Math.max(MIN_TROZO, Math.min(ini.trozo, guardado("jzc:trozo", ini.trozo)));
            let pos = 0, k = 0, intento = 0;
            while (pos < file.size) {
                if (ctrl.cancelado) return;
                const fin = Math.min(file.size, pos + trozo);
                try {
                    const r = await enviarTrozo(ctrl, k, file.slice(pos, fin), (n) => pintar(pos + n));
                    pos = r.recibido;
                    k = r.trozos;
                    intento = 0;
                } catch (e) {
                    if (ctrl.cancelado) return;
                    if (e.status === 413 && trozo > MIN_TROZO) {
                        trozo = Math.max(MIN_TROZO, Math.floor(trozo / 2));
                        guardar("jzc:trozo", trozo);
                        continue;
                    }
                    if (e.status === 409 && typeof e.datos?.recibido === "number") {
                        pos = e.datos.recibido;
                        k = e.datos.trozos;
                        continue;
                    }
                    if (e.status === 413) throw Error("El servidor rechaza incluso partes pequeñas (413). Avise al administrador.");
                    if (++intento > 6 || (e.status && e.status < 500 && e.status !== 429)) throw e;
                    txtProg.textContent = "Reintentando…";
                    await new Promise((ok) => setTimeout(ok, Math.min(15000, 800 * 2 ** intento)));
                }
            }
            if (ctrl.cancelado) return;
            txtProg.textContent = o.tipo === "video" ? "Procesando video…" : "Revisando archivo…";
            circulo.setAttribute("stroke-dasharray", "100 100");
            prog.classList.add("revisando");
            const d = { clave, subida: ctrl.subida, texto: o.texto || "" };
            if (o.una_vez) d.una_vez = 1;
            if (o.voz) {
                d.voz = 1;
                d.ondas = ondas;
            }
            if (o.respuesta) d.respuesta_id = o.respuesta.id;
            if (boot.admin && $("sistema")?.checked) d.sistema = 1;
            await api("/" + cid + "/enviar", "POST", d);
            if (cid === actual) await cargar();
            pendientes.delete(clave);
            art.remove();
            o.vista && URL.revokeObjectURL(o.vista);
            lista().catch(() => {});
        } catch (e) {
            if (ctrl.cancelado) return;
            prog.classList.add("error");
            txtProg.textContent = "No enviado";
            art.querySelector(".wa-tick")?.replaceWith(tickIcon("error"));
            art.classList.add("fallido");
            art.title = e.message;
            toast("«" + file.name + "»: " + e.message, true);
            if (ctrl.subida) api("/subidas/" + ctrl.subida, "DELETE").catch(() => {});
            x.onclick = () => {
                pendientes.delete(clave);
                art.remove();
                if (cid === actual) subirYEnviar(file, o);
            };
            x.replaceChildren(ic("arrow-down", "girar-180"));
            x.setAttribute("aria-label", "Reintentar");
            x.title = "Reintentar";
        }
    }
    function enviarTrozo(ctrl, indice, parte, progreso) {
        return new Promise((ok, mal) => {
            const fd = new FormData();
            fd.append("indice", indice);
            fd.append("trozo", parte, "trozo");
            const x = new XMLHttpRequest();
            ctrl.xhr = x;
            x.open("POST", base + "/subidas/" + ctrl.subida + "/trozo");
            x.setRequestHeader("X-CSRF-TOKEN", document.querySelector("meta[name=csrf-token]").content);
            x.setRequestHeader("Accept", "application/json");
            x.upload.onprogress = (e) => e.lengthComputable && progreso(e.loaded);
            x.onload = () => {
                let j = {};
                try {
                    j = JSON.parse(x.responseText);
                } catch {
                    /* */
                }
                if (x.status >= 200 && x.status < 300) return ok(j);
                mal(Object.assign(Error(j.message || "Error " + x.status), { status: x.status, datos: j }));
            };
            x.onerror = () => mal(Error("Se perdió la conexión. Reintentando…"));
            x.onabort = () => mal(Object.assign(Error("cancelado"), { status: 0 }));
            x.send(fd);
        });
    }

    // ───────────────────────── notas de voz (grabar, pausar, escuchar, eliminar, enviar)
    let grabacion = null;
    function formatoVoz() {
        for (const [mime, ext] of [["audio/ogg;codecs=opus", "ogg"], ["audio/webm;codecs=opus", "webm"], ["audio/mp4", "m4a"], ["audio/webm", "webm"]])
            if (window.MediaRecorder?.isTypeSupported?.(mime)) return { mime, ext };
        return { mime: "", ext: "webm" };
    }
    $("record").onclick = async () => {
        if (!actual || grabacion) return;
        if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) return toast("Este navegador no permite grabar audio.", true);
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
        } catch {
            return toast("Permita el uso del micrófono para grabar notas de voz.", true);
        }
        const f = formatoVoz();
        const rec = new MediaRecorder(stream, f.mime ? { mimeType: f.mime, audioBitsPerSecond: 48000 } : undefined);
        const ac = new (window.AudioContext || window.webkitAudioContext)();
        const fuente = ac.createMediaStreamSource(stream);
        const an = ac.createAnalyser();
        an.fftSize = 1024;
        fuente.connect(an);
        grabacion = { stream, rec, ac, an, partes: [], ext: f.ext, mime: (f.mime || "audio/webm").split(";")[0], niveles: [], inicio: Date.now(), acumulado: 0, pausado: false, cid: actual };
        rec.ondataavailable = (e) => e.data.size && grabacion?.partes.push(e.data);
        rec.start(500);
        $("form").hidden = true;
        $("grabando").hidden = false;
        $("record-pause").replaceChildren(ic("pause"));
        $("rec-dot").className = "wa-rec-dot";
        $("rec-audio").hidden = true;
        $("wave").hidden = false;
        estadoGrabando();
        dibujarOnda();
    };
    function segundosGrabados() {
        if (!grabacion) return 0;
        return grabacion.acumulado + (grabacion.pausado ? 0 : (Date.now() - grabacion.inicio) / 1000);
    }
    function estadoGrabando() {
        if (!grabacion) return;
        if (!grabacion.pausado) api("/" + grabacion.cid + "/estado", "POST", { estado: "grabando" }).catch(() => {});
        grabacion.tEstado = setTimeout(estadoGrabando, 4000);
    }
    function dibujarOnda() {
        if (!grabacion) return;
        const g = grabacion, c = $("wave"), x = c.getContext("2d");
        const datos = new Uint8Array(g.an.fftSize);
        const paso = () => {
            if (grabacion !== g) return;
            const s = segundosGrabados();
            $("record-time").textContent = duracion(s);
            if (s >= 15 * 60) return terminarGrabacion(true); // máximo 15 minutos
            if (!g.pausado) {
                g.an.getByteTimeDomainData(datos);
                let suma = 0;
                for (const v of datos) suma += ((v - 128) / 128) ** 2;
                const nivel = Math.min(1, Math.sqrt(suma / datos.length) * 4);
                g.niveles.push(nivel);
                const w = c.width, h = c.height, n = Math.floor(w / 4);
                const ult = g.niveles.slice(-n);
                x.clearRect(0, 0, w, h);
                x.fillStyle = getComputedStyle(c).color;
                ult.forEach((v, i) => {
                    const bh = Math.max(3, v * h);
                    x.fillRect(w - (ult.length - i) * 4, (h - bh) / 2, 2.5, bh);
                });
            }
            g.raf = requestAnimationFrame(paso);
        };
        paso();
    }
    function ondasFinales(niveles) {
        const out = [];
        if (!niveles.length) return out;
        for (let i = 0; i < 64; i++) {
            const a = Math.floor((i * niveles.length) / 64), b = Math.max(a + 1, Math.floor(((i + 1) * niveles.length) / 64));
            let mx = 0;
            for (let k = a; k < b && k < niveles.length; k++) mx = Math.max(mx, niveles[k]);
            out.push(Math.round(mx * 100));
        }
        return out;
    }
    $("record-pause").onclick = () => {
        const g = grabacion;
        if (!g) return;
        if (!g.pausado) {
            g.rec.pause?.();
            g.rec.requestData?.();
            g.acumulado += (Date.now() - g.inicio) / 1000;
            g.pausado = true;
            $("record-pause").replaceChildren(ic("mic"));
            $("record-pause").setAttribute("aria-label", "Seguir grabando");
            $("rec-dot").className = "wa-rec-dot pausa";
            setTimeout(() => {
                if (grabacion !== g || !g.partes.length) return;
                const a = $("rec-audio");
                if (g.url) URL.revokeObjectURL(g.url);
                g.url = URL.createObjectURL(new Blob(g.partes, { type: g.mime }));
                a.src = g.url;
                a.controls = true;
                a.hidden = false;
                $("wave").hidden = true;
            }, 250);
        } else {
            $("rec-audio").pause();
            $("rec-audio").hidden = true;
            $("wave").hidden = false;
            g.rec.resume?.();
            g.inicio = Date.now();
            g.pausado = false;
            $("record-pause").replaceChildren(ic("pause"));
            $("record-pause").setAttribute("aria-label", "Pausar grabación");
            $("rec-dot").className = "wa-rec-dot";
        }
    };
    $("record-cancel").onclick = () => terminarGrabacion(false);
    $("record-send").onclick = () => terminarGrabacion(true);
    function terminarGrabacion(enviar) {
        const g = grabacion;
        if (!g) return;
        grabacion = null;
        cancelAnimationFrame(g.raf);
        clearTimeout(g.tEstado);
        const dur = g.acumulado + (g.pausado ? 0 : (Date.now() - g.inicio) / 1000);
        const fin = () => {
            g.stream.getTracks().forEach((t) => t.stop());
            g.ac.close().catch(() => {});
            if (g.url) URL.revokeObjectURL(g.url);
            $("rec-audio").removeAttribute("src");
            $("grabando").hidden = true;
            $("form").hidden = false;
            api("/" + g.cid + "/estado", "POST", { estado: "nada" }).catch(() => {});
            if (!enviar) return;
            if (dur < 1) return toast("La nota de voz es muy corta. Mantenga la grabación al menos un segundo.");
            const blob = new Blob(g.partes, { type: g.mime });
            const file = new File([blob], "Nota de voz." + g.ext, { type: g.mime });
            if (g.cid !== actual) return toast("La nota de voz se descartó porque cambió de chat.", true);
            const r = respondiendo;
            quitarBarra();
            subirYEnviar(file, { tipo: "voz", voz: true, ondas: ondasFinales(g.niveles), duracion: dur, respuesta: r });
        };
        if (g.rec.state !== "inactive") {
            g.rec.onstop = fin;
            g.rec.stop();
        } else fin();
    }

    // ───────────────────────── galería de fotos y videos (visor como WhatsApp)
    function medios() {
        return [...msgs.values()].map((x) => x.m).filter((m) => (m.tipo === "foto" || m.tipo === "video") && m.archivo && !m.una_vez && !m.eliminado).sort((a, b) => a.id - b.id);
    }
    let visor = null;
    function abrirGaleria(id) {
        const lista_ = medios();
        let idx = lista_.findIndex((m) => m.id === id);
        if (idx < 0) return;
        cerrarVisor();
        const v = el("div", "wa-visor");
        v.setAttribute("role", "dialog");
        v.setAttribute("aria-modal", "true");
        v.setAttribute("aria-label", "Visor de fotos y videos");
        const head = el("header", "wa-visor-head");
        const quien = el("div", "wa-visor-quien");
        const acciones = el("div", "wa-visor-acc");
        head.append(quien, acciones);
        const escena = el("div", "wa-visor-escena");
        const ant = boton("wa-visor-nav izq", ic("chevron-left"), () => ir(-1), "Anterior");
        const sig = boton("wa-visor-nav der", ic("chevron-right"), () => ir(1), "Siguiente");
        const leyenda_ = el("div", "wa-visor-leyenda");
        const tira = el("div", "wa-visor-tira");
        v.append(head, escena, ant, sig, leyenda_, tira);
        document.body.append(v);
        const previo = document.activeElement;
        const ir = (d) => {
            idx = Math.min(lista_.length - 1, Math.max(0, idx + d));
            mostrar();
        };
        const tecla = (e) => {
            if (e.key === "Escape") cerrarVisor();
            else if (e.key === "ArrowLeft" && e.target.tagName !== "VIDEO") ir(-1);
            else if (e.key === "ArrowRight" && e.target.tagName !== "VIDEO") ir(1);
        };
        document.addEventListener("keydown", tecla);
        let x0 = null;
        escena.addEventListener("touchstart", (e) => (x0 = e.touches.length === 1 ? e.touches[0].clientX : null), { passive: true });
        escena.addEventListener("touchend", (e) => {
            if (x0 === null) return;
            const dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 60) ir(dx < 0 ? 1 : -1);
            x0 = null;
        });
        escena.addEventListener("click", (e) => e.target === escena && cerrarVisor());
        function mostrar() {
            const m = lista_[idx];
            quien.replaceChildren(avatar(m.mio ? me : otro, "sm"));
            const t = el("div", "wa-visor-txt");
            t.append(el("strong", "", m.mio ? "Usted" : otro.nombre), el("small", "", diaDe(new Date(m.hora)) + " a la(s) " + hora(m.hora)));
            quien.append(t);
            acciones.replaceChildren(
                boton("wa-ib", ic("reply"), () => {
                    cerrarVisor();
                    responder(m);
                }, "Responder"),
                boton("wa-ib", ic("forward"), () => {
                    cerrarVisor();
                    reenviar([m]);
                }, "Reenviar"),
                boton("wa-ib", ic("download"), () => descargar(m), "Descargar"),
                boton("wa-ib", ic("x"), cerrarVisor, "Cerrar"),
            );
            escena.querySelectorAll("video").forEach((x) => x._hls?.destruir());
            escena.replaceChildren();
            if (m.tipo === "video") {
                const vid = el("video");
                vid.controls = true;
                vid.autoplay = true;
                vid.playsInline = true;
                vid.preload = "auto";
                if (m.miniatura) vid.poster = m.miniatura;
                // Video largo: por pedacitos (HLS), como Netflix; si no, el archivo completo.
                if (m.hls && window.jzHlsVideo) vid._hls = window.jzHlsVideo(vid, m.hls, m.archivo, { autoplay: true });
                else vid.src = m.archivo;
                vid.onerror = () => (!vid.error || (vid._hls && !vid._hls.final())) ? null : escena.replaceChildren(el("p", "wa-visor-error", m.meta?.procesando ? "El video se está preparando para reproducirse. Intente en unos minutos o descárguelo." : "Este video no se puede reproducir en el navegador. Descárguelo para verlo."));
                escena.append(vid);
            } else {
                const img = new Image();
                img.alt = m.texto || "Foto";
                if (m.miniatura) {
                    img.src = m.miniatura;
                    img.classList.add("borrosa");
                }
                const full = new Image();
                full.onload = () => {
                    img.src = full.src;
                    img.classList.remove("borrosa");
                };
                full.src = m.archivo;
                let zoom = false;
                img.onclick = (e) => {
                    zoom = !zoom;
                    img.classList.toggle("zoom", zoom);
                    if (zoom) {
                        const r = img.getBoundingClientRect();
                        img.style.transformOrigin = ((e.clientX - r.left) / r.width) * 100 + "% " + ((e.clientY - r.top) / r.height) * 100 + "%";
                    }
                };
                escena.append(img);
            }
            leyenda_.replaceChildren();
            if (m.texto) textoRico(m.texto, leyenda_);
            leyenda_.hidden = !m.texto;
            ant.hidden = idx === 0;
            sig.hidden = idx === lista_.length - 1;
            tira.replaceChildren(
                ...lista_.map((x, k) => {
                    const b = boton("wa-visor-mini" + (k === idx ? " activo" : ""), [], () => {
                        idx = k;
                        mostrar();
                    }, x.tipo === "video" ? "Video" : "Foto");
                    if (x.miniatura) {
                        const i = new Image();
                        i.src = x.miniatura;
                        i.alt = "";
                        i.loading = "lazy";
                        b.append(i);
                    }
                    if (x.tipo === "video") b.append(ic("play", "wa-visor-mini-play"));
                    return b;
                }),
            );
            tira.children[idx]?.scrollIntoView({ inline: "center", block: "nearest" });
        }
        visor = { v, tecla, previo };
        mostrar();
        acciones.querySelector("button")?.focus();
    }
    function cerrarVisor() {
        if (!visor) return;
        visor.v.querySelectorAll("video").forEach((x) => {
            x.pause();
            x._hls?.destruir();
            x.removeAttribute("src");
            x.load();
        });
        visor.v.remove();
        document.removeEventListener("keydown", visor.tecla);
        visor.previo?.focus?.();
        visor = null;
    }
    function visorSimple(url, nombre) {
        cerrarVisor();
        const v = el("div", "wa-visor");
        const head = el("header", "wa-visor-head");
        head.append(el("div", "wa-visor-quien", nombre), boton("wa-ib", ic("x"), cerrarVisor, "Cerrar"));
        const escena = el("div", "wa-visor-escena");
        const img = new Image();
        img.src = url;
        img.alt = nombre || "";
        escena.append(img);
        escena.onclick = (e) => e.target === escena && cerrarVisor();
        v.append(head, escena);
        document.body.append(v);
        const tecla = (e) => e.key === "Escape" && cerrarVisor();
        document.addEventListener("keydown", tecla);
        visor = { v, tecla, previo: document.activeElement };
    }
    async function verUnaVez(m) {
        try {
            const r = await api("/mensaje/" + m.id + "/abrir", "POST");
            cerrarVisor();
            const v = el("div", "wa-visor unavez");
            v.setAttribute("role", "dialog");
            v.setAttribute("aria-modal", "true");
            const head = el("header", "wa-visor-head");
            const q = el("div", "wa-visor-quien");
            q.append(vezIcon(false), el("strong", "", (r.tipo === "video" ? "Video" : "Foto") + " de ver una vez"));
            head.append(q, boton("wa-ib", ic("x"), cerrarVisor, "Cerrar"));
            const escena = el("div", "wa-visor-escena");
            escena.addEventListener("contextmenu", (e) => e.preventDefault());
            if (r.tipo === "video") {
                const vid = el("video");
                vid.src = r.archivo;
                vid.autoplay = true;
                vid.controls = true;
                vid.playsInline = true;
                vid.setAttribute("controlslist", "nodownload noplaybackrate");
                vid.disablePictureInPicture = true;
                escena.append(vid);
            } else {
                const img = new Image();
                img.src = r.archivo;
                img.alt = "";
                img.draggable = false;
                escena.append(img);
            }
            const aviso = el("p", "wa-visor-leyenda", "Por privacidad, solo puede ver esto una vez. Al cerrarlo ya no estará disponible.");
            v.append(head, escena, aviso);
            document.body.append(v);
            const tecla = (e) => e.key === "Escape" && cerrarVisor();
            document.addEventListener("keydown", tecla);
            visor = { v, tecla, previo: document.activeElement };
            m.puede_abrir = false;
            m.abierto = true;
            setTimeout(() => sincronizar(version).catch(() => {}), 500);
        } catch (e) {
            toast(e.message, true);
            sincronizar(version).catch(() => {});
        }
    }

    // ───────────────────────── panel derecho: info del contacto, archivos, temporales, búsqueda
    let infoTicket = 0;
    function panel(titulo, volver) {
        const p = $("info-panel");
        p.replaceChildren();
        const head = el("header", "wa-info-head");
        head.append(boton("wa-ib", ic(volver ? "arrow-left" : "x"), volver || cerrarPanel, volver ? "Volver" : "Cerrar"), el("h2", "", titulo));
        const cuerpo = el("div", "wa-info-cuerpo");
        p.append(head, cuerpo);
        p.hidden = false;
        app.classList.add("con-info");
        cerrarMenus();
        return cuerpo;
    }
    function cerrarPanel() {
        $("info-panel").hidden = true;
        app.classList.remove("con-info");
        infoTicket++;
    }
    async function info() {
        if (!otro) return;
        const t = ++infoTicket;
        const c = panel("Info. del contacto");
        try {
            const p = await api("/perfil/" + otro.id);
            if (t !== infoTicket) return;
            const hero = el("section", "wa-info-hero");
            const av = boton("wa-info-av", avatar(p, "xxl"), () => p.foto && visorSimple(p.foto, p.nombre), "Ver foto");
            const n = el("h3", "");
            n.append(el("span", "", p.nombre));
            const v = verificado(p);
            if (v) n.append(v);
            hero.append(av, n, el("p", "", p.plataforma ? "Plataforma" : "@" + p.usuario + " · " + p.rol));
            const bus = boton("wa-info-accion", [ic("search"), "Buscar"], buscarEnChat);
            const acc = el("div", "wa-info-acciones");
            acc.append(bus);
            hero.append(acc);
            c.append(hero);
            const sInfo = el("section", "wa-info-sec");
            sInfo.append(el("h4", "", "Info."), el("p", "", p.info || "¡Hola! Estoy usando SMS JZ."));
            if (p.verificado) {
                const r = el("p", "wa-info-verif");
                r.append(ic("badge-check"), document.createTextNode(p.verificacion_tipo || "Verificado"));
                sInfo.append(r);
            }
            c.append(sInfo);
            const sArch = el("section", "wa-info-sec");
            const fila = boton("wa-info-fila", [el("span", "", "Archivos, enlaces y documentos"), el("span", "wa-info-n", ""), ic("chevron-right")], () => archivosPanel());
            const miniaturas = el("div", "wa-info-minis");
            sArch.append(fila, miniaturas);
            c.append(sArch);
            const sOp = el("section", "wa-info-sec lista");
            const temp = boton("wa-info-op", [ic("timer"), (() => { const d = el("span", "wa-info-op-txt"); d.append(el("span", "", "Mensajes temporales"), el("small", "", temporal ? textoTemporal(temporal) : "Desactivados")); return d; })(), ic("chevron-right")], temporalesPanel);
            const cif = el("div", "wa-info-op");
            const ct = el("span", "wa-info-op-txt");
            ct.append(el("span", "", "Privacidad y cifrado"), el("small", "", "Los mensajes y archivos se guardan cifrados. Solo ustedes dos pueden verlos; ni el administrador tiene acceso."));
            cif.append(ic("lock"), ct);
            sOp.append(temp, cif);
            c.append(sOp);
            const j = await api("/" + actual + "/archivos?clase=medios");
            if (t !== infoTicket) return;
            fila.querySelector(".wa-info-n").textContent = j.archivos.length ? (j.mas ? "30+" : j.archivos.length) : "";
            for (const a of j.archivos.slice(0, 6)) {
                const b = boton("wa-info-mini", [], () => {
                    if (msgs.has(a.id)) abrirGaleria(a.id);
                    else irA(a.id).then(() => abrirGaleria(a.id));
                }, a.nombre);
                if (a.miniatura) {
                    const i = new Image();
                    i.src = a.miniatura;
                    i.alt = "";
                    i.loading = "lazy";
                    b.append(i);
                }
                if (a.tipo === "video") b.append(ic("play", "wa-visor-mini-play"));
                miniaturas.append(b);
            }
        } catch (e) {
            c.append(el("p", "wa-vacio-txt", e.message));
        }
    }
    $("who").onclick = info;
    $("m-info").onclick = info;
    const textoTemporal = (s) => ({ 86400: "24 horas", 604800: "7 días", 7776000: "90 días" })[s] || "Activados";
    function temporalesPanel() {
        const c = panel("Mensajes temporales", info);
        const ilus = el("div", "wa-temp-ilus");
        ilus.append(ic("timer"));
        c.append(ilus);
        c.append(el("p", "wa-ayuda centrado", "Para mayor privacidad, los mensajes nuevos de este chat desaparecerán después del tiempo elegido. Los anteriores no cambian. Cualquiera de los dos puede cambiar esta opción."));
        const grupo = el("div", "wa-radios");
        for (const [s, t] of [[86400, "24 horas"], [604800, "7 días"], [7776000, "90 días"], [0, "Desactivados"]]) {
            const l = el("label", "wa-radio");
            const r = el("input");
            r.type = "radio";
            r.name = "temporal";
            r.checked = (temporal || 0) === s;
            r.onchange = async () => {
                try {
                    await api("/" + actual + "/temporal", "PATCH", { segundos: s });
                    temporal = s;
                    pintarCabecera();
                    await cargar();
                    toast(s ? "Mensajes temporales: " + t : "Mensajes temporales desactivados");
                } catch (e) {
                    toast(e.message, true);
                }
            };
            l.append(r, el("span", "", t));
            grupo.append(l);
        }
        c.append(grupo);
    }
    $("m-temporal").onclick = temporalesPanel;
    async function archivosPanel(clase = "medios") {
        const c = panel("Archivos del chat", info);
        const tabs = el("div", "wa-tabs");
        const caja = el("div", clase === "medios" ? "wa-grid-medios" : "wa-lista-docs");
        for (const [k, t] of [["medios", "Multimedia"], ["documentos", "Documentos y audio"]]) {
            const b = boton("wa-tab" + (k === clase ? " activo" : ""), t, () => archivosPanel(k));
            tabs.append(b);
        }
        c.append(tabs, caja);
        const cargarMas = async (antes) => {
            const j = await api("/" + actual + "/archivos?clase=" + clase + (antes ? "&antes=" + antes : ""));
            if (!j.archivos.length && !antes) caja.append(el("p", "wa-vacio-txt", clase === "medios" ? "No hay fotos ni videos." : "No hay documentos ni audios."));
            for (const a of j.archivos) {
                if (clase === "medios") {
                    const b = boton("wa-info-mini", [], () => (msgs.has(a.id) ? abrirGaleria(a.id) : irA(a.id).then(() => abrirGaleria(a.id))), a.nombre);
                    if (a.miniatura) {
                        const i = new Image();
                        i.src = a.miniatura;
                        i.alt = "";
                        i.loading = "lazy";
                        b.append(i);
                    }
                    if (a.tipo === "video") {
                        const d = el("span", "wa-media-dur");
                        d.append(ic("video"), document.createTextNode(duracion(a.duracion)));
                        b.append(d);
                    }
                    caja.append(b);
                } else {
                    const f = el("a", "wa-doc-fila");
                    f.href = a.archivo + "?descargar=1";
                    f.download = a.nombre || "";
                    const ext = extDe(a.nombre);
                    f.append(a.tipo === "voz" || a.tipo === "audio" ? (() => { const s = el("span", "wa-doc-ic"); s.style.setProperty("--c", "#fa6533"); s.append(ic(a.tipo === "voz" ? "mic" : "headphones")); return s; })() : iconoDoc(ext));
                    const t = el("span", "wa-doc-txt");
                    t.append(el("span", "wa-doc-nombre", a.tipo === "voz" ? "Nota de voz · " + duracion(a.duracion) : a.nombre), el("small", "", [ext, peso(a.bytes), fechaLista(a.hora)].filter(Boolean).join(" · ")));
                    f.append(t);
                    caja.append(f);
                }
            }
            if (j.mas) {
                const b = boton("wa-btn texto ancho", "Ver más", () => {
                    b.remove();
                    cargarMas(j.antes).catch((e) => toast(e.message, true));
                });
                c.append(b);
            }
        };
        cargarMas().catch((e) => toast(e.message, true));
    }
    $("m-archivos").onclick = () => archivosPanel();
    function buscarEnChat() {
        const c = panel("Buscar mensajes");
        const s = el("label", "wa-search-box");
        const inp = el("input");
        inp.type = "search";
        inp.placeholder = "Buscar…";
        s.append(ic("search"), inp);
        const wrap = el("div", "wa-search");
        wrap.append(s);
        const res = el("div", "wa-busq");
        c.append(wrap, res);
        const pintar = () => {
            const q = inp.value.trim().toLocaleLowerCase();
            res.replaceChildren();
            if (!q) return res.append(el("p", "wa-vacio-txt", "Busque mensajes con " + otro.nombre + "."));
            const hall = [...msgs.values()].map((x) => x.m).filter((m) => !m.eliminado && ((m.texto || "") + " " + (m.nombre || "")).toLocaleLowerCase().includes(q)).reverse();
            if (!hall.length) res.append(el("p", "wa-vacio-txt", "No se encontraron mensajes" + (hayMas ? " en los mensajes cargados. Suba en el chat para cargar más." : ".")));
            for (const m of hall) {
                const b = boton("wa-busq-fila", [], () => irA(m.id));
                b.append(el("small", "", fechaLista(m.hora)));
                const t = el("span", "wa-busq-txt");
                if (m.mio) t.append(tickIcon(m.estado));
                const full = m.texto || m.nombre || "";
                const i = full.toLocaleLowerCase().indexOf(q);
                const ini = Math.max(0, i - 30);
                t.append(document.createTextNode((ini ? "…" : "") + full.slice(ini, i)));
                t.append(el("mark", "", full.slice(i, i + q.length)));
                t.append(document.createTextNode(full.slice(i + q.length, i + q.length + 80)));
                b.append(t);
                res.append(b);
            }
        };
        inp.oninput = pintar;
        pintar();
        inp.focus();
    }
    $("find").onclick = buscarEnChat;

    // ───────────────────────── enviar desde el Driver (como enlace con permiso de ver)
    async function elegirDriver() {
        if (!boot.driver || !actual) return;
        const c = modal("Enviar desde el Driver", "wa-modal-lista wa-modal-drv");
        const tabs = el("div", "wa-tabs");
        const ruta = el("div", "wa-drv-ruta");
        const s = el("label", "wa-search-box");
        const inp = el("input");
        inp.type = "search";
        inp.placeholder = "Buscar en el Driver";
        s.append(ic("search"), inp);
        const caja = el("div", "wa-pick");
        const pie = el("div", "wa-pick-pie");
        const leyenda_ = el("input", "wa-pick-leyenda");
        leyenda_.placeholder = "Añade un comentario";
        leyenda_.maxLength = 2000;
        const enviarB = el("button", "wa-send");
        enviarB.type = "button";
        enviarB.append(ic("send-horizontal"));
        enviarB.setAttribute("aria-label", "Enviar");
        const cuenta = el("span", "wa-pick-cuenta");
        pie.append(cuenta, leyenda_, enviarB);
        pie.hidden = true;
        c.append(tabs, s, ruta, caja);
        c.parentElement.append(pie);
        c.parentElement.querySelector(".wa-modal-titulo").append(el("small", "wa-modal-sub", "La otra persona recibirá un enlace con permiso para ver" + (boot.admin ? "" : " (si ya tiene acceso)") + "."));
        const elegidos = new Map();
        const vistas = boot.admin ? [["unidad", "Mi unidad"], ["recientes", "Recientes"], ["compartido", "Compartidos"]] : [["compartido", "Compartido conmigo"], ["recientes", "Recientes"]];
        let vista = vistas[0][0], pila = [];
        for (const [k, t] of vistas) {
            const b = boton("wa-tab", t, () => {
                vista = k;
                pila = [];
                inp.value = "";
                cargarDrv();
            });
            b.dataset.v = k;
            tabs.append(b);
        }
        const actualizarPie = () => {
            pie.hidden = !elegidos.size;
            cuenta.textContent = elegidos.size === 1 ? "1 seleccionado" : elegidos.size + " seleccionados";
        };
        async function cargarDrv() {
            tabs.querySelectorAll(".wa-tab").forEach((b) => b.classList.toggle("activo", b.dataset.v === vista && !pila.length && !inp.value.trim()));
            caja.replaceChildren(el("p", "wa-vacio-txt", "Cargando…"));
            const q = inp.value.trim();
            const url = boot.driver + "/api/lista?" + (q ? "vista=buscar&q=" + encodeURIComponent(q) : pila.length ? "carpeta=" + pila[pila.length - 1].id : "vista=" + vista);
            try {
                const j = await api(url, "GET", null, true);
                ruta.replaceChildren();
                if (pila.length) {
                    ruta.append(boton("wa-link-btn", [ic("arrow-left"), "Atrás"], () => {
                        pila.pop();
                        cargarDrv();
                    }));
                    ruta.append(el("span", "wa-trunc", pila.map((p) => p.nombre).join(" › ")));
                }
                caja.replaceChildren();
                const items = j.items.filter((i) => !i.eliminado).sort((a, b) => (a.tipo === b.tipo ? a.nombre.localeCompare(b.nombre) : a.tipo === "carpeta" ? -1 : 1));
                if (!items.length) caja.append(el("p", "wa-vacio-txt", q ? "Sin resultados." : "Esta carpeta está vacía."));
                for (const i of items) {
                    const f = el("div", "wa-pick-fila");
                    const cb = el("input");
                    cb.type = "checkbox";
                    cb.className = "wa-check";
                    cb.checked = elegidos.has(i.id);
                    cb.setAttribute("aria-label", "Elegir " + i.nombre);
                    cb.onchange = () => {
                        if (cb.checked && elegidos.size >= 10) {
                            cb.checked = false;
                            return toast("Puede enviar 10 elementos a la vez como máximo.", true);
                        }
                        cb.checked ? elegidos.set(i.id, i) : elegidos.delete(i.id);
                        actualizarPie();
                    };
                    const icono = el("span", "wa-drv-ic" + (i.tipo === "carpeta" ? " carpeta" : ""));
                    if (i.mini) {
                        const im = new Image();
                        im.src = i.mini;
                        im.alt = "";
                        im.loading = "lazy";
                        icono.append(im);
                    } else icono.append(ic(i.tipo === "carpeta" ? "folder" : i.clase === "video" ? "video" : i.clase === "imagen" ? "image" : i.clase === "audio" ? "music" : "file-text"));
                    const t = el("span", "wa-pick-txt");
                    t.append(el("strong", "wa-trunc", i.nombre), el("small", "", i.tipo === "carpeta" ? "Carpeta" : [String(i.ext || "").toUpperCase(), peso(i.tamano)].filter(Boolean).join(" · ")));
                    f.append(cb, icono, t);
                    if (i.tipo === "carpeta") {
                        const entrar = boton("wa-ib", ic("chevron-right"), () => {
                            pila.push({ id: i.id, nombre: i.nombre });
                            inp.value = "";
                            cargarDrv();
                        }, "Abrir carpeta");
                        f.append(entrar);
                        t.style.cursor = "pointer";
                        t.onclick = () => entrar.click();
                        icono.onclick = () => entrar.click();
                    } else {
                        t.onclick = () => cb.click();
                        icono.onclick = () => cb.click();
                    }
                    caja.append(f);
                }
            } catch (e) {
                caja.replaceChildren(el("p", "wa-vacio-txt", e.message));
            }
        }
        let tq;
        inp.oninput = () => {
            clearTimeout(tq);
            tq = setTimeout(cargarDrv, 300);
        };
        enviarB.onclick = async () => {
            enviarB.disabled = true;
            try {
                await api("/" + actual + "/driver", "POST", { items: [...elegidos.keys()], texto: leyenda_.value.trim() });
                cerrarModal();
                await cargar();
                alFinal(true);
                lista().catch(() => {});
            } catch (e) {
                toast(e.message, true);
                enviarB.disabled = false;
            }
        };
        cargarDrv();
    }

    // ───────────────────────── sondeo (cada 3 s con la pestaña visible)
    let sondeoT;
    async function sondeo() {
        clearTimeout(sondeoT);
        if (Date.now() >= esperaHasta) {
            try {
                await lista();
                if (actual) await cargar();
            } catch {
                /* se reintenta en el siguiente ciclo */
            }
        }
        sondeoT = setTimeout(sondeo, document.hidden ? 12000 : 3000);
    }
    document.addEventListener("visibilitychange", () => {
        if (!document.hidden) {
            sondeo();
            marcarLeido();
        }
    });
    addEventListener("pagehide", () => {
        if (grabacion) terminarGrabacion(false);
    });
    // Atajos de WhatsApp Web
    document.addEventListener("keydown", (e) => {
        if (e.ctrlKey && e.altKey && e.key.toLowerCase() === "n") {
            e.preventDefault();
            $("nuevo").click();
        }
        if (e.ctrlKey && e.altKey && e.key === "/") {
            e.preventDefault();
            $("buscar").focus();
        }
    });
    // Abrir un chat desde ?chat=ID o ?usuario=ID (enlaces del sistema)
    (async () => {
        await lista().catch((e) => toast(e.message, true));
        const q = new URLSearchParams(location.search);
        const chat = Number(q.get("chat")), usuario = Number(q.get("usuario"));
        if (chat) {
            const c = chats.find((x) => x.id === chat);
            if (c) abrir(c);
        } else if (usuario) {
            const c = chats.find((x) => x.perfil.id === usuario);
            if (c) abrir(c);
            else
                api("/abrir", "POST", { user_id: usuario })
                    .then(async (r) => {
                        await lista();
                        const n = chats.find((x) => x.id === r.id);
                        if (n) abrir(n);
                    })
                    .catch(() => {});
        }
        sondeo();
    })();
})();
