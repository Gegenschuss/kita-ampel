#!/usr/bin/env bash
# Spielt ein Paket von server/einspielen.sh --agent in eine App ein.
#
# Läuft AUF DEM SERVER als root. Gestartet wird es vom Mac aus über agent_server.py des
# Agenten-Starters (bash -s); das Paket hat server/einspielen.sh vorher mit agent_server.py put
# in das Home-Verzeichnis gelegt. Es enthält app/ (den Code) und, falls es ihn gibt, kita/.
#
# Dieselben Schritte wie beim Einspielen über SSH: Datenbank sichern (scheitert das, wird nichts
# eingespielt), Ordner der Kita, Code in einem Zug, PHP neu laden. Das Paket wird am Ende
# gelöscht, auch nach einem Fehler. Mit --probe prüft es nur und ändert nichts.
#
#   bash -s -- --app NAME --paket DATEI --pruefsumme SHA256 [--kita] [--probe]
#
# Endet mit 3, wenn die Sicherung scheitert (dann ist nichts eingespielt), sonst bei einem
# Fehler mit 1.
set -euo pipefail

PROBE=0
APP=""
PAKET=""
SUMME=""
KITA=0

# Nur für die Tests überschreibbar:
APPS_ORDNER="${APPS_ORDNER:-/srv/apps}"
# Der Ordner mit dem Paket. Vorgabe: das Home-Verzeichnis. Der Helfer apps-paket-einspielen
# (server/remote/betrieb/) setzt ihn fest auf das Home des Betriebs-Benutzers.
PAKET_ORDNER="${PAKET_ORDNER:-${HOME:-}}"

sag() { printf '%s\n' "$*"; }
schritt() { printf '\n== %s\n' "$*"; }
abbruch() {
  printf 'ABBRUCH: %s\n' "$*" >&2
  exit 1
}

# pruefsumme DATEI: SHA-256 als Hex (sha256sum unter Linux, shasum auf dem Mac der Tests).
pruefsumme() {
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$1" | awk '{print $1}'
  else
    shasum -a 256 "$1" | awk '{print $1}'
  fi
}

# Der ganze Ablauf steht in haupt() und läuft erst in der letzten Zeile. Das Skript kommt
# über die Verbindung (bash -s): Bricht sie mittendrin ab, liest bash die Funktion nicht zu
# Ende und führt nichts davon aus. Der Rumpf ist der Übersicht halber nicht eingerückt.
haupt() {

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --kita) KITA=1 ;;
    --app)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      APP="${2:-}"
      shift
      ;;
    --paket)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      PAKET="${2:-}"
      shift
      ;;
    --pruefsumme)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      SUMME="${2:-}"
      shift
      ;;
    *)
      printf 'Unbekannte Angabe: %s\n' "$1" >&2
      exit 2
      ;;
  esac
  shift
done

re='^[a-z][a-z0-9-]{1,27}$'
[[ "$APP" =~ $re ]] || abbruch "--app: nur Kleinbuchstaben, Ziffern, Bindestriche (2 bis 28 Zeichen, vorn ein Buchstabe)"
# Nur ein Dateiname im Home-Verzeichnis, kein Pfad.
re='^[A-Za-z0-9][A-Za-z0-9._-]*\.tar\.gz$'
[[ "$PAKET" =~ $re ]] || abbruch "--paket: nur ein Dateiname auf .tar.gz, ohne Pfad"
if [ "$PROBE" != 1 ]; then
  re='^[0-9a-f]{64}$'
  [[ "$SUMME" =~ $re ]] || abbruch "--pruefsumme: SHA-256 als 64 Zeichen 0-9a-f"
fi

[ -n "$PAKET_ORDNER" ] && [ -d "$PAKET_ORDNER" ] || abbruch "Kein Ordner für das Paket (Home-Verzeichnis): Dort liegt es."
PAKET_PFAD="$PAKET_ORDNER/$PAKET"
KOPIE=""
BASIS="$APPS_ORDNER/$APP"
AUSPACK=""
# Das Paket geht in jedem Fall weg (im Probelauf gibt es keins), ebenso der ausgepackte Ordner.
aufraeumen() {
  [ -z "$AUSPACK" ] || rm -rf "$AUSPACK"
  [ -z "$KOPIE" ] || rm -rf "$KOPIE"
  [ "$PROBE" = 1 ] || rm -f "$PAKET_PFAD"
}
trap aufraeumen EXIT

[ "$PROBE" = 1 ] && sag "PROBELAUF: Es wird nichts geändert."

# ---------------------------------------------------------------------------
schritt "Prüfen"

[ -d "$BASIS/app" ] || abbruch "Die App \"$APP\" gibt es auf diesem Server nicht ($BASIS/app fehlt). Zuerst server/einrichten.sh, bei einer eigenen Ziel-Datei mit derselben Angabe --ziel."
for befehl in apps-sicherung rsync tar; do
  command -v "$befehl" >/dev/null 2>&1 || abbruch "$befehl fehlt auf dem Server. Zuerst server/einrichten.sh."
done
sag "  App \"$APP\" unter $BASIS"

if [ "$PROBE" = 1 ]; then
  sag "  würde das Paket prüfen: $PAKET_PFAD (SHA-256)"
  sag "  würde sichern: apps-sicherung $APP"
  [ "$KITA" = 1 ] && sag "  würde einspielen: Ordner der Kita nach $BASIS/kita/ (logo.png, kita.txt)"
  sag "  würde einspielen: Code nach $BASIS/app/ in einem Zug, alte Dateien danach weg"
  sag "  würde neu laden: PHP"
  sag "  würde löschen: $PAKET_PFAD"
  schritt "Erledigt"
  sag "  Das war der Probelauf. Geändert wurde nichts."
  return 0
fi

[ ! -L "$PAKET_PFAD" ] || abbruch "Das Paket ist ein Link: $PAKET_PFAD. Es wurde nichts eingespielt."
[ -f "$PAKET_PFAD" ] || abbruch "Das Paket fehlt: $PAKET_PFAD"
# Ab hier zählt nur eine Kopie, die niemand sonst ändern kann (der Ordner des Pakets kann
# einem anderen Benutzer gehören, der die Datei zwischen Prüfung und Auspacken tauschen könnte).
KOPIE="$(mktemp -d)"
# -P: einem Link, der erst nach der Prüfung oben dorthin kam, folgt cp nicht.
cp -P -- "$PAKET_PFAD" "$KOPIE/paket.tar.gz" || abbruch "Das Paket lässt sich nicht lesen: $PAKET_PFAD"
[ -f "$KOPIE/paket.tar.gz" ] && [ ! -L "$KOPIE/paket.tar.gz" ] || abbruch "Das Paket ist keine gewöhnliche Datei. Es wurde nichts eingespielt."
ist="$(pruefsumme "$KOPIE/paket.tar.gz")"
[ "$ist" = "$SUMME" ] || abbruch "Das Paket ist nicht vollständig angekommen (Prüfsumme $ist statt $SUMME). Es wurde nichts eingespielt."
sag "  Paket vollständig (SHA-256 stimmt)"

# Eintrag für Eintrag: nur Ordner und gewöhnliche Dateien, keine absoluten Pfade, kein "..".
# Links (auch harte), Geräte und Pipes lehnt es ab: Die App braucht sie nicht, und als root
# ausgepackt könnten sie Dateien außerhalb des Zielordners treffen.
tar -tzf "$KOPIE/paket.tar.gz" >"$KOPIE/namen" 2>/dev/null || abbruch "Das Paket ist kein gültiges tar.gz. Es wurde nichts eingespielt."
tar -tvzf "$KOPIE/paket.tar.gz" 2>/dev/null | cut -c1 >"$KOPIE/arten" || abbruch "Das Paket lässt sich nicht lesen. Es wurde nichts eingespielt."
[ "$(wc -l <"$KOPIE/namen")" = "$(wc -l <"$KOPIE/arten")" ] || abbruch "Das Paket enthält ungewöhnliche Namen (Zeilenumbruch). Es wurde nichts eingespielt."
if grep -vqE '^[-d]$' "$KOPIE/arten"; then
  abbruch "Das Paket enthält Links oder Sonderdateien. Es wurde nichts eingespielt."
fi
# Nur gewöhnliche Rechte (rwx): Der Code braucht keine anderen.
tar -tvzf "$KOPIE/paket.tar.gz" 2>/dev/null | cut -c2-10 >"$KOPIE/rechte" || abbruch "Das Paket lässt sich nicht lesen. Es wurde nichts eingespielt."
if grep -vqE '^[-rwx]{9}$' "$KOPIE/rechte"; then
  abbruch "Das Paket enthält Einträge mit Sonderrechten. Es wurde nichts eingespielt."
fi
if grep -qE '^/|(^|/)\.\.(/|$)|[[:cntrl:]]' "$KOPIE/namen"; then
  abbruch "Das Paket enthält Pfade außerhalb des Zielordners (absolut oder mit \"..\"). Es wurde nichts eingespielt."
fi
sag "  Einträge geprüft: nur Ordner und Dateien, alle innerhalb des Pakets"

# Immer nur ein Lauf je App (flock gibt es auf dem Mac der Tests nicht).
if command -v flock >/dev/null 2>&1; then
  exec 9<"$BASIS"
  flock -n 9 || abbruch "Gerade läuft schon ein Einspielen für \"$APP\". Es wurde nichts eingespielt."
fi

# ---------------------------------------------------------------------------
schritt "Datenbank sichern"

if ! apps-sicherung "$APP"; then
  printf 'ABBRUCH: Die Sicherung ist fehlgeschlagen. Es wurde nichts eingespielt.\n' >&2
  exit 3
fi

# ---------------------------------------------------------------------------
schritt "Paket auspacken"

AUSPACK="$(mktemp -d)"
# Ohne die Besitzer vom Mac: Alles gehört root, wie beim Weg über rsync. Die Rechte aus dem
# Paket (Ordner 755, Dateien 644) gelten unabhängig von der umask (-p).
tar --no-same-owner -xpzf "$KOPIE/paket.tar.gz" -C "$AUSPACK" ||
  abbruch "Das Paket lässt sich nicht auspacken. Es wurde nichts eingespielt; die Sicherung liegt unter /var/backups/apps/$APP/."
[ -d "$AUSPACK/app" ] || abbruch "Im Paket fehlt app/. Es wurde nichts eingespielt."
sag "  $(find "$AUSPACK/app" -type f | wc -l | tr -d ' ') Dateien"

# ---------------------------------------------------------------------------
schritt "Ordner der Kita nach $BASIS/kita/"

if [ "$KITA" = 1 ]; then
  [ -d "$AUSPACK/kita" ] || abbruch "Im Paket fehlt kita/. Der Code ist unverändert; die Sicherung liegt unter /var/backups/apps/$APP/."
  # Mit Rechten (Dateien 644), alte Dateien dort fliegen raus.
  rsync -rtp --delete "$AUSPACK/kita/" "$BASIS/kita/" ||
    abbruch "Der Ordner der Kita ließ sich nicht einspielen. Der Code ist unverändert; die Sicherung liegt unter /var/backups/apps/$APP/."
  sag "  eingespielt"
else
  sag "  Kein Ordner der Kita im Paket: bleibt, wie er ist."
fi

# ---------------------------------------------------------------------------
schritt "Code nach $BASIS/app/"

# Wie der Weg über SSH: ohne Besitzer und Gruppe, in einem Zug (--delay-updates), alte Dateien
# erst danach (--delete-after). Was das Paket nicht enthält, auch Reste früherer Fassungen, geht.
rsync -rlpt --delay-updates --delete-after "$AUSPACK/app/" "$BASIS/app/" ||
  abbruch "Der Code ließ sich nicht einspielen. Die Datenbank ist unberührt; die Sicherung liegt unter /var/backups/apps/$APP/."
sag "  eingespielt: Stand $(cat "$BASIS/app/VERSION" 2>/dev/null || echo unbekannt)"

# ---------------------------------------------------------------------------
schritt "PHP neu laden"

systemctl reload 'php*-fpm.service' ||
  sag "  WARNUNG: PHP ließ sich nicht neu laden. Die neue Fassung kann ein paar Sekunden später greifen."

schritt "Erledigt"
sag "  Das Paket wird gelöscht: $PAKET_PFAD"
}

haupt "$@"
