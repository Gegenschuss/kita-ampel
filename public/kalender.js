// Kalender der Leitung: Punkte per Klick und per Ziehen setzen und entfernen.
// Es gibt keine Auswahl: beginnt die Bewegung auf einem leeren Tag, wird
// markiert, beginnt sie auf einem Punkt, wird entfernt.
// Ohne dieses Skript zeigt die Seite die Tabelle nur an; zum Ändern gibt es
// darunter das Formular. Keine Bibliothek, nichts von außen.
(function () {
  'use strict';

  var tabelle = document.querySelector('table.raster');
  if (!tabelle || !window.fetch || !window.URLSearchParams) {
    return;
  }
  document.documentElement.classList.add('js');

  var schutz = tabelle.getAttribute('data-schutz') || '';
  var meldung = document.getElementById('raster-meldung');
  var zug = null;

  function zelleVon(element) {
    while (element && element !== tabelle) {
      if (element.nodeName === 'TD' && element.hasAttribute('data-d')) {
        return element;
      }
      element = element.parentNode;
    }
    return null;
  }

  function artVon(zelle) {
    return zelle.classList.contains('abwesend') ? 'abwesend' : 'frei';
  }

  function setze(zelle, art) {
    zelle.classList.remove('abwesend');
    var text = zelle.querySelector('.nur-lesen');
    if (art === 'frei') {
      if (text) { zelle.removeChild(text); }
      return;
    }
    zelle.classList.add(art);
    if (!text) {
      text = document.createElement('span');
      text.className = 'nur-lesen';
      zelle.appendChild(text);
    }
    text.textContent = art;
  }

  function sagen(text) {
    if (!meldung) { return; }
    meldung.textContent = text;
    meldung.hidden = text === '';
  }

  /** Die Zellen der Zeile zwischen zwei Zellen, beide eingeschlossen. */
  function strecke(z) {
    var a = z.zellen.indexOf(z.start);
    var b = z.zellen.indexOf(z.ende);
    return z.zellen.slice(Math.min(a, b), Math.max(a, b) + 1);
  }

  function zeichnen() {
    zug.zellen.forEach(function (zelle) { zelle.classList.remove('zug', 'weg'); });
    strecke(zug).forEach(function (zelle) {
      zelle.classList.add('zug');
      if (zug.art === 'frei') { zelle.classList.add('weg'); }
    });
  }

  function speichern(zeile, zellen, art) {
    var vorher = zellen.map(artVon);
    zellen.forEach(function (zelle) {
      setze(zelle, art);
      zelle.classList.add('wartet');
    });
    var fertig = function () {
      zellen.forEach(function (zelle) { zelle.classList.remove('wartet'); });
    };
    var zurueck = function (text) {
      fertig();
      zellen.forEach(function (zelle, i) { setze(zelle, vorher[i]); });
      sagen(text + ' Die Markierung wurde nicht gespeichert.');
    };
    var daten = new URLSearchParams();
    daten.set('schutz', schutz);
    daten.set('antwort', 'json');
    daten.set('aktion', 'abwesend_setzen');
    daten.set('kind_id', zeile.getAttribute('data-kind'));
    daten.set('von', zellen[0].getAttribute('data-d'));
    daten.set('bis', zellen[zellen.length - 1].getAttribute('data-d'));
    daten.set('art', art);
    fetch('/admin', { method: 'POST', body: daten, credentials: 'same-origin' })
      .then(function (antwort) { return antwort.json(); })
      .then(function (ergebnis) {
        if (ergebnis && ergebnis.ok) {
          fertig();
          sagen('');
          // Die Liste unten steht noch auf dem Stand vom Laden der Seite: das sagen.
          if (document.getElementById('liste-alt')) {
            document.getElementById('liste-alt').hidden = false;
          }
        } else {
          zurueck(ergebnis && ergebnis.text ? ergebnis.text : 'Das hat nicht geklappt.');
        }
      })
      .catch(function () {
        zurueck('Keine Verbindung zum Server.');
      });
  }

  tabelle.addEventListener('pointerdown', function (ereignis) {
    if (ereignis.pointerType === 'mouse' && ereignis.button !== 0) {
      return;
    }
    var zelle = zelleVon(ereignis.target);
    if (!zelle || zug) {
      return;
    }
    var zeile = zelle.parentNode;
    zug = {
      zeile: zeile,
      zellen: Array.prototype.slice.call(zeile.querySelectorAll('td[data-d]')),
      start: zelle,
      ende: zelle,
      // Der erste Tag entscheidet: leer = markieren, Punkt = entfernen.
      art: artVon(zelle) === 'frei' ? 'abwesend' : 'frei',
      finger: ereignis.pointerType !== 'mouse'
    };
    if (!zug.finger) {
      // Mit der Maus: kein Markieren von Text beim Ziehen.
      ereignis.preventDefault();
    }
    zeichnen();
  });

  document.addEventListener('pointermove', function (ereignis) {
    if (!zug || zug.finger) {
      // Mit dem Finger schiebt Ziehen die Tabelle; gesetzt wird nur der angetippte Tag.
      return;
    }
    var zelle = zelleVon(document.elementFromPoint(ereignis.clientX, ereignis.clientY));
    if (zelle && zelle.parentNode === zug.zeile && zelle !== zug.ende) {
      zug.ende = zelle;
      zeichnen();
    }
  });

  function ende(abbrechen) {
    if (!zug) {
      return;
    }
    var z = zug;
    zug = null;
    z.zellen.forEach(function (zelle) { zelle.classList.remove('zug', 'weg'); });
    if (abbrechen) {
      return;
    }
    speichern(z.zeile, strecke(z), z.art);
  }

  document.addEventListener('pointerup', function () { ende(false); });
  document.addEventListener('pointercancel', function () { ende(true); });
  window.addEventListener('blur', function () { ende(true); });
})();
