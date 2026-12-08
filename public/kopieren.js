// „Kopieren“ für den Link der Eltern und den Team-Link: legt den Link in die Zwischenablage.
// Der Link steht in einem Feld (Team-Link) oder als Text (Link der Eltern). Ohne dieses
// Skript bleibt der Knopf versteckt, und der Link lässt sich von Hand markieren.
// Keine Bibliothek, nichts von außen.
(function () {
  'use strict';

  var knoepfe = document.querySelectorAll('button[data-kopieren]');
  Array.prototype.forEach.call(knoepfe, function (knopf) {
    var feld = document.getElementById(knopf.getAttribute('data-kopieren'));
    if (!feld) {
      return;
    }
    var istFeld = feld.tagName === 'INPUT' || feld.tagName === 'TEXTAREA';
    var text = knopf.textContent;
    knopf.setAttribute('aria-live', 'polite');
    knopf.hidden = false;

    function inhalt() {
      return istFeld ? feld.value : feld.textContent.trim();
    }

    function markieren() {
      if (istFeld) {
        feld.focus();
        feld.select();
        feld.setSelectionRange(0, feld.value.length);
        return;
      }
      var auswahl = window.getSelection();
      var bereich = document.createRange();
      bereich.selectNodeContents(feld);
      auswahl.removeAllRanges();
      auswahl.addRange(bereich);
    }

    if (istFeld) {
      feld.addEventListener('focus', function () {
        feld.select();
      });
    }

    function gemeldet(meldung) {
      knopf.textContent = meldung;
      window.setTimeout(function () {
        knopf.textContent = text;
      }, 2000);
    }

    function altWeg() {
      markieren();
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
        navigator.clipboard.writeText(inhalt()).then(function () {
          gemeldet('Kopiert');
        }, altWeg);
      } else {
        altWeg();
      }
    });
  });
})();
