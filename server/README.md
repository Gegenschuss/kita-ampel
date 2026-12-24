# Server einrichten und App einspielen

Zwei Skripte, die auf dem Mac gestartet werden. Die Arbeit am Server läuft über SSH; das Einspielen geht auch über
`agent_server.py` des Agenten-Starters (siehe „Über agent_server.py“).
Es gibt kein Staging: Eingespielt wird direkt in die Live-Instanz.

| Skript | Wann | Was |
| --- | --- | --- |
| `server/einrichten.sh` | einmal je Server, und einmal je weiterer App | richtet den Server ein und legt den Platz für die App an |
| `server/einspielen.sh` | bei jeder neuen Version | sichert die Datenbank, überträgt die App, prüft die Seite |

Beide lassen sich gefahrlos mehrfach starten, und beide haben `--probe`: Dann wird nur gezeigt, was geschehen würde.

## Voraussetzungen

- Der Mac kommt per SSH-Schlüssel als `root` auf den Server.
- Die Adresse der App zeigt per DNS auf den Server. Ohne das gibt es kein HTTPS-Zertifikat.
- Die Angaben zum Ziel stehen in `privat/ziel.env` (Muster: `server/ziel.beispiel.env`). Der Ordner `privat/` kommt nie ins Repository.
- `MAIL` in der Ziel-Datei ist Pflicht: die Kontakt-Adresse für Let's Encrypt. Ohne sie stellt Let's Encrypt kein
  HTTPS-Zertifikat aus (`mod_md` meldet „No contact information is available“), und die Seite ist nicht erreichbar, weil
  HTTP auf HTTPS umleitet. Fehlt `MAIL`, bricht `server/einrichten.sh` vor jeder Anmeldung am Server ab, auch im
  Probelauf und mit `--nur-app`. Die einzige Ausnahme ist ein Testserver ohne Zertifikat (siehe „Testserver ohne
  Zertifikat“).
- Pfade in dieser Datei ohne `/` vorn gelten ab ihrem Ordner. Die Skripte nehmen anderen Benutzern das Leserecht an der Schlüssel-Datei, sonst lehnt SSH sie ab.
- Mit `BEKANNTE_SERVER` zählt nur die dort genannte Liste der bekannten Server, und die eigenen SSH-Einstellungen bleiben außen vor. Der Server muss einmal von Hand eingetragen sein (erste Anmeldung, Fingerabdruck mit der Konsole des Anbieters vergleichen); steht er nicht darin oder weist er sich anders aus, brechen die Skripte ab.

## Einmal: Server einrichten

Erst der Probelauf, dann der echte Lauf:

```bash
server/einrichten.sh --probe
```

```bash
server/einrichten.sh
```

Danach ist auf dem Server eingestellt:

- Sicherheits-Updates kommen von selbst; wenn nötig, startet der Server nachts um 03:30 neu.
- Die Firewall lässt nur SSH, 80 und 443 (TCP) herein, für IPv4 und IPv6; alles andere bleibt draußen (Vorgabe `deny incoming`), hinaus darf der Server.
- Die Anmeldung geht nur noch per Schlüssel. Ist für `root` kein Schlüssel hinterlegt, bleibt das Passwort an, damit sich niemand aussperrt.
- Webserver ist Apache (`mpm_event`, PHP über `php-fpm`, kein `mod_php`). An sind nur die Module, die die Apps brauchen
  (Liste `APACHE_MODULE` in `server/remote/server-einrichten.sh`); alle anderen, etwa `status` und `autoindex`, schaltet
  das Skript aus. Das Modul `mod_md` holt und erneuert die
  HTTPS-Zertifikate bei Let's Encrypt selbst. Ein neues Zertifikat gilt, sobald Apache neu geladen ist: beim ersten Mal
  wartet `app-anlegen.sh` bis zu 2 min darauf, sonst lädt der Timer `apps-apache-neuladen.timer` Apache jede Nacht um
  04:30 neu. Let's Encrypt bekommt die Adresse aus `MAIL` (`MDContactEmail`). Kommt in den 2 min kein Zertifikat,
  meldet `app-anlegen.sh` einen Fehler und nennt die letzte Zeile zur Adresse aus `/var/log/apache2/error.log`; alles
  andere ist dann schon angelegt. Kommt das Zertifikat später (etwa, wenn die Adresse erst dann auf den Server zeigt),
  gilt es nach `systemctl reload apache2` auf dem Server, sonst nachts von selbst.
- Apache, PHP und alle anderen Pakete kommen aus dem Bereich `main` von Ubuntu; für ihn gibt es Sicherheits-Updates ohne
  Ubuntu Pro. Es wird keine fremde Paketquelle eingetragen. Kommt ein Paket nicht aus `main` (das zeigt
  `apt-cache policy`), bricht das Skript ab, auch schon im Probelauf. Fehlt eines ganz, bricht der echte Lauf ab; der
  Probelauf warnt nur („NICHT in den Paketquellen“), weil er die Paketlisten nicht auffrischt. Dabei zählt auch der Ursprung der Quelle: `o=Ubuntu`
  in ihrer Release-Datei (so auch bei Spiegeln von Ubuntu). Eine fremde Quelle, die ihren Bereich ebenfalls `main` nennt,
  lässt das Skript abbrechen, ebenso eine Quelle ohne Ursprung. Die einzigen Ausnahmen sind `php8.5-fpm` und
  `php8.5-intl`: Ubuntu 26.04 hat sie nur in `universe`. Sie kommen aus demselben Quellpaket `php8.5` wie `php8.5-cli`
  (`main`), Sicherheits-Updates gibt es über `resolute-security`. Das Skript nennt die Ausnahme in seiner Ausgabe; aus
  `multiverse` oder einer anderen Quelle bricht es auch für diese beiden ab. `unattended-upgrades` spielt mit der Vorgabe
  von Ubuntu die Sicherheits-Updates aller Bereiche ein, also auch aus `universe`; das Skript schränkt das nicht ein.
- Jede Nacht um 01:30 werden die Datenbanken nach `/var/backups/apps/` gesichert. Sicherungen, die älter als 30 Tage sind, werden entfernt.
  Ausgenommen ist eine App, deren Code die Datei `keine-nachtsicherung` mitbringt (siehe „Apps ohne nächtliche Sicherung“).
- Die Zeitzone ist `Europe/Berlin`.
- Je App eine Datei `/etc/apache2/sites-available/app-NAME.conf`: Im Netz ist nur `public/`, HTTP leitet auf HTTPS um,
  HSTS ist an, `X-Content-Type-Options: nosniff` gilt auch für die festen Dateien (CSS, JS, `robots.txt`), die Apache
  ohne PHP ausliefert (je genau einmal, auch wenn die App sie selbst sendet), eine fremde Adresse im Host-Kopf bekommt
  403. Ein Zugriffsprotokoll gibt es nicht (es würde die
  IP-Adressen speichern); Fehler von Apache stehen in `/var/log/apache2/error.log`, das Ubuntu nach 14 Tagen löscht.
- Apache gibt langsamen Verbindungen Fristen (TLS-Handschlag und Kopfzeilen je 10 s, Inhalt einer Anfrage 30 s, auf eine
  Antwort höchstens 2 min). Je App nimmt Apache Anfragen bis 2 MB an (`ANFRAGE_MB` in `server/remote/app-anlegen.sh`),
  größere lehnt er mit 413 ab; PHP bricht eine Anfrage nach 60 s ab (`request_terminate_timeout`). Ein Rate-Limit gibt
  es nicht.
- PHP-Fehler einer App landen in `/srv/apps/NAME/data/php-fehler.log`, nicht im Protokoll des Servers. `logrotate` kürzt
  die Datei täglich und löscht sie nach 14 Tagen. Das Protokoll des Servers (`journalctl`) hält Einträge 14 Tage
  (`JOURNAL_TAGE` in `server/remote/server-einrichten.sh`).

## Einmal je App: die ersten Passwörter

`einrichten.sh` legt die Env-Datei `/srv/apps/NAME/config/env` leer an und überschreibt sie nie. Die ersten Passwörter
trägt man dort selbst ein, auf dem Server als `root` (Leitung mindestens 10 Zeichen, Technik mindestens 14 Zeichen, jeweils zwei verschiedene; die Platzhalter durch
die echten Passwörter ersetzen, die nur die beiden Personen kennen):

```bash
nano /srv/apps/NAME/config/env
```

```text
ADMIN_PASSWORT=hier-das-passwort-der-leitung
TECHNIK_PASSWORT=hier-das-passwort-der-technik
```

Beim ersten Aufruf von `/admin` bzw. `/technik` übernimmt die App sie als Hash. Danach ändert man sie in der App.
**Beide Zeilen dann aus der Datei entfernen:** Sie stehen dort im Klartext und gelten wieder, sobald in der Datenbank kein
Passwort steht. Nur dafür trägt man sie vorübergehend wieder ein: nach dem Zurückholen einer Datensicherung, die unter
`/technik` heruntergeladen wurde.

**Gleich danach einmal anmelden.** Sobald die Passwörter eingetragen und die App eingespielt ist, melden sich Leitung und
Technik sofort je einmal an (`https://DOMAIN/admin` und `https://DOMAIN/technik`), auf den Geräten, mit denen sie später
arbeiten. Dann kennt die App diese Geräte. Der Grund ist die Gesamtbremse: Gibt es für eine der beiden Anmeldungen in
15 Minuten über alle Adressen zusammen 50 falsche Versuche, lässt die App nur noch bekannte Geräte zur Anmeldung. Ein
neues Gerät (neues Handy, gelöschte Cookies, privates Fenster, und die allererste Anmeldung) wartet dann. Wer ohne Pause
weiter falsch probiert, hält das so lange offen, wie er probiert; die Meldung „in einer Viertelstunde“ stimmt dann nicht.
Bekannte Geräte und laufende Anmeldungen gehen die ganze Zeit weiter.

### Notweg, wenn neue Geräte dauerhaft warten

1. Wenn möglich auf einem Gerät anmelden, das die App schon kennt. Dort geht es weiter; ein neues Passwort oder ein
   neues Gerät lässt sich danach in Ruhe einrichten.
2. Gibt es keins mehr: auf dem Server als `root` die falschen Versuche von Leitung und Technik löschen und **sofort
   danach** am neuen Gerät anmelden. Ist die Anmeldung gelungen, ist das Gerät bekannt.

```bash
sqlite3 -cmd '.timeout 5000' /srv/apps/NAME/data/app.sqlite "DELETE FROM versuche WHERE art IN ('admin', 'technik');"
```

Das öffnet die Anmeldung nur, bis wieder 50 falsche Versuche zusammen sind; bei starkem Beschuss also nur für kurze Zeit.
Klappt es nicht, den Befehl wiederholen und gleich danach anmelden. Die Bremse je Adresse für Eltern-Passwort, Namen und
Links bleibt davon unberührt.

## Bei jeder Version: einspielen

```bash
server/einspielen.sh --probe
```

```bash
server/einspielen.sh
```

Was dabei geschieht:

1. Der Stand des Zweigs (Vorgabe `main`) wird bereitgelegt. Es zählt nur, was eingetragen (committet) ist.
2. Die Datenbank wird auf dem Server gesichert. Scheitert das, wird nichts übertragen.
3. Der Ordner der Kita wird nach `/srv/apps/NAME/kita/` übertragen: nur `logo.png` und `kita.txt` aus
   `privat/kita/` auf dem Mac, lesbar für die App (Dateien 644). Gibt es `privat/kita/` nicht, bleibt der Ordner auf
   dem Server, wie er ist.
4. Der Code wird nach `/srv/apps/NAME/app/` übertragen: Ordner 755, Dateien 644, Besitzer `root` (Besitzer und Gruppe
   vom Mac werden nicht mitgenommen). Nicht mit kommen `server/`, `tests/`, `docs/`, `kita-beispiel/`, `bin/beispieldaten.php`, `env.beispiel`, die `*.md` im
   obersten Ordner und `.gitignore`; liegen sie von früher noch auf dem Server, werden sie dort entfernt. Neue Dateien
   gelten alle auf einmal am Ende der Übertragung, alte verschwinden erst danach.
5. PHP wird neu geladen, und die Seite wird aufgerufen. Als Erfolg zählt nur eine Antwort ohne 403, und
   `/robots.txt` muss mit 200 kommen; sonst kann der Webserver den Code nicht lesen, und das Skript bricht mit Hinweis ab.

Die App findet den Ordner der Kita über `APP_KITA_DIR`, das `app-anlegen.sh` im PHP-Bereich und im täglichen Lauf
einträgt. Eine App, die mit einer älteren Fassung angelegt wurde, bekommt die Angabe mit einem erneuten Lauf von
`server/einrichten.sh --nur-app`, **vor** dem ersten Einspielen dieses Stands; sonst zeigt sie bis dahin kein Logo.

Einen anderen Zweig einspielen:

```bash
server/einspielen.sh --zweig mein-zweig
```

### Über agent_server.py

Der Agent kommt nicht per `ssh` oder `rsync` auf den Server, nur über `agent_server.py` des Agenten-Starters. Dafür hat
`einspielen.sh` einen zweiten Weg. Nur der Transport ist anders; Paket, Schritte und Prüfung sind dieselben:

```bash
AGENT_SERVER=PFAD/agent_server.py AGENT_PYTHON=PYTHON server/einspielen.sh --agent ampel --app NAME --domain DOMAIN --probe
```

```bash
AGENT_SERVER=PFAD/agent_server.py AGENT_PYTHON=PYTHON server/einspielen.sh --agent ampel --app NAME --domain DOMAIN
```

- `--agent ampel` ist der Name des Servers beim Starter (`agent_server.py list`). `APP` und `DOMAIN` kommen als Optionen
  (`--app`, `--domain`, wenn nötig `--webroot`, `--zweig`): Dieser Weg liest keine Ziel-Datei, weil sie eine Env-Datei
  ist.
- Das Paket (tar mit `app/` und, falls es `privat/kita/` gibt, `kita/` mit `logo.png` und `kita.txt`) entsteht im
  Projekt unter `.einspielen/`. Git erfasst den Ordner nicht, und `put` nimmt nur Dateien aus dem Projektordner. Die
  Ausschlüsse (`server/`, `tests/`, `docs/`, `kita-beispiel/`, `bin/beispieldaten.php`, `env.beispiel`, `*.md`, `.gitignore`) sind schon herausgenommen.
- `agent_server.py ampel put` legt das Paket ins Home des Benutzers am Server. Dann läuft dort
  `server/remote/paket-einspielen.sh` (über `agent_server.py ampel -- bash -s`): Prüfsumme (SHA-256), Datenbank
  sichern (scheitert das, wird nichts eingespielt), Ordner der Kita, Code in einem Zug (`rsync --delay-updates
  --delete-after` auf dem Server, alte Dateien gehen), PHP neu laden. Danach prüft `einspielen.sh` die Seite über HTTPS
  wie beim Weg über SSH.
- Das Paket wird auf beiden Seiten gelöscht, auch nach einem Fehler. Zwei Läufe zugleich lehnt das Skript am Server ab
  (nicht über SSH vom Mac: dort bitte nicht gleichzeitig einspielen). Scheitert das Hochladen, wird am Server nichts
  gesichert und nichts eingespielt; ein halb angekommenes Paket löscht das Skript dort.
- Der Probelauf (`--probe`) lädt nichts hoch. Am Server läuft nur das Skript mit `--probe`: Es prüft, ob es die App und
  `apps-sicherung` gibt, und zeigt, was es täte.

**Wie der Starter das Programm aufruft** (geprüft am 08.12.2026): mit dem vollen Pfad des Python-Interpreters und dem
vollen Pfad von `agent_server.py` im Ordner des Starters, `PYTHON PFAD/agent_server.py NAME …`. Eine
Umgebungsvariable, die darauf zeigt, setzt der Starter nicht, und im `PATH` liegt das Programm nicht. Deshalb steht der
Pfad nicht im Code: `einspielen.sh` nimmt ihn aus `AGENT_SERVER`, den Interpreter aus `AGENT_PYTHON` (Vorgabe
`python3`; `agent_server.py` braucht den Interpreter des Starters). Der Starter lässt einen Befehl des Agenten nur zu,
wenn er den Ordner des Starters allein als Programm `agent_server.py` nennt. Eine Zeile wie oben (`AGENT_SERVER=…
server/einspielen.sh`) lehnt er für den Agenten ab. Der Agent geht deshalb in Schritten, jeder Aufruf von
`agent_server.py` als eigener Befehl:

```bash
server/einspielen.sh --agent ampel --app NAME --domain DOMAIN --nur-paket
```

Das legt nur das Paket an und nennt die nächsten Befehle mit Prüfsumme (`agent_server.py ampel put …`,
`agent_server.py ampel -- bash -s -- … < server/remote/paket-einspielen.sh`). Danach prüft

```bash
server/einspielen.sh --agent ampel --app NAME --domain DOMAIN --nur-pruefen
```

die Seite, und `rm -f .einspielen/einspielen-NAME.tar.gz` räumt das Paket im Projekt weg (am Server löscht es das
Skript selbst; scheitert der Schritt vorher, nennt die Liste den Befehl dafür). Einen Durchgang in einem Zug gibt es für den Agenten erst, wenn der Starter den Pfad als Variable
mitgibt oder die Zeile oben zulässt.

**Im Betrieb (`--betrieb`):** Ist der Server auf den Betriebs-Benutzer umgestellt (siehe „Betriebs-Benutzer“), kommt der
Agent nur als `betrieb` an und startet kein Skript mehr als `root`. Mit `--betrieb` legt `put` das Paket wie sonst ins
Home des Benutzers (also nach `~betrieb/`), und eingespielt wird mit dem festen Helfer, ohne Skript auf stdin:

```bash
agent_server.py ampel -- sudo -n /usr/local/sbin/apps-paket-einspielen --app NAME --paket einspielen-NAME.tar.gz --pruefsumme SUMME [--kita]
```

Das gilt auch für `--probe` (der Helfer bekommt `--probe`, es wird nichts hochgeladen) und für `--nur-paket` (die
genannten Befehle nehmen den Helfer statt `bash -s`). `--nur-pruefen` ändert sich nicht. Ohne `--betrieb` bleibt alles,
wie es ist; so geht das Einrichten eines neuen Servers weiter, solange es `betrieb` noch nicht gibt. `--betrieb` gibt es
nur mit `--agent`.

`paket-einspielen.sh` braucht root am Server (wie der Weg über SSH). Ob `put` auch große Dateien überträgt, ist nicht
geprüft; das Paket der Notbetreuung ist klein.

## Testserver ohne Zertifikat

Bis zum richtigen Server läuft die App auf `ampel` zum Ausprobieren über reines HTTP, ohne HTTPS-Zertifikat und **nur mit
Testdaten**. Dafür haben alle vier Skripte die ausdrückliche Option `--ohne-zertifikat`; ohne sie bleibt alles wie oben
(`MAIL` ist Pflicht, ein fehlendes Zertifikat ist ein Fehler). So läuft der richtige Server nicht aus Versehen ohne HTTPS.

```bash
server/einrichten.sh --ohne-zertifikat --probe
server/einrichten.sh --ohne-zertifikat
server/einspielen.sh --ohne-zertifikat
```

Über `agent_server.py` ebenso: `server/einspielen.sh --agent ampel --app NAME --domain DOMAIN --ohne-zertifikat` (auch
mit `--nur-paket` und `--nur-pruefen`), und `server/remote/server-einrichten.sh` und `server/remote/app-anlegen.sh`
nehmen die Option über `agent_server.py ampel -- bash -s -- … --ohne-zertifikat < server/remote/SKRIPT` an.

- `MAIL` (`--mail`) ist nicht Pflicht. Fehlt sie, steht in `apps.conf` keine Zeile `MDContactEmail`.
- `app-anlegen.sh` schreibt die Seite der App nur für Port 80: kein `MDomain`, keine Umleitung auf HTTPS, kein
  `*:443`, kein HSTS. Es wartet auf kein Zertifikat und prüft keins. Der Rest der Seite (nur `public/`, `nosniff`,
  fremde Adresse im Host-Kopf 403, PHP über den eigenen Bereich, 2 MB) ist derselbe wie mit HTTPS.
- `einspielen.sh` prüft `http://DOMAIN/` und `http://DOMAIN/robots.txt` statt `https://`. Leitet `robots.txt` um, hat
  die App am Server noch die Seite mit HTTPS; `server/einrichten.sh --nur-app --ohne-zertifikat` schreibt sie neu.
- Die App selbst kommt mit HTTP zurecht: Das Sitzungs-Cookie ist nur über HTTPS `Secure`, HSTS sendet sie nur über HTTPS.
- Firewall (80 und 443), `mod_md` und `mod_ssl` bleiben, wie sie sind; ohne `MDomain` holt `mod_md` kein Zertifikat.
- Jeder Lauf mit der Option meldet: **„Ohne Zertifikat: Passwörter gehen unverschlüsselt durchs Netz. Nur für
  Testdaten.“**

Zurück zu HTTPS: `MAIL` in die Ziel-Datei, dann `server/einrichten.sh` ohne die Option; `app-anlegen.sh` schreibt
wieder die Seite mit HTTPS und wartet auf das Zertifikat. Danach `server/einspielen.sh` ohne die Option. Der umgekehrte
Weg (von HTTPS zurück auf HTTP unter derselben Adresse) klappt in Browsern, die die Seite schon über HTTPS gesehen
haben, ein Jahr lang nicht: Sie merken sich HSTS.

## Apps ohne nächtliche Sicherung

Liegt im Code einer App (im Repository ganz oben) die Datei `keine-nachtsicherung`, lässt die nächtliche Sicherung
diese App aus. Die Notbetreuung bringt die Datei mit; sie kommt mit jedem Einspielen auf den Server
(`/srv/apps/NAME/app/keine-nachtsicherung`), es muss also niemand daran denken und keine Zeile in die Ziel-Datei.
Vor jedem Einspielen wird die Datenbank trotzdem gesichert. Diese Kopien entfernt der erste nächtliche Lauf (01:30), an
dem sie älter als 1 Tag sind (`KOPIE_TAGE` in `server/remote/server-einrichten.sh`), also spätestens nach 2 Tagen.
Aufgeräumt werden alle Dateien im Ordner der App, auch Reste eines abgebrochenen Laufs; scheitert das Komprimieren,
löscht der Lauf die Kopie sofort. Wer die Datei löscht, schaltet die nächtliche Sicherung (30 Tage) wieder ein.

Für eine solche App ist das Backup des Anbieters das Netz für den Notfall: Der Anbieter sichert den ganzen Server
(täglich, 7 Sicherungen). Es wird von Hand in der Konsole des Anbieters eingeschaltet; kein Skript schaltet es ein oder
prüft es. Zurückholen lässt sich daraus nur der ganze Server.

## Täglicher Lauf je App

`app-anlegen.sh` legt für jede App einen Zeitplan an: den Timer `app-NAME-taeglich.timer` und den Dienst
`app-NAME-taeglich.service`, und schaltet den Timer ein.

- **Was:** Er startet `php bin/schliessen.php` im Ordner der App (`/srv/apps/NAME/app`). Bei der Notbetreuung schließt
  das verpasste Tage und räumt einmal am Tag auf: IP-Adressen, alte Tage und Fehlversuche (falsches Passwort, falscher
  Link), auch wenn niemand die App öffnet.
- **Wann:** jede Nacht um 04:10 (`TAEGLICH_UM` in `server/remote/app-anlegen.sh`), nach der Sicherung (01:30) und dem
  möglichen Neustart (03:30). War der Server um 04:10 aus, holt systemd den Lauf nach dem Start nach.
- **Als wer:** als Benutzer der App (`app-NAME`), nicht als `root`, mit denselben Angaben wie die Web-App (`APP_NAME`,
  `APP_DATA_DIR`, `APP_ENV_FILE`, `APP_KITA_DIR` und dieselbe Zeitzone).
- **Für welche Apps:** für jede, die `bin/schliessen.php` mitbringt. Bei einer App ohne diese Datei tut der Dienst
  nichts und meldet keinen Fehler. Es braucht keine Zeile in der Ziel-Datei.
- Die Ausgabe landet im Protokoll des Servers. Sie nennt nur die Uhrzeit und die Zahl der geschlossenen Tage, keine
  IP und keinen Namen.
- Fällt der Zeitplan einmal aus, holt die App den Lauf beim nächsten Aufruf selbst nach.

Nachsehen, ob er läuft (auf dem Server als `root`; der erste Befehl zeigt den letzten und den nächsten Lauf):

```bash
systemctl list-timers 'app-*-taeglich.timer'
journalctl -u app-NAME-taeglich.service -n 20
```

Für eine App abschalten:

```bash
systemctl disable --now app-NAME-taeglich.timer
```

Ein erneuter Lauf von `server/einrichten.sh` (auch mit `--nur-app`) schaltet ihn wieder ein. Eine App, die schon vor
diesem Zeitplan angelegt wurde, bekommt ihn mit genau so einem Lauf.

## Eine weitere App auf demselben Server

Für die neue App eine eigene Ziel-Datei anlegen (anderer `APP`-Name, andere `DOMAIN`), dann:

```bash
server/einrichten.sh --nur-app --ziel privat/ziel-andere-app.env
server/einspielen.sh --ziel privat/ziel-andere-app.env
```

Ohne `--ziel` geht beides in die erste App. Logo und `kita.txt` nimmt `einspielen.sh` immer aus `privat/kita/`; für eine
andere Kita also eine eigene Kopie des Projekts mit eigenem `privat/` nehmen.

Die anderen Apps werden dabei nicht angefasst; nur PHP lädt für alle neu. Laufende
Anfragen haben dabei noch bis zu 15 Sekunden, um fertig zu werden; so lange warten neue Anfragen aller Apps.

## Betriebs-Benutzer

Im Betrieb geht der Agent nicht mehr als `root` an den Server, sondern als Benutzer `betrieb`. Der Benutzer gilt für
den ganzen Server (nicht für eine App) und darf nur drei feste Helfer mit `sudo` aufrufen, ohne Passwort. Kein `sudo`
für beliebige Befehle, kein `bash -s` als `root`.

**Was `betrieb` darf** (alles in `/usr/local/sbin/`, `root` gehört es, 755):

| Helfer | Was er tut |
| --- | --- |
| `apps-paket-einspielen` | Spielt ein Paket ein (ruft `paket-einspielen.sh` auf). Das Paket kommt nur aus dem Home von `betrieb`: Dateiname nach festem Muster, kein Pfad, kein Link. Die App muss es unter `/srv/apps/` schon geben. |
| `apps-status` | Zeigt nur lesend die Timer der Apps, den Zustand von Apache und PHP und mit einem App-Namen die letzten 30 Zeilen vom täglichen Lauf. |
| `setup-zugang-sperren` | Sperrt die Anmeldung als `root` über SSH: schreibt `05-root-gesperrt.conf` mit `PermitRootLogin no` in `/etc/ssh/sshd_config.d/` (sortiert vor `10-apps.conf`), prüft mit `sshd -t`, lädt den SSH-Dienst neu und prüft mit `sshd -T`. Gilt es nicht, nimmt es alles zurück. Keine Angabe, läuft nur über `sudo` von `betrieb`. Als `root` gelten feste Werte (Ordner, `PATH`); die Schalter der Tests zählen nur ohne `root`. Es fasst keinen Schlüssel an. |

**Was `betrieb` nicht darf:** sich mit Passwort anmelden (gesperrt), in `sudo` oder `adm` sein, ein Terminal oder
eine Weiterleitung nutzen (vor dem Schlüssel steht `restrict`), seinen eigenen Schlüssel ändern (der Ordner und die
Datei gehören `root`), oder etwas anderes als die drei Helfer mit `sudo` tun. Wer die Helfer aufruft, kann den Code
einer App tauschen, aber nicht den Server übernehmen. Das Paket wird vor dem Auspacken Eintrag für Eintrag geprüft:
keine absoluten Pfade, kein `..`, keine Links (auch keine harten), keine Sonderdateien, nur gewöhnliche Rechte. Ausgepackt wird eine Kopie,
die niemand sonst ändern kann.

**Einrichten** (Agent, im Chat-Lauf, als `root`; `SCHLUESSEL` ist die öffentliche Zeile des Schlüssels, den `betrieb`
für die Anmeldung bekommt, nur `ssh-ed25519`, genau eine Zeile):

1. Die vier Dateien hochladen, je mit `agent_server.py SERVER put DATEI ZIEL`, in den Ordner `betrieb-helfer` im Home
   von `root` (die Quelle liegt im Repository): `server/remote/betrieb/apps-paket-einspielen`,
   `server/remote/betrieb/apps-status`, `server/remote/betrieb/setup-zugang-sperren` und
   `server/remote/paket-einspielen.sh`. Jede mit ihrer SHA-256 (`shasum -a 256 DATEI`) vermerken.
2. Zuerst der Probelauf, er ändert nichts:

   ```bash
   agent_server.py SERVER -- bash -s -- --schluessel "SCHLUESSEL" --probe < server/remote/betrieb-einrichten.sh
   ```

3. Dann derselbe Befehl ohne `--probe`, mit je einem `--summe NAME=SHA256` für die vier Dateien
   (`apps-paket-einspielen`, `apps-status`, `setup-zugang-sperren`, `paket-einspielen.sh`). Stimmt eine Summe
   nicht, bricht das Skript ab und ändert nichts. Ein zweiter Lauf ändert nichts.
4. Das Skript prüft die `sudo`-Datei `/etc/sudoers.d/betrieb` mit `visudo -cf`, bevor es sie einsetzt. Hinter
   `setup-zugang-sperren` steht dort `""`: `sudo` lässt den Helfer nur ohne Angaben zu.
5. Am Ende prüft es Besitzer und Rechte: `/usr/local/sbin`, `/usr/local/lib/apps`, die drei Helfer und
   `paket-einspielen.sh` sind `755 root:root`, die `sudo`-Datei `440 root:root`, keiner davon ein Link, und jeder
   Ordner darüber bis `/` gehört `root` und ist für niemand anderen schreibbar. Sonst bricht es ab.

**Danach, in dieser Reihenfolge:**

1. **Betreiber:** trägt über die Konsole des Anbieters (Hetzner) den Schlüssel des Agenten bei `root` aus. Der Agent
   fasst die Schlüssel von `root` nie an.
2. **Betreiber:** trägt in den Einstellungen des Agenten das Betriebs-Ziel ein und stellt den Server-Zugang auf
   „Betrieb“.
3. **Agent:** ruft als `betrieb` auf (nur nach einer Karte):

   ```bash
   sudo setup-zugang-sperren
   ```

   Ab dann ist die Anmeldung als `root` über SSH gesperrt (`PermitRootLogin no`). Gilt das schon, meldet der Helfer
   es und ändert nichts.
4. **Rückweg** (falls später noch einmal eingerichtet werden muss): Der Betreiber meldet sich über die Konsole des
   Anbieters als `root` an (das geht nur dort), löscht `/etc/ssh/sshd_config.d/05-root-gesperrt.conf`, lädt den
   SSH-Dienst neu (`systemctl try-reload-or-restart ssh`), trägt den Schlüssel des Agenten wieder bei `root` ein und
   stellt den Server in den Einstellungen auf „Einrichten“ zurück. Der Agent kann das nicht selbst: Als `betrieb`
   kommt er nicht an die Datei.

Die Tests dazu stehen in `server/tests/test.sh` (Abschnitt „Betriebs-Benutzer“). Das Skript selbst lief bisher nur im
Probelauf der Tests, noch nie auf einem echten Ubuntu-Server.

## Umzug auf einen neuen Server

Eine Checkliste für den Tag, an dem die App auf einen neuen Server zieht, in dieser Reihenfolge. Bei jedem Schritt
steht, wer ihn macht. Der Agent arbeitet nur im Chat-Lauf und nur über `agent_server.py` (siehe „Über
agent_server.py“); `SERVER` ist der Name des neuen Servers beim Starter (`agent_server.py list`), `NAME` der Name der
App. Jeder Schritt des Agenten läuft zuerst mit `--probe`, der echte Lauf erst, wenn der Probelauf sauber ist. Den
alten Server erst abschalten, wenn der neue läuft und geprüft ist (letzter Punkt der Liste).

- [ ] **Betreiber:** Den Server beim Anbieter anlegen (Ubuntu 26.04, siehe „Noch nie gelaufen“) und den öffentlichen
  Schlüssel des Agenten für `root` eintragen.
- [ ] **Betreiber:** Das DNS der Adresse der App auf den neuen Server zeigen lassen. Ohne das gibt es kein
  HTTPS-Zertifikat (siehe „Voraussetzungen“); früh erledigen, weil die Änderung Zeit braucht.
- [ ] **Betreiber:** Die Ziel-Datei in `privat/` anpassen (Muster: `server/ziel.beispiel.env`), mit `MAIL`. Der Agent
  liest die Ziel-Datei nicht, weil sie eine Env-Datei ist; `NAME`, die Adresse und `MAIL` nennt der Betreiber ihm im Chat.
- [ ] **Betreiber:** Den Server in den Einstellungen des Agenten unter „Server-Zugang“ auf der Stufe „Einrichten“
  eintragen.
- [ ] **Agent (im Chat-Lauf):** Den Server einrichten (was dabei eingestellt wird: „Einmal: Server einrichten“):

  ```bash
  agent_server.py SERVER -- bash -s -- --mail MAIL --probe < server/remote/server-einrichten.sh
  ```

  Danach derselbe Befehl ohne `--probe`.
- [ ] **Agent (im Chat-Lauf):** Die App anlegen. Der echte Lauf wartet bis zu 2 min auf das HTTPS-Zertifikat:

  ```bash
  agent_server.py SERVER -- bash -s -- --name NAME --domain DOMAIN --probe < server/remote/app-anlegen.sh
  ```

  Danach derselbe Befehl ohne `--probe`.
- [ ] **Agent (im Chat-Lauf):** Den Betriebs-Benutzer anlegen (siehe „Betriebs-Benutzer“), zuerst mit `--probe`.
- [ ] **Betreiber:** Die Passwörter in `/srv/apps/NAME/config/env` am Server schreiben (siehe „Einmal je App: die ersten
  Passwörter“). Sie gehören nicht in den Chat.
- [ ] **Agent (im Chat-Lauf):** Die App einspielen, in den Schritten aus „Über agent_server.py“: zuerst
  `server/einspielen.sh --agent SERVER --app NAME --domain DOMAIN --nur-paket`, dann die genannten Befehle
  `agent_server.py SERVER put …` und `agent_server.py SERVER -- bash -s -- … < server/remote/paket-einspielen.sh`,
  das Skript am Server zuerst mit `--probe`.
- [ ] **Agent (im Chat-Lauf):** Die Seite prüfen:
  `server/einspielen.sh --agent SERVER --app NAME --domain DOMAIN --nur-pruefen`, danach
  `rm -f .einspielen/einspielen-NAME.tar.gz`. Leitung und Technik melden sich gleich danach je einmal an (siehe
  „Gleich danach einmal anmelden“ unter „Einmal je App: die ersten Passwörter“).
- [ ] **Betreiber:** Liegen auf dem alten Server schon echte Daten, kommen sie jetzt herüber. Dafür gibt es noch kein
  Verfahren (siehe „Noch nie gelaufen“).
- [ ] **Betreiber:** Das Backup beim Anbieter von Hand einschalten (siehe „Apps ohne nächtliche Sicherung“).
- [ ] **Betreiber, dann Agent:** Erst trägt der Betreiber über die Konsole des Anbieters den Schlüssel des Agenten bei
  `root` aus und stellt den Server auf „Betrieb“; dann sperrt der Agent als `betrieb` die Anmeldung als `root`
  (`sudo setup-zugang-sperren`, nur nach einer Karte). Erst wenn der Betriebs-Benutzer läuft.
- [ ] **Betreiber:** Den Server in den Einstellungen des Agenten auf die Stufe „Betrieb“ stellen.
- [ ] **Betreiber:** Erst jetzt, wenn der neue Server läuft und geprüft ist, den alten Server abschalten.

### Noch nie gelaufen

Diese drei Punkte sind bisher auf keinem Server geprüft:

1. **HTTPS-Zertifikat:** Auf `ampel` gibt es bewusst keins (siehe „Testserver ohne Zertifikat“). Auf dem neuen
   Server holt `mod_md` zum ersten Mal echt eins. Vorher muss das DNS stimmen und `MAIL` gesetzt sein. Kommt in 2 min keins, nennt `app-anlegen.sh` die letzte Zeile zur Adresse aus
   `/var/log/apache2/error.log` (siehe „Einmal: Server einrichten“).
2. **Andere Ubuntu-Version:** Die Skripte sind auf Ubuntu 26.04 und PHP 8.5 abgestimmt. Auf einer anderen Version
   warnt `server-einrichten.sh`, und die Paket-Prüfung kann abbrechen, weil die Pakete und die Ausnahmen `php8.5-fpm`
   und `php8.5-intl` fest auf PHP 8.5 stehen.
3. **Echte Daten umziehen:** Dafür gibt es kein Skript. Liegen beim Wechsel schon echte Daten auf dem alten Server,
   kommt der Schritt oben dazu. Der nächstliegende Weg ist „Eine Sicherung zurückholen“: eine Sicherung des alten
   Servers auf dem neuen einspielen. Wie die Sicherung vom alten auf den neuen Server kommt, ist nicht geprüft; ein
   Skript dafür wäre eine eigene Aufgabe.

## Rechte springen auf 755 (Ordner-Abgleich)

Ursache (bestätigt am 14.12.2026): Der Ordner über dem Projekt wird mit einem Abgleich-Programm auf mehrere Geräte kopiert, und das gleicht auch Dateirechte ab; ein anderes Gerät schreibt 755 zurück, auch nach einem `chmod 644`. Das trifft `privat/` (der Schlüssel braucht 600) und die Arbeitskopien der Aufgaben. Abstellen lässt sich nur im Abgleich-Programm: den Ordner `kita-ampel` ausschließen oder beim Ordner „Rechte ignorieren“ einschalten; `.git/` gehört nie in einen Abgleich. Am Server selbst liegt es nicht: `einspielen.sh` setzt Ordner 755 und Dateien 644 im Paket, ohne Besitzer vom Mac.

## Aufbau auf dem Server

```text
/srv/apps/NAME/app/       der Code; im Netz sichtbar ist nur app/public/
/srv/apps/NAME/app/keine-nachtsicherung   der Schalter, falls die App ihn mitbringt (kommt mit dem Code)
/srv/apps/NAME/data/      die Datenbank           (wird beim Einspielen nie angefasst)
/srv/apps/NAME/data/php-fehler.log   PHP-Fehler der App (14 Tage, logrotate)
/srv/apps/NAME/config/env Zugangsdaten            (wird beim Einspielen nie angefasst)
/srv/apps/NAME/kita/      Ordner der Kita: logo.png, kita.txt (kommt beim Einspielen aus privat/kita/)
/etc/systemd/system/app-NAME-taeglich.{service,timer}   der tägliche Lauf um 04:10
/var/backups/apps/NAME/   die Sicherungen (mit dem Schalter nur die Kopien vor dem Einspielen, höchstens 2 Tage lang)
/var/lib/apache2/md/      die HTTPS-Zertifikate aller Apps (mod_md; nicht unter /etc, dort darf Apache nicht schreiben)
```

Jede App läuft unter einem eigenen Benutzer `app-NAME` und sieht nur ihren eigenen Ordner.

## Was die App dafür können muss

Die App bekommt ihre Pfade vom Server gesagt und baut keinen Pfad fest ein:

- `APP_DATA_DIR`: der Ordner für die Datenbank. Die Datei muss auf `.sqlite`, `.sqlite3` oder `.db` enden, sonst wird sie nicht gesichert.
- `APP_ENV_FILE`: die Datei mit den Zugangsdaten.
- `APP_KITA_DIR`: der Ordner der Kita (Logo, Name). Er liegt außerhalb von `public/`; das Logo gibt die App selbst aus.
  Ein Logo, das die Technik in der App hochlädt, liegt im Datenordner (`logo-hochgeladen.png` oder `.jpg`) und
  übersteht das Einspielen; es geht vor `logo.png` aus dem Ordner der Kita. Ebenso das Favicon (`favicon.png` oder
  `favicon.ico`). Die Sicherung am Server nimmt beide mit, in einer eigenen Datei `STEMPEL-bilder.tar.gz` neben der
  Datenbank (siehe unten); der Download „Datensicherung herunterladen“ in der App enthält nur die Datenbank.
- Im Netz sichtbar ist nur der Ordner `public/` des Repositorys.

## Eine Sicherung zurückholen

Auf dem Server, als `root`. Die Namen der Sicherungen zeigt der erste Befehl:

```bash
ls -l /var/backups/apps/NAME/
```

Die laufende Datenbank wird nie an Ort und Stelle überschrieben. Der Weg:

1. PHP und den täglichen Lauf der App anhalten. PHP-FPM gilt für alle Apps des Servers; sie sind für diese Minute nicht
   erreichbar. Nicht gerade um 01:30 (nächtliche Sicherung).

   ```bash
   PHP_DIENST="php$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')-fpm"
   systemctl stop app-NAME-taeglich.timer "$PHP_DIENST"
   ```

2. Die Sicherung neben die Datenbank entpacken und prüfen. Weiter nur, wenn `Prüfung ok` erscheint. Das kommt
   vor dem nächsten Schritt, denn der räumt alte Sicherungen weg, bei einer App mit `keine-nachtsicherung` schon nach
   einem Tag, also vielleicht auch die gewünschte:

   ```bash
   cd /srv/apps/NAME/data && gunzip -c /var/backups/apps/NAME/DATEI.gz > app.sqlite.neu && [ "$(runuser -u app-NAME -- sqlite3 app.sqlite.neu 'PRAGMA integrity_check;')" = ok ] && echo "Prüfung ok"
   ```

   Sollen auch Logo und Favicon zurück (siehe unten), jetzt ihre Datei beiseitelegen, sonst räumt Schritt 3 vielleicht
   auch sie weg (STEMPEL ist der Anfang des Namens aus der Liste oben, etwa `20261203-013000`):

   ```bash
   cp /var/backups/apps/NAME/STEMPEL-bilder.tar.gz /root/bilder.tar.gz
   ```

3. Den jetzigen Stand sichern, falls man doch zurück will (er steht danach als neueste Datei in der Liste oben; bei einer
   App mit `keine-nachtsicherung` höchstens 2 Tage lang):

   ```bash
   apps-sicherung NAME
   ```

4. Austauschen. Ein liegen gebliebenes Journal der alten Datei (`app.sqlite-journal`) muss weg, sonst würde SQLite es auf
   die zurückgeholte Datei anwenden:

   ```bash
   cd /srv/apps/NAME/data && rm -f app.sqlite-journal && chown app-NAME:app-NAME app.sqlite.neu && chmod 600 app.sqlite.neu && mv app.sqlite.neu app.sqlite
   ```

5. Wieder starten:

   ```bash
   systemctl start "$PHP_DIENST" app-NAME-taeglich.timer
   ```

Sagt die Prüfung in Schritt 2 etwas anderes als `ok`, die Datei `app.sqlite.neu` löschen, eine andere Sicherung nehmen
und Schritt 2 wiederholen; die laufende Datenbank ist bis dahin unberührt. PHP danach in jedem Fall wieder starten.

Die Sicherungen liegen auf demselben Server; fällt der ganze Server aus, sind sie mit weg.

Das hochgeladene Logo und das Favicon liegen, falls es sie gab, in einer eigenen Datei, die auf `-bilder.tar.gz` endet.
So kommen sie zurück in den Datenordner, nachdem die Datei wie in Schritt 2 unter `/root/bilder.tar.gz` liegt:

```bash
cd /srv/apps/NAME/data && tar -tzf /root/bilder.tar.gz && rm -f logo-hochgeladen.png logo-hochgeladen.jpg favicon.png favicon.ico && tar -xzf /root/bilder.tar.gz && chown -h app-NAME:app-NAME $(tar -tzf /root/bilder.tar.gz) && rm /root/bilder.tar.gz
```

Logo und Favicon sind danach so wie zur Zeit der Sicherung. Die jetzigen gehen dabei weg (die App zeigt sonst weiter ein
PNG, wenn die Sicherung ein JPG enthält); Schritt 3 hat sie gesichert. `chown -h` ändert bei einem
Link nur den Link selbst, nie die Datei, auf die er zeigt. Diese Bilder-Sicherung gibt es
erst, wenn das Server-Skript neu eingerichtet ist: nach dem nächsten `server/einrichten.sh` (ohne `--nur-app`).

Bei einer App mit dem Schalter `keine-nachtsicherung` liegen dort nur die Kopien vor dem Einspielen, höchstens 2 Tage lang.
Alles Ältere gibt es nur noch im Backup des Anbieters, und daraus kommt immer der ganze Server zurück.

## Tests

```bash
server/tests/test.sh
```

Die Tests laufen auf dem Mac ohne Server und ohne Netz. Nicht abgedeckt ist der echte Lauf auf einem Ubuntu-Server.
