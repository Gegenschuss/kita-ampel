// „Kopieren“ für den Link der Eltern und den Team-Link: legt den Link in die Zwischenablage.
// Ohne dieses Skript bleibt der Knopf versteckt, und der Link lässt sich im Feld
// von Hand markieren. Keine Bibliothek, nichts von außen.
(function () {
  'use strict';

  var knoepfe = document.querySelectorAll('button[data-kopieren]');
  Array.prototype.forEach.call(knoepfe, function (knopf) {
    var feld = document.getElementById(knopf.getAttribute('data-kopieren'));
    if (!feld) {
      return;
    }
    var text = knopf.textContent;
    knopf.setAttribute('aria-live', 'polite');
    knopf.hidden = false;

    feld.addEventListener('focus', function () {
      feld.select();
    });

    function gemeldet(meldung) {
      knopf.textContent = meldung;
      window.setTimeout(function () {
        knopf.textContent = text;
      }, 2000);
    }

    function altWeg() {
      feld.focus();
      feld.select();
      feld.setSelectionRange(0, feld.value.length);
      var ok = false;
      try {
        ok = document.execCommand('copy');
      } catch (fehler) {
        ok = false;
      }
      gemeldet(ok ? 'Kopiert' : 'Bitte von Hand kopieren');
    }

    knopf.addEventListener('click', function () {
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(feld.value).then(function () {
          gemeldet('Kopiert');
        }, altWeg);
      } else {
        altWeg();
      }
    });
  });
})();
