#!/usr/bin/env bash
# Richtet den Server ein und legt den Platz für die App an.
# Wird AUF DEM MAC gestartet; die eigentliche Arbeit läuft über SSH auf dem Server.
#
#   server/einrichten.sh --probe      zeigt nur, was geschehen würde (meldet sich am Server an, ändert nichts)
#   server/einrichten.sh              richtet den Server ein und legt die App an
#   server/einrichten.sh --nur-app    legt nur die App an (für eine weitere App auf demselben Server)
#   server/einrichten.sh --ziel DATEI nimmt die Angaben aus einer anderen Datei als privat/ziel.env
#   server/einrichten.sh --ohne-zertifikat
#                                     Testserver über reines HTTP, ohne HTTPS-Zertifikat: MAIL ist dann
#                                     nicht Pflicht. Passwörter gehen unverschlüsselt durchs Netz, nur für Testdaten.
#
# Gefahrlos mehrfach startbar.
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=server/lib.sh
. "$HIER/lib.sh"

PROBE=0
NUR_APP=0
ZIEL_DATEI=""

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --nur-app) NUR_APP=1 ;;
    --ohne-zertifikat) OHNE_ZERTIFIKAT=1 ;;
    --ziel)
      [ -n "${2:-}" ] || abbruch "$1 braucht einen Wert."
      ZIEL_DATEI="${2:-}"
      shift
      ;;
    -h | --help)
      hilfe "$0"
      exit 0
      ;;
    *) abbruch "Unbekannte Angabe: $1 (Hilfe: --help)" ;;
  esac
  shift
done

ZIEL_ANGABE=""
[ -z "$ZIEL_DATEI" ] || ZIEL_ANGABE=" --ziel $(printf '%q' "$ZIEL_DATEI")"
if [ -z "$ZIEL_DATEI" ]; then
  ZIEL_DATEI="$(git -C "$HIER" rev-parse --show-toplevel)/privat/ziel.env"
fi
lies_ziel "$ZIEL_DATEI"
pruefe_ziel
[ "$OHNE_ZERTIFIKAT" = 1 ] && warne_ohne_zertifikat
# Ohne Kontakt-Adresse stellt Let's Encrypt (mod_md) kein Zertifikat aus, und die Seite
# ist über HTTPS nicht erreichbar. Deshalb Abbruch vor jeder Anmeldung am Server.
# Nur ein Testserver ohne Zertifikat (--ohne-zertifikat) braucht keine.
[ -n "$MAIL" ] || [ "$OHNE_ZERTIFIKAT" = 1 ] || abbruch "MAIL fehlt in $ZIEL_DATEI. Let's Encrypt braucht eine Kontakt-Adresse, sonst gibt es kein HTTPS-Zertifikat.
  Eine Zeile MAIL=adresse@beispiel.de eintragen (siehe server/README.md). Am Server wurde nichts geändert."

# Startet ein Skript aus server/remote/ auf dem Server. Es wird über die
# Verbindung gereicht und dort nicht abgelegt. Die Skripte dort fassen ihren Ablauf
# in haupt() und starten ihn erst in der letzten Zeile: Reißt die Verbindung ab,
# läuft nichts davon.
auf_dem_server() {
  local skript="$1"
  shift
  sag "-> $SERVER: $(basename "$skript") $*"
  # Die Angaben sind oben geprüft und enthalten keine Sonderzeichen.
  # shellcheck disable=SC2029
  ssh "${SSH_OPT[@]}" "$SERVER" "bash -s -- $*" <"$skript"
}

probe_angabe=""
[ "$PROBE" = 1 ] && probe_angabe="--probe"
mail_angabe=""
[ -n "$MAIL" ] && mail_angabe="--mail $MAIL"
zert_angabe=""
[ "$OHNE_ZERTIFIKAT" = 1 ] && zert_angabe="--ohne-zertifikat"

if [ "$PROBE" = 1 ]; then
  sag "PROBELAUF: Am Server wird nichts geändert."
fi

if [ "$NUR_APP" != 1 ]; then
  schritt "Server einrichten"
  # shellcheck disable=SC2086  # leere Angaben sollen wegfallen
  auf_dem_server "$HIER/remote/server-einrichten.sh" $probe_angabe $mail_angabe $zert_angabe
fi

schritt "App \"$APP\" anlegen"
# shellcheck disable=SC2086
auf_dem_server "$HIER/remote/app-anlegen.sh" $probe_angabe --name "$APP" --domain "$DOMAIN" --webroot "$WEBROOT" $zert_angabe

schritt "Erledigt"
if [ "$PROBE" = 1 ]; then
  sag "Das war der Probelauf. Ohne --probe wird es ausgeführt."
else
  # Mit einer eigenen Ziel-Datei (weitere App) braucht sie auch das Einspielen, sonst ginge es in die erste App.
  if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
    sag "Der Server ist bereit, nur über HTTP. Die App kommt mit server/einspielen.sh --ohne-zertifikat$ZIEL_ANGABE dorthin."
  else
    sag "Der Server ist bereit. Die App kommt mit server/einspielen.sh$ZIEL_ANGABE dorthin."
  fi
fi
[ "$OHNE_ZERTIFIKAT" = 1 ] && warne_ohne_zertifikat
exit 0
