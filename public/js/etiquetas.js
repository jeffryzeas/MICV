/* Mi CV — vincula cada <label> con su campo para lectores de pantalla y clic en la etiqueta. */
(function () {
  'use strict';
  var n = 0, CAMPOS = 'input:not([type=hidden]):not([type=submit]):not([type=button]),select,textarea';
  function vincular(raiz) {
    (raiz || document).querySelectorAll('label:not([for])').forEach(function (lb) {
      if (lb.querySelector(CAMPOS)) return;                       // ya envuelve su campo
      var c = lb.nextElementSibling;
      if (c && !c.matches(CAMPOS)) c = c.querySelector(CAMPOS);   // campo dentro del siguiente contenedor
      if (!c && lb.parentElement) {                               // primer campo del mismo bloque
        var hijos = lb.parentElement.querySelectorAll(CAMPOS);
        if (hijos.length === 1) c = hijos[0];
      }
      if (!c || c.labels && c.labels.length) return;
      if (!c.id) c.id = 'jz-campo-' + (++n);
      lb.htmlFor = c.id;
    });
    // Campos sin etiqueta visible: usar el placeholder o el título como nombre accesible.
    (raiz || document).querySelectorAll(CAMPOS).forEach(function (c) {
      if ((c.labels && c.labels.length) || c.getAttribute('aria-label') || c.getAttribute('aria-labelledby')) return;
      var t = c.getAttribute('placeholder') || c.getAttribute('title');
      if (t) c.setAttribute('aria-label', t);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { vincular(); });
  else vincular();
  window.jzVincularEtiquetas = vincular;
})();
