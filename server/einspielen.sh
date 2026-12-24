#!/usr/bin/env bash
# Spielt den Stand eines Git-Zweigs direkt in die Live-Instanz auf dem Server ein.
# Wird AUF DEM MAC gestartet. Es gibt keine Zwischenstufe (kein Staging).
#
#   server/einspielen.sh --probe        zeigt, welche Dateien sich ändern würden; ändert nichts
#   server/einspielen.sh                sichert die Datenbank, überträgt den Zweig, prüft die Seite
#   server/einspielen.sh --zweig NAME   nimmt einen anderen Zweig als den aus der Ziel-Datei (Vorgabe main)
#   server/einspielen.sh --ziel DATEI   nimmt die Angaben aus einer anderen Datei als privat/ziel.env
#   ... --ohne-zertifikat               Testserver über reines HTTP: prüft http:// statt https://
#                                       (auch mit --agent). Nur für Testdaten.
#
# Über agent_server.py des Agenten-Starters statt ssh und rsync (Pfad in AGENT_SERVER, siehe README):
#   server/einspielen.sh --agent NAME --app APP --domain DOMAIN [--webroot ORDNER] [--probe] [--zweig NAME]
#   ... --nur-paket                     legt nur das Paket an und nennt die Schritte mit agent_server.py
#   ... --nur-pruefen                   prüft nur die Seite (nach den Schritten von Hand)
#   ... --betrieb                       für einen Server im Betrieb: der Agent kommt dort nur als Benutzer
#                                       betrieb an und startet kein Skript als root, sondern den Helfer
#                                       apps-paket-einspielen über sudo -n (siehe server/README.md)
# Dieser Weg liest keine Ziel-Datei.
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
ZIEL_ANGABE=""
ZWEIG_ANGABE=""
NUR_PAKET=0
NUR_PRUEFEN=0
BETRIEB=0
APP_ANGABE=""
DOMAIN_ANGABE=""
WEBROOT_ANGABE=""

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --agent)
      [ -n "${2:-}" ] || abbruch "$1 braucht einen Wert."
      AGENT_NAME="${2:-}"
      shift
      ;;
    --app)
      [ -n "${2:-}" ] || abbruch "$1 braucht einen Wert."
      APP_ANGABE="${2:-}"
      shift
      ;;
    --domain)
      [ -n "${2:-}" ] || abbruch "$1 braucht einen Wert."
      DOMAIN_ANGABE="${2:-}"
      shift
      ;;
    --webroot)
      [ -n "${2:-}" ] || abbruch "$1 braucht einen Wert."
      WEBROOT_ANGABE="${2:-}"
      shift
      ;;
    --nur-paket) NUR_PAKET=1 ;;
    --nur-pruefen) NUR_PRUEFEN=1 ;;
    --betrieb) BETRIEB=1 ;;
    --ohne-zertifikat) OHNE_ZERTIFIKAT=1 ;;
    --zweig)
      [ -n "${2:-}" ] || abbruch "$1 braucht einen Wert."
      ZWEIG_ANGABE="${2:-}"
      shift
      ;;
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

REPO="$(git -C "${REPO_ORDNER:-$HIER}" rev-parse --show-toplevel)"
if [ -n "$AGENT_NAME" ]; then
  # Über agent_server.py: keine Ziel-Datei (eine Env-Datei), die Angaben kommen als Optionen.
  [ -z "$ZIEL_DATEI" ] || abbruch "--agent liest keine Ziel-Datei; APP und DOMAIN kommen mit --app und --domain."
  APP="$APP_ANGABE"
  DOMAIN="$DOMAIN_ANGABE"
  [ -n "$WEBROOT_ANGABE" ] && WEBROOT="$WEBROOT_ANGABE"
  [ -n "$ZWEIG_ANGABE" ] && ZWEIG="$ZWEIG_ANGABE"
  [ "$NUR_PAKET$NUR_PRUEFEN" != 11 ] || abbruch "--nur-paket und --nur-pruefen gehen nicht zusammen."
  pruefe_angaben
  # Für --nur-paket und --nur-pruefen ruft das Skript agent_server.py nicht selbst auf.
  if [ "$NUR_PAKET$NUR_PRUEFEN" = 00 ]; then pruefe_agent; else pruefe_agent_name; fi
else
  [ -z "$APP_ANGABE$DOMAIN_ANGABE$WEBROOT_ANGABE" ] || abbruch "--app, --domain und --webroot gibt es nur mit --agent; sonst stehen sie in der Ziel-Datei."
  [ "$NUR_PAKET$NUR_PRUEFEN" = 00 ] || abbruch "--nur-paket und --nur-pruefen gibt es nur mit --agent."
  [ "$BETRIEB" = 0 ] || abbruch "--betrieb gibt es nur mit --agent."
  # Hinweise unten nennen die eigene Ziel-Datei mit, sonst träfe der Befehl die erste App.
  [ -z "$ZIEL_DATEI" ] || ZIEL_ANGABE=" --ziel $(printf '%q' "$ZIEL_DATEI")"
  [ -n "$ZIEL_DATEI" ] || ZIEL_DATEI="$REPO/privat/ziel.env"
  lies_ziel "$ZIEL_DATEI"
  [ -n "$ZWEIG_ANGABE" ] && ZWEIG="$ZWEIG_ANGABE"
  pruefe_ziel
fi

# Der Code-Ordner der App auf dem Server. Nur dieser Ordner und der Ordner der Kita werden je beschrieben.
ZIEL_ORDNER="/srv/apps/$APP/app/"
# Der Ordner der Kita (Logo, Name) neben dem Code, außerhalb des Web-Ordners.
KITA_QUELLE="$REPO/privat/kita"
KITA_ZIEL="/srv/apps/$APP/kita/"

git -C "$REPO" rev-parse --verify --quiet "$ZWEIG^{commit}" >/dev/null ||
  abbruch "Den Zweig \"$ZWEIG\" gibt es nicht."
STAND="$(git -C "$REPO" rev-parse --short "$ZWEIG^{commit}")"

[ "$PROBE" = 1 ] && sag "PROBELAUF: Am Server wird nichts geändert."
# Die Adresse der Prüfung am Ende: https://, auf einem Testserver ohne Zertifikat http://.
ADRESSE="https://$DOMAIN"
zert_angabe=""
if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
  ADRESSE="http://$DOMAIN"
  zert_angabe=" --ohne-zertifikat"
  warne_ohne_zertifikat
fi

# Was die App nicht braucht (Skripte, Tests, Doku mit Demo, Beispiel-Kita), kommt nicht auf den
# Server; liegt es von früher noch dort, wird es entfernt. Gilt für beide Wege zum Server.
AUSSCHLUESSE=('/server/' '/tests/' '/docs/' '/kita-beispiel/' '/bin/beispieldaten.php' '/env.beispiel' '/*.md' '/.gitignore')

# ---------------------------------------------------------------------------
schritt "Stand $STAND aus dem Zweig \"$ZWEIG\" bereitlegen"

PAKET="$(mktemp -d "${TMPDIR:-/tmp}/einspielen.XXXXXX")"
KITA_PAKET=""
# Nur über agent_server.py: der Ordner mit dem Inhalt des Pakets und die Paket-Datei im Projekt.
INHALT=""
PAKET_DATEI=""
# 1, solange das Paket am Server liegen kann (ab dem Hochladen bis zum Ende des Skripts dort).
AM_SERVER=0
aufraeumen() {
  [ "$AM_SERVER" = 0 ] || agent_server -- rm -f -- "$SERVER_PAKET" </dev/null >/dev/null 2>&1 || true
  rm -rf "$PAKET" ${KITA_PAKET:+"$KITA_PAKET"} ${INHALT:+"$INHALT"}
  if [ -n "$PAKET_DATEI" ]; then
    rm -f "$PAKET_DATEI"
    rmdir "$(dirname "$PAKET_DATEI")" 2>/dev/null || true
  fi
}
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

# kita_bereitlegen ORDNER: nur logo.png und kita.txt aus privat/kita/, lesbar für die App
# (Ordner 755, Dateien 644; die Rechte stehen schon im Paket, weil nicht jedes rsync --chmod
# umsetzt). Im Netz ist davon nur das Logo zu sehen, und nur über die App.
kita_bereitlegen() {
  local ziel="$1" datei
  chmod 755 "$ziel"
  for datei in logo.png kita.txt; do
    if [ -f "$KITA_QUELLE/$datei" ]; then
      install -m 644 "$KITA_QUELLE/$datei" "$ziel/$datei"
    fi
  done
  sag "  $(find "$ziel" -type f | wc -l | tr -d ' ') Dateien (logo.png, kita.txt)"
}

# ---------------------------------------------------------------------------
# Weg 1: ssh und rsync vom Mac (Vorgabe). Der Rumpf ist der Übersicht halber nicht eingerückt.
ueber_ssh() {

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

if [ -d "$KITA_QUELLE" ]; then
  KITA_PAKET="$(mktemp -d "${TMPDIR:-/tmp}/einspielen-kita.XXXXXX")"
  kita_bereitlegen "$KITA_PAKET"
  KITA_OPT=(-rtp --delete)
  # --checksum: verglichen wird der Inhalt, denn jede Datei im Paket trägt eine neue Zeit.
  [ "$PROBE" = 1 ] && KITA_OPT=("${KITA_OPT[@]}" --dry-run -v --checksum)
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
# Die AUSSCHLUESSE kommen nicht mit; liegen sie von früher noch auf dem Server, entfernt rsync
# sie dort (--delete-excluded).
RSYNC_OPT=(-rlptz --delay-updates --delete-after --delete-excluded)
for muster in "${AUSSCHLUESSE[@]}"; do RSYNC_OPT=("${RSYNC_OPT[@]}" --exclude "$muster"); done
[ "$PROBE" = 1 ] && RSYNC_OPT=("${RSYNC_OPT[@]}" --dry-run -v --checksum)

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
}

# ---------------------------------------------------------------------------
# Weg 2: über agent_server.py des Starters. Ein Paket (tar) mit app/ und kita/ entsteht im
# Projekt unter .einspielen/ (Git erfasst den Ordner nicht; put nimmt nur Dateien des
# Projekts), kommt mit put ins Home des Benutzers am Server, und server/remote/paket-einspielen.sh
# macht dort dieselben Schritte wie Weg 1: sichern, Kita, Code in einem Zug, PHP neu laden.
# Das Paket wird auf beiden Seiten gelöscht, auch nach einem Fehler.
ueber_agent() {

SERVER_PAKET="einspielen-$APP.tar.gz"
SKRIPT="$HIER/remote/paket-einspielen.sh"
# Im Betrieb (--betrieb) kein Skript auf stdin als root, sondern der feste Helfer über sudo -n.
# Das Paket liegt wie sonst im Home des Benutzers (put ohne Pfad), und das ist ~betrieb/.
HELFER="/usr/local/sbin/apps-paket-einspielen"

if [ "$NUR_PRUEFEN" != 1 ]; then
schritt "Paket bauen"

INHALT="$(mktemp -d "${TMPDIR:-/tmp}/einspielen-paket.XXXXXX")"
mv "$PAKET" "$INHALT/app"
PAKET="$INHALT/app"
for muster in "${AUSSCHLUESSE[@]}"; do
  muster="${muster#/}"
  muster="${muster%/}"
  # shellcheck disable=SC2086  # das Muster (*.md) soll im Ordner des Pakets aufgehen
  (cd "$PAKET" && rm -rf -- $muster)
done
kita_angabe=""
if [ -d "$KITA_QUELLE" ]; then
  mkdir "$INHALT/kita"
  kita_bereitlegen "$INHALT/kita"
  kita_angabe="--kita"
else
  sag "  Kein Ordner privat/kita/: kommt nicht mit, auf dem Server bleibt er, wie er ist."
fi
chmod 755 "$INHALT"
install -d -m 700 "$REPO/.einspielen"
PAKET_DATEI="$REPO/.einspielen/$SERVER_PAKET"
# COPYFILE_DISABLE: tar auf dem Mac legt sonst ._-Dateien mit Zusatzdaten ins Paket.
# --no-xattrs: und die erweiterten Attribute (etwa com.apple.provenance) als Köpfe LIBARCHIVE.xattr.*;
# tar am Server überspringt sie mit einer Warnung je Datei, die echte Meldungen verdeckt.
COPYFILE_DISABLE=1 tar --no-xattrs -czf "$PAKET_DATEI" -C "$INHALT" .
chmod 600 "$PAKET_DATEI"
SUMME="$(pruefsumme "$PAKET_DATEI")"
sag "  $PAKET_DATEI ($(wc -c <"$PAKET_DATEI" | tr -d ' ') Bytes, SHA-256 $SUMME)"
fi

if [ "$NUR_PAKET" = 1 ]; then
  # Das Paket bleibt für die Schritte von Hand liegen.
  PAKET_DATEI_BLEIBT="$PAKET_DATEI"
  PAKET_DATEI=""
  probe_angabe=""
  [ "$PROBE" = 1 ] && probe_angabe=" --probe"
  schritt "Die Schritte mit agent_server.py (im Projektordner $REPO)"
  # Der Probelauf braucht am Server kein Paket: hochgeladen bliebe es dort liegen.
  [ "$PROBE" = 1 ] || sag "  agent_server.py $AGENT_NAME put ${PAKET_DATEI_BLEIBT#"$REPO"/} $SERVER_PAKET"
  if [ "$BETRIEB" = 1 ]; then
    sag "  agent_server.py $AGENT_NAME -- sudo -n $HELFER --app $APP --paket $SERVER_PAKET --pruefsumme $SUMME${kita_angabe:+ $kita_angabe}$probe_angabe"
  else
    sag "  agent_server.py $AGENT_NAME -- bash -s -- --app $APP --paket $SERVER_PAKET --pruefsumme $SUMME${kita_angabe:+ $kita_angabe}$probe_angabe < server/remote/$(basename "$SKRIPT")"
  fi
  [ "$PROBE" = 1 ] || sag "  nur wenn dieser Schritt scheitert: agent_server.py $AGENT_NAME -- rm -f -- $SERVER_PAKET"
  sag "  server/einspielen.sh --agent $AGENT_NAME --app $APP --domain $DOMAIN --webroot $WEBROOT --zweig $ZWEIG --nur-pruefen$zert_angabe"
  sag "  rm -f ${PAKET_DATEI_BLEIBT#"$REPO"/}"
  exit 0
fi

if [ "$NUR_PRUEFEN" = 1 ]; then
  return 0
fi

if [ "$PROBE" = 1 ]; then
  # Kein Hochladen: Am Server bleibt alles, wie es ist. Das Skript dort prüft nur, ob die App
  # da ist und was es täte.
  schritt "Probelauf auf dem Server ($AGENT_NAME)"
  sag "  würde hochladen: agent_server.py $AGENT_NAME put .einspielen/$SERVER_PAKET $SERVER_PAKET"
  # shellcheck disable=SC2086  # eine leere Angabe soll wegfallen
  if [ "$BETRIEB" = 1 ]; then
    agent_server -- sudo -n "$HELFER" --probe --app "$APP" --paket "$SERVER_PAKET" $kita_angabe </dev/null
  else
    agent_server -- bash -s -- --probe --app "$APP" --paket "$SERVER_PAKET" $kita_angabe <"$SKRIPT"
  fi ||
    abbruch "Der Probelauf auf dem Server ist fehlgeschlagen (Meldung oben). Am Server wurde nichts geändert."
  schritt "Erledigt"
  sag "Das war der Probelauf. Ohne --probe wird es ausgeführt."
  exit 0
fi

# ---------------------------------------------------------------------------
schritt "Paket hochladen ($AGENT_NAME)"

# Ab hier räumt aufraeumen() auch am Server auf: nach jedem Fehler und wenn das Skript beendet wird. Ein halbes
# Paket bleibt so nicht liegen, auch nicht, wenn der Helfer vor paket-einspielen.sh abbricht.
AM_SERVER=1
if ! agent_server put "$PAKET_DATEI" "$SERVER_PAKET" </dev/null; then
  abbruch "Das Hochladen ist fehlgeschlagen. Am Server wurde nichts geändert (keine Sicherung, kein Code)."
fi

# ---------------------------------------------------------------------------
schritt "Auf dem Server: sichern, einspielen, PHP neu laden"

rc=0
# shellcheck disable=SC2086  # eine leere Angabe soll wegfallen
if [ "$BETRIEB" = 1 ]; then
  agent_server -- sudo -n "$HELFER" --app "$APP" --paket "$SERVER_PAKET" --pruefsumme "$SUMME" $kita_angabe </dev/null || rc=$?
else
  agent_server -- bash -s -- --app "$APP" --paket "$SERVER_PAKET" --pruefsumme "$SUMME" $kita_angabe <"$SKRIPT" || rc=$?
fi
[ "$rc" != 0 ] || AM_SERVER=0
case "$rc" in
  0) ;;
  3) abbruch "Die Sicherung ist fehlgeschlagen. Es wurde nichts übertragen." ;;
  *) abbruch "Das Einspielen auf dem Server ist fehlgeschlagen (Meldung oben, Code $rc). Die Datenbank ist unberührt; steht oben „gesichert“, liegt die Sicherung auf dem Server unter /var/backups/apps/$APP/." ;;
esac
}

if [ -n "$AGENT_NAME" ]; then
  ueber_agent
else
  ueber_ssh
fi

# ---------------------------------------------------------------------------
schritt "Prüfen: antwortet $ADRESSE/ ?"

# Mit --nur-pruefen weiß das Skript nicht, was am Server läuft: Dann nennt es keinen Stand.
UEBERTRAGEN="Stand $STAND ist übertragen; steht oben „gesichert“, liegt die Datenbank-Sicherung unter /var/backups/apps/$APP/."
[ "$NUR_PRUEFEN" = 0 ] || UEBERTRAGEN="Welcher Stand am Server läuft, ist damit nicht geprüft."

# 403 zählt nicht als Erfolg: So antwortet Apache auch, wenn er den Code nicht lesen darf.
code="$(curl -sS -o /dev/null -m 20 -w '%{http_code}' "$ADRESSE/" || true)"
case "$code" in
  2?? | 3?? | 401)
    sag "  Antwort $code: Die Seite ist erreichbar."
    ;;
  000 | "")
    if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
      # Ohne Zertifikat: Die Adresse zeigt nicht auf den Server, oder dort gibt es die Seite der App nicht.
      abbruch "Die Seite antwortet nicht (keine Antwort über HTTP). Zeigt die Adresse auf den Server, und ist die App dort angelegt (server/einrichten.sh --ohne-zertifikat$ZIEL_ANGABE)? $UEBERTRAGEN"
    fi
    # Meist fehlt noch das HTTPS-Zertifikat (beim ersten Mal) oder die Adresse zeigt nicht auf den Server.
    abbruch "Die Seite antwortet nicht (keine Antwort über HTTPS). Fehlt noch das HTTPS-Zertifikat, gilt es nach dem Neuladen von Apache (auf dem Server: systemctl reload apache2, sonst nachts von selbst). $UEBERTRAGEN"
    ;;
  *)
    abbruch "Die Seite antwortet nicht richtig (Antwort: ${code:-keine}). $UEBERTRAGEN"
    ;;
esac

# Eine Datei, die Apache selbst ausliefert, muss mit 200 kommen: Dann sind die Rechte
# am Code richtig. Bringt die App keine robots.txt mit, entfällt diese Prüfung.
if [ -f "$PAKET/$WEBROOT/robots.txt" ]; then
  code="$(curl -sS -o /dev/null -m 20 -w '%{http_code}' "$ADRESSE/robots.txt" || true)"
  if [ "$code" != 200 ] && [ "$OHNE_ZERTIFIKAT" = 1 ] && [ "${code#30}" != "$code" ]; then
    abbruch "$ADRESSE/robots.txt leitet um (Antwort: $code). Vermutlich hat die App am Server noch die Seite mit HTTPS; server/einrichten.sh --nur-app --ohne-zertifikat$ZIEL_ANGABE schreibt sie nur für HTTP. $UEBERTRAGEN"
  fi
  [ "$code" = 200 ] ||
    abbruch "$ADRESSE/robots.txt antwortet nicht mit 200 (Antwort: ${code:-keine}). Vermutlich darf der Webserver den Code nicht lesen (Rechte unter $ZIEL_ORDNER prüfen). $UEBERTRAGEN"
  sag "  Antwort 200 für /robots.txt: Der Webserver kann den Code lesen."
fi

schritt "Erledigt"
if [ "$NUR_PRUEFEN" = 1 ]; then
  sag "$ADRESSE/ antwortet. $UEBERTRAGEN Er steht in der App unter /technik."
else
  sag "Stand $STAND läuft auf $ADRESSE/"
fi
[ "$OHNE_ZERTIFIKAT" = 1 ] && warne_ohne_zertifikat
exit 0
