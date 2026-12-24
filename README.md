# Kita-Ampel

Web-App für Kita-Elterninitiativen an Tagen mit Notbetreuung. Sie heißt Kita-Ampel, in der App selbst steht als Titel
nur „Notbetreuung“.

<p align="center">
<img src="docs/bilder/handy-eltern-rot.png" height="400" alt="Eltern-Seite am Handy: Ampel auf Rot, darüber die Leiste der Tage">
&nbsp;
<img src="docs/bilder/rechner-leitung-tag.png" height="400" alt="Seite „Tag“ der Leitung am Rechner mit dem Link für die Eltern und dem Text der Mail">
</p>

Zwei Demos, feste Seiten mit erfundenen Beispieldaten, nichts wird gespeichert: die **[Demo für Eltern][demo]** (ein
Link, den du den Eltern geben kannst) und die **[Demo für Leitung und Technik][demo-leitung]**. Jede zeigt nur ihren
Teil und oben zwei, drei Zeilen „Probier mal“, danach klickst du frei herum. Nach dem Klonen geht die Demo auch offline:
`docs/demo/index.html` im Browser öffnen.

## Was sie kann

- **Ampel Rot, Gelb, Grün** für jeden Tag. Rot heißt Notbetreuung, ausgelöst je Bereich (U3, Ü3 oder beide), auch
  für mehrere Tage am Stück. Gelb warnt vor, Grün heißt: nichts zu tun.
- **Link des Tages für die Eltern:** Die Eltern-Seite mit Namen und Plätzen öffnet sich nur mit diesem Link. Die
  Leitung kopiert ihn und kann ihn jederzeit erneuern.
- **Plätze abgeben und Notplatz belegen:** Die sicheren Plätze vergibt die App gerecht nach einem Zähler. Eltern geben
  einen Platz ab, geben ihn direkt weiter, tauschen Tage oder nehmen einen freien Platz. Freie Plätze gehen von sich
  aus „sofort“ an den, der zuerst kommt; die Leitung kann stattdessen „Losen“ oder „Der Reihe nach“ wählen.
- **Seiten der Leitung:** Tag auslösen, sperren und schließen, Kinderliste, Einstellungen und ein Kalender für
  Abwesenheiten (Klicken und Ziehen). Jede Änderung an den Plätzen der Kinder steht im Verlauf, mit „Rückgängig“.
- **Offene Ampel unter der Hauptadresse:** Ohne Link sieht man nur die Farbe des Tages, keine Namen.
- **Aushang mit QR-Code:** Ein A4-Blatt mit dem Namen der Kita und einem QR-Code zur Hauptadresse; den Code rechnet die App selbst.
- **Abholzeit je Tag und Bereich:** Die Eltern sehen an der roten Ampel, bis wann sie ihr Kind abholen.
- **Team-Link:** Das Team sieht am Handy nur zum Lesen, welche Kinder heute und am nächsten Werktag in welchem Bereich kommen.
- **Benachrichtigung über [ntfy](https://ntfy.sh):** Bei Rot geht eine kurze Mitteilung ohne Namen an alle, die das
  Thema in der App abonniert haben.
- **Mail an die Verteiler:** Springt die Ampel auf Rot, geht von selbst eine Mail raus: an die Eltern mit dem Link des Tages, ans Team mit dem Team-Link (nur zum Lesen), mit festem Betreff („Notbetreuung 08.12.2026“, bei mehreren Tagen „Notbetreuung 08.12. bis 10.12.2026“) zum Filtern.
- **Impressum und Datenschutz** als eigene Seiten; der Datenschutz erklärt in einfachen Worten, was die App speichert.
- **Keine Abhängigkeiten:** PHP und eine SQLite-Datei, kein Build-Schritt, nichts von fremden Servern. JavaScript nur
  in drei kleinen eigenen Dateien; alles andere geht ohne.

## Schnell ausprobieren

Gebraucht wird nur PHP mit `pdo_sqlite`, für Ntfy und Mail dazu `openssl`.

```bash
php bin/beispieldaten.php
php -S localhost:8080 -t public
```

Das erste Skript legt erfundene Kinder an und gibt am Ende den Link des Tages aus. Danach im Browser:

| Wer | Adresse |
| --- | --- |
| Leitung | `http://localhost:8080/admin` (beim ersten Start legst du das Passwort fest) |
| Eltern | `http://localhost:8080/l/XXXX-XXXX` (der Link des Tages; `/` allein zeigt nur die offene Ampel) |
| Technik | `http://localhost:8080/technik` (eigenes Passwort, nicht dasselbe wie das der Leitung) |

Mehr dazu im Handbuch unter [Lokal starten](docs/HANDBUCH.md#lokal-starten).

## Mehr Bilder

<details>
<summary>Eltern-Seite am Handy: Gelb, Grün, ein späterer roter Tag; Leitung am Handy; Rechner</summary>

<p>
<img src="docs/bilder/handy-eltern-gelb.png" width="200" alt="Eltern-Seite, Ampel Gelb">
<img src="docs/bilder/handy-eltern-gruen.png" width="200" alt="Eltern-Seite, Ampel Grün">
<img src="docs/bilder/handy-eltern-spaeter.png" width="200" alt="Eltern-Seite eines späteren roten Tages">
<img src="docs/bilder/handy-leitung-tag.png" width="200" alt="Seite Tag der Leitung am Handy mit dem Link für die Eltern">
</p>

![Eltern-Seite am Rechner](docs/bilder/rechner-eltern-rot.png)
![Einstellungen der Leitung am Rechner](docs/bilder/rechner-leitung-einstellungen.png)
![Technik am Rechner](docs/bilder/rechner-technik.png)

</details>

## Doku

Die ganze Beschreibung steht in [docs/HANDBUCH.md](docs/HANDBUCH.md):

- [So sieht es aus](docs/HANDBUCH.md#so-sieht-es-aus) und [Demo und Bilder neu erzeugen](docs/HANDBUCH.md#demo-und-bilder-neu-erzeugen)
- [Lokal starten](docs/HANDBUCH.md#lokal-starten)
- [Ordner der Kita](docs/HANDBUCH.md#ordner-der-kita) (Logo, Name, Favicon)
- [Hilfe der Leitung](docs/HANDBUCH.md#hilfe-der-leitung)
- [Beispieldaten einspielen](docs/HANDBUCH.md#beispieldaten-einspielen)
- [Link für die Eltern](docs/HANDBUCH.md#link-für-die-eltern)
- [Datenschutz](docs/HANDBUCH.md#datenschutz) (auch Impressum und Cookies)
- [Tests starten](docs/HANDBUCH.md#tests-starten)
- [Kinderliste importieren](docs/HANDBUCH.md#kinderliste-importieren)
- [Die Regeln in Kürze](docs/HANDBUCH.md#die-regeln-in-kürze)
- [So werden freie Plätze vergeben](docs/HANDBUCH.md#so-werden-freie-plätze-vergeben)
- [Die Ampel](docs/HANDBUCH.md#die-ampel)
- [Namen verstecken](docs/HANDBUCH.md#namen-verstecken)
- [Technik](docs/HANDBUCH.md#technik) und [Ntfy](docs/HANDBUCH.md#ntfy)
- [Schließen am Abend](docs/HANDBUCH.md#schließen-am-abend)
- [Aufbau](docs/HANDBUCH.md#aufbau)
- [Für den Live-Server](docs/HANDBUCH.md#für-den-live-server)
- Server einrichten und Updates: [server/README.md](server/README.md). Was die Seite „Datenschutz“ über Sicherungen
  sagt (Kopie vor einem Update, Backup des Anbieters), gilt für den Betrieb nach dieser Anleitung; wer die App anders
  betreibt, passt den Text an (`Ansicht::SICHERUNG_SATZ` in `src/Ansicht.php`).

## Betrieb: zwei Voraussetzungen

- **Erst-Passwörter:** `ADMIN_PASSWORT` und `TECHNIK_PASSWORT` aus der Env-Datei übernimmt die App beim ersten Aufruf.
  Danach sollen beide Zeilen aus der Datei entfernt werden: Fehlt in der Datenbank ein Passwort (etwa nach dem
  Zurückholen einer Sicherung), gilt sonst wieder das aus der Datei.
- **Host-Kopf:** Die Adresse in Link, Mail und QR-Code bildet die App aus dem Host-Kopf der Anfrage. Der Webserver darf
  ihr darum nur Anfragen für die eigene Adresse geben (bei Apache ein vHost mit festem `ServerName`).

Sicherheitslücken bitte vertraulich melden, siehe [SECURITY.md](SECURITY.md).

## Wer die App gebaut hat

Moritz Grund hat die App gebaut, mit Hilfe von KI. Die KI hat nur beim Programmieren geholfen; die App selbst nutzt
keine KI.

## Lizenz

Copyright © 2026 Moritz Grund. Lizenziert unter der EUPL, Version 1.2 oder später (SPDX: `EUPL-1.2`), siehe
[LICENSE](LICENSE). Der QR-Kodierer in `src/Qr.php` folgt der Bibliothek von Project Nayuki (MIT-Lizenz); Vermerk und
Lizenztext stehen in [NOTICE](NOTICE). Die amtliche deutsche Fassung der Lizenz steht bei der EU:
<https://interoperable-europe.ec.europa.eu/collection/eupl/eupl-text-eupl-12>.

[demo]: https://gegenschuss.github.io/kita-ampel/demo/
[demo-leitung]: https://gegenschuss.github.io/kita-ampel/demo/leitung-tag.html
