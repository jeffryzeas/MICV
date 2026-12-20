/* Módulos de reciclaje (antes REI): confirmaciones, avisos y campos llenos. */
(function () {
    'use strict';
    var color = '#0B3C74';

    // Confirmaciones con el diseño del sistema (formularios con data-confirm)
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.getAttribute) return;
        var msg = form.getAttribute('data-confirm');
        if (!msg || form.dataset.confirmado === '1') return;
        e.preventDefault();
        e.stopPropagation();
        Swal.fire({
            title: '¿Confirmar?', text: msg, icon: 'warning', showCancelButton: true,
            confirmButtonText: 'Sí, continuar', cancelButtonText: 'Cancelar',
            confirmButtonColor: color, cancelButtonColor: '#9ca3af', reverseButtons: true
        }).then(function (r) {
            if (r.isConfirmed) { form.dataset.confirmado = '1'; form.submit(); }
        });
    }, true);

    // Campo con datos = borde verde
    function marcarLlenos(scope) {
        (scope || document).querySelectorAll('.rec input, .rec select, .rec textarea').forEach(function (el) {
            if (['checkbox', 'radio', 'file', 'hidden', 'submit', 'button'].indexOf(el.type) >= 0) return;
            var pintar = function () { el.classList.toggle('rei-lleno', (el.value || '').toString().trim() !== ''); };
            pintar();
            el.addEventListener('input', pintar);
            el.addEventListener('change', pintar);
        });
    }
    window.reiMarcarLlenos = marcarLlenos;

    document.addEventListener('DOMContentLoaded', function () {
        marcarLlenos(document);
        var raiz = document.querySelector('.rec');
        if (!raiz || !window.Swal) return;
        if (raiz.dataset.recOk) Swal.fire({ icon: 'success', title: 'Listo', text: raiz.dataset.recOk, confirmButtonColor: color });
        else if (raiz.dataset.recError) Swal.fire({ icon: 'warning', title: 'Atención', text: raiz.dataset.recError, confirmButtonColor: color });
        else if (raiz.dataset.recErrores) Swal.fire({ icon: 'warning', title: 'Revise los datos', text: raiz.dataset.recErrores, confirmButtonColor: color });
    });
})();
