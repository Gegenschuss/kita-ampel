#!/usr/bin/env bash
# Spielt den Stand eines Git-Zweigs direkt in die Live-Instanz auf dem Server ein.
# Wird AUF DEM MAC gestartet. Es gibt keine Zwischenstufe (kein Staging).
#
#   server/einspielen.sh --probe        zeigt, welche Dateien sich ändern würden; ändert nichts
#   server/einspielen.sh                sichert die Datenbank, überträgt den Zweig, prüft die Seite
#   server/einspielen.sh --zweig NAME   nimmt einen anderen Zweig als den aus der Ziel-Datei (Vorgabe main)
#   server/einspielen.sh --ziel DATEI   nimmt die Angaben aus einer anderen Datei als privat/ziel.env
#
# Übertragen wird nur, was im Zweig eingetragen (committet) ist. Die Datenbank (data/)
# und die Env-Datei (config/) liegen neben dem Code und werden nie angefasst.
# Dazu kommt der Ordner der Kita: logo.png und kita.txt aus privat/kita/
# nach kita/ neben dem Code; fehlt privat/kita/, bleibt er auf dem Server, wie er ist.
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=server/lib.sh
. "$HIER/lib.sh"

PROBE=0
ZIEL_DATEI=""
ZWEIG_ANGABE=""

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --zweig)
      ZWEIG_ANGABE="${2:-}"
      shift
      ;;
    --ziel)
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

REPO="$(git -C "${REPO_ORDNER:-$HIER}" rev-parse --show-toplevel)"
[ -n "$ZIEL_DATEI" ] || ZIEL_DATEI="$REPO/privat/ziel.env"
lies_ziel "$ZIEL_DATEI"
[ -n "$ZWEIG_ANGABE" ] && ZWEIG="$ZWEIG_ANGABE"
pruefe_ziel

# Der Code-Ordner der App auf dem Server. Nur dieser Ordner und der Ordner der Kita werden je beschrieben.
ZIEL_ORDNER="/srv/apps/$APP/app/"
# Der Ordner der Kita (Logo, Name) neben dem Code, außerhalb des Web-Ordners.
KITA_QUELLE="$REPO/privat/kita"
KITA_ZIEL="/srv/apps/$APP/kita/"

git -C "$REPO" rev-parse --verify --quiet "$ZWEIG^{commit}" >/dev/null ||
  abbruch "Den Zweig \"$ZWEIG\" gibt es nicht."
STAND="$(git -C "$REPO" rev-parse --short "$ZWEIG^{commit}")"

[ "$PROBE" = 1 ] && sag "PROBELAUF: Am Server wird nichts geändert."

# ---------------------------------------------------------------------------
schritt "Stand $STAND aus dem Zweig \"$ZWEIG\" bereitlegen"

PAKET="$(mktemp -d "${TMPDIR:-/tmp}/einspielen.XXXXXX")"
KITA_PAKET=""
aufraeumen() { rm -rf "$PAKET" ${KITA_PAKET:+"$KITA_PAKET"}; }
trap aufraeumen EXIT

git -C "$REPO" archive "$ZWEIG" | tar -x -C "$PAKET"

[ -d "$PAKET/$WEBROOT" ] ||
  abbruch "Im Zweig \"$ZWEIG\" gibt es keinen Ordner $WEBROOT/. Die App ist dort noch nicht gebaut; es wurde nichts übertragen."

printf '%s\n' "$STAND" >"$PAKET/VERSION"
# mktemp legt den Ordner nur für den eigenen Benutzer an (700), und eine strenge umask
# vererbt sich auf die Dateien. rsync überträgt diese Rechte auf den Server; dann kämen
# Apache und der Benutzer der App nicht mehr an den Code. Darum: Ordner 755, Dateien 644,
# ausführbare Dateien 755.
chmod -R u=rwX,go=rX "$PAKET"
sag "  $(find "$PAKET" -type f | wc -l | tr -d ' ') Dateien"

# ---------------------------------------------------------------------------
schritt "Datenbank auf dem Server sichern"

if [ "$PROBE" = 1 ]; then
  sag "  würde sichern: apps-sicherung $APP"
else
  # shellcheck disable=SC2029
  ssh "${SSH_OPT[@]}" "$SERVER" "apps-sicherung $APP" </dev/null ||
    abbruch "Die Sicherung ist fehlgeschlagen. Es wurde nichts übertragen."
fi

# ---------------------------------------------------------------------------
schritt "Ordner der Kita nach $SERVER:$KITA_ZIEL"

# Nur logo.png und kita.txt, lesbar für die App (Ordner 755, Dateien 644; die Rechte
# stehen schon im Paket, weil nicht jedes rsync --chmod umsetzt). Im Netz ist davon
# nur das Logo zu sehen, und nur über die App.
if [ -d "$KITA_QUELLE" ]; then
  KITA_PAKET="$(mktemp -d "${TMPDIR:-/tmp}/einspielen-kita.XXXXXX")"
  chmod 755 "$KITA_PAKET"
  for datei in logo.png kita.txt; do
    if [ -f "$KITA_QUELLE/$datei" ]; then
      install -m 644 "$KITA_QUELLE/$datei" "$KITA_PAKET/$datei"
    fi
  done
  sag "  $(find "$KITA_PAKET" -type f | wc -l | tr -d ' ') Dateien (logo.png, kita.txt)"
  KITA_OPT=(-rtp --delete)
  [ "$PROBE" = 1 ] && KITA_OPT=("${KITA_OPT[@]}" --dry-run -v)
  rsync "${KITA_OPT[@]}" -e "ssh ${SSH_OPT[*]}" "$KITA_PAKET/" "$SERVER:$KITA_ZIEL" ||
    abbruch "Der Ordner der Kita ließ sich nicht übertragen. Der Code ist unverändert; die Sicherung liegt auf dem Server unter /var/backups/apps/$APP/."
else
  sag "  Kein Ordner privat/kita/: übersprungen, auf dem Server bleibt er, wie er ist."
fi

# ---------------------------------------------------------------------------
schritt "Übertragen nach $SERVER:$ZIEL_ORDNER"

# Ohne -o und -g (anders als -a): Besitzer und Gruppe nimmt rsync nicht vom Mac mit;
# auf dem Server gehört der Code dem Benutzer, als der rsync dort läuft (root).
# In einem Zug: rsync legt neue und geänderte Dateien erst beiseite und benennt sie am Ende
# alle kurz nacheinander um (--delay-updates); alte Dateien gehen erst danach (--delete-after).
# So läuft die App nie lange mit halb altem, halb neuem Code.
# Was die App nicht braucht (Skripte, Tests, Doku mit Demo, Beispiel-Kita), kommt nicht mit;
# liegt es von früher noch auf dem Server, entfernt rsync es dort (--delete-excluded).
RSYNC_OPT=(-rlptz --delay-updates --delete-after --delete-excluded
  --exclude '/server/' --exclude '/tests/' --exclude '/docs/' --exclude '/kita-beispiel/'
  --exclude '/*.md' --exclude '/.gitignore')
[ "$PROBE" = 1 ] && RSYNC_OPT=("${RSYNC_OPT[@]}" --dry-run -v)

rsync "${RSYNC_OPT[@]}" -e "ssh ${SSH_OPT[*]}" "$PAKET/" "$SERVER:$ZIEL_ORDNER" ||
  abbruch "Die Übertragung ist fehlgeschlagen. Die Datenbank ist unberührt; die Sicherung liegt auf dem Server unter /var/backups/apps/$APP/."

if [ "$PROBE" = 1 ]; then
  schritt "Erledigt"
  sag "Das war der Probelauf. Ohne --probe wird es ausgeführt."
  exit 0
fi

# ---------------------------------------------------------------------------
schritt "PHP neu laden"

# shellcheck disable=SC2029
ssh "${SSH_OPT[@]}" "$SERVER" "systemctl reload 'php*-fpm.service'" </dev/null ||
  sag "  WARNUNG: PHP ließ sich nicht neu laden. Die neue Fassung kann ein paar Sekunden später greifen."

# ---------------------------------------------------------------------------
schritt "Prüfen: antwortet https://$DOMAIN/ ?"

# 403 zählt nicht als Erfolg: So antwortet Apache auch, wenn er den Code nicht lesen darf.
code="$(curl -sS -o /dev/null -m 20 -w '%{http_code}' "https://$DOMAIN/" || true)"
case "$code" in
  2?? | 3?? | 401)
    sag "  Antwort $code: Die Seite ist erreichbar."
    ;;
  000 | "")
    # Meist fehlt noch das HTTPS-Zertifikat (beim ersten Mal) oder die Adresse zeigt nicht auf den Server.
    abbruch "Die Seite antwortet nicht (keine Antwort über HTTPS). Fehlt noch das HTTPS-Zertifikat, gilt es nach dem Neuladen von Apache (auf dem Server: systemctl reload apache2, sonst nachts von selbst). Stand $STAND ist übertragen; die Datenbank-Sicherung liegt unter /var/backups/apps/$APP/."
    ;;
  *)
    abbruch "Die Seite antwortet nicht richtig (Antwort: ${code:-keine}). Stand $STAND ist übertragen; die Datenbank-Sicherung liegt unter /var/backups/apps/$APP/."
    ;;
esac

# Eine Datei, die Apache selbst ausliefert, muss mit 200 kommen: Dann sind die Rechte
# am Code richtig. Bringt die App keine robots.txt mit, entfällt diese Prüfung.
if [ -f "$PAKET/$WEBROOT/robots.txt" ]; then
  code="$(curl -sS -o /dev/null -m 20 -w '%{http_code}' "https://$DOMAIN/robots.txt" || true)"
  [ "$code" = 200 ] ||
    abbruch "https://$DOMAIN/robots.txt antwortet nicht mit 200 (Antwort: ${code:-keine}). Vermutlich darf der Webserver den Code nicht lesen (Rechte unter $ZIEL_ORDNER prüfen). Stand $STAND ist übertragen; die Datenbank-Sicherung liegt unter /var/backups/apps/$APP/."
  sag "  Antwort 200 für /robots.txt: Der Webserver kann den Code lesen."
fi

schritt "Erledigt"
sag "Stand $STAND läuft auf https://$DOMAIN/"
