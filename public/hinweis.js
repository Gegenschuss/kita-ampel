// Der Hinweis oben auf der Eltern-Seite („Neu hier?“ mit Link auf den Rundgang
// der Demo). Er erscheint je Gerät einmal: beim ersten Öffnen merkt sich der
// Browser, dass er da war (localStorage, kein Cookie, nichts auf dem Server);
// ✕ schließt ihn gleich. Ohne dieses Skript bleibt er versteckt. Keine
// Bibliothek, nichts von außen.
(function () {
  'use strict';

  var hinweis = document.getElementById('rundgang-hinweis');
  if (!hinweis) {
    return;
  }
  var schluessel = 'kita-ampel-rundgang-hinweis';
  try {
    if (window.localStorage.getItem(schluessel) !== null) {
      return;
    }
    window.localStorage.setItem(schluessel, '1');
  } catch (fehler) {
    // Kann sich der Browser nichts merken, käme der Hinweis jedes Mal: dann lieber keiner.
    return;
  }
  hinweis.hidden = false;

  var zu = hinweis.querySelector('.zu');
  if (zu) {
    zu.addEventListener('click', function (ereignis) {
      ereignis.preventDefault();
      hinweis.hidden = true;
    });
  }
})();
