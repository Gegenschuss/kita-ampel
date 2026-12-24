# Kita-Ampel: Handbuch

Die ganze Beschreibung der App für alle, die sie betreiben, prüfen oder weiterbauen. Kurz vorgestellt wird sie in der
[README](../README.md). Pfade in `Code-Schrift` und alle Befehle gelten vom Hauptordner des Repositorys aus.

## Überblick

Kleine Web-App für eine Kita-Elterninitiative. An Tagen mit Notbetreuung zeigt sie, welche Kinder einen sicheren Platz
haben. Eltern geben Plätze ab oder belegen einen Notplatz, die Leitung löst den Tag aus und sperrt ihn.

PHP mit einer SQLite-Datei. Keine Abhängigkeiten von außen: kein Composer, kein Build-Schritt, keine Dateien von fremden
Servern. JavaScript gibt es nur in drei eigenen Dateien vom selben Server, ohne Bibliothek:
`public/kalender.js` für das Klicken und Ziehen auf der Seite „Abwesend“ der Leitung, `public/kopieren.js` für „Kopieren“ beim Link
für die Eltern und beim Team-Link (ohne Skript lässt sich der Link von Hand markieren) und `public/hinweis.js` für den Hinweis
„Neu hier?“ oben auf der Eltern-Seite (ohne Skript kein Hinweis). Alle anderen Seiten kommen ohne aus.

## So sieht es aus

Alle Bilder zeigen erfundene Beispieldaten (Montag, 7. Dezember 2026, 07:30; Rot von Montag bis Mittwoch, Gelb am
Donnerstag). Wer klicken will, öffnet die Demo nach dem Herunterladen mit einem Doppelklick auf
`docs/demo/index.html` im Browser: feste Seiten ohne PHP und ohne Netz, nichts wird gespeichert. Es sind zwei Demos,
jede mit eigenem Start und eigener Leiste oben, am Ende der Leiste ein kleiner Link zur anderen:

- Die [Demo für Eltern](demo/index.html) zeigt nur die Seite der Eltern (Rot, Gelb, Grün). Den Link kannst du den
  Eltern geben.
- Die [Demo für Leitung und Technik](demo/leitung-tag.html) führt in der Leiste zur Leitung (Tag, Kinder, Abwesend,
  Einstellungen, Aushang), zum [Team](demo/team.html) und zur Technik.

Oben auf jeder Startseite stehen zwei, drei Zeilen „Probier mal“, danach klickt man frei herum. Rundgänge gibt es keine
mehr: die App erklärt sich mit „So geht's“, den Fragen und Antworten und den Hilfe-Texten selbst.

**Eltern-Seite auf dem Handy:** Ampel Rot mit der Leiste der Tage; ein späterer roter Tag desselben
Zeitraums; Gelb und Grün.

<p>
<img src="bilder/handy-eltern-rot.png" width="200" alt="Eltern-Seite, Ampel Rot, Leiste der Tage">
<img src="bilder/handy-eltern-spaeter.png" width="200" alt="Eltern-Seite eines späteren roten Tages">
<img src="bilder/handy-eltern-gelb.png" width="200" alt="Eltern-Seite, Ampel Gelb">
<img src="bilder/handy-eltern-gruen.png" width="200" alt="Eltern-Seite, Ampel Grün">
</p>

**Leitung auf dem Handy:** die Seite „Tag“ mit der Karte „Link für die Eltern“.

<img src="bilder/handy-leitung-tag.png" width="200" alt="Seite Tag der Leitung mit dem Link für die Eltern">

**Am Rechner:** Eltern-Seite, Seite „Tag“ der Leitung, Einstellungen und Technik.

![Eltern-Seite am Rechner](bilder/rechner-eltern-rot.png)
![Seite Tag der Leitung am Rechner](bilder/rechner-leitung-tag.png)
![Einstellungen der Leitung am Rechner](bilder/rechner-leitung-einstellungen.png)
![Technik am Rechner](bilder/rechner-technik.png)

## Demo und Bilder neu erzeugen

Nach einer Änderung an den Seiten:

```bash
php docs/demo-erzeugen.php
```

Das Skript spielt `bin/beispieldaten.php` in eine Wegwerf-Datenbank in einem neuen Temp-Ordner ein, spielt mit fester
Uhr einen festen Ablauf durch und schreibt die Seiten, wie die App sie ausgibt, nach `docs/demo/`: Links zeigen auf die
festen Dateien, Formulare schicken nichts ab, Skripte fallen weg, oben steht „Demo, nichts wird gespeichert.“ mit der
Leiste der Demo, zu der die Seite gehört (`DEMO_TEILE`, `DEMO_LEISTE`): bei den Eltern Rot, Gelb, Grün; bei Leitung
und Technik die Leitung, das Team und die Technik; am Ende ein kleiner Link zur anderen Demo. Datenschutz und Impressum
gehören zu beiden und nennen oben nur die zwei Demos. Jede Startseite zeigt unter der Leiste einen gelben Kasten mit zwei,
drei Zeilen „Probier mal“ (`DEMO_PROBIER_MAL`) und dem Weg zur anderen Demo. Den Hinweis „Neu hier?“ der Eltern-Seite
zeigt die Demo nicht: er verweist ja auf sie selbst. Die alten Seiten der früheren Rundgänge (`rundgang-1.html` bis
`rundgang-6.html`, `rundgang-eltern-1.html`, `rundgang-leitung-1.html`, `rundgang-technik-1.html` und folgende) leiten ohne
Skript auf die Startseite ihrer Demo weiter (`DEMO_ALTE_RUNDGAENGE`), damit alte Links nicht ins Leere gehen.
Fehlt eine Stelle, an der das Skript etwas einsetzt (etwa den Kasten unter der Leiste), bricht es ab und nennt
die Stelle. Danach macht
ein Browser ohne Fenster, der schon auf dem Rechner ist (zuerst `chrome-headless-shell`, sonst Chrome oder Chromium,
ein anderer über `NB_CHROME`), Bildschirmfotos der festen Dateien nach `docs/bilder/`, ohne die Leiste der Demo und ohne den Kasten der Startseiten (`docs/demo-bild.php`), so wie die App wirklich aussieht; fehlt der Browser, bleiben die alten Bilder
und das Skript sagt es. `php docs/demo-erzeugen.php --ohne-bilder` erzeugt nur die Demo. Ein zweiter Lauf ändert nichts, auch nicht an einem anderen
Tag oder auf einem anderen Rechner (feste Uhr auch fürs Aufräumen, feste Links, feste PHP-Version auf der Seite Technik, kein Zufall); den Temp-Ordner nennt das Skript am Ende, er bleibt liegen.
`php docs/demo-erzeugen.php --ziel=ORDNER` schreibt die Demo in einen anderen Ordner (ohne Bilder). So prüft
`tests/test_demo.php`, dass `docs/demo/` zum Stand der App passt: Ist eine Datei anders, ist der Test rot und nennt sie;
dann die Demo neu erzeugen und mit committen. Kommt in der App eine Seite dazu, gehört sie in die Leiste der Demo
(`DEMO_LEISTE`) und in die Liste der Seiten im Test (`DEMO_APP_SEITEN`), sonst ist der Test rot.

## Lokal starten

```bash
php -S localhost:8080 -t public
```

Danach im Browser:

- Leitung: `http://localhost:8080/admin`. Beim ersten Start legt man dort das Admin-Passwort fest (mindestens 10 Zeichen,
  nicht zu leicht zu erraten;
  das geht nur lokal, live kommt es aus der Env-Datei).
- Eltern: nur mit dem Link des Tages, `http://localhost:8080/l/XXXX-XXXX`. Die Leitung findet ihn oben auf
  ihrer Seite „Tag“; `php bin/beispieldaten.php` gibt ihn am Ende aus. `http://localhost:8080/` allein zeigt nur die
  offene Ampel (Farbe, ohne Namen), bis das Gerät einen gültigen Link geöffnet hat.
- Technik: `http://localhost:8080/technik`. Beim ersten Start legt man dort das Passwort der Technik fest (mindestens
  14 Zeichen, nicht zu leicht zu erraten, nicht dasselbe wie das der Leitung; das geht nur lokal, live kommt es aus der
  Env-Datei).

Die Datenbank entsteht beim ersten Aufruf von selbst in `data/app.sqlite` (steht in `.gitignore`).

Mit dem Ordner der Kita (Logo, Name, siehe unten) startet man so (mit vollem Pfad, denn der Server von PHP arbeitet in `public/`):

```bash
APP_KITA_DIR="$PWD/kita-beispiel" php -S localhost:8080 -t public
```

## Ordner der Kita

Was nur zu einer bestimmten Kita gehört, steht nicht im Repository, sondern in einem eigenen Ordner außerhalb davon. Die
App findet ihn über die Umgebungsangabe `APP_KITA_DIR` (auf dem Server neben den Daten, siehe `server/README.md`).
Darin liegen:

- `logo.png`: das Logo. Die App zeigt es oben auf jeder Seite (Breite und Höhe aus der Datei) und gibt es unter der
  festen Adresse `/logo.png` aus; über diese Adresse kommt nie eine andere Datei heraus. Ein Logo, das die Technik auf
  ihrer Seite hochlädt, geht vor (siehe unten).
- `kita.txt`: Zeilen `NAME=wert`. `NAME` ist der Name der Kita (Bildtext des Logos), `GEBAUT` ein eigener Satz der
  Kita, etwa wer sich dort um die Technik kümmert (unten auf der Seite „Datenschutz“, siehe dort). Zeilen mit `#` zählen
  nicht. Aus dem Ordner wird nur gelesen, nie Code ausgeführt.
- `woerter.txt` (freiwillig, nur für den Test): Wörter, die nie im Repository stehen dürfen (Name der Kita samt Teilen,
  Gruppen, Verein, Personen), eine Zeile je Wort.
- `kinder.txt` (freiwillig, nur für den Test): die Vornamen der echten Kinder, einer je Zeile (leere Zeilen und Zeilen
  mit `#` vorn zählen nicht). Keiner davon darf im Repository stehen; der Test meldet nur die Dateien, nie einen Namen.

Ohne Angabe, ohne Ordner oder wenn eine Datei fehlt, leer oder kaputt ist, läuft die App trotzdem: kein Logo, der
neutrale Name „Kita“, kein eigener Satz der Kita. Eine Vorlage mit erfundenem Namen liegt in `kita-beispiel/`.

**Logo hochladen:** Die Technik kann auf `/technik` (Karte „Logo“) ein eigenes Logo hochladen oder wieder entfernen.
Angenommen wird nur PNG oder JPEG, erkannt am Inhalt der Datei (nicht am Namen), höchstens 500 KB
(`NB_LOGO_MAX_BYTES` in `src/kern.php`). Es liegt nicht im Ordner der Kita, sondern im Datenordner der App
(`APP_DATA_DIR`) unter dem festen Namen `logo-hochgeladen.png` oder `logo-hochgeladen.jpg`; so übersteht es das
Einspielen, das den Ordner der Kita jedes Mal neu schreibt. Ein hochgeladenes Logo geht vor `logo.png` aus dem Ordner
der Kita; nach „Entfernen“ gilt wieder das aus dem Ordner. Die Adresse bleibt `/logo.png` (mit dem passenden Typ, auch
bei JPEG). Der Ordner der Kita bleibt für die App nur zum Lesen.

**Favicon hochladen:** Auf derselben Karte lädt die Technik ein Favicon hoch oder entfernt es: das kleine Symbol im Tab
des Browsers und bei den Lesezeichen. Angenommen wird ein PNG (quadratisch, 32 bis 512 Bildpunkte) oder eine ICO-Datei
(1 bis 10 quadratische Bilder von 16 bis 256 Bildpunkten, jedes ein PNG oder BMP, keine Cursor-Datei), höchstens 200 KB,
erkannt am Kopf der Datei, nicht am Namen (`nb_favicon_pruefen()` in `src/kern.php`). Es liegt wie das hochgeladene
Logo im Datenordner, als `favicon.png` oder `favicon.ico`, immer nur eine Datei, und übersteht so das Einspielen. Die
App gibt es unter `/favicon.ico` und `/favicon.png` mit seinem echten Typ aus, ohne Cookie; jede Seite nennt es im Kopf.
Ein PNG ab 180 Bildpunkten ist auch das Symbol für den Home-Bildschirm am Handy (`apple-touch-icon`, Adresse
`/apple-touch-icon.png`); bei einer ICO-Datei oder einem kleineren PNG sagt die Seite der Technik, dass es dafür nicht
reicht. Ohne Favicon sieht alles aus wie vorher.

**App der Leitung:** Die Seiten unter `/admin` (außer dem Aushang) nennen ein Manifest (`/admin/app.webmanifest`, ohne Anmeldung, ohne
Cookie, nichts aus der Datenbank; Name „Kita-Ampel – Leitung“, Start `/admin`). Damit legt die Leitung ihre Seite wie
eine App aufs Handy: am iPhone in Safari „Teilen“ und „Zum Home-Bildschirm“, an Android im Menü von Chrome „Zum
Startbildschirm hinzufügen“ bzw. „App installieren“. Das Symbol ist das PNG-Favicon (am besten 512 Bildpunkte, mit
vollem Hintergrund: am iPhone wird ein durchsichtiger schwarz). Die Anmeldung der Leitung gilt weiter nur, bis der
Browser schließt; in der App kann sie darum neu nötig sein. Eltern, Technik und „Datenschutz“ bekommen kein Manifest.

`tests/test_trennung.php` prüft, dass kein Verweis auf eine Nachricht im Chat oder eine Karte, kein `public/logo.png`
und keines der Wörter aus dem Ordner der Kita im Repository steht. Die Wörter und die Vornamen aus `kinder.txt` nimmt er
ohne weitere Angabe aus `privat/kita/` im Haupt-Projektordner, auch beim Lauf aus einer Arbeitskopie (`git worktree`).
Gibt es den Ordner nicht, prüft er nur das Übrige und sagt es. Erlaubt ist nur der volle Name, wer die App gebaut hat
(`NB_GEBAUT_VON` in `tests/run.php`, er steht im README beim Copyright, im Code der App nicht); der Vorname
allein schlägt weiter an. Einen anderen Ordner nennt man beim Start:

```bash
APP_KITA_DIR=/pfad/zum/ordner/der/kita php tests/run.php
```

Er muss **außerhalb** des Repositorys liegen; nur `privat/kita/` darf darin liegen (Git nimmt `privat/` aus). Liegt er
sonst irgendwo darin (auch in einem Unterordner, den Git nicht mitführt), überspringt der Test die Suche nach den
Wörtern und den Vornamen aus `kinder.txt` und sagt es nur als Hinweis.

Die übrigen Tests laufen nie gegen diesen Ordner, sondern gegen `kita-beispiel/` oder einen Wegwerf-Ordner.

## Hilfe der Leitung

Auf den Seiten der Leitung steht an jeder Karte ein „?“. Es öffnet ein kleines Fenster mit einer kurzen Erklärung
(ein Popover des Browsers, ohne JavaScript; Esc, ein Tipp daneben oder „Schließen“ machen es zu). Alle Texte und der
Satz oben auf jeder Seite stehen an einer Stelle: `Ansicht::hilfeTexte()` und `Ansicht::seitenZweck()` in
`src/Ansicht.php`. Zahlen darin (Schließzeit, Plätze, Minuten, Versuche) kommen aus den Einstellungen und dem Code.

## So geht's je Rolle

Beim ersten Öffnen der Eltern-Seite steht oben ein kleiner Hinweis: „Neu hier? Probier die Demo aus.“
Der Link öffnet die öffentliche Demo für Eltern in einem neuen Tab (`Ansicht::DEMO_ELTERN`). Der Hinweis
kommt je Gerät einmal: `public/hinweis.js` zeigt ihn nur, wenn sich der Browser noch nichts gemerkt hat, und merkt
es sich gleich (`localStorage`, kein Cookie, nichts auf dem Server); ✕ schließt ihn. Ohne Skript bleibt er versteckt.
Die Seite „Datenschutz“ sagt das in einem Satz.

Wer die App benutzt, findet auf der eigenen Seite eine kurze Anleitung, auch ohne die Demo: eine zugeklappte Zeile
„So geht’s“ (`<details>`, ohne Skript) mit nummerierten Schritten in du-Form.

- **Eltern:** unten auf ihrer Seite, bei Grün, Gelb und Rot, vor „Fragen und Antworten“ und „Mitteilung aufs Handy
  bei Rot“: was die Farben heißen, der Link bei Rot, das Kind wählen, „Platz abgeben“, „Platz tauschen …“ oder
  „Platz direkt weitergeben an …“, ohne Platz „Freien Platz nehmen“ bzw. „Für einen freien Platz anmelden“ (mit der
  üblichen Zeit aus „Anmelden bis“). Ist Ntfy eingeschaltet, springt der letzte Schritt zur Anleitung für die
  Mitteilung aufs Handy (`#ntfy`).
- **Leitung:** nur auf der Seite „Tag“, unter dem Satz zum Zweck, in zwei Teilen: „Einmal einrichten“ (Kinder,
  Einstellungen, Eltern-Passwort, Team-Link) und „Im Alltag“ (Abwesend, Gelb, Auslösen, Plätze senken oder „Rot
  aufheben“, „Tag sperren und zählen“), dazu der Hinweis auf das „?“ an jeder Karte.
- **Technik:** oben auf `/technik`, „Einrichten in 5 Schritten“ (Adresse für die Eltern, Mail, Ntfy, Logo und
  Farben, Datensicherung) und was zu tun ist, wenn die Leitung ihr Passwort vergessen hat.

Die Texte stehen an einer Stelle: `Ansicht::soGehtsTexte()` in `src/Ansicht.php`, neben den Hilfetexten. Plätze,
Schließzeit, „Anmelden bis“, Art der Vergabe, Mail, Ntfy und versteckte Namen kommen aus den Einstellungen. Die
Team-Seite hat keine Anleitung.

## Beispieldaten einspielen

```bash
php bin/beispieldaten.php
```

Legt die Gruppen Eulen und Igel (U3) und Füchse (Ü3) mit Beispiel-Kindern an (gewöhnliche Vornamen, die Zuordnung ist erfunden) und gibt am Ende den Link von heute für
die Eltern aus (nur der Teil ab `/l/`; davor gehört die Adresse, unter der die App läuft). Läuft nur, solange noch keine
Kinder in der Datenbank stehen. Neu anfangen: den Ordner `data/` löschen.

## Link für die Eltern

Die Eltern-Seite öffnet sich nur mit dem **Link des Tages**:

- **Ohne gültigen Zugang** zeigt die Hauptadresse `/` die **offene Ampel** (`Web::elternOffen`, `Ansicht::elternOffen`):
  die Farbe für heute mit dem Text wie auf der Eltern-Seite, bei Gelb den Hinweis der Leitung, darüber die Leiste der
  Tage, für die die Leitung schon Rot oder Gelb gesetzt hat (`/?tag=…`, wie die Reiter der Eltern-Seite). Bei Rot steht
  dort „Achtung! Ampel auf Rot. Checkt eure Mails!“ (`Ansicht::OFFEN_ROT_SATZ`, gleich `Ntfy::TEXT_VORGABE`) und welcher
  Bereich ausgelöst ist. Darunter der Satz „Die Plätze und „Mein Kind“ siehst du nur mit dem Link von heute …“ und, wenn
  Ntfy eingerichtet und eingeschaltet ist, der Hinweis, dass die Anleitung auf der Seite mit dem Link steht. **Die Farbe sieht jeder, der die Adresse
  kennt.** Keine Namen, Kinder, Gruppen, Kommentare, Platz-Zahlen, kein Formular, kein Skript, kein Cookie; die
  Datenbank bleibt unberührt. Suchmaschinen bleiben ausgesperrt (siehe „Sicherheit“).
- **Mit Eltern-Passwort** liegt auch die offene Ampel dahinter: `/` ohne Zugang zeigt sie nur einem Gerät, das das
  Passwort schon kennt (Cookie `nb_p` aus einem früheren Öffnen mit Link; ändert die Leitung das Passwort, passt es nicht
  mehr). Sonst zeigt `/` die gesperrte Seite mit dem Satz dazu, ohne Frage nach dem Passwort.
- **Die gesperrte Seite** zeigt nur das Logo und den Satz „Diese Seite öffnest du mit dem Link von heute. Du bekommst ihn
  von der Kita-Leitung.“ Keine Namen, Gruppen, Zahlen, keine Ampel, kein Datum; für alle gleich. Sie steht unter `/l`
  ohne Code, bei abgelaufenen Links, bei der Bremse, bei jedem Schritt (POST) ohne Zugang und mit Eltern-Passwort wie
  oben. Die Prüfung steht in `Web::verteilen` vor allem anderen: ohne Zugang wirkt kein Schritt der Eltern (kein
  Formular, kein Eltern-Passwort). `/admin`, `/technik` und die festen Dateien bleiben.
- **Der Link:** `/l/K7M2-QX9P` (Beispiel, erfunden). Acht Zeichen aus 31: `23456789ABCDEFGHJKMNPQRSTUVWXYZ` (kein 0/O,
  kein 1/I/L), also 31^8 = 852.891.037.441 Möglichkeiten. Erzeugt mit `random_int`, jedes Zeichen gleich wahrscheinlich;
  nichts hängt am Datum. Groß und klein, Bindestrich und Leerzeichen sind beim Öffnen egal. Verglichen wird mit
  `hash_equals`.
- **Weitergeben:** Bei Rot schickt die App den Link von selbst per Mail an den Verteiler der Eltern. Das Team bekommt
  eine eigene Mail: mit dem Team-Link (nur zum Lesen) oder, wenn es keinen gibt, ohne Link; der Link der Eltern geht nie
  ans Team (siehe „Mail“ bei „Technik“). Die Leitung kann ihn außerdem kopieren und selbst weitergeben.
- **Gültig:** Jeder Link gehört zu einem Kalendertag (Zeitzone der App) und gilt bis 24 Uhr. Die App erzeugt den Link für
  heute und für morgen, sobald die Leitung ihre Seite „Tag“ öffnet oder eine Mail bei Rot ihn braucht; der für morgen gilt ab dann bis morgen 24 Uhr. An
  einzelnen Tagen gelten also höchstens zwei zugleich (dazu ein Link, der beim Aufheben auf einen späteren Tag gewandert
  ist, siehe unten).
- **Rote Strecke:** Tage hintereinander, an denen mindestens ein Bereich rot ist; Samstag und Sonntag dazwischen
  unterbrechen sie nicht (Fr und Mo rot = eine Strecke). Ein Link, dessen Tag zu einer roten Strecke gehört, gilt bis
  24 Uhr ihres letzten Tages; liegt morgen in derselben Strecke, ist der Link für morgen derselbe wie heute. Das rechnet
  die App bei jedem Aufruf aus den roten Tagen aus (`Notbetreuung::elternLinkGiltBis()`), für den Link und für das
  Gerät: hebt die Leitung die letzten Tage auf, gilt er sofort kürzer, kommt ein roter Tag dazu, länger. Hebt sie einen
  Tag am Anfang oder in der Mitte auf, wandert der Link mit: derselbe Link steht dann in `eltern_links` zusätzlich unter
  dem ersten roten Tag, den er vorher abgedeckt hat und jetzt nicht mehr abdecken würde (`Notbetreuung::linksNachziehen()`,
  in derselben Schreibsperre wie das Aufheben); steht dort schon ein anderer Link, gelten beide (jeder kann in einer Mail stehen), gezeigt wird der ältere. Es entsteht kein neuer Link, und er gilt nie länger als vorher. Die
  Bestätigung beim Aufheben sagt dann „Der Link für die Eltern bleibt gleich.“ „Link erneuern“ ersetzt den Link der
  ganzen Strecke unter allen seinen Daten, dazu jeden anderen gültigen Link, dessen Strecke den Tag berührt oder der irgendwo neben ihm steht (auch einen
  unter einem späteren Tag, wenn die Strecke danach nach vorne gewachsen ist); der neue gilt für ihren Rest, die Warnung nennt den letzten roten Tag, bis zu
  dem der alte gegolten hätte. Ein abgelaufener Link gilt nicht wieder, auch wenn später ein roter Tag an seine Strecke
  anschließt: beim Schließen eines Tages und bevor ein neuer roter Tag entsteht, nimmt die App die Links, deren Strecke
  vor heute endet, aus `eltern_links` (`Notbetreuung::linksAbgelaufenEntfernen()`); damit passt auch kein Siegel mehr.
  Ein Link, der nicht gilt (abgelaufen, erneuert oder erfunden), zeigt immer
  dieselbe Seite mit „Dieser Link ist abgelaufen …“: durch Probieren erfährt man nichts über echte alte Links.
- **Auf dem Gerät:** Nach dem Öffnen leitet die App auf `/` weiter (der Link bleibt nicht in der Adresszeile;
  `Referrer-Policy: no-referrer`). Das Gerät merkt sich den Zugang im Cookie `nb_l` (HttpOnly, SameSite=Lax, Secure bei
  HTTPS) bis 24 Uhr des Tages, in einer roten Strecke bis 24 Uhr ihres letzten Tages (bei jedem Aufruf der Eltern-Seite neu
  gesetzt, damit es mit der Strecke länger wird): Datum und ein Siegel (HMAC mit dem Geheimnis der App) über Datum und Link, nicht der Link
  selbst. Wird der Link erneuert, passt das Siegel nicht mehr. Ist der Link beim Aufheben gewandert, gilt das Siegel
  weiter, solange derselbe Link unter einem späteren Tag steht (nur vorwärts; ein fremder oder erneuerter Link passt
  nicht). Wer den Link für morgen geöffnet hat, kommt heute und
  morgen hinein. „Mein Kind“ bleibt wie bisher auf dem Gerät, wird ohne Zugang aber nicht gezeigt. Ein eingeschaltetes
  Eltern-Passwort kommt nach dem Link.
- **Bremse:** falsche Links nur **je IP** (bei IPv6 je `/64`, siehe unten): nach 30 in 15 Minuten
  (`Notbetreuung::LINK_VERSUCHE`; im Kita-WLAN teilen sich alle eine IP) bekommt ein falscher Link von dieser IP
  „Zu viele Versuche. Bitte warte ein paar Minuten.“ (429). Ein **gültiger Link kommt weiter durch**: alte Links aus
  der Gruppe sperren so niemanden hinter derselben IP aus. Erst nach 300 falschen in 15 Minuten
  (`Notbetreuung::LINK_SPERRE`) wartet auch der gültige; so bleibt das Raten begrenzt. Wie bei Eltern-Passwort und
  Namens-Suche gibt es keine Grenze für alle zusammen, sonst könnte ein Fremder alle Eltern aussperren. `/` ohne Link
  zählt nicht; ein richtiger Link löscht die Fehlversuche nicht.
- **IPv6:** Für jede Bremse je IP (Anmeldung, Eltern-Passwort, Namens-Suche, Links, Kommentare) zählt bei IPv6 das ganze `/64`
  (`Notbetreuung::bremseIp`): ein Anschluss hat ein `/64` und kann darin die Adresse je Anfrage wechseln. IPv4 zählt je
  Adresse, eine IPv4 in IPv6-Form (`::ffff:…`) als IPv4. Im Verlauf der Leitung steht weiter die ganze Adresse.
- **Leitung:** Karte „Link für die Eltern“ ganz oben auf der Seite „Tag“: Link für heute und morgen mit Datum in Worten
  und „Gilt bis …“ (in einer roten Strecke „Gilt bis Fr, 11.12., 24 Uhr“ und nur ein Link, wenn morgen dazugehört).
  Der Link steht als Text (kein Eingabefeld, bricht auf dem Handy um, ohne Skript von Hand zu markieren), dazu
  „Kopieren“ und „Link erneuern“ (mit Häkchen als Rückfrage; der alte Link und alle Geräte damit sind sofort draußen;
  steht mit Zeit, ohne Link, unter „Zuletzt erneuert“). „Eltern-Seite öffnen“ (`/admin/eltern`) gibt dem Gerät der
  angemeldeten Leitung den Zugang für heute, ohne Link.
- **Technik:** sieht nur die Adresse der App, nie den Link, kann ihn nicht erneuern; ihre Sitzung öffnet die Eltern-Seite
  nicht. Die Datensicherung enthält die Links nicht.
- **Datenbank:** kein Umbau, kein neuer Stand: die Zeile `eltern_links` bei den Einstellungen (`{"Datum": "Link"}`, nur
  Links, die noch gelten; ein Link einer roten Strecke steht unter dem Tag, für den er entstand, nach dem Aufheben einzelner Tage auch unter
  dem nächsten roten Tag; stehen dort zwei, trennt sie ein Leerzeichen; Älteres wird überschrieben) und `eltern_link_verlauf` (wann erneuert, ohne Link). Der Link steht im
  Klartext darin, weil die Leitung ihn wieder sehen und kopieren muss. Ältere Stände der App lassen beide Zeilen liegen
  und zeigen die Eltern-Seite weiter ohne Link; Stände, die den Link schon kennen, aber nicht zwei unter einem Tag, überlesen
  einen solchen Eintrag: nach einer Rückkehr dorthin den Link an die Eltern neu schicken.

## Team-Link

Das Team sieht am Handy, welche Kinder heute und am nächsten Werktag in welchem Bereich kommen, ohne das Passwort der Leitung:

- **Anlegen:** In den Einstellungen der Leitung, Karte **„Team-Link“**: „Team-Link anlegen“, danach steht dort der Link
  mit „Kopieren“. „Neuen Team-Link erzeugen“ (mit Häkchen als Rückfrage) ersetzt ihn; der alte geht sofort nicht mehr.
  Beides steht ohne Schlüssel unter „Schritte der Technik“.
- **Der Link:** `/team/` und 32 Hex-Zeichen (16 Bytes aus `random_bytes`, 128 Bit). Er steht wie der Link der Eltern im
  Klartext bei den Einstellungen (Zeile `team_link`), weil die Leitung ihn wieder kopieren muss, und wird mit
  `hash_equals` verglichen. Es gibt höchstens einen; er läuft nicht ab. Bei Rot steht er in der Mail an den Verteiler
  des Teams (siehe „Mail“), die den Link der Eltern nie enthält.
- **Die Seite:** heute und darunter der nächste Werktag (Überschrift „Morgen, …“; am Freitag und Samstag
  „Nächster Werktag, Montag, …“), gleich aufgebaut: je Bereich die Abholzeit, die
  Kinder mit sicherem und mit freiem Platz (Vorname, Zusatz, Gruppe) und wie viele Plätze noch frei sind. Ist ein Tag oder
  ein Bereich nicht rot, steht dort „Normaler Betrieb“ (bei Gelb mit dem Hinweis der Leitung). Ein Satz oben sagt, dass
  sich bis dahin noch etwas ändern kann. **Nur zum Lesen:** kein Formular, kein Knopf, kein Skript, kein Cookie;
  `noindex` und `Cache-Control: no-store` wie alle Seiten. „Namen verstecken“ gilt hier nicht, das Team braucht die
  Vornamen; die Seite „Datenschutz“ sagt das.
- **Falscher oder alter Schlüssel:** „Seite nicht gefunden“ (404), nichts sonst. Jeder Versuch zählt bei der Bremse der
  Team-Links je IP (eigener Zähler `Notbetreuung::TEAM_ART`, dieselben Grenzen wie beim Link des Tages): danach bekommt
  ein falscher Schlüssel 429, der richtige geht weiter; erst nach `LINK_SPERRE` wartet auch er.
- **Datensicherung:** Der Team-Link steht nicht darin (die Zeile `team_link` ist in der Kopie leer), wie die Links der
  Eltern. Sonst sähe, wer die Sicherung einmal geladen hat, unter `/team/…` ohne weiteren Eintrag im Verlauf laufend die
  Namen von heute und dem nächsten Werktag. Nach dem Zurückholen legt die Leitung einen neuen Team-Link an.
- **Datenbank:** kein Umbau, nur die Zeile `team_link` bei den Einstellungen. Code: `Notbetreuung::teamLink…`,
  `Web::team`, `Ansicht::team`; Tests in `tests/test_team.php`.

## Aushang mit QR-Code

Ein Blatt für die Tür der Kita: Wer den Code mit dem Handy scannt, landet auf der offenen Ampel unter der Hauptadresse.

- **Weg:** Einstellungen der Leitung, Karte **„Aushang“**, „Aushang drucken“. Das öffnet `/admin/aushang`; gedruckt wird
  über die Druckfunktion des Geräts (Strg+P oder ⌘+P), es gibt dafür kein Skript.
- **Das Blatt (A4):** der Name der Kita aus `kita.txt` (`NAME`, ohne Ordner „Kita“), der Titel (Vorgabe „Notbetreuung“), der QR-Code der
  Hauptadresse (`https://<Adresse der Anfrage>/`), die Adresse als Text und zwei Sätze für die Eltern
  (`Ansicht::AUSHANG_SAETZE`). Das Logo steht oben wie auf jeder Seite. Das Druck-CSS (`@page { size: A4 }`,
  `@media print` in `app.css`) lässt die Karte darüber (Weg zurück, wie man druckt) und den Fuß weg.
- **Nie der Link des Tages:** Der Code führt nur zur Hauptadresse; der Link des Tages wechselt und gehört nicht auf
  Papier. Ist das Eltern-Passwort an, sagt die Seite (nicht gedruckt), dass ein neues Handy dort nur die gesperrte Seite sieht.
- **Zugang:** nur für die angemeldete Leitung, sonst geht es zur Anmeldung (303 nach `/admin`); ein POST wirkt nicht.
  `noindex` und `Cache-Control: no-store` wie alle Seiten.
- **Der QR-Kodierer:** `src/Qr.php`, in PHP neu geschrieben, ohne Abruf und ohne eingebundene Bibliothek. Aufbau und
  mehrere Formeln folgen der QR-Code-Bibliothek von Project Nayuki (MIT-Lizenz); Copyright-Vermerk, Lizenztext und
  Adresse stehen in `NOTICE`. Byte-Modus (UTF-8), Fehlerkorrektur **M** (etwa 15 % dürfen fehlen), Version 1 bis 40, die
  beste der acht Masken nach den Strafpunkten der Norm (ISO/IEC 18004). Ausgabe als ein SVG-Pfad mit hellem Rand von
  4 Modulen, ohne `style`-Attribut (die Seiten erlauben kein Inline-CSS).
- **Geprüft:** `tests/test_aushang.php` liest den Code auf eigenem Weg zurück (Format-Bits mit BCH, Maske,
  Reed-Solomon-Syndrome, Bytes = Adresse) und prüft die Seite mit und ohne Anmeldung. Einmal von Hand (07.12.2026):
  16 Beispiel-Codes (Version 1 bis 33) als SVG und als PNG (Quick Look) mit dem QR-Leser von macOS (Vision) gelesen,
  alle genau gleich der Adresse, Stufe M erkannt.

## Datenschutz

Die Seite **„Datenschutz“** unter `/datenschutz` erklärt den Eltern in einfachen Worten und per Du, was die App
speichert, wer es sieht und wann es gelöscht wird. Sie geht ohne Link des Tages und ohne Anmeldung, hat kein
Formular und zeigt aus der Datenbank nur die zwei Texte, die die Technik einträgt, und den Titel im Tab (keine Namen, keine Zahlen, nicht ob heute ein Tag
läuft). Unten auf jeder Seite stehen die Links „Datenschutz“ und „Impressum“, auch auf der gesperrten Seite.

Die Seite **„Impressum“** unter `/impressum` geht genauso ohne Link, ohne Anmeldung, ohne Cookie und auch, wenn das
Eltern-Passwort an ist. Sie zeigt (neben dem Titel im Tab) nur den Text aus dem Feld „Verantwortlich und Kontakt“ (leer:
`Ansicht::VERANTWORTLICH_LEER`), derselbe Text wie auf der Seite „Datenschutz“; ein eigenes Feld gibt es nicht.

- **Text:** `Ansicht::datenschutz()`. Jede Angabe ist im Code nachgesehen; Fristen kommen aus den Konstanten
  (`Notbetreuung::KITA_JAHR_BEGINN`, `AUFHEBEN_TAGE`, `IP_TAGE`, `VERSUCHE_STUNDEN`, `SITZUNG_STUNDEN`, `TECHNIK_SITZUNG_STUNDEN`, `Web::KEKS_TAGE`). Der
  Satz zu den Sicherungen steht an einer Stelle (`Ansicht::SICHERUNG_SATZ`): keine eigene nächtliche Sicherung
  (Schalter `keine-nachtsicherung`, siehe `server/README.md`), die Kopie vor einem Update wird spätestens nach 2 Tagen
  gelöscht (`tests/test_datenschutz.php` vergleicht die Zahl mit `KOPIE_TAGE` + 1 aus `server/remote/server-einrichten.sh`:
  der erste nächtliche Lauf, an dem die Kopie älter als `KOPIE_TAGE` Tage ist, löscht sie), und der
  Anbieter sichert den ganzen Server jeden Tag und überschreibt jede Sicherung nach 7 Tagen (fest im Text; das Backup
  schaltet der Auftraggeber von Hand ein, kein Skript prüft es). Der Absatz zu den Löschungen (`Ansicht::loeschSatz()`)
  sagt, dass Tage, Verlauf und Abwesenheiten bis zum 1. August bleiben (frühestens nach 14 Tagen gelöscht),
  Kommentare nach 14 Tagen gehen, was je Kind bleibt und dass die Leitung ein Kind ganz löscht.
- **Zwei Felder für die Seite** (auf `/technik`, Karte „Datenschutz“): „Verantwortlich und Kontakt“ (höchstens 1000
  Zeichen) und „Weitere Hinweise der Kita“ (höchstens 2000, freiwillig). Zwei Zeilen bei den Einstellungen
  (`datenschutz_kontakt`, `datenschutz_hinweise`), kein Umbau der Datenbank. Die Seite zeigt sie als reinen Text mit
  Zeilenumbrüchen (alles maskiert, keine Links). Leer steht dort „Verantwortlich ist deine Kita. Frag die Leitung.“, und
  die Karten von Technik und Leitung sagen, dass die Angabe fehlt. Eintragen kann sie nur die Technik; die Leitung sieht
  die Karte „Datenschutz“ in ihren Einstellungen ohne Formular, und jede Änderung steht in ihren „Schritten der
  Technik“. Verantwortlich für den Inhalt bleibt die Kita. In der Datensicherung bleiben die Felder (sie sind öffentlich).
- **Kein Cookie ohne Zugang:** Die offene Ampel, die gesperrte Seite (jeder Weg, auch falscher oder abgelaufener Link und jeder Schritt
  ohne Zugang), eine Seite, die es nicht gibt, und die Seite „Datenschutz“ setzen kein Cookie. Die Kennung des Browsers
  `nb_g` entsteht erst in `Web::geraetSichern()`: beim Öffnen eines gültigen Links, auf der Eltern-Seite mit Zugang, auf
  allen Seiten von `/admin` und `/technik` samt Anmeldung (also für jeden, der eine Anmelde-Seite öffnet; so sagt es
  auch die Seite „Datenschutz“). Ein Browser, der sie schon hat, behält sie; ihr Cookie läuft dabei jedes Mal wieder
  365 Tage, damit ein Gerät, das regelmäßig kommt, bekannt bleibt (Gesamtbremse). Ohne Kennung stimmt kein
  Formular-Schutz. Der Formular-Schutz (`Web::formularSchutz()`) ist ein HMAC über die Kennung und, wo der Browser eine
  Anmeldung mitschickt (`nb_a` unter `/admin`, `nb_t` unter `/technik`), auch über diese: Wer dem Browser von einer
  Nachbar-Adresse derselben Domain ein eigenes `nb_g` unterschiebt, kennt die Anmeldung nicht und kann für Leitung und
  Technik nichts abschicken. Ohne Anmeldung ist der Wert derselbe wie vorher; bestehende Geräte behalten ihre Kennung.
  (`__Host-`-Cookies hätten dasselbe erreicht, gehen aber nur über HTTPS, also nicht lokal, und hätten jedem Gerät
  einmal eine neue Kennung gegeben: es wäre für die Gesamtbremse unbekannt geworden.)
- **Die Cookies** (alle HttpOnly, SameSite=Lax, Secure bei HTTPS):

  | Cookie | wofür | wie lange | zum ersten Mal gesetzt |
  |---|---|---|---|
  | `nb_l` | Zugang über den Link des Tages | bis 24 Uhr dieses Tages, in einer roten Strecke bis 24 Uhr ihres letzten Tages | beim Öffnen eines gültigen Links (oder „Eltern-Seite öffnen“ der Leitung) |
  | `nb_g` | Kennung des Browsers für den Formular-Schutz | 365 Tage (`Web::KEKS_TAGE`), bei jedem Besuch neu gezählt | gültiger Link, Eltern-Seite mit Zugang, `/admin`, `/technik` |
  | `nb_k` | gemerktes Kind („Mein Kind“) | 365 Tage | wenn Eltern ihr Kind wählen oder eingeben |
  | `nb_p` | Eltern-Passwort | 365 Tage | nur wenn die Leitung eines eingeschaltet hat, nach dem richtigen Passwort |
  | `nb_m` | kurze Meldung nach einem Schritt | bis der Browser schließt; nach dem Zeigen gelöscht | nach einem Schritt (nur mit Zugang, bei Leitung und Technik) |
  | `nb_a` | Anmeldung der Leitung (nur unter `/admin`) | bis der Browser schließt, höchstens 12 Stunden | nach der Anmeldung |
  | `nb_t` | Anmeldung der Technik (nur unter `/technik`) | bis der Browser schließt, höchstens 2 Stunden | nach der Anmeldung |

  Keine Werbung, keine Statistik, nichts von fremden Servern (`Content-Security-Policy` nur `'self'`; `manifest-src
  'self'` erlaubt das Manifest der Leitung).
- **Kommentar-Feld der Eltern:** ein Satz darunter: „Am Kommentar steht der Vorname deines Kindes („Eltern von …“), und
  alle Eltern mit dem Link lesen mit: schreib bitte nichts Privates hinein.“ Bei versteckten Namen steht dort „die
  Gruppe deines Kindes („Eltern (Gruppe …)“)“.
- **Wer die App gebaut hat:** Ganz unten auf der Seite, nach allen Karten und über „Zur Startseite“, steht klein
  der eigene Satz der Kita (`GEBAUT` im Ordner der Kita, siehe oben), etwa wer die App gebaut hat oder sich um die
  Technik kümmert; nur auf dieser Seite, getrennt von „Wer verantwortlich ist“. Im Code steht kein Name: ohne die Zeile
  `GEBAUT` steht dort keiner. Danach steht `Ansicht::KI_SATZ` („Beim Programmieren der App hat eine KI geholfen. Die
  App selbst nutzt keine KI. Nach außen schickt sie nur zweierlei: bei
  Rot eine kurze Mitteilung über Ntfy … und eine Mail an die Verteiler der Kita …“); der Test
  „Kein Aufruf nach außen“ in `tests/test_datenschutz.php` hält ihn
  wahr: er schlägt fehl, sobald in `src/`, `bin/` oder `public/` ein Aufruf nach außen steht (`curl_…`, `fsockopen`,
  `mail(`, `stream_context_create(`, Laden einer Adresse mit `http`, `fetch` auf eine fremde Adresse, fremdes Skript,
  Bild oder fremde Schrift). Genau zwei Ausnahmen sind erlaubt, jede genau einmal: die Stelle in `src/Ntfy.php`, die
  an Ntfy sendet (siehe „Ntfy“), und die Stelle in `src/Mail.php`, die die Verbindung zum Mail-Server öffnet (siehe
  „Mail“); ein weiterer Aufruf, dort oder anderswo, macht ihn wieder rot.
- **Lizenz und Quelltext:** Ganz zuletzt steht `Ansicht::LIZENZ_SATZ` („Die App ist freie Software unter der Lizenz
  EUPL-1.2. Den Quelltext findest du unter https://github.com/Gegenschuss/kita-ampel.“). Die EUPL zählt das
  Bereitstellen über das Netz als Weitergabe; so findet jede Person, die die App nutzt, den Quelltext. Die Adresse steht
  nur als Text da, nicht als Link, und gehört im Test „Kein Aufruf nach außen“ zu den erlaubten Adressen.
- **Mail an die Verteiler:** Die Seite sagt den Eltern bei „Der Link des Tages“, dass die App den Link bei Rot per
  Mail an den Verteiler der Eltern schickt, wenn die Leitung ihn eingetragen hat, dass das Team eine eigene Mail ohne
  diesen Link bekommt, dass die App
  dafür nur die Adressen der Verteiler kennt und dass in der Mail nur der Text der Leitung, Datum, Bereich, Abholzeit und
  der Link stehen. Dass die App den Link per Mail an den Verteiler der Eltern schicken kann, sagt auch die Antwort „Was
  merkt sich die Seite?“ bei „Fragen und Antworten“. Ist der Verteiler der
  Eltern eingetragen, steht dort auch „Wie bekomme ich die Mail bei Rot?“ mit dem festen Betreff und dem Satz zur
  Filterregel.
- **Links nach außen:** Nur fünf, fest in `Ansicht` (`NTFY_SEITE`, `NTFY_GOOGLE_PLAY`, `NTFY_APP_STORE`, `QUELLCODE`, `DEMO_ELTERN`):
  die Seite von ntfy (https://ntfy.sh) überall, wo Ntfy für Menschen genannt wird (Eltern-Anleitung, Fragen und
  Antworten, Datenschutz, Karten von Leitung und Technik), in der Eltern-Anleitung die App im App Store und bei Google
  Play, und unten auf jeder Seite fest „Quellcode auf GitHub“ (`Ansicht::QUELLCODE`, Link auf
  https://github.com/Gegenschuss/kita-ampel, ohne Namen davor; keine Einstellung, beim Drucken fällt der Fuß weg), dazu im Hinweis
  oben auf der Eltern-Seite die Demo für Eltern (https://gegenschuss.github.io/kita-ampel/demo/,
  als einziger mit `target="_blank"`).
  Es sind nur Links (`<a href>` mit `rel="noopener noreferrer"`), nichts wird geladen; die Content-Security-Policy
  bleibt, wie sie ist. Dieselbe Liste steht fest in `tests/run.php` (`NB_LINKS_NACH_AUSSEN`); jeder andere Verweis
  auf einen fremden Server macht die Tests rot. In der Demo zeigen die Links zu ntfy auf `#`, der Link zum
  Quellcode bleibt echt.
- **Grenzen:** kein geprüfter Rechtstext, die Kita oder ihr Träger liest ihn vor dem Start. Der Satz zu den
  Fehlversuchen beschreibt den Stand mit dem täglichen Lauf (auf dem Server per Zeitplan), der zu den Sicherungen
  den Stand auf dem Server und das Backup des Anbieters, wie es eingeschaltet werden soll.

## Tests starten

```bash
php tests/run.php
```

Nur ein Bereich (Teil des Dateinamens `tests/test_*.php`):

```bash
php tests/run.php vergabe
```

Die Tests brauchen kein fremdes Werkzeug. Jeder Test läuft auf einer eigenen, leeren Datenbank.

| Datei | Was sie prüft |
| --- | --- |
| `test_vergabe.php` | sichere Plätze nach Zähler und Kalender, Abgabe, Notplatz, Gleichstand (zuletzt das Los, fest nach dem Auslösen), so viele Plätze wie sichere Plätze (Vorgabe 10) oder weniger |
| `test_sichere_plaetze.php` | Zahl der sicheren Plätze je Bereich als Einstellung der Leitung: Vorgabe 10, eine frühere gemeinsame Zahl gilt für beide Bereiche, Rechnung mit einer anderen Zahl, Speichern über die Seite (0 bis 99, sonst abgelehnt, ohne Formular-Schutz oder Anmeldung nichts), gilt ab dem nächsten Auslösen (ein ausgelöster Tag bleibt, auch beim Ändern der Platzzahl und Zählen), Felder auf der Karte „Tag“, Fragen und Antworten, Hilfe und Hinweis beim Auslösen nennen die Zahlen (auch verschieden und 0) |
| `test_sichere_am_tag.php` | Der Tag merkt sich seine Zahl (auch im Zeitraum), Ändern am offenen Tag: weniger = zuletzt vergebene sichere werden Notplätze, mehr = früheste Notplätze werden sicher, Platzzahl bleibt, Warnung mit den Kindern und Lage, ein Eintrag im Verlauf, Zurücknehmen als Ganzes nur durch die Leitung (neuerer Schritt, neuere Zahl, gesperrter Tag), 0 bis Platzzahl, älterer Tag ohne Zahl = 10, Datenbank-Stand 4 → 5, Texte ohne feste 10, Seiten mit Warnung, Formular-Schutz und Anmeldung |
| `test_schliessen.php` | Sperren, Schließen zur Schließzeit, Zählen genau einmal, Nachholen, Tag wieder öffnen (am Tag danach ändert ihn nur die Leitung) |
| `test_rueckgaengig.php` | Rückgängig für Eltern und Leitung, nicht erschienene Kinder |
| `test_demo.php` | Demo und Bilder: jede Seite ohne Skript und ohne Netz, alle Links auf Dateien der Demo (außer dem Link zum Quellcode), Formulare schicken nichts ab, Hinweis oben; zwei getrennte Demos (Eltern; Leitung und Technik): jede Seite zeigt oben nur die Leiste ihrer Demo, am Ende klein den Link zur anderen, Datenschutz und Impressum nur die zwei Demos, die aktuelle Seite hervorgehoben, jede Seite der Leiste von ihrer Startseite erreichbar; keine Rundgänge mehr (keine Seite, keine Abdunkelung, kein Ziel eines Schritts), jede Startseite zeigt unter der Leiste zwei, drei Zeilen „Probier mal“ (du-Form, nur was die Demo zeigt) und den Weg zur anderen Demo; die alten Seiten der Rundgänge leiten ohne Skript auf die Startseite ihrer Demo weiter, mit nur einem Link; der Hinweis „Neu hier?“ oben auf der Eltern-Seite (Link auf die Demo für Eltern, versteckt bis `public/hinweis.js` ihn zeigt, einmal je Gerät, ✕ schließt ihn; in der Demo selbst keiner); feste PHP-Version und feste Uhr im Skript; neu erzeugt (`--ziel`) gleicht die Demo Datei für Datei `docs/demo/` (sonst rot mit Dateiname); die Leiste verlinkt jede Seite der App für Eltern, Leitung und Team (Liste der Seiten gegen die Reiter und Adressen in `src/Web.php`, Namen wie die Reiter); nur die Kinder aus `bin/beispieldaten.php`, IP-Adressen und Adressen nur aus den Bereichen für Beispiele; README und Handbuch zeigen jedes Bild relativ, zusammen höchstens 2 MB, die Bilder ohne Leiste und Kasten der Demo (die Seite fürs Bild aus `docs/demo-bild.php`, oben keine schwarze Leiste), die Adressen der zwei Demos stehen je einmal unten in der README, das Handbuch nennt beide; die Prüfung auf Aufrufe nach außen deckt das Werkzeug in `docs/` nicht ab, es startet den Browser für die Bilder |
| `test_kinder.php` | Startwert neuer Kinder, Wechsel des Bereichs (nicht mit Platz an einem nicht gezählten Tag), Import, Kommentare, Abwesenheiten, Seite „Abwesend“ der Leitung (Punkte setzen, Bereiche, Werktage) |
| `test_kommentar_strecke.php` | Kommentare einer roten Strecke: Mo–Mi rot (jeder Tag zeigt alle, nach Zeit, jeder an seinem Tag gespeichert), Fr und Mo rot über das Wochenende = eine Strecke, Mo rot, Di ohne Rot, Mi rot = zwei, ein Tag ohne Rot (auch Gelb) nur mit seinen eigenen, ein neuer roter Tag verlängert, Aufheben trennt, Löschen über einen Tag der Strecke (nicht außerhalb, nicht ohne Datum), Grenze je Tag bleibt je Tag, Seiten der Eltern und der Leitung (Überschrift, Tag am Kommentar, kurze Zeile) |
| `test_tage_loeschen.php` | Alte Tage löschen zum Stichtag 1.8.: Stichtag und Schonfrist auf den Tag (Läufe im Dezember, März, am 31.7., 1.8., 9.8., 15.8.; Zähler bei jedem Lauf gleich), nur fertige Tage, nach dem Schließen und Zählen, Kommentare und Gelb 14 Tage, Abwesenheiten zum Stichtag (auch über den 1.8.), IP-Frist 14 Tage (ein Tag von vor 20 Tagen ganz da, nur ohne IP und Kommentar), ein Tag von vor 100 Tagen wieder öffnen (abwesendes Kind bleibt abwesend), „Letzte Tage“ zuerst 14 Tage, „Ältere Tage“ über `aeltere=1`, ein ganzes Jahr an Tagen ab 30 Tagen vor heute, an jedem Datum gleich (Seiten laden, Zeit gemessen), neues Kind mit dem Durchschnitt, Vergabe gleich in zwei gleichen Datenbanken (alle drei Arten, auch ohne einen einzigen Tag), alte Werte der früheren Hälfte laufen weiter, Wieder-Öffnen nach dem Löschen, Kind ganz löschen (Name nirgends mehr, Zähler der anderen gleich, nur ausgetragen, nur Leitung mit Formular-Schutz), nicht lesbar in der Datei, Seiten ohne Tage |
| `test_kern.php` | Env-Datei, Ordner der Datenbank, Passwörter (Eltern-Passwort ab 6 Zeichen, ein älteres kürzeres gilt weiter), Bremse bei der Anmeldung (IPv6 je `/64`), „Namen verstecken“ an bei neuer Datenbank, Maskierung |
| `test_seiten.php` | die Seiten selbst: Anfragen gehen wie im Betrieb durch `public/index.php` (Anmeldung, Formular-Schutz, Hauptweg der Eltern und der Leitung, Eltern-Passwort) |
| `test_namen.php` | Namen verstecken: Schalter aus = Seite unverändert, an = kein Name im Quelltext, Kind finden per Vorname + Gruppe, „nicht gefunden“ und Bremse, alte Cookies, Eltern-Passwort unabhängig |
| `test_reduzieren.php` | Plätze unter die belegten senken: ohne Bestätigung nichts geändert, Warnung mit den Kindern (sichere eigens), erst Notplätze, dann sichere, jeweils der zuletzt vergebene zuerst, geänderte Lage zwischen Warnung und Klick (Warnung neu, nichts geändert), Eltern sehen den Satz und nehmen den Platz nicht wieder (auch nicht im Anmelden), ein Eintrag im Verlauf, Zurücknehmen als Ganzes (Zahl und Plätze mit ihrer Art), gesperrter und geschlossener gezählter Tag, ohne Formular-Schutz oder Anmeldung nichts |
| `test_weitergeben.php` | Platz direkt weitergeben: Wechsel in einem Schritt, erlaubte Kinder, nicht nach dem Sperren, Zählung, Verlauf und Zurücknehmen der Leitung, versteckte Namen, Fragen und Antworten |
| `test_rueckfrage.php` | Rückfrage der Eltern vor „Platz abgeben“ und „Platz weitergeben“: erster Klick ändert nichts und zeigt Kind, Tag, anderes Kind und was danach nicht mehr geht, „Ja, …“ mit Bestätigungs-Feld wie bisher, „Abbrechen“ ändert nichts, Formular-Schutz auch beim zweiten Klick, Eingaben gehen unverändert durch (auch bei versteckten Namen), Leitung ohne Rückfrage |
| `test_tauschen.php` | Plätze zwischen zwei roten Tagen tauschen: Angebot ändert nichts, Annehmen tauscht in einem Schritt (Art bleibt, freie und sichere Plätze gleich), Ablehnen und Zurückziehen, nur mit dem richtigen Kind der Auswahl, Verfallen (abgeben auch wieder genommen, weitergeben, streichen, abwesend, sperren, schließen, `schliessen()` räumt auf), ein Angebot je Kind und Tag, Prüfungen beim Anbieten, Zähler nach Tausch und Zurücknehmen wie ohne Tausch, Verlauf an beiden Tagen und Zurücknehmen nur als Ganzes, kein „Platz doch wieder nehmen“, Tag und Kind löschen, Rot aufheben nach einem Tausch (der andere Tag geht an das Kind zurück, das ihn vorher hatte, auch „ab diesem Tag“ und bei einem gezählten Tag; nach einer späteren Änderung bleibt er, Rückfrage), Datenbank-Stand 5 → 6, Fragen und Antworten, Seiten mit Rückfrage, Formular-Schutz und versteckten Namen |
| `test_link_wandert.php` | Eltern-Link beim Aufheben in einer roten Strecke: Mo aufgehoben (L gilt Di bis Fr, am Di kein neuer Link, auch über „ab diesem Tag“ mit einem zweiten Bereich), Mi aufgehoben (L gilt Do und Fr), Do und Fr aufgehoben (bis Mi, nichts wandert), zweimal aufgehoben, einzelner Tag unverändert, Gerät mit Siegel zum alten Datum kommt weiter hinein (nicht mit fremdem Link, anderer App, verändertem Wert), „Link erneuern“ ersetzt alle Einträge (auch einen Link unter einem späteren Tag, nachdem die Strecke nach vorne gewachsen ist), Bestätigung „Der Link für die Eltern bleibt gleich.“, Warnung mit dem Ende der Strecke, Hilfe, Fragen, Strecken für Kommentare und freie Plätze unverändert, Seiten |
| `test_vergangen.php` | Rot setzen nur ab heute: Tag vor heute und Zeitraum, der vor heute beginnt, abgelehnt, ebenso heute nach der Schließzeit (nichts angelegt, kein Zähler steigt), Seite eines vergangenen Tages ohne Formular, „Rot bis“ ab heute; abgelaufener Link (und sein Gerät) gilt nicht wieder, wenn ein roter Tag anschließt; beim Schließen fallen abgelaufene Links weg, laufende bleiben; Seiten |
| `test_strecke_frei.php` | Freie Plätze in einer roten Strecke: Strecke je Bereich (Sa und So überbrücken, ohne Bereich wie bisher), „Der Reihe nach“ mit vorläufigen Plätzen der Vortage (Mo und Di, der früheste Tag zuerst, Platz vom Auslösen am Mo verliert am Di), einzelner Tag und „Losen“ wie bisher, „Wer zuerst kommt“ erst am Vorabend ab 18 Uhr (auch über das Wochenende, freier Platz zählt, späterer Tag zählt, Leitung nicht betroffen), Umwege (Weitergeben, Abgeben und wieder nehmen, Zurücknehmen; eigener Platz ohne Umweg und Tauschen bleiben), Eltern-Seite (Hinweis am Tag, Frage je Art und Bereich, Satz statt Knopf, ohne „sicher“ und „Notplatz“), Seiten |
| `test_eltern_platz.php` | Eltern-Seite ohne „sicherer Platz“ und „Notplatz“: „hat einen Platz“ unter „Mein Kind“ und in der Liste, „Freien Platz nehmen“, „Platz ist frei“ / „Plätze sind frei“, Fragen und Antworten bei jeder Art der Vergabe (auch je Bereich verschieden und bei Grün), mit und ohne versteckte Namen, Rückfrage und Meldungen nach „Ja, Platz abgeben“ und „Freien Platz nehmen“; die Leitung sieht beide Wörter weiter |
| `test_desktop.php` | breite Bildschirme: Hüllen und Klassen auf den Seiten, Reihenfolge wie am Handy, neue Regeln in `app.css` nur in `@media (min-width: …)`, keine neue Datei in `public/` |
| `test_freie_plaetze.php` | Vergabe der freien Plätze: „Sofort“ wie bisher, „Losen“ und „Der Reihe nach“ (Anmelden, Zurücknehmen, Los mit festem Startwert, Reihenfolge), genau einmal (später Aufruf, zwei Verbindungen, sechs Prozesse gleichzeitig), Abgeben und Weitergeben im Anmelden, Umschalten, versteckte Namen, Datenbank-Stand 2 → 3, Fragen und Antworten; „Anmelden bis“ als feste Uhrzeit (Vorschlag am roten Tag, vorbei oder nach dem Schließen wie Minuten, „Morgen auch rot“, ein Ende für „Rot bis“, ungültige Uhrzeit, Einstellungen, Formular, Hilfe) |
| `test_technik.php` | eigener Zugang „Technik“: erstes Passwort aus der Env-Datei, Anmeldung, Cookie nur unter `/technik`, strikt getrennt von der Leitung (auch mit vertauschtem Cookie, Formular und JSON), jeder Schritt nur mit Sitzung und Formular-Schutz, Passwort der Leitung neu setzen, eigenes Passwort, eigene Bremse, Datensicherung (nur so, gültige Datei ohne Anmeldungen und Passwörter, Verlauf), Stand der App, Fehler-Datei ohne Namen, Leitung ohne Link zur Technik, Aufbau der Datenbank unverändert |
| `test_so_gehts.php` | „So geht’s“ je Rolle: Eltern bei Grün, Gelb und Rot vor „Fragen und Antworten“ und „Mitteilung aufs Handy“, Leitung nur auf „Tag“ direkt unter dem Satz zum Zweck, Technik oben; zugeklappt, 4 bis 6 Schritte je Teil, du-Form, jeder genannte Knopf steht so in der App, Zahlen und „Anmelden bis“ aus den Einstellungen, Sprung zur Ntfy-Anleitung, die drei Zeilen in der Demo |
| `test_hilfe.php` | Hilfe der Leitung: jede Karte auf „Tag“, „Kinder“, „Abwesend“, „Einstellungen“ hat ein „?“ (der Test nennt jede Karte ohne), das Fenster (Knopf, Popover, „Schließen“, Beschriftung für Vorlese-Programme, ohne Skript), der Satz oben je Seite, Texte (zwei bis fünf Sätze, duzen, genannte Knöpfe stehen auf der Karte, Zahlen aus Einstellungen und Code), Eltern-Seite und Anmeldung ohne Hilfe, `app.css` |
| `test_verlauf_ip.php` | IP-Adresse im Verlauf: jeder Schritt der Eltern mit IP, derselbe Schritt der Leitung ohne, Anmelden und Abmelden, Kommentare, nur gültige IPs (auch IPv6), kein Hinweis bei vielen Kindern je IP (Seite und JSON der Leitung), Leeren nach `IP_TAGE` Tagen (14; IP_TAGE + 1 Tage alt weg, 1 Tag alt bleibt, Grenze auf die Minute, jede Spalte, einmal am Tag mit dem Schließen) und danach nicht mehr lesbar in der Datei, Datensicherung ohne IP (App behält ihre IPs, Kopie läuft), Datenbank-Stand 3 → 4 und ältere Stände, Eltern-, gesperrte, Tages-Link- und Technik-Seite ohne IP, Kopfzeile wie `X-Forwarded-For` ändert nichts |
| `test_tageslink.php` | Eltern-Seite nur mit Tages-Link: offene Ampel unter `/` ohne Zugang (Rot mit „Checkt eure Mails!“, Gelb mit Hinweis, Grün, Leiste der Tage, Ntfy an: kein Thema, nur ein Satz, aus: nichts, Eltern-Passwort; kein Name, keine Gruppe, kein Kommentar, keine Platz-Zahl, kein Formular, kein Cookie, Datenbank unverändert), gesperrte Seite unter `/l` ohne Namen, Zahlen, Ampel, Datum und für alle gleich, kein Schritt der Eltern ohne Zugang (alle Zweige, JSON, Passwort), Link öffnen und weiterleiten, Cookie (Siegel statt Link, endet um 24 Uhr, von Hand, verändert, von gestern), Tageswechsel mit gestellter Uhr (auch Zeitumstellung), Link für morgen, Schreibweisen, Erneuern (nur Leitung, Formular-Schutz, Verlauf ohne Link), Bremse nur je IP, Erzeugung (Vorrat, alle verschieden), Leitung ohne Link, Technik sieht keinen Link (auch nicht in der Sicherung), Eltern-Passwort nach dem Link, Datenbank nur ergänzt |
| `test_team.php` | Team-Link: erst keiner, 32 Hex-Zeichen, nur der jetzige gilt, ein neuer ersetzt den alten (Verlauf ohne Schlüssel), nicht in der Datensicherung; Seite heute und nächster Werktag (nur einer rot, beide rot, Tageswechsel, Freitag zeigt Montag), je Bereich sichere und freie Plätze mit Namen, Abholzeit, „Normaler Betrieb“ und Gelb; keine Formulare, Knöpfe oder Skripte, Namen auch bei versteckten Namen; Karte in den Einstellungen; Datenschutz; durch die Seiten: anlegen und ersetzen nur mit Anmeldung, Schutz und Häkchen, falscher und alter Schlüssel 404 ohne Namen, kein Cookie, `no-store`, `noindex`, Bremse je IP |
| `test_ntfy.php` | Ntfy: Rot sendet genau einmal je Datum genau den Text an das Thema (auch nicht nach Zurücknehmen und neu Auslösen), aus, kein Server, Gelb und freie Plätze senden nichts, Fehler beim Senden (Rot bleibt, „nicht gesendet“ bei der Leitung, Fehler ohne Schlüssel bei der Technik, nächster Versuch), Nachricht ohne Namen, Link, IP und Platzhalter, Schlüssel auf keiner Seite, nicht in der Sicherung, nicht im Verlauf, nur `https://`, Verlauf von Technik und Leitung, Karte der Leitung nur mit Thema, Aufbau der Datenbank unverändert, die drei Sätze zum Senden; durch die Seiten nur ohne Senden: Server eintragen, Leitung schaltet ein, keine Rolle kann die Schritte der anderen, ohne Sitzung oder Formular-Schutz nichts; Vorgabe ntfy.sh (nur das Thema richtet ein, gesendet wird an `https://ntfy.sh`, kein Server in der Datenbank, ntfy.sh von Hand eingetragen gilt wie leer), Karte der Technik (Thema zuerst, leeres Server-Feld, Rat zum geschützten Thema, `upstream-base-url`, Akku), Links zur Seite von ntfy und zur App in den Läden (überall, wo Ntfy genannt wird, nur `<a href>` ohne Referrer) |
| `test_technik_aussehen.php` | Logo, Farben und Datenschutz-Texte der Technik: PNG und JPEG hochladen (fester Name im Datenordner, `/logo.png` mit dem richtigen Typ, geht vor dem Ordner der Kita, Entfernen), Text als `x.png`, GIF, zu große und leere Datei abgelehnt ohne Rest; Farben nur `#rrggbb`, zu helle Knopf-Farbe abgelehnt, `/farben.css` nach `app.css` auf allen Seiten, Stand in der Adresse, Zurückstellen; Texte nur von der Technik; Verlauf für die Leitung; Sicherheits-Kopfzeilen Wort für Wort wie vorher; ohne Sitzung oder Formular-Schutz nichts; Aufbau der Datenbank unverändert |
| `test_technik_favicon.php` | Favicon der Technik: PNG und ICO am Kopf geprüft (quadratisch, Grenzen, 200 KB, Bilder ganz in der Datei, PNG oder BMP, keine Cursor-Datei, Text und SVG abgelehnt ohne Rest), fester Name im Datenordner, immer nur eine Datei, `/favicon.ico` und `/favicon.png` mit dem echten Typ ohne Cookie, keine andere Datei über diese Adressen, `apple-touch-icon` nur bei PNG ab 180, Manifest der Leitung (ohne Anmeldung, JSON, Symbol nur mit PNG), `rel="manifest"` nur unter `/admin`, Sicherheitsregel nur um `manifest-src 'self'` ergänzt, nur die Technik, Verlauf für die Leitung |
| `test_mail.php` | Mail an die Verteiler: fester Betreff (Konstante, kein Feld), bei Rot von selbst je Verteiler eine eigene Mail mit den Angaben der Technik (ans Team nie der Link der Eltern: mit Team-Link dieser, ohne keiner; auch bei „Nochmal senden“, beim Nachholen und mit nur dem Team als Verteiler; die Mail an die Eltern unverändert), nur einmal je Datum (zweiter Bereich, Gelb, freie Plätze, Sperren nicht; Sperre gegen doppeltes Senden), Strecke (eine Mail, „… bis …“ im Betreff und im Text, über den Jahreswechsel mit Jahr bei beiden, „Nochmal senden“ mit demselben Betreff), weiter weg als morgen (wartet, geht am Vortag, entfällt ohne Rot), Fehler (Auslösen geht trotzdem, Stand auf der Seite „Tag“, „Nochmal senden“ nur an den gescheiterten Verteiler, ohne Adresse der App keine Mail), Verteiler leer, Text und Abbinder (Link fest dazwischen, `{link}` abgelehnt, „Nochmal senden“ nur mit dem Text), Text nur für einen Tag (Karte mit Feld, Link und Abbinder nur zum Ansehen, „Nochmal senden“ schickt ihn, der nächste Tag hat wieder den Text unter Einstellungen, zurück zur Vorgabe, nur heute oder morgen und nur bei Rot, vergangene Tage fallen heraus), beide Teile der Mail (`multipart/alternative`, Link fett, nichts zum Nachladen), Umzug alter Vorlagen ohne Verlust, Technik-Seite ohne Felder für Text, Abbinder und Betreff, keine Zeilenumbrüche in Betreff, Name und Adressen (genau die erwarteten Kopfzeilen, Umlaute nach RFC 2047), Probe an den Absender, Passwort auf keiner Seite, nicht in der Sicherung, nicht im Verlauf, Prüfungen der Technik, das Gespräch mit dem Server über ein lokales Paar von Strömen (STARTTLS, PLAIN, LOGIN, Punkte am Zeilenanfang, Fehler des Servers, Schweigen), Aufbau der Datenbank unverändert; durch die Seiten nur ohne Senden: Technik trägt ein, Leitung trägt ein (`{link}` abgelehnt), abgelehntes „Nochmal senden“, keine Rolle kann die Schritte der anderen, ohne Sitzung oder Formular-Schutz nichts |
| `test_datenschutz.php` | Datenschutz: gesperrte Seite, Seite „Datenschutz“ und 404 ohne Cookie (jeder Weg, mit und ohne Cookies im Browser, Bremse), `nb_g` erst mit gültigem Link und bei Leitung und Technik, Formular-Schutz wie bisher (auch ohne Kennung kein Schritt), jede Frist im Text aus dem Code (Kopie vor einem Update aus `server/`, keine eigene nächtliche Sicherung, Backup des Anbieters 7 Tage, „7 Tage“ nur dort), Text duzt ohne Fachwörter und ohne Daten aus der Datenbank, die zwei Felder (maskiert, Grenzen, leer, in der Sicherung; die Technik trägt sie ein, die Leitung sieht nur die Karte), Links „Datenschutz“ und „Impressum“ auf jeder Seite, `/impressum` (mit und ohne Feld, ohne Cookie, mit Eltern-Passwort, nichts sonst aus der Datenbank), Satz am Kommentar-Feld, die zwei Sätze zu den Fehlversuchen (einmal am Tag und bei jedem neuen), Name-Zeile und KI-Satz genau einmal ganz unten nur auf `/datenschutz` (die Name-Zeilen zum Ansehen auch in der Karte „Datenschutz“ der Technik), kein Aufruf nach außen im Code der App außer je einer Stelle für Ntfy und für die Mail, Links nach außen nur die feste Liste (keine andere Adresse im Code, Prüfung der Seiten fällt bei jedem anderen Verweis auf) |
| `test_versuche.php` | Fehlversuche einmal am Tag aufräumen: im täglichen Lauf von `schliessen()` ohne neuen Fehlversuch weg, Grenze `VERSUCHE_STUNDEN` auf die Sekunde, alle Arten (auch: Web trägt genau diese ein), Bremse bleibt, höchstens einmal am Tag (derselbe Merker wie das Leeren der IP), neuer Fehlversuch löscht weiter sofort, Uhr der Fehlversuche (`time()`) auch bei vorgegebener Uhr der App, `bin/schliessen.php` mit Wegwerf-Datenbank (Ausgabe ohne IP und Namen) |
| `test_bremse.php` | Bremse: unterhalb der Gesamtbremse keine Grenze für alle zusammen (40 Fehlversuche von acht fremden IPs, eine neunte meldet sich als Leitung und Technik an, gibt das Eltern-Passwort ein, findet ein Kind), je IP 5 in 15 Minuten an allen vier Stellen, Tages-Link 30 je IP (29 offen, danach falsche gebremst, der richtige weiter durch, nach 300 auch er nicht, andere IP hinein), Kommentare (300 sichtbare je Tag, gelöschte zählen nicht, Leitung ausgenommen, 20 je IP in 15 Minuten auch mit gelöschten, ohne IP gemeinsam), Seiten dazu, Stand der Datenbank 7 und die Tabellen der Bremse wie bisher |
| `test_audit.php` | Fehler aus den Audits vom Dezember 2026, je einer pro Test (Zählung nach Zurücknehmen und nach einem Wechsel des Bereichs, Link über Wochenende und 1. August, lange Strecken, Mail nach dem Aufheben des ersten Tages, Passwörter, Texte) |
| `test_abholzeit.php` | Abholzeit je Tag und Bereich: nur gültige Uhrzeit oder leer (sonst nichts gespeichert, nichts ausgelöst), beim Auslösen und im Zeitraum, am Tag ändern und leeren (auch gesperrt), geht mit dem Tag (Rot aufheben, alte Tage löschen), Ampel der Eltern (offen und mit Link), Feld der Leitung und Kalender, Ntfy (Zeile unter dem Text, Probe ohne), Mail (unter dem Text oder bei `{abholung}`, auch im Abbinder), Datensicherung, Stand 6 bekommt die Spalte; durch die Seiten mit Ablehnung, ohne Anmeldung oder Formular-Schutz nichts |
| `test_gesamtbremse.php` | Gesamtbremse für Leitung und Technik: 49 Fehlversuche von verschiedenen IPs noch nicht, der 50. schon, nach 15 Minuten frei, je Art für sich; bekanntes Gerät kommt durch (auch von neuer IP), unbekanntes wartet ohne Prüfung des Passworts (kein neuer Fehlversuch, dieselbe Meldung), Bremse je IP für bekannte Geräte wie bisher; nur HMAC gespeichert; nach 180 Tagen vergessen, neue Anmeldung verlängert, täglicher Lauf löscht; höchstens 20 je Art; Eltern-Passwort, Namens-Suche, Tages-Link ohne Gesamtbremse; Verlauf der Technik ohne IP, höchstens einmal je 15 Minuten; nicht in der Sicherung; Tabelle ohne neuen Stand; Texte aus den Konstanten |
| `test_haertung.php` | Passwörter beim Setzen (Länge in Zeichen, Technik ab 14, zu leichte für Leitung und Technik abgelehnt, Eltern nur die Länge, ein altes leichtes gilt weiter), Bremse beim bisherigen Passwort (Leitung und Technik, je IP, gezählt unter ihrer Art), HSTS nur über HTTPS, Formular-Schutz an der Anmeldung (bestehendes `nb_g` gleicher Wert ohne Anmeldung, untergeschobenes `nb_g` abgelehnt, nach dem Abmelden ungültig), `nb_g` bei jeder Nutzung verlängert |
| `test_nachbesserung.php` | Eltern nur ab heute (Schritt, Weitergeben, Zurücknehmen, Tausch anbieten und annehmen, auch wieder geöffnet; die Leitung schon), Ntfy beim Zeitraum am ersten ungemeldeten Datum, neuere Datenbank öffnet nicht (nichts geändert), zwei Indizes für `versuche` (auch in älterer Datenbank, genutzt), doppelte Namen wie die Suche, ausgetragene Kinder auf einmal löschen (auch über die Seiten, Häkchen, Formular-Schutz, nur Leitung), Einstellungen in einem Zug, nur ganze Platzzahlen und gültiges „Rot bis“, Abwesenheit ohne freien Grund |
| `test_anrede.php` | die App duzt überall, keine förmliche Anrede |
| `test_aushang.php` | Aushang: der QR-Code zurückgelesen, die Seite `/admin/aushang` |
| `test_eltern_tage.php` | Übersicht „Mein Kind an den roten Tagen“ |
| `test_texte_strecke.php` | Texte zu roten Strecken, zum Anmelden und zur Mitteilung stimmen mit dem Verhalten |
| `test_titel.php` | eigener Titel der App |
| `test_trennung.php` | im Repository steht nichts von einer bestimmten Kita |
| `test_vergabe_luecken.php` | Wiedernehmen im Anmelden, vorläufige Plätze beim Auslösen, Zähler nur durch die App |
| `test_zeitraum.php` | „Rot bis“, „Morgen auch rot“, Rot aufheben, ein Link für die rote Strecke |
| `test_uebersprungen.php` | ein zweiter Lauf ohne `php-cgi` (`NB_TEST_OHNE_CGI=1`): übersprungene Tests mit Namen, Grund und Zahl, kein Fehlschlag, die anderen laufen |

`test_seiten.php` braucht `php-cgi` (bei PHP dabei) und legt je Test eine eigene Datenbank in einem Wegwerf-Ordner an;
es läuft ohne Netz und ohne gestarteten Server. Fehlt `php-cgi`, werden diese Tests übersprungen und das wird gesagt:
jeder steht mit „ÜBER“ und dem Grund in der Ausgabe (die Seitentests von `test_seiten`, `test_tageslink`,
`test_verlauf_ip`, `test_tage_loeschen`, `test_zeitraum`, `test_technik`, `test_technik_aussehen` und `test_technik_favicon` je Datei als ein Eintrag), und die letzte Zeile zählt sie („…, N übersprungen“ und darunter
„Übersprungen, php-cgi fehlt: N Tests (nicht geprüft)“). Übersprungene Tests zählen nicht als bestanden, machen den
Lauf aber auch nicht rot. Ein Test meldet das mit `uebersprungen('Grund')` aus `tests/run.php`. Mit
`NB_TEST_OHNE_CGI=1 php tests/run.php` sieht man, was ohne `php-cgi` liefe.

## Kinderliste importieren

Im Admin-Bereich unter „Kinder" → „Kinderliste importieren" die Liste als Text einfügen:

```text
## Eulen (U3)
- Anna
- Emma; K.
- Emma; T.

## Füchse (Ü3)
- Emil
```

- Eine Überschrift je Gruppe, der Bereich (`U3` oder `Ü3`) in Klammern. Gruppen, die es noch nicht gibt, entstehen dabei.
- Ein Kind je Zeile. Bei gleichem Vornamen im selben Bereich kommt hinter ein Semikolon ein Zusatz.
- Auch möglich, eine Zeile je Kind: `Bereich; Gruppe; Vorname; Zusatz`, freiwillig danach `Zähler; letzter Platz`.
- Kinder, die es schon gibt, bleiben unverändert; die Liste lässt sich also mehrfach einspielen. Das gilt auch für
  ausgetragene Kinder: sie bleiben ausgetragen, und das Ergebnis nennt sie.
- Den Zähler bringt keine Liste mit: Jedes neue Kind startet mit dem Durchschnitt seines Bereichs. Steht in der Liste
  ein Zähler, wird er überlesen, und das Ergebnis des Imports sagt es; der letzte Platz (`2026-11-05`) gilt.
- Ältere Listen gehen weiter: Steht nach dem Zusatz genau `A` oder `B` (die frühere Hälfte), wird das Feld übergangen.
- **Wechsel des Bereichs** (Seite „Kinder“, eine Gruppe des anderen Bereichs wählen): Das Kind startet dort mit dem
  Durchschnitt des neuen Bereichs. Hat es an einem Tag, der noch nicht geschlossen und gezählt ist, einen Platz oder eine
  Anmeldung, lehnt die App den Wechsel ab (wie bei „Ganz löschen“); der Platz ließe sich sonst nicht mehr abgeben oder
  streichen. Ein Wechsel der Gruppe im selben Bereich geht immer.

**Echte Kindernamen gehören nie in dieses Repository.** Die echte Liste wird nur in die laufende Instanz eingespielt.

## Die Regeln in Kürze

- Je Bereich gibt es höchstens so viele sichere Plätze, wie die Leitung in den Einstellungen (Karte „Tag“, „Sichere
  Plätze U3“ und „Sichere Plätze Ü3“, 0 bis 99, Vorgabe 10) eingestellt hat; der Rest sind Notplätze (bei 0 sind alle
  Plätze Notplätze). Bei so vielen Plätzen oder weniger sind alle Plätze sichere Plätze. Gespeichert als Zeilen
  `sichere_U3` und `sichere_UE3` bei den Einstellungen; eine schon gespeicherte gemeinsame Zahl (`sichere_plaetze`)
  gilt für beide Bereiche, bis ein Bereich eine eigene hat. Eine neue Zahl gilt ab dem nächsten Auslösen (bei „Rot
  bis“ für jeden Tag des Zeitraums): Der Tag merkt sich seine Zahl in der Spalte `tage.sichere_plaetze`, eine neue
  Einstellung ändert ihn nicht. Ein älterer Tag ohne Zahl (leere Spalte) rechnet mit 10 (`NB_SICHERE_PLAETZE_VORGABE`).
  Datenbank-Stand 5: nur diese eine neue, leere Spalte, angelegt, wenn sie fehlt; ältere Stände der App laufen weiter.
- **Sichere Plätze am Tag ändern:** Solange der Tag offen ist, ändert die Leitung auf der Seite „Tag“ bei „Sichere
  Plätze“ die Zahl (0 bis zur Platzzahl des Tages). Die Platzzahl bleibt, kein Kind verliert seinen Platz; es ändert
  sich nur die Art belegter Plätze, bis so viele sicher sind (oder es keine Notplätze mehr gibt). Weniger: die zuletzt
  vergebenen sicheren Plätze werden Notplätze (Reihenfolge wie beim Reduzieren). Mehr: die frühesten Notplätze werden
  sicher. Betrifft das Kinder, nennt sie erst eine Warnung; geändert wird erst mit „Trotzdem ändern“, und nur, wenn
  die gezeigte Lage noch stimmt (sonst kommt die Warnung neu). Im Verlauf steht je Kind eine Zeile
  `sicherzahl:VON:AUF:I/N` direkt hintereinander, gezeigt als ein Eintrag „Sichere Plätze von … auf … geändert“;
  „Rückgängig“ (nur die Leitung, nur am offenen Tag) stellt Zahl und Art aller dieser Plätze wieder her, solange die
  Zahl noch die geänderte ist und keines der Kinder einen neueren Schritt hat. Ohne betroffene Kinder ändert sich nur
  die Zahl, ohne Eintrag im Verlauf. Die Art zählt nicht anders: ein genutzter Notplatz zählt wie ein sicherer.
- Sichere Plätze bekommen die anwesenden Kinder mit dem niedrigsten Zähler. Bei Gleichstand zuerst, wer am längsten
  keinen Platz hatte; ist auch das gleich, entscheidet das Los. Gelost wird einmal beim Auslösen, gespeichert werden
  die Plätze; danach ändert sich die Reihenfolge nicht mehr. Die alten Spalten `kinder.haelfte` und
  `tage.haelfte_vorn` bleiben in der Datenbank und bekommen bei neuen Zeilen den festen Wert `A`.
- Abwesende Kinder (Seite „Abwesend“ der Leitung; sie zeigt 1, 2, 3 oder 6 Monate voraus, Vorgabe 3) werden übersprungen, ihr
  Zähler bleibt. Gespeichert wird nur von wann bis wann, ohne Grund; auch „Abwesenheit von Hand eintragen“ überliest ein
  mitgeschicktes Feld `grund` (ältere Einträge mit einem Grund bleiben, wie sie sind).
- Ein abgegebener Platz wird ein freier Notplatz; wer zuerst kommt, bekommt ihn.
- Vor „Platz abgeben" und „Platz weitergeben" fragt die Eltern-Seite noch einmal nach (eine Seite vom Server, kein
  Browser-Fenster): Kind, Tag, beim Weitergeben das andere Kind und was danach nicht mehr geht, dazu „Ja, Platz abgeben"
  bzw. „Ja, Platz weitergeben" und „Abbrechen". Erst der Ja-Knopf schickt das Bestätigungs-Feld mit (und den
  Formular-Schutz); ohne dieses Feld ändert der Server nichts. Die Leitung gibt ohne Rückfrage ab und weiter. Ebenso vor
  „Tausch anbieten“ und „Tausch annehmen“ (siehe unten).
- Statt abzugeben, lässt sich ein Platz (sicher oder Notplatz) auch **direkt an ein bestimmtes Kind weitergeben**:
  an ein Kind aus demselben Bereich, das an dem Tag keinen Platz hat und nicht abwesend oder gestrichen ist,
  nur solange der Tag offen ist. Der Platz wechselt in einem Schritt (eine Transaktion) und ist nie frei; die Zahl der
  freien Plätze bleibt gleich. Das andere Kind hat danach einen Notplatz und zählt, das abgebende zählt nicht. Das andere
  Kind muss nicht zustimmen, seine Eltern können den Platz wieder abgeben. Zurückholen kann ihn nur die Leitung
  („Rückgängig" im Verlauf nimmt beide Teile zusammen zurück); auf der Seite „Tag" kann sie auch selbst weitergeben.
  Nach einem Weitergeben gibt es bei „Mein Kind" kein „Platz doch wieder nehmen": das abgebende Kind nimmt einen freien
  Platz wie alle anderen über „Freien Platz nehmen" (im Anmelden: „Für einen freien Platz anmelden") und hat dann einen Notplatz.
  Im Verlauf stehen dafür zwei Zeilen direkt hintereinander (`weitergabe`, `erhalten`), gezeigt als ein Eintrag
  „von … an …". Sind die Namen versteckt, wird das andere Kind mit Vorname und Gruppe eingetippt (gleiche Bremse).
- **Plätze tauschen** (wenn mehrere Tage rot sind): Kind A hat am Tag X einen Platz, Kind B am Tag Y, beide im selben
  Bereich, beide Tage offen. Bei „Mein Kind“ wählen die Eltern von A am Tag X unter „Platz tauschen …“ den Tag Y und
  das Kind B (Auswahl aus Tag und Kind; sind die Namen versteckt, den Tag aus der Auswahl und B mit Vorname und Gruppe,
  gleiche Bremse). Zur Wahl steht nur, wer am anderen Tag einen Platz hat und am eigenen keinen, nicht gestrichen, nicht
  abwesend, auf der Liste. Daraus wird ein **Angebot**; an den Plätzen ändert sich nichts. Die Eltern von B sehen es bei
  „Mein Kind“ an beiden Tagen mit „Tausch annehmen“ und „Ablehnen“, die von A mit „Angebot zurückziehen“. Anbieten
  und Annehmen gehen über die Rückfrage („Ja, Tausch anbieten“, „Ja, Tausch annehmen“). Erst das Annehmen tauscht beide
  Plätze in einer Transaktion: jeder Platz behält seine Art (sicher oder Notplatz), an keinem der beiden Tage ändert
  sich die Zahl der belegten, freien oder sicheren Plätze; danach prüft der Server das noch einmal. Gezählt wird wie
  immer: jedes Kind +1 für den Tag, an dem es kommt. Annehmen, ablehnen und zurückziehen nur, wer das passende Kind auf
  dem Gerät ausgewählt hat. Je Kind und Tag gibt es höchstens ein offenes Angebot. Es gibt keine Benachrichtigung: die
  Familien sprechen sich selbst ab.
  Ein Angebot **verfällt**, sobald einer der Tage nicht mehr offen ist oder sich bei einem der beiden Kinder an einem
  der beiden Tage etwas ändert (ein Schritt im Verlauf, auch einer, der wieder zurückgenommen wird, oder eine
  Abwesenheit). Dafür merkt es sich beim Anbieten diesen Stand; geprüft wird beim Lesen und beim Annehmen (dann wird es
  mit einem klaren Satz gelöscht, nichts getauscht). Gelöscht werden verfallene Angebote beim nächsten Aufruf
  (`schliessen()`), beim Sperren und Schließen eines Tages sofort, mit „Rot aufheben“ eines Tages und mit dem Löschen
  eines Kindes. Die Datensicherung der Technik nimmt die offenen Angebote mit, wie sie sind (sie sind kurzlebig und werden
  beim Lesen ohnehin gegen den Stand geprüft).
  Im Verlauf stehen vier Zeilen direkt hintereinander (`tausch:1` A gibt am Tag X ab, `tausch:2` B bekommt am Tag X,
  `tausch:3` B gibt am Tag Y ab, `tausch:4` A bekommt am Tag Y), gezeigt an jedem der beiden Tage als ein Eintrag
  „Platz getauscht: … gibt den Platz an … und bekommt dafür dessen Platz am …“. Die Leitung tauscht nicht selbst; sie
  nimmt einen Tausch nur als Ganzes zurück („Rückgängig“ an einem der beiden Tage: alle vier Zeilen), und nur, wenn keines
  der beiden Kinder an einem der Tage einen neueren Schritt hat. Eltern nehmen einen Tausch nicht zurück. Nach einem
  Tausch gibt es wie nach dem Weitergeben kein „Platz doch wieder nehmen“.
  Meldungen und Bedienung: „Angebot gibt es nicht“, „gehört nicht zu deinen Kindern“ und „schon weg“ sagen dasselbe
  (`Notbetreuung::ANGEBOT_WEG`), damit sich Angebots-Nummern nicht erraten lassen. Bei versteckten Namen sagt die App
  zum anderen Kind immer nur `Notbetreuung::TAUSCH_KIND_GEHT_NICHT`, ob es an einem Tag einen Platz hat, gestrichen oder
  abwesend ist, erfährt man nicht. „Ablehnen“ fragt wie „Tausch annehmen“ erst nach („Ja, Tausch ablehnen“). Die Leiste
  der Tage nennt den Wochentag („Mi 09.12.2026“, heute „Heute, Mi“) und zeigt an Tagen mit einem offenen Angebot für
  ein ausgewähltes Kind „⇄ Tauschangebot“. Die Knöpfe sind größer (`.knopf` 3 rem hoch, `.knopf.klein` 2,75 rem).
  Datenbank-Stand 6: nur die neue Tabelle `tausch_angebote` (`CREATE TABLE IF NOT EXISTS`, Verweise auf Tag und Kind mit
  `ON DELETE CASCADE`); nichts an den bestehenden Tabellen, ältere Stände der App laufen weiter.
- Gezählt wird beim Sperren durch die Leitung oder beim Schließen zur Schließzeit (Vorgabe 18:00), je Tag genau
  einmal: +1 für jedes Kind, das dann einen Platz hat. Gestrichene Kinder („nicht erschienen") zählen nicht.
- Ändert die Leitung nach dem Zählen noch etwas, wird die Zählung des Tages sofort berichtigt.
- **Plätze reduzieren, auch wenn alle belegt sind:** Fällt noch mehr Personal aus, senkt die Leitung bei „Plätze“ auf
  der Seite „Tag“ die Zahl auch unter die belegten Plätze (kleinste Zahl 1, wie bisher). Erst kommt eine Warnung
  „Achtung: Alle Plätze sind bereits belegt.“ (sind noch welche frei: „Achtung: Es sind mehr Plätze belegt.“) mit den Kindern, die ihren Platz verlieren, die mit sicherem Platz in
  einer eigenen Zeile; geändert wird erst mit „Trotzdem reduzieren“. Es weichen zuerst die Notplätze, reicht das nicht,
  auch sichere Plätze, jeweils der zuletzt vergebene zuerst (nach dem neuesten gültigen Schritt im Verlauf; sichere
  Plätze ohne Schritt in umgekehrter Reihenfolge des Auslösens). Die Bestätigung schickt die gezeigte Lage mit (Zahl
  vorher und nachher, Kinder mit Art); hat sie sich bis zum Klick geändert, wird nichts reduziert und die Warnung
  kommt neu. Platzzahl und Plätze ändern sich in einer Transaktion; die weichenden Plätze stehen danach auf
  `gestrichen` und zählen nicht, auch an gesperrten oder geschlossenen Tagen (die Zählung rechnet neu). Im Verlauf steht
  je Kind eine Zeile `reduziert:VON:AUF:I/N` direkt hintereinander, gezeigt als ein Eintrag „Plätze von … auf …
  reduziert, weil Personal fehlt“; „Rückgängig“ nimmt alle Zeilen zusammen zurück (Zahl und Plätze mit ihrer Art), solange
  die Zahl noch die reduzierte ist und keines der Kinder einen neueren Schritt hat. Die Eltern sehen bei „Mein Kind“,
  dass die Leitung den Platz streichen musste, weil Personal fehlt; wieder nehmen oder sich dafür anmelden geht nicht,
  einen Platz geben kann nur die Leitung. Keine Mitteilung über Ntfy, am Aufbau der Datenbank ändert sich nichts.
- Sperren und Schließen lassen sich jederzeit zurücknehmen: „Tag wieder öffnen" auf der Seite „Tag" nimmt auch die
  Zählung zurück. Der Tag bleibt dann offen, bis die Leitung ihn sperrt, spätestens bis zur nächsten Schließzeit nach
  dem Öffnen (vor 18:00 geöffnet: am selben Abend, danach: am nächsten Abend), und zählt dann neu.
- **Eltern nur ab heute:** Eltern ändern nur Tage ab heute. An einem vergangenen Tag, der noch offen ist (er schließt
  erst beim nächsten Aufruf) oder den die Leitung wieder geöffnet hat, lehnt der Server jeden Schritt der Eltern ab
  („Der … ist vorbei. Änderungen macht jetzt nur noch die Leitung.“): Platz abgeben oder nehmen, weitergeben,
  zurücknehmen, Tausch anbieten; ein Angebot zum Tauschen, dessen einer Tag vorbei ist, gilt nicht mehr und ist beim
  Annehmen weg. Die Leitung ändert den Tag weiter.
- **Nur ab heute:** Rot setzen geht nur für heute und spätere Tage. Ein Tag vor heute (auch das „von“ eines Zeitraums)
  lehnt der Server ab („Der … ist schon vorbei. Rot setzen geht nur ab heute.“); er würde sonst beim nächsten Aufruf
  sofort geschlossen und gezählt. Dasselbe gilt für heute, wenn die Schließzeit schon vorbei ist („Heute ist die
  Schließzeit (18:00 Uhr) schon vorbei … Rot setzen geht jetzt erst ab morgen.“). Die Seite eines vergangenen Tages zeigt
  statt des Formulars einen Satz.
- **Mehrere Tage rot:** Beim Auslösen gibt „Rot bis“ (freiwillig) den letzten Tag eines Zeitraums an, höchstens
  `Notbetreuung::ZEITRAUM_TAGE` (31) Kalendertage. Ist „Rot bis“ kein gültiges Datum, lehnt der Server mit Meldung ab,
  statt es still zu übergehen; die Platzzahl (auch beim Ändern am Tag und in den Einstellungen) nimmt er nur als ganze
  Zahl („1e1“ oder „4a“ nicht). Die App legt die Tage einzeln an, ältester zuerst
  (`zeitraumAusloesen()`, je Tag `ausloesen()`); Samstag und Sonntag und Tage, die für den Bereich schon rot sind,
  übergeht sie (Feiertage kennt sie nicht). Jeder Tag wird für sich verteilt; die Plätze anderer, noch nicht gezählter
  Tage des Bereichs zählen dabei vorläufig mit, frühere und spätere (so ändert es nichts, welcher Tag zuerst ausgelöst
  wird; die Karte zum Auslösen nennt diese Tage): wer an einem Tag einen Platz hat, rückt am nächsten etwas nach hinten
  (sein Zähler zählt dort vorläufig 1 mehr; ein Kind mit viel niedrigerem Zähler kann trotzdem wieder vorn sein). Bricht ein Tag ab,
  bleiben die schon angelegten, und die Meldung nennt, bis wohin es ging. Die Mitteilung über Ntfy geht für einen
  Zeitraum einmal (für seinen ersten neuen, noch nicht gemeldeten Tag, siehe „Ntfy“). „Morgen auch rot“ auf der Seite „Tag“ setzt den nächsten Werktag mit Bereich
  und Plätzen des Tages rot (nach demselben „rot“ wie beim Auslösen).
- **Rot aufheben:** „Rot aufheben“ (früher „Auslösen zurücknehmen“) nimmt einen Bereich an einem Tag ganz zurück, mit
  Liste, Anmeldungen und Verlauf dieses Tages; „Rot aufheben ab diesem Tag“ dazu alle späteren roten Tage desselben
  Bereichs. Beides nur für Tage, die offen und noch nicht gezählt sind; gesperrte oder geschlossene Tage bleiben stehen.
  Die anderen Tage behalten ihre Verteilung (die Eltern kennen sie schon). Ausnahme: ein Tausch mit einem Tag, der bleibt,
  wird dort vorher aufgelöst (`Notbetreuung::tauscheAufloesen()`, in derselben Schreibsperre): der andere Tag geht an das
  Kind zurück, das ihn vor dem Tausch hatte, und die beiden Zeilen dort gelten als von der Leitung zurückgenommen (ist der
  Tag gezählt, wird neu gezählt). Hat sich dort nach dem Tausch bei einem der beiden Kinder etwas geändert oder ist der Tag
  schon vorbei (vergangen oder geschlossen), bleibt er, wie er ist. Die Rückfrage beim Aufheben nennt beides. Kommentare bleiben stehen; ist der Tag danach nicht mehr rot,
  stehen seine Kommentare nur noch auf seiner eigenen Seite (bei der Leitung, mit „Löschen“; die Eltern sehen sie nicht), nicht mehr bei den anderen Tagen der Strecke. Auch das sagt
  die Rückfrage, wenn der Tag Kommentare hat. Danach zeigt die Ampel für diese Tage wieder
  Grün (oder Gelb, wenn es eingeschaltet ist).
- Die Regeln stehen als Code in `src/Vergabe.php` (reine Rechnung) und `src/Notbetreuung.php`.

## So werden freie Plätze vergeben

Die Leitung wählt in den Einstellungen, wie die **freien Plätze** (Notplätze und abgegebene Plätze) vergeben werden.
Die sicheren Plätze gehen in allen drei Arten nach dem Zähler wie oben.

| Art | So läuft es |
| --- | --- |
| **Sofort** (Vorgabe) | Wer zuerst kommt, bekommt den Platz. |
| **Losen** | Bis zu einer Uhrzeit melden die Eltern ihr Kind an („Für einen freien Platz anmelden“). Mehr Anmeldungen als Plätze: das Los entscheidet. |
| **Der Reihe nach** | Wie Losen; bei mehr Anmeldungen als Plätzen zuerst der niedrigste Zähler, dann wer am längsten keinen Platz hatte, erst dann das Los. |

- Der Tag merkt sich beim Auslösen seine Art und das Ende des Anmeldens (beim Auslösen änderbar; nicht vorbei und vor
  dem Schließen des Tages). Umschalten wirkt ab dem nächsten Auslösen.
- Was das Formular zum Auslösen bei „Anmelden bis“ vorschlägt, wählt die Leitung in den Einstellungen
  (`anmelden_art`): **Minuten nach dem Auslösen** (Vorgabe, `anmelden_minuten`, 60) oder eine **feste Uhrzeit**
  (`anmelden_uhrzeit`, Vorgabe 08:00) am roten Tag; am Abend vorher ausgelöst also am nächsten Morgen. Ist die feste
  Uhrzeit beim Auslösen schon vorbei oder nicht vor dem Schließen des Tages, schlägt das Formular wie bei den Minuten
  jetzt + Minuten vor. Die Uhrzeit muss beim Speichern vor der Schließzeit liegen. Ohne Angabe (etwa bei „Morgen auch
  rot“) gilt derselbe Vorschlag. Beides sind Einstellungen, kein neuer Datenbank-Stand. Das Ende nach dem Auslösen
  verschieben geht bewusst nicht.
  Mit „Rot bis“ bekommen alle Tage des Zeitraums dasselbe Ende des Anmeldens: auch für die späteren Tage wird dann schon
  vergeben. Das Formular zum Auslösen sagt es. Liegt das Ende nicht am Tag selbst, nennt die Eltern-Seite dieses Tages es
  mit Wochentag und Datum („Vergabe am Mo, 07.12., um 08:00 Uhr“) statt „heute“, ebenso die Meldungen und das Ergebnis
  der Vergabe.
- Solange das Anmelden läuft, nimmt niemand einen freien Platz sofort (nur den eigenen, gerade abgegebenen Platz kann man
  wieder nehmen; die Leitung kann mit „Platz geben“ weiter einen Platz geben). Angemeldet werden können Kinder ohne Platz,
  nicht abwesend, nicht gestrichen. Abgeben, Weitergeben und Tauschen bleiben; ein abgegebener Platz kommt in die
  Vergabe, wer einen Platz anders bekommt, dessen Anmeldung ist erledigt.
- Die Vergabe läuft beim ersten Aufruf nach dem Ende (über `schliessen()`, wie das Schließen am Abend, also auch mit
  `bin/schliessen.php`), mit „Jetzt vergeben“ der Leitung, oder vor dem Sperren bzw. Schließen. Genau einmal: in einer
  Transaktion, „vergeben am“ wird nur gesetzt, wenn es leer ist.
- Ein Platz aus der Vergabe ist ein Notplatz und zählt wie jeder genutzte Platz. Danach gilt für alle Plätze, die frei
  werden oder übrig sind, wieder „wer zuerst kommt“; niemand rückt von selbst nach.
- Das Los mischt mit `random_int`; Tests setzen mit `Notbetreuung::setzeZufall()` eine Quelle mit festem Startwert ein.
- Alle sehen, wer angemeldet ist; sind die Namen versteckt, nur die Zahl. Die Leitung sieht auf der Seite „Tag“ die
  Angemeldeten und im Verlauf, wie vergeben wurde, mit Reihenfolge, Zähler und letztem Platz zur Zeit der Vergabe.

**Mehrere rote Tage hintereinander:** Für die freien Plätze zählt als Strecke, was für einen Bereich hintereinander rot
ist (`rotStrecke($datum, $bereich)`; Samstag und Sonntag dazwischen unterbrechen nicht, ein Werktag ohne Rot für
diesen Bereich beendet sie). Ohne Bereich zählt weiter jeder rote Tag (Link der Eltern, Kommentare).

- **Der Reihe nach:** Bei der Vergabe zählen die Plätze früherer, noch nicht gezählter Tage desselben Bereichs
  vorläufig zum Zähler und zu „zuletzt“ dazu (`vorlaeufigePlaetze()`; anders als beim Auslösen nur die früheren Tage). Gespeichert wird davon nur,
  was bei der Vergabe galt (`zaehler_damals`, `letzter_damals`); der Zähler selbst ändert sich erst beim Schließen.
  Sind mehrere Tage zugleich fällig (ein Zeitraum hat ein gemeinsames Ende des Anmeldens), vergibt
  `vergabenNachholen()` nach Datum, den frühesten zuerst. Wer am Montag einen Platz hat, rückt am Dienstag etwas nach
  hinten (+1 auf den Zähler, wie beim Auslösen). So sagen es auch die Texte für Eltern und Leitung.
- **Sofort („Wer zuerst kommt“):** Hat ein Kind an einem anderen Tag der Strecke einen Platz (vom Auslösen oder einen
  freien, belegt), nimmt es einen freien Platz an einem weiteren Tag erst am Vorabend ab 18 Uhr
  (`Notbetreuung::STRECKE_FREI_AB`; vor einem Montag am Sonntag). Bis dahin gehen die freien Plätze an Kinder ohne
  Platz in der Strecke; was am Vorabend noch frei ist, darf jeder nehmen. Die Eltern-Seite zeigt dann statt des Knopfs
  den Satz, ab wann es geht; der Server prüft es selbst (`streckenSperreBis()`). Dieselbe Grenze gilt für die Umwege
  der Eltern: Weitergeben an ein Kind mit Platz in der Strecke (es fehlt auch in der Auswahl; bleibt keins übrig, steht
  statt „Platz direkt weitergeben an …“ ein Satz, und mit versteckten Namen nennt der Text die Regel), „Platz doch wieder
  nehmen“ und das Zurücknehmen eines „Platz abgeben“, wenn das Kind seit dem Abgeben an einem anderen Tag der Strecke
  einen Platz bekommen hat (den eigenen Platz ohne solchen Umweg nimmt es wie bisher wieder). Tauschen bleibt: die
  Zahl der Plätze je Kind ändert sich dabei nicht. Die Leitung ist nicht betroffen.
- **Losen** bleibt, wie es ist: jeder Tag wird für sich gelost. An Tagen mit „Losen“ und „Der Reihe nach“ gilt die
  Grenze am Vorabend auch nach der Vergabe nicht.
- Für die Eltern: unter der Ampel ein kurzer Hinweis, wenn der Tag für einen Bereich zu einer Strecke aus mehreren
  Tagen gehört (von wann bis wann, der Satz zur Art), und in „Fragen und Antworten“ immer die Frage „Was gilt, wenn
  mehrere Tage hintereinander Rot sind?“ mit dem Satz zur Art (je Bereich, wenn sie verschieden ist). Die Datenbank
  ist dafür unverändert.
- Datenbank-Stand 3: drei neue Spalten am Tag (`vergabe`, `anmelden_bis`, `vergeben_am`) und die Tabelle `anmeldungen`,
  nur Ergänzungen. Ein Tag ohne Angabe gilt als „Sofort“; ältere Stände der App lesen und benutzen die Datei weiter (sie
  behandeln jeden Tag wie „Sofort“).

## Die Ampel

Die Eltern-Seite zeigt für jeden Tag eine Ampel:

- **Grün:** nichts ausgelöst, nicht vorgewarnt. Die Seite zeigt die Ampel, unten „So geht’s“, die Fragen und Antworten und die Anleitung für Ntfy; es ist nichts zu tun.
  Sind ein Kind gewählt und mindestens zwei Tage rot, steht darüber, bei jeder Farbe, die Karte „Mein Kind an den roten Tagen“ (`meineTage()`).
- **Gelb:** die Leitung hat auf der Seite „Tag" vorgewarnt, auf Wunsch mit einem kurzen Hinweis. Gilt nur für diesen Tag, zu tun ist nichts.
- **Rot:** für den Tag ist Notbetreuung ausgelöst (U3, Ü3 oder beide). Nur dann stehen „Mein Kind", die Listen und die Kommentare auf der Seite. Rot schlägt Gelb.

Über der Ampel steht die Leiste der Tage (heute und die Tage mit Rot oder Gelb), der gezeigte Tag ist darin markiert.

**Abholzeit:** Die Leitung trägt je Tag und Bereich ein, bis wann die Eltern ihr Kind abholen: beim Auslösen im Feld
„Abholung bis (freiwillig)“ (mit „Rot bis“ gilt sie für jeden Tag des Zeitraums) oder danach auf der Seite „Tag“ im Feld
„Abholung bis“ neben den Plätzen des Bereichs, auch am gesperrten Tag. Erlaubt ist nur eine Uhrzeit (`H:MM` oder
`HH:MM`, gespeichert als `HH:MM`) oder nichts; leer speichern nimmt sie heraus. Bei Rot steht sie in der Ampel der
Eltern, auf der offenen Seite unter der Hauptadresse und über den Link des Tages, je Bereich eine Zeile („U3: Abholung
bis 14:00“, `Notbetreuung::abholZeilen()`). Die Leitung sieht sie dazu auf der Seite „Abwesend“ (am Kopf des Tages und als Liste
unter der Tabelle). Sie steht in der Mitteilung über Ntfy, wenn sie beim Auslösen schon eingetragen ist (eine Zeile je
Bereich unter dem Text; die Mitteilung geht nur einmal je Datum, eine spätere Änderung schickt nichts nach), und in der
Mail an die Verteiler (unter dem Text oder beim Platzhalter `{abholung}`, siehe [Mail](#mail)). Gespeichert wird sie am Tag (Spalte
`tage.abholen_bis`, Datenbank-Stand 7, eine neue, leere Spalte; ältere Stände lesen und schreiben die Datei weiter) und
geht mit ihm: „Rot aufheben“ und das Löschen der alten Tage nehmen sie mit, die Datensicherung enthält sie. Sie kommt
nicht in den Verlauf: der hat je Zeile ein Kind, die Abholzeit gilt für alle. Eine feste Vorgabe je Wochentag gibt es
nicht.

**Kommentare einer roten Strecke:** Jeder Kommentar wird an dem Tag gespeichert, auf dessen Seite er geschrieben wurde
(die Löschfrist und die Grenze von `KOMMENTARE_JE_TAG` gelten weiter je Tag). Gehört ein roter Tag zu einer roten
Strecke aus mehreren Tagen (dieselbe Regel wie beim Link: Samstag und Sonntag dazwischen unterbrechen sie nicht, ein
Werktag ohne Rot beendet sie; `Notbetreuung::rotStrecke()`), stehen an jedem Tag der Strecke alle ihre Kommentare
zusammen, nach Zeit. Die Karte heißt dann „Kommentare (Fr, 11.12. bis Mo, 14.12.)“, an jedem Kommentar steht vor der
Uhrzeit sein Tag, und die kurze Zeile oben am Handy zeigt den neuesten der Strecke. Ein einzelner roter Tag und ein Tag
ohne Rot zeigen wie bisher nur ihre eigenen Kommentare. Bei der Leitung steht dieselbe Liste; „Löschen“ wirkt auf jeden
Kommentar der Strecke, aber über die Seite eines Tages nie auf einen Kommentar außerhalb seiner Strecke. Die Datenbank
ist dafür unverändert.

Bei Rot steht die Liste mit den Plätzen direkt unter der Ampel: darüber nur die kurze Karte „Mein Kind" (das
gewählte Kind mit Stand und Knopf, oder zugeklappt „Dein Kind auswählen“) und am Handy eine Zeile mit dem neuesten Kommentar, wenn es einen gibt.

Eltern sehen keinen Unterschied zwischen sicherem Platz und Notplatz: bei „Mein Kind" und in der Liste steht für beide
„hat einen Platz" (gleiche, grüne Marke), der Knopf für einen freien Platz heißt „Freien Platz nehmen", freie Plätze
heißen „1 Platz ist frei." / „2 Plätze sind frei.", und die Fragen und Antworten kommen ohne beide Wörter aus. Die
Leitung sieht auf der Seite „Tag" und in ihrer Hilfe weiter „sicherer Platz" und „Notplatz".

Den **Verlauf** (wer hat wann was geändert) sieht nur die Leitung auf der Seite „Tag", mit „Rückgängig" beim neuesten
Schritt eines Kindes (nicht mehr, wenn die Platzzahl seither anders ist oder ein Kind des Schritts ganz gelöscht). Eltern nehmen einen eigenen Schritt bei „Mein Kind" zurück: „Platz doch wieder nehmen" nach dem Abgeben (solange
ein Platz frei ist; ein sicherer Platz ist danach wieder ein sicherer Platz, außer die Leitung hat die Zahl der sicheren Plätze inzwischen so weit gesenkt, dass keiner mehr übrig ist: dann ein Notplatz („Rückgängig“ stellt dagegen immer genau den alten Stand her); nicht nach einem Weitergeben oder Tausch) und „Platz abgeben" nach dem Belegen.

**IP-Adresse im Verlauf:** Hinter jedem Schritt der Eltern steht im Verlauf der Leitung die IP, von der er kam
(„… · Eltern · IP 203.0.113.7“): Platz abgeben, nehmen, weitergeben (beide Kinder), tauschen (alle vier Zeilen, die IP
des Annehmens; das Angebot selbst speichert keine IP), Zurücknehmen, Anmelden und Abmelden
für freie Plätze; bei Kommentaren der Eltern steht sie hinter der Uhrzeit. Schritte der Leitung, der Technik und der App
selbst (Vergabe, Schließen) haben keine. Einen Hinweis, wenn von einer IP Schritte für mehrere Kinder kamen, gibt es
nicht; die Leitung sieht nur die IP. Die IP ist `REMOTE_ADDR`, wie der
Server sie meldet; Kopfzeilen wie `X-Forwarded-For` werden bewusst nicht gelesen (die kann jeder fälschen). Steht die App
hinter einem Proxy, muss der Webserver die echte Adresse dort eintragen. Gespeichert wird nur eine gültige IPv4- oder
IPv6-Adresse (höchstens 45 Zeichen). Nach `Notbetreuung::IP_TAGE` Tagen wird die IP in der Datenbank geleert
(eine eigene Zahl, 14), gerechnet ab der Zeit des
Schritts; der Eintrag selbst bleibt, bis sein Tag zum Stichtag gelöscht wird (siehe unten). Das läuft einmal am Tag mit dem Schließen (beim ersten Aufruf des Tages
oder `bin/schliessen.php`), eine IP steht also höchstens einen Tag länger als die Frist. Derselbe tägliche Lauf löscht
auch die Fehlversuche (falsches Passwort, falscher Link, Name nicht gefunden), die älter als
`Notbetreuung::VERSUCHE_STUNDEN` (24) Stunden sind (dazu wie bisher bei jedem neuen Fehlversuch). Auf dem Server
startet ihn ein Zeitplan jede Nacht (`server/README.md`); lokal und falls der Zeitplan ausfällt, holt die App ihn beim
nächsten Aufruf nach. Damit die geleerte IP nicht lesbar in der Datei stehen bleibt, öffnet die App die Datenbank mit
`PRAGMA secure_delete = ON` (Gelöschtes wird mit Nullen überschrieben). Auf der Eltern-Seite steht keine IP und kein Satz dazu
(so entschieden; das sagt die Seite „Datenschutz“), die Technik sieht keine IP. In der Datensicherung der Technik sind alle IPs geleert, auch die der
letzten 14 Tage (`Notbetreuung::ipInKopieLeeren()`, ein Aufruf in `sicherungSchreiben()`; eine Vorgabe,
die sich ändern lässt). Datenbank-Stand 4: neue, leere Spalten
`ip` und `zurueck_ip` in `verlauf` und `anmeldungen`, `ip` in `kommentare`; ältere Stände lesen und schreiben die Datei
weiter.

**Alte Tage löschen, Kind ganz löschen:** Tage bleiben bis zum Ende des Kita-Jahres. Stichtag ist
`Notbetreuung::KITA_JAHR_BEGINN` (`08-01`, fest im Code, keine Einstellung); die Schonfrist ist
`Notbetreuung::AUFHEBEN_TAGE` (14), die auch für Kommentare und die Vorwarnung gilt; die IP-Frist `IP_TAGE` (14) ist
eine eigene Zahl. Texte nehmen Stichtag und Zahlen aus den Konstanten (`Ansicht::stichtag()` = „1. August“). Einmal am
Tag, mit dem Schließen und **nach** dem Schließen und Zählen (`alteTageLoeschen()`), löscht die App jeden Tag, dessen
Datum vor `Notbetreuung::tageGrenze()` liegt, ganz: Plätze, Anmeldungen, Verlauf und die Zeile in `tage`; dazu
Abwesenheiten, die davor enden. `tageGrenze()` ist das frühere von „letzter 1.8., der heute oder früher liegt“
(`kitaJahrBeginn()`) und „heute minus 14 Tage“ (`loeschGrenze()`): am 31.7.2027 bleibt alles seit dem 1.8.2026, am
1.8.2027 gehen die fertigen Tage bis 17.7., der 25.7. geht am 9.8., ab dem 15.8. ist kein Tag von vor dem 1.8. mehr da;
im Dezember oder März geht nichts aus dem laufenden Kita-Jahr. Kommentare mit einem Datum vor `loeschGrenze()` und
vergangene Einträge der Vorwarnung (`ampel_gelb`) gehen schon nach 14 Tagen. Gelöscht wird nur ein **fertiger** Tag
(nicht offen und gezählt); ein wieder geöffneter alter Tag bleibt bis zum ersten Lauf nach dem Zählen. Bis dahin ändert
sich an einem Tag nichts. „Letzte Tage“ zeigt zuerst die Tage der letzten 14 Tage (`AUFHEBEN_TAGE`; künftige stehen darüber unter „Kommende rote Tage“),
darunter einen Link „Ältere Tage (N)“: derselbe Aufruf mit `aeltere=1` zeigt alle übrigen. Es werden nur Zeilen
gelöscht, nie über `zaehlungZurueck()`: `zaehler` und `letzter_platz` der Kinder bleiben, auch über den 1.8. hinaus
(am Stichtag wird nichts zurückgesetzt); ein neues Kind startet wie bisher mit dem Durchschnitt seines Bereichs. Eine früher gemerkte Einstellung
`haelfte_vorn_U3` / `haelfte_vorn_UE3` bleibt einfach liegen; die App liest sie nicht mehr. Damit ein Wieder-Öffnen eines jüngeren
Tages den letzten Platz eines Kindes genauso zurückrechnet, steht das Datum eines gelöschten Tages danach in
`plaetze.letzter_vorher` der gezählten Plätze desselben Kindes, die bleiben. „Rot aufheben“ der Leitung (auch
„ab diesem Tag“) merkt sich nichts. **Ganz löschen** (`kindLoeschen()`, Seite „Kinder“, nur bei einem ausgetragenen Kind, mit
Häkchen) löscht in einer Transaktion Plätze, Anmeldungen, Verlauf, Abwesenheiten und das Kind; das geht nicht, solange
es an einem Tag, der noch nicht geschlossen und gezählt ist, einen Platz oder eine Anmeldung hat. An den Kommentaren fällt
der Name heraus, auch wenn ein anderes Kind genauso heißt: Löschen geht hier vor. Die Zähler der anderen
Kinder und die Zählung der Tage bleiben. `secure_delete` überschreibt das Gelöschte in der Datei. Ausgetragene Kinder
bleiben gespeichert, bis die Leitung sie löscht: Unter „Ausgetragen“ steht darum, wie viele es sind, und ein Knopf
„Alle ausgetragenen löschen“ (mit Häkchen, `ausgetrageneLoeschen()`), der jedes wie „Ganz löschen“ löscht; wer noch
bei einem Tag steht, der nicht geschlossen ist, bleibt, und die Meldung nennt ihn.

Unten auf der Eltern-Seite stehen bei jeder Farbe die **Fragen und Antworten**: die Regeln der Vergabe in einfachen
Worten. Die Karte ist zugeklappt, zu sehen ist nur die Zeile „Fragen und Antworten (N)“ mit der Zahl der Fragen, die
gerade gelten; darin ist jede Frage noch einmal für sich zugeklappt. Der Text steht in `Ansicht::faq()`; Platzzahlen, die Zahl der sicheren Plätze und die
Schließzeit darin kommen aus den Einstellungen. Ändert sich eine Regel in `Vergabe.php` oder `Notbetreuung.php`, muss der Text dort mit geändert werden.

## Titel ändern

In den Einstellungen der Leitung: **„Titel"**. Der Text steht als Überschrift und im Tab des Browsers auf allen Seiten
(Eltern, Team, Leitung, Technik, Aushang; bei Datenschutz und Impressum nur im Tab); die Zusätze „· Leitung", „· Team" und „· Technik" bleiben.
Leer heißt „Notbetreuung", höchstens 40 Zeichen, eine Zeile. Der Betreff der Mail und die Sätze im Fließtext bleiben fest.
Gespeichert ist er als Zeile `titel` bei den Einstellungen (`Notbetreuung::titel()`), am Aufbau der Datenbank ändert sich nichts.

## Namen verstecken

In den Einstellungen der Leitung: **„Namen auf der Eltern-Seite verstecken"**. Vorgabe: **an** bei einer neuen
Installation (die neue Datenbank bekommt die Zeile `namen_verstecken` = `1`). Eine bestehende Datenbank behält ihren
Wert; hat sie keine Zeile (nie umgeschaltet), gilt dort weiter „aus“. Aus = die Eltern-Seite zeigt die Liste mit
Namen. An:

- Die Eltern-Seite zeigt keine Liste mit Namen und keine Ankreuz-Liste, je Bereich nur die Zahlen (Plätze, belegt, frei).
  Ohne Eingabe steht kein Kindername im Quelltext. Ein neuer Kommentar trägt dann als Absender nur die Gruppe
  („Eltern (Gruppe Eulen)“, bei Geschwistern in zwei Gruppen „Eltern (Gruppe Eulen und Füchse)“), keinen Vornamen; das sagt
  der Satz am Kommentar-Feld. Kommentare von vor dem Umschalten behalten ihren Absender („Eltern von …“).
- Eltern tippen den Vornamen ihres Kindes und wählen die Gruppe. Verglichen wird ohne Rücksicht auf Groß- und
  Kleinschreibung und auf Leerzeichen am Rand; heißen in einer Gruppe zwei Kinder gleich, braucht es den Zusatz
  (zum Beispiel „Emma K."). Stimmt es, merkt sich das Gerät das Kind im selben Cookie wie sonst; Geschwister nacheinander.
- Stimmt es nicht, steht dort nur „Nicht gefunden". Die Bremse ist dieselbe wie beim Passwort: nach 5 Fehlversuchen je
  Adresse in 15 Minuten eine Viertelstunde Pause (nur je Adresse). Ein Treffer löscht die Fehlversuche nicht.
- Ein Cookie aus der Ankreuz-Liste (vor dem Einschalten gewählt) gilt bei versteckten Namen nicht: das Siegel im Cookie
  sagt, ob das Kind eingetippt wurde.
- Schalter und Eltern-Passwort sind unabhängig. Die Seiten der Leitung zeigen weiter alle Namen.
- Bekannte Grenze (so entschieden): wer Vorname und Gruppe eines Kindes kennt, kann dessen Stand ansehen und ändern.

Gespeichert ist der Schalter als Zeile `namen_verstecken` bei den Einstellungen; am Aufbau der Datenbank ändert sich nichts.

## Technik

Neben der Leitung gibt es einen zweiten, getrennten Zugang für die Person, die den Server betreut: `/technik`, mit
eigenem Passwort. Von den Seiten der Leitung führt kein Link dorthin. Er kann:

1. **Passwort der Leitung neu setzen**, ohne das alte zu kennen. Danach sind alle Geräte der Leitung abgemeldet.
2. **Adresse für die Eltern** zeigen: nur die Adresse der App; die Eltern brauchen dazu den Link des Tages, den nur die
   Leitung sieht. Die Karte stand früher in den Einstellungen der Leitung; dort bleibt der Link
   „Eltern-Seite öffnen“.
3. **Stand der App**: Version (`NB_VERSION` in `src/kern.php`; nach dem Einspielen dazu der Stand aus der Datei
   `VERSION`), Stand der Datenbank, PHP, Größe der Datenbank, wann zuletzt ein Tag geschlossen wurde, die letzten 20
   Fehler.
4. **Datensicherung herunterladen**: die Datenbank als eine Datei (eine Kopie mit `VACUUM INTO`, stimmig auch während
   jemand schreibt). In der Kopie sind Anmeldungen, Fehlversuche, die bekannten Geräte, die Passwörter von Leitung und Technik, die Links
   für die Eltern, der Team-Link und die IP-Adressen der Eltern (Verlauf, Anmeldungen, Kommentare; die Einträge bleiben)
   geleert und
   das Geheimnis für die Cookies ist neu; das Eltern-Passwort bleibt, sonst stünde die Eltern-Seite nach dem
   Zurückholen offen. **Die Datei enthält die Namen der Kinder.** Die Kopie entsteht in einem frischen Ordner
   `nb-sicherung-…` im Daten-Ordner (nicht im Temp-Ordner des Systems) und ist nach dem Senden weg: im `finally`, dazu
   beim Beenden des Skripts (`register_shutdown_function`, mit `ignore_user_abort`, auch wenn der Browser den Download
   abbricht). Reste eines hart beendeten Laufs, älter als eine Stunde (`Web::SICHERUNG_REST_SEKUNDEN`), räumt der
   nächste Abruf weg. Jeder Abruf steht im Verlauf; die Leitung sieht ihn in den Einstellungen unter „Schritte der Technik“
   (dort bleiben Abrufe und ein neu gesetztes Passwort der Leitung stehen, auch wenn über 200 andere Schritte folgen).
5. **Logo** und **Favicon** hochladen oder entfernen (siehe „Ordner der Kita“).
6. **Farben**: die zwei Hausfarben (`--orange`, `--hausgruen`) und die Farbe der Knöpfe (`--knopf`) aus `public/app.css`.
   Angenommen wird nur `#rrggbb`; eine Knopf-Farbe, auf der weiße Schrift einen Kontrast unter 4,5 : 1 hätte oder die als Link auf dem hellen Kasten darunter läge (WCAG),
   lehnt die App ab. Gespeichert als eine Zeile bei den Einstellungen (`farben`). Weil die Sicherheitsregel kein CSS in
   der Seite erlaubt, liefert die App die drei Werte unter `/farben.css` aus (ohne Cookie, ohne Anmeldung), dazu die lesbare Schrift auf der ersten Hausfarbe (`Notbetreuung::schriftAuf()`); jede Seite
   bindet es nach `app.css` ein, nur wenn eigene Farben gesetzt sind, mit einem Stand in der Adresse, der bei jeder
   Änderung wächst. „Zurückstellen“ nimmt alle drei heraus. Rot, Gelb und Grün der Ampel bleiben fest.
7. **Datenschutz**: die zwei Texte der Seite „Datenschutz“ eintragen (siehe dort); dazu, nur zum Ansehen, der eigene
   Satz der Kita aus `kita.txt` (`GEBAUT`), der unten auf der Seite steht (ohne ihn: kein Name). Ins Feld „Verantwortlich und Kontakt“ gehört, was ein Impressum braucht: Name des Vereins oder Trägers,
   Anschrift, wer ihn vertritt, E-Mail. Derselbe Text steht auf `/impressum` und auf der Seite „Datenschutz“.
8. **Ntfy**: Thema, wahlweise ein eigener Server (leer = ntfy.sh) und Zugangs-Schlüssel eintragen, „Probe senden“, der letzte Fehler beim Senden (siehe „Ntfy“).
9. **Mail (SMTP)**: Server, Port, STARTTLS oder TLS, Benutzer und Passwort eintragen, „Probe senden“ an die
   Absender-Adresse der Leitung, der letzte Fehler beim Senden (siehe „Mail“).

Jede Änderung an Logo, Favicon, Farben, Datenschutz-Texten, Ntfy und Mail steht im Verlauf der Technik, den die Leitung unter „Schritte
der Technik“ sieht: was geändert wurde, nicht der Inhalt. Dort stehen auch die Schritte der Leitung bei Ntfy und Mail
(auch jede Mail an einen Verteiler: wann und an welchen, nie der Text).

### Ntfy

Springt die Ampel eines Tages auf Rot (die Leitung löst die Notbetreuung aus), schickt die App einmal eine kurze
Mitteilung über [Ntfy](https://ntfy.sh): Wer das Thema in der Ntfy-App abonniert hat, bekommt sie aufs Handy.

- **Was gesendet wird:** nur der Text, den die Leitung eingestellt hat, als reiner Text (Vorgabe
  `Ntfy::TEXT_VORGABE`: „Achtung! Ampel auf Rot. Checkt eure Mails!“, höchstens 200 Zeichen, eine Zeile). Die App hängt
  nur die [Abholzeit](#die-ampel) an, wenn der Tag beim Senden schon eine hat (je Bereich eine Zeile wie „U3: Abholung
  bis 14:00“); sonst nichts: keinen Link, kein Datum, keinen Namen, keine Platzhalter. Die Probe der Technik schickt nur
  den Text.
- **Wann:** beim Auslösen, einmal je Datum (nicht je Bereich; gemerkt in der Zeile `ntfy_gesendet` bei den
  Einstellungen). Mit „Rot bis“ geht für den Zeitraum nur eine Mitteilung, für seinen ersten neuen Tag, der noch nicht
  gemeldet ist (ist er es schon, etwa weil der andere Bereich dort rot ist, für den nächsten); sie nennt kein
  Datum (so steht es auch in der Hilfe der Leitung). Nicht bei Gelb, nicht bei freien Plätzen. Scheitert das Senden, versucht es das nächste Auslösen an
  diesem Datum noch einmal.
- **Wer was einstellt:** Nur die Technik trägt auf `/technik` (Karte „Ntfy“) das Thema (Buchstaben, Ziffern, `-`, `_`,
  höchstens 64 Zeichen), wahlweise einen eigenen Server (nur `https://`) und, wenn nötig, einen Zugangs-Schlüssel ein.
  Eingerichtet ist Ntfy, sobald ein Thema eingetragen ist. Der Schlüssel wird danach nie mehr angezeigt (nur „ist
  eingetragen“, neu setzen oder entfernen), steht nicht in der Datensicherung und nicht im Verlauf. „Probe senden“
  schickt den Text der Leitung einmal. Thema und Server leer speichern trägt Ntfy aus. Die Leitung sieht in ihren
  Einstellungen die Karte „Ntfy senden“ nur, wenn ein Thema eingetragen ist: ein / aus und der Text.
- **Vorgabe ntfy.sh:** Bleibt das Server-Feld leer, sendet die App an `https://ntfy.sh` (`Ntfy::SERVER_VORGABE`, nur im
  Code; in der Datenbank steht dann kein Server, `ntfy_adresse` bleibt leer). Wer `https://ntfy.sh` von Hand einträgt,
  bekommt dasselbe. Für die Eltern ist das der einfachste Weg: App laden, Thema eintragen, fertig.
- **Eigener Server, nur wenn ihr wollt:** Dann braucht ihr zwei Dinge (laut Ntfy-Dokumentation, hier nicht
  nachgeprüft, siehe unten):
  - **iPhone:** Der Server muss `upstream-base-url: "https://ntfy.sh"` in seiner Einstellung haben. Sonst kommen
    Mitteilungen am iPhone nicht sofort an, weil Apple die Mitteilung nur über ntfy.sh anstößt.
  - **Android:** Die Ntfy-App bekommt Mitteilungen von ntfy.sh über den Push-Dienst von Google, das kostet kaum Akku.
    Für einen anderen Server hält sie selbst dauernd eine Verbindung offen: ein Dauerhinweis in der Leiste, etwas mehr
    Akku, und manche Handys trennen die Verbindung, solange das Akku-Sparen für ntfy an ist. Darum nennt die Anleitung
    der Eltern bei einem eigenen Server zusätzlich die Adresse und den Satz `Ansicht::NTFY_AKKU_SATZ` (Akku-Sparen für
    ntfy ausschalten); bei ntfy.sh steht beides nicht da.

  Die Dokumentation von Ntfy dazu: Android und iPhone unter https://docs.ntfy.sh/subscribe/phone/, die Einstellung
  `upstream-base-url` unter https://docs.ntfy.sh/config/ (Abschnitt zu iOS). Einen Ntfy-Server auf unserem Server
  richtet die App nicht ein.
- **Wenn Ntfy nicht erreichbar ist:** Das Auslösen klappt trotzdem. Die Grenze `Ntfy::SEKUNDEN` (5 Sekunden) gilt für
  den Aufbau der Verbindung und für jedes Warten auf Daten des Servers, nicht für die Mitteilung als Ganzes: eine langsame
  Namensauflösung oder ein Server, der seine Antwort sehr langsam schickt, kann das Auslösen länger aufhalten. Die Leitung sieht beim Tag „nicht gesendet“, die Technik den letzten Fehler (Zeit und kurze Art, ohne
  Schlüssel).
- **Wer mitliest:** Die Nachricht läuft über einen Server außerhalb der App. Wer das Thema kennt, liest mit. Darum
  steht darin nur der Text der Leitung, und das Thema sollte geschützt sein: Auf ntfy.sh ohne Konto kann jeder, der
  den Namen kennt, das Thema lesen und daran schicken. Die Karte „Ntfy“ der Technik rät darum zu einem Thema, an das
  nur mit dem Zugangs-Schlüssel gesendet werden kann (ntfy.sh: Konto, das das Thema reserviert; eigener Server: seine
  Rechte); ein langer Name allein hilft wenig, weil jede Familie mit Link das Thema sieht.
- **Das Thema steht nur auf der Eltern-Seite mit Link:** Ist Ntfy eingerichtet und eingeschaltet, zeigt die
  Eltern-Seite (nur mit dem Link des Tages oder einem Gerät, das ihn geöffnet hat) ganz unten nach „Fragen und
  Antworten“ eine kleine Anleitung mit dem Thema, zugeklappt wie die Fragen (eine Zeile „Mitteilung aufs Handy bei
  Rot“, darin gleich die Schritte) (bei einem eigenen Server dazu seine Adresse und der Hinweis zum Akku
  bei Android), nie mit dem Zugangs-Schlüssel. Die offene Ampel unter `/` zeigt das Thema nicht (die Hauptadresse hängt
  als QR-Aushang aus), nur den Satz „Wie du dir bei Rot eine Mitteilung aufs Handy holst, steht auf der Seite mit dem
  Link von der Kita-Leitung.“ Eltern richten die Mitteilung also ein, sobald sie einmal einen Link hatten. Wer das
  Thema kennt, kann auf einem Server ohne Schreibschutz auch selbst an das Thema senden. Schützen lässt sich das Schreiben nur auf dem Server selbst (bei ntfy.sh mit einem Konto dort, bei einem
  eigenen Server mit seinen Rechten; dafür ist der Zugangs-Schlüssel da), das Lesen bleibt offen. Die Karte „Ntfy“ der
  Technik sagt das auch.
- **Im Code:** `src/Ntfy.php` sendet (PHP-Streams, kein `curl`, keine Weiterleitung, Zertifikat geprüft); neben der
  Mail an die Verteiler (siehe „Mail“) die einzige Stelle, die etwas nach außen schickt. Die Tests ersetzen sie mit
  `Notbetreuung::setzeNtfySender()` und rufen nie einen echten Server auf.

### Mail

Springt ein Tag auf Rot, schickt die App von selbst eine Mail an den Verteiler der Eltern und eine an den des Teams: je
eine Adresse, die die Mail an alle Eltern oder an das ganze Team weitergibt. Betreff, Text und Abbinder sind gleich,
aber nur die Mail an die Eltern enthält ihren Link des Tages; mit ihm kann man Plätze ändern. In der Mail an das Team
steht statt dessen der Team-Link (nur zum Lesen, siehe „Team-Link“) mit dem festen Satz `Mail::TEAM_LINK_SATZ` davor;
hat die Leitung keinen Team-Link angelegt, steht dort nur der Satz `Mail::TEAM_OHNE_LINK_SATZ` und kein Link
(`Notbetreuung::mailLinkFuer`). Auch „Nochmal senden“ und das Nachholen am Vortag geben jedem Verteiler seine eigene
Mail. Kopieren und Einfügen ist nicht mehr nötig, geht aber weiter.

- **Wann:** gebaut wie die Mitteilung über Ntfy (`Notbetreuung::mailBeiRot`): nach dem Speichern des roten Tages,
  einmal je Datum (nicht je Bereich), bei mehreren Tagen auf einmal („Rot bis“) einmal für die ganze Strecke (vom
  ersten neuen Tag bis zum letzten). Ein Tag, der zur Strecke einer schon gesendeten Mail gehört, bekommt keine neue (auch eine wartende Mail entfällt, wenn
  eine andere ihre Tage inzwischen abgedeckt hat);
  ein neuer roter Tag danach („Morgen auch rot“) schon, ebenso ein aufgehobener Tag, der wieder rot wird, wenn der Link aus der
  ersten Mail inzwischen abgelaufen ist (`mailLinkGilt()`; dafür merkt sich die App an der Mail ein Siegel des Links, nicht den Link). Eine Sperre (`sendet`, 120 Sekunden) verhindert doppeltes
  Senden aus zwei Anfragen. Gelb, freie Plätze, Sperren und Zählen schicken nichts.
- **Erst ab dem Vortag:** Den Link gibt es nur für heute und morgen. Liegt der rote Tag weiter weg, wartet die Mail
  (`wartet`) und geht am Vortag raus: beim ersten Aufruf der App ab 0 Uhr (`Notbetreuung::schliessen` →
  `mailNachholen`) oder spätestens mit dem täglichen Lauf um 04:10. Ist der Tag bis dahin nicht mehr rot, geht sie am
  Vortag des nächsten roten Tages ihrer Strecke raus und nennt nur die Zeit, die noch rot ist; gibt es keinen, entfällt sie.
  Ist ein Tag in der Mitte aufgehoben, gilt der Link nur bis zur Lücke: dann bekommt jeder Teil seine eigene Mail, jede am
  Vortag ihres Teils (`Notbetreuung::mailTeile()`).
  Die Adresse der App für den Link merkt sich die App beim Auslösen und bei „Nochmal senden“ aus der Anfrage der angemeldeten Leitung
  (`mail_adresse`, `Notbetreuung::setzeAdresse`); nie aus der Anfrage von Eltern oder Fremden, deren Host-Kopf sie
  selbst bestimmen. Ohne bekannte Adresse geht keine Mail raus (Fehler „Adresse der App unbekannt“).
- **Betreff fest:** `Mail::BETREFF` = „Notbetreuung {datum}“, also etwa „Notbetreuung 08.12.2026“; bei einer Strecke
  (mehrere rote Tage auf einmal, eine Mail) der erste bis letzte Tag, der erste ohne Jahr: „Notbetreuung 08.12. bis
  10.12.2026“; liegen die Tage in zwei Jahren, steht das Jahr bei beiden: „Notbetreuung 30.12.2026 bis 02.01.2027“
  (`Mail::betreff($von, $bis)`). „Nochmal senden“ schickt denselben Betreff wie die erste Mail der Strecke; kam sie noch bei niemandem an, nennt er nur die Tage, die noch rot sind. Der Anfang
  ist immer „Notbetreuung “. Niemand kann ihn ändern, damit Eltern und Team im Mailprogramm eine Filterregel anlegen
  können (so steht es auch in den Einstellungen der Leitung und in „Fragen und Antworten“ der Eltern).
- **Inhalt:** der Text der Leitung (Vorschlag `Mail::TEXT_VORGABE`), darunter die Abholzeiten, dann der Link auf eigener
  Zeile, dann der Abbinder (Vorgabe `Mail::ABBINDER_VORGABE` „Viele Grüße / Die Leitung“, darf leer sein). Den Link
  setzt immer die App; `{link}` ist kein Platzhalter mehr, ein Text oder Abbinder damit wird abgelehnt. Platzhalter in
  Text und Abbinder: `{datum}` (der Tag ausgeschrieben, bei einer Strecke „… bis …“), `{bereich}` (die Bereiche, die
  in der Zeit rot sind), `{abholung}` (die Abholzeiten des ersten Tages, je Bereich eine Zeile). Fehlt `{abholung}`,
  stehen die Abholzeiten mit einer Leerzeile unter dem Text; ohne Abholzeit fällt `{abholung}` samt Leerzeile weg.
- **Zwei Teile:** Die Mail ist `multipart/alternative`: zuerst reiner Text, dann dasselbe als schlichtes HTML, in dem
  der Link fett und klickbar ist (`<strong><a href>`). Kein Bild, kein Stil, nichts wird nachgeladen. Beide Teile
  quoted-printable in UTF-8; die Grenze beginnt mit `=_`, das in quoted-printable nie vorkommt.
- **Seite „Tag“:** Beim Link für heute und für morgen steht an roten Tagen, ob die Mail raus ist („Mail gesendet um
  07:00 Uhr an die Eltern und das Team.“), was gescheitert ist (rot, mit der kurzen Art des Fehlers) oder wann sie
  rausgeht. Darunter die Mail: der Text in einem Feld, den die Leitung hier **nur für diesen Tag** ändert, darunter nur
  zum Ansehen der Link fett und der Abbinder (mit eingetragenem Verteiler des Teams „in der Mail an die Eltern“, und ein
  Satz sagt, ob das Team statt dessen den Team-Link oder keinen Link bekommt). „Nochmal senden“ (`Notbetreuung::mailNochmal`) schickt die Mail mit
  diesem Text noch einmal, nach einem Fehler nur an den Verteiler, bei dem es nicht geklappt hat, sonst an beide;
  „Nur speichern“ merkt sich den Text nur. Der Text des Tages steht in der Zeile `mail_text_tag` (Datum => Text,
  `Notbetreuung::setzeMailTextAm`, `mailTextAm`): nur für heute oder morgen und nur bei Rot, geprüft wie der Text unter
  Einstellungen (`{link}` abgelehnt); ist er gleich dem Text unter Einstellungen, fällt er weg, vergangene Tage fallen
  beim nächsten Ändern heraus. Die Mail nimmt den Text des Tages, dessen Link sie schickt; die Mail bei Rot also auch,
  wenn er schon vorher geändert wurde. Der Text unter Einstellungen bleibt, wie er ist. Im Verlauf der Technik steht
  „Mail: Text für einen Tag geändert durch die Leitung“, nie der Text. Keine Felder für Betreff, Link oder Abbinder.
  Nach dem Auslösen nennt auch die Meldung oben den Stand der Mail.
- **Fehler:** Ein Fehler beim Senden hält das Auslösen nicht auf; der Tag ist rot. Das nächste Auslösen an diesem
  Datum versucht es für den gescheiterten Verteiler noch einmal (wie bei Ntfy).
- **An wen:** nur an die zwei Verteiler (`mail_eltern`, `mail_team`), je Verteiler eine eigene Mail (keine Adresse
  der anderen Liste sichtbar), je nur, wenn er eingetragen ist. Einzelne Adressen von Eltern kennt die App nicht.
- **Wer was einstellt:** Die Technik trägt auf `/technik` (Karte „Mail (SMTP)“) nur den Server ein: Server (nur der
  Name), Port (leer = 587), Verschlüsselung (STARTTLS oder TLS, ohne geht nichts), Benutzer und Passwort. Für Text,
  Abbinder oder Betreff hat sie kein Feld. Das Passwort wird danach nie mehr angezeigt (nur „ist eingetragen“, neu
  setzen oder entfernen), steht nicht in der Datensicherung und nicht im Verlauf. „Probe senden“ schickt eine kurze
  Mail (nur Text) an die Absender-Adresse der Leitung. Server leer speichern trägt Mail aus. Die Leitung sieht in ihren
  Einstellungen die Karte „Mail“ nur, wenn ein Server eingetragen ist: Name und Adresse als Absender, Verteiler der
  Eltern, Verteiler des Teams (je darf leer sein), Text und Abbinder; der feste Betreff steht als Beispiel dabei.
- **Alte Vorlagen:** Bis hierher schrieb die Leitung Betreff und Text mit `{link}` selbst. `nb_mail_vorlage_umziehen`
  in `src/kern.php` teilt eine eigene alte Vorlage beim Öffnen der Datenbank ohne Verlust (`Mail::vorlageTeilen`): was
  vor `{link}` steht, wird der Text, was danach steht, der Abbinder; ohne `{link}` stand der Link unten, dann ist alles
  der Text und der Abbinder leer. Die alte Vorlage bleibt als `mail_text_alt` stehen, `mail_betreff` ebenso (wird
  nicht mehr benutzt). Kein neuer Stand der Datenbank, nur Zeilen bei den Einstellungen; ein zweites Öffnen ändert
  nichts (danach steht `mail_abbinder` da, das die Leitung beim Speichern immer mitschreibt).
- **Verlauf:** Jede Mail steht im Verlauf der Technik (`mail_eltern`, `mail_team`, mit Fehler `…_fehler`, dazu
  `mail_nochmal` für den Knopf): wann und an welchen Verteiler, nie Betreff, Text oder Adresse. Die letzten drei stehen
  auch unten auf der Karte „Link für die Eltern“. Die Technik sieht den letzten Fehler (Zeit und kurze Art, ohne
  Passwort).
- **Gegen eingeschleuste Kopfzeilen:** Betreff, Name und Adressen dürfen keinen Zeilenumbruch enthalten; Adressen
  prüft `filter_var`, ohne Leerzeichen, `<`, `>` und `"`. Betreff und Name mit Umlauten gehen als `=?UTF-8?B?…?=`
  (RFC 2047). Keine Anhänge, keine Antworten.
- **Im Code:** `src/Mail.php`, ein kleiner eigener SMTP-Teil ohne Composer (die PHP-Funktion `mail` bräuchte ein
  Mailprogramm auf dem Server): `stream_socket_client`, STARTTLS oder TLS mit geprüftem Zertifikat, Anmeldung mit AUTH
  PLAIN oder LOGIN, höchstens `Mail::SEKUNDEN` (10) Sekunden Warten je Schritt. Die Tests ersetzen das Senden mit
  `Notbetreuung::setzeMailSender()`; das Gespräch mit dem Server (`Mail::gespraech()`) prüfen sie über ein lokales Paar
  von Strömen, ohne Netz.
- **Datenbank:** kein Umbau; alles sind Zeilen bei den Einstellungen (`mail_server`, `mail_port`, `mail_art`,
  `mail_benutzer`, `mail_passwort`, `mail_name`, `mail_absender`, `mail_eltern`, `mail_team`, `mail_text`, `mail_text_tag`,
  `mail_abbinder`, `mail_gesendet` (Datum des ersten Tages => Stand je Verteiler, die neuesten 60), `mail_adresse`,
  `mail_fehler`; aus älteren Ständen `mail_betreff`, `mail_text_alt`).

Getrennt heißt: eigenes Cookie `nb_t` nur unter `/technik`, eigene Sitzung (höchstens 2 Stunden), eigene Bremse
(dieselben Zahlen wie bei der Leitung, aber für sich gezählt). Kein Schritt der Leitung geht unter `/technik`, keiner der
Technik unter `/admin`. Die Leitung kann das Passwort der Technik weder sehen noch ändern; beide Passwörter müssen
verschieden sein. Ändern Leitung oder Technik ihr eigenes Passwort fünfmal in
15 Minuten, ist je Adresse eine Viertelstunde Pause (`Notbetreuung::NEU_ART`); das Neusetzen durch die Technik zählt nicht.

**Fehler-Datei:** Was bisher nur an `error_log` ging, steht zusätzlich in `fehler.log` im Daten-Ordner (eine Zeile je
Fehler: Zeit, Art, Meldung, Stelle im Code; höchstens 64 KB, dann bleiben die neuesten 100). Damit keine Namen
hineingeraten, fehlen Meldungen für Menschen ganz, und bei allen anderen ist alles in Anführungszeichen und Klammern
entfernt. Dieselbe bereinigte Meldung (`nb_fehler_text`, Stelle ab dem Ordner der App) geht an `error_log`, also ins
Protokoll von PHP: so steht auch dort kein eingegebener Wert, kein Link-Schlüssel und keine Adresse.

**Datenbank:** kein Umbau, kein neuer Stand. Das Passwort ist die Zeile `technik_hash` bei den Einstellungen, der
Verlauf die Zeile `technik_verlauf`; die Sitzungen liegen in der Tabelle `sitzungen` unter einem eigenen Schlüssel
(`t:` vorn). Ältere Stände der App lesen und schreiben die Datei weiter.

**Eine heruntergeladene Datensicherung zurückholen:** Die Datei an die Stelle von `app.sqlite` legen, am Server nach
„Eine Sicherung zurückholen“ in [server/README.md](../server/README.md): als `app.sqlite.neu` in den Datenordner kopieren
(statt des Entpackens in Schritt 2), alle anderen Schritte bleiben gleich. Da die Passwörter
von Leitung und Technik darin leer sind, kommen sie beim ersten Aufruf wieder aus der Env-Datei (`ADMIN_PASSWORT`,
`TECHNIK_PASSWORT`): dafür die beiden Zeilen vorübergehend wieder eintragen und nach dem ersten Aufruf wieder
entfernen. Lokal legt man sie wie beim ersten Start fest. Eine Datenbank aus einem neueren Stand der App (`PRAGMA
user_version` größer als `NB_DB_STAND` in `src/kern.php`, etwa nach dem Zurückspielen eines älteren Codes) öffnet die
App nicht: Sie bricht mit „Die Datenbank hat den Stand …, dieser Code kennt nur bis Stand …“ ab (im Protokoll von PHP
und in `fehler.log`) und ändert nichts an der Datei.

**Einen Zähler richten:** Den Zähler führt die App allein (Start mit dem Durchschnitt des Bereichs, eins mehr für jeden
gezählten Platz beim Schließen des Tages). Die Leitung ändert ihn nicht, weder im Formular noch beim Import; einen
Fehler an einem Tag behebt sie am Tag selbst (Tag wieder öffnen, Platz frei machen, nicht erschienen). Stimmt eine Zahl
trotzdem wirklich nicht, richtet die Technik sie direkt in der Datenbank am Server, in der Tabelle `kinder`, Spalte
`zaehler`. Vorher eine Sicherung der Datenbank anlegen (sie enthält die Namen der Kinder: danach löschen). Im
Daten-Ordner (`APP_DATA_DIR`), hier für ein Beispiel-Kind „Anna“ in der Gruppe Eulen:

```bash
sqlite3 app.sqlite ".backup app-vor-zaehler.sqlite"
sqlite3 app.sqlite "SELECT k.id, k.vorname, k.zusatz, g.name, k.zaehler FROM kinder k JOIN gruppen g ON g.id = k.gruppe_id WHERE k.vorname = 'Anna';"
sqlite3 app.sqlite "UPDATE kinder SET zaehler = 3 WHERE id = 17;"
```

Die `id` kommt aus der zweiten Zeile; der Zähler darf ein Komma-Wert sein (`2.5`). Die neue Zahl gilt ab dem nächsten
Auslösen.

## Schließen am Abend

Die App schließt offene Tage bei **jedem Aufruf** nach, sobald die Schließzeit vorbei ist. Wer es pünktlich haben
will, auch wenn niemand die Seite öffnet, startet zusätzlich regelmäßig:

```bash
php bin/schliessen.php
```

Derselbe Lauf erledigt einmal am Tag auch das Aufräumen: IP-Adressen leeren, alte Tage löschen und Fehlversuche
löschen, die älter als `VERSUCHE_STUNDEN` sind. Auf dem Server startet ihn ein Zeitplan jede Nacht
(`server/README.md`, „Täglicher Lauf“); lokal und falls der Zeitplan ausfällt, holt die App ihn beim nächsten Aufruf
nach. Die Ausgabe nennt nur die Uhrzeit und die Zahl der geschlossenen Tage, keine IP und keinen Namen.

Zum Ausprobieren lässt sich lokal die Uhrzeit vorgeben (nur mit dem eingebauten PHP-Server und auf der Kommandozeile):

```bash
NB_TEST_ZEIT="2026-12-02 18:05" php -S localhost:8080 -t public
```

## Aufbau

| Ort | Inhalt |
| --- | --- |
| `public/` | das Einzige, was im Netz sichtbar ist: `index.php` (Einstieg), `app.css`, `kalender.js`, `kopieren.js`, `hinweis.js`, `robots.txt` |
| `kita-beispiel/` | Beispiel-Fassung des Ordners der Kita (`kita.txt` mit erfundenem Namen, ohne Logo) |
| `src/kern.php` | Umgebung, Datenbank, kleine Helfer |
| `src/Vergabe.php` | die Regeln der Vergabe als reine Rechnung |
| `src/Notbetreuung.php` und `src/Notbetreuung*.php` | alles, was mit den Daten geschieht (Auslösen, Tauschen, Abholzeit, Link der Eltern und Benachrichtigung als Traits) |
| `src/Mail.php`, `src/Ntfy.php` | das Senden der Mail und der Mitteilung |
| `src/Web.php`, `src/Ansicht.php`, `src/AnsichtEltern.php`, `src/AnsichtAdmin.php`, `src/AnsichtTechnik.php` | Anfragen und Seiten (Ansicht: Rahmen, Datenschutz, Hilfe; die drei Teile als Traits) |
| `src/Qr.php` | der QR-Code für den Aushang, selbst gerechnet (SVG) |
| `bin/` | Beispieldaten, Schließen für einen Zeitplan |
| `docs/` | die Demo als feste Seiten (`demo/`) und die Bilder der README (`bilder/`), erzeugt von `demo-erzeugen.php` mit `demo-bild.php` (ein Werkzeug für die Entwicklung, kein Teil der App) |
| `tests/` | die Tests |

## Für den Live-Server

- Der Webserver zeigt nur auf `public/`; alle Adressen, die keine Datei sind, gehen an `public/index.php`. Die App
  läuft an der Wurzel jeder Domain; kein Pfad und keine Adresse sind fest eingebaut. Keine `.htaccess`.
- `APP_DATA_DIR`: Ordner für die Datenbank. Die Datei heißt `app.sqlite`. Fehlt die Angabe, wird `data/` genommen.
- `APP_KITA_DIR`: Ordner der Kita (Logo, Name, siehe oben). Fehlt die Angabe, gibt es keinen. Er liegt nie unter
  `public/`.
- `APP_ENV_FILE`: Pfad einer Datei mit Zeilen `NAME=wert`. Fehlt die Angabe, wird `.env` im Repository genommen, falls
  vorhanden. Vorlage: `env.beispiel`.
- `ADMIN_PASSWORT` in der Env-Datei: das erste Admin-Passwort (mindestens 10 Zeichen, nicht zu leicht zu erraten,
  sonst wird es nicht übernommen und `error_log` sagt es). Es wird beim ersten Aufruf als Hash übernommen; im
  Repository steht es nie. Danach ändert man es im Admin-Bereich.
- `TECHNIK_PASSWORT` in der Env-Datei: das erste Passwort der Technik (mindestens 14 Zeichen, nicht zu leicht zu
  erraten, nicht dasselbe wie `ADMIN_PASSWORT`, sonst wird es nicht übernommen und `error_log` sagt es). Es wird beim
  ersten Aufruf als Hash übernommen; danach ändert man es unter `/technik`.
- **Beide Zeilen danach aus der Env-Datei entfernen:** Fehlt in der Datenbank ein Passwort (etwa nach dem Zurückholen
  einer Sicherung), gilt sonst wieder das aus der Datei.
- **Passwörter beim Setzen** (`Notbetreuung::passwortPruefen()`): Länge in Zeichen, nicht in Bytes; Leitung ab 10,
  Technik ab 14 (`TECHNIK_PASSWORT_MIN`), Eltern ab 6. Für Leitung und Technik lehnt die App zu leichte ab
  (`passwortZuLeicht()`): nur Ziffern, weniger als 4 verschiedene Zeichen, ein Stück mehrfach hintereinander, eine
  Reihe aus Alphabet, Ziffern oder Tastatur (auch rückwärts) und Wörter aus `PASSWORT_ZU_LEICHT`, auch mit Ziffern oder
  Zeichen am Ende („Passwort2026!“). Geprüft wird nur beim Setzen; ein schon gespeichertes Passwort gilt weiter. Beim
  Ändern des eigenen Passworts gilt für das bisherige dieselbe Bremse je IP wie bei der Anmeldung.
- **HTTPS:** Über HTTPS sendet die App `Strict-Transport-Security: max-age=31536000` (ein Jahr, ohne
  `includeSubDomains`, sie weiß nichts über andere Adressen der Domain). Über HTTP nicht.
- **Host-Kopf:** Die Adresse in Link, Mail und QR-Code bildet die App aus dem Host-Kopf der Anfrage. Voraussetzung ist
  ein Webserver, der nur Anfragen für die eigene Adresse an die App gibt (bei Apache ein vHost mit festem
  `ServerName`).
- **Bremse:** Gebremst wird je IP. Je IP in 15 Minuten (`Notbetreuung::BREMSE_MINUTEN`): 5 falsche Passwörter oder Namen
  (`BREMSE_VERSUCHE`), 30 falsche Links (`LINK_VERSUCHE`). Eine Grenze für alle zusammen gibt es nur bei Leitung und
  Technik (Gesamtbremse, siehe unten); Leitung und Technik brauchen trotzdem gute Passwörter.
- **Gesamtbremse für Leitung und Technik:** Gab es für eine der beiden Anmeldungen in 15 Minuten über alle IPs
  zusammen 50 Fehlversuche (`GESAMT_VERSUCHE`), wartet jedes **unbekannte** Gerät, und zwar bevor das Passwort geprüft
  wird (kein bcrypt, kein neuer Fehlversuch). Bekannt ist ein Gerät, auf dem sich jemand mit dieser Art schon einmal
  angemeldet hat: Nach jeder erfolgreichen Anmeldung speichert die App in der Tabelle `geraete` den HMAC (mit dem
  Geheimnis der App) der Browser-Kennung `nb_g`, getrennt für `admin` und `technik`, höchstens 20 je Art
  (`GERAETE_MAX`, die zuletzt angemeldeten). 180 Tage nach der letzten Anmeldung (`GERAETE_TAGE`) ist ein Gerät
  vergessen; der tägliche Lauf löscht es. Ein bekanntes Gerät kommt weiter durch, die Bremse je IP gilt für es wie
  bisher. So kann ein Fremder mit vielen IPs nicht unbegrenzt raten und sperrt trotzdem niemanden aus, der sich schon
  angemeldet hat. Die Meldung ist dieselbe wie bei der Bremse je IP und nennt keine feste Wartezeit
  (`Ansicht::ANMELDUNG_GEBREMST_SATZ`: „… später noch einmal, frühestens in einer Viertelstunde. Auf einem Gerät, auf dem
  du dich hier schon einmal angemeldet hast, geht es oft schon früher.“): Hält jemand die Gesamtbremse mit vielen
  Versuchen offen, wartet ein unbekanntes Gerät länger. Darum melden sich Leitung und Technik nach dem Aufsetzen gleich
  einmal auf ihren Geräten an; dann sind diese bekannt. Springt die Gesamtbremse an, steht das ohne IP im
  Verlauf der Technik (höchstens einmal je Art in 15 Minuten). Die Tabelle entsteht mit `CREATE TABLE IF NOT EXISTS`
  beim Öffnen der Datenbank, ohne neuen Stand; in der Datensicherung ist sie leer. Hilfe („Admin-Passwort ändern“) und
  Seite „Datenschutz“ nennen die Zahlen aus den Konstanten. Kommentare der Eltern: höchstens 300 sichtbare je Tag
  (`KOMMENTARE_JE_TAG`, gelöschte zählen nicht) und 20 je IP in 15 Minuten (`KOMMENTARE_JE_IP`, gezählt an `ip` und
  `zeit` der Kommentare, auch gelöschte; ohne gültige IP zählen alle Kommentare ohne IP zusammen). Nach 50 Schritten der
  Eltern je Kind und Tag (`SCHRITTE_JE_KIND`; Abgeben, Nehmen, Weitergeben, Tauschen) geht für sie nur noch das Abgeben. Die Leitung ist von diesen Grenzen ausgenommen.
- **Nach dem Aufsetzen** melden sich Leitung und Technik sofort je einmal an, damit die App ihre Geräte kennt; den
  Notweg, wenn neue Geräte wegen der Gesamtbremse dauerhaft warten, beschreibt `server/README.md`.
- `fehler.log` im Daten-Ordner: die letzten Fehler für die Seite der Technik. Der Daten-Ordner liegt nie unter `public/`.
- `APP_TIMEZONE` (freiwillig): Zeitzone für die Schließzeit, Vorgabe `Europe/Berlin`.
- Gebraucht wird nur PHP mit `pdo_sqlite`, für Ntfy und Mail dazu `openssl`. Der Code verwendet nichts, was erst ab PHP 8.4 geht.
- Suchmaschinen sind dreifach ausgesperrt: `robots.txt`, Kopfzeile `X-Robots-Tag` und `<meta name="robots">`.

## Wer die App gebaut hat

Moritz Grund hat die App gebaut, mit Hilfe von KI. Die KI hat nur beim Programmieren geholfen; die App selbst nutzt
keine KI.
