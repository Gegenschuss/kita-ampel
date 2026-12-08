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
      APP="${2:-}"
      shift
      ;;
    --paket)
      PAKET="${2:-}"
      shift
      ;;
    --pruefsumme)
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

[ -n "${HOME:-}" ] && [ -d "$HOME" ] || abbruch "Kein Home-Verzeichnis: Dort liegt das Paket."
PAKET_PFAD="$HOME/$PAKET"
BASIS="$APPS_ORDNER/$APP"
AUSPACK=""
# Das Paket geht in jedem Fall weg (im Probelauf gibt es keins), ebenso der ausgepackte Ordner.
aufraeumen() {
  [ -z "$AUSPACK" ] || rm -rf "$AUSPACK"
  [ "$PROBE" = 1 ] || rm -f "$PAKET_PFAD"
}
trap aufraeumen EXIT

[ "$PROBE" = 1 ] && sag "PROBELAUF: Es wird nichts geändert."

# ---------------------------------------------------------------------------
schritt "Prüfen"

[ -d "$BASIS/app" ] || abbruch "Die App \"$APP\" gibt es auf diesem Server nicht ($BASIS/app fehlt). Zuerst server/einrichten.sh."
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

[ -f "$PAKET_PFAD" ] || abbruch "Das Paket fehlt: $PAKET_PFAD"
ist="$(pruefsumme "$PAKET_PFAD")"
[ "$ist" = "$SUMME" ] || abbruch "Das Paket ist nicht vollständig angekommen (Prüfsumme $ist statt $SUMME). Es wurde nichts eingespielt."
sag "  Paket vollständig (SHA-256 stimmt)"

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
tar --no-same-owner -xpzf "$PAKET_PFAD" -C "$AUSPACK" ||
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
