(() => {
    const link = document.getElementById("jz-chat-notificacion"),
        badge = document.getElementById("jz-chat-contador");
    if (!link) return;
    let busy = false;
    async function refresh() {
        if (document.hidden || busy) return;
        busy = true;
        try {
            const r = await fetch(link.dataset.url, {
                headers: { Accept: "application/json" },
                cache: "no-store",
            });
            if (!r.ok) return;
            const j = await r.json();
            badge.hidden = !j.total;
            badge.textContent = j.total > 99 ? "99+" : j.total;
            link.setAttribute("aria-label", j.total + " mensajes sin leer");
            document.querySelectorAll("[data-chat-total]").forEach((b) => {
                b.hidden = !j.total;
                b.textContent = badge.textContent;
            });
            // Tarjeta de mensajes del panel: quién escribió y qué.
            const aviso = document.getElementById("jz-chat-tarjeta");
            if (aviso) {
                const nuevo = j.chats.find((c) => c.nuevos > 0);
                aviso.classList.toggle("con-nuevos", !!nuevo);
                aviso.querySelector("[data-chat-texto]").textContent = nuevo
                    ? nuevo.nombre + ": " + (nuevo.ultimo || "le envió un mensaje")
                    : aviso.dataset.vacio;
            }
        } catch {
        } finally {
            busy = false;
        }
    }
    refresh();
    setInterval(refresh, 10000);
    document.addEventListener("visibilitychange", refresh);
})();
