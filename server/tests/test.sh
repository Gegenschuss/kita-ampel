#!/usr/bin/env bash
# Tests der Skripte in server/. Läuft auf dem Mac, ohne Server und ohne Netz:
# ssh, rsync, curl und die Befehle des Servers sind durch Attrappen ersetzt,
# die nur mitschreiben, womit sie aufgerufen wurden.
#
#   server/tests/test.sh
set -u
# Kein Befehl im Test soll auf eine Eingabe warten.
exec </dev/null

HIER="$(cd "$(dirname "$0")" && pwd)"
SERVER_ORDNER="$(cd "$HIER/.." && pwd)"
ARBEIT="$(mktemp -d "${TMPDIR:-/tmp}/server-tests.XXXXXX")"
trap 'rm -rf "$ARBEIT"' EXIT

gut=0
schlecht=0

ok() {
  gut=$((gut + 1))
  printf '  ok    %s\n' "$1"
}
fehl() {
  schlecht=$((schlecht + 1))
  printf '  FEHLER %s\n' "$1"
  [ -n "${2:-}" ] && printf '         %s\n' "$2"
}
# pruefe "Name" Bedingung...
pruefe() {
  local name="$1"
  shift
  if "$@"; then ok "$name"; else fehl "$name"; fi
}
enthaelt() { grep -Eq -- "$2" "$1"; }
enthaelt_nicht() { ! grep -Eq -- "$2" "$1"; }
# abgelehnt_und $? BEFEHL... / erfolg_und $? BEFEHL...: der Status des Aufrufs davor UND der Befehl.
abgelehnt_und() { local rc="$1"; shift; [ "$rc" -ne 0 ] && "$@"; }
erfolg_und() { local rc="$1"; shift; [ "$rc" -eq 0 ] && "$@"; }

# --- Attrappen -------------------------------------------------------------
ATTRAPPEN="$ARBEIT/attrappen"
PROTOKOLL="$ARBEIT/protokoll"
mkdir -p "$ATTRAPPEN"
: >"$PROTOKOLL"

attrappe() {
  # attrappe NAME [Ausgabe]
  cat >"$ATTRAPPEN/$1" <<EOF
#!/usr/bin/env bash
printf '%s %s\n' "$1" "\$*" >>"$PROTOKOLL"
if [ ! -t 0 ]; then cat >/dev/null 2>&1 || true; fi
${2:-}
exit \${ATTRAPPE_EXIT_$1:-0}
EOF
  chmod +x "$ATTRAPPEN/$1"
}

attrappe ssh
# rsync schreibt zusätzlich auf, was im Paket des Ordners der Kita liegt (Rechte und Namen).
attrappe rsync "for a in \"\$@\"; do case \"\$a\" in */einspielen-kita.*/) ls -ld \"\$a\" | awk '{print \$1, \"ordner\"}' >>'$ARBEIT/kita-liste'; ls -l \"\$a\" | awk 'NR>1 {print \$1, \$NF}' >>'$ARBEIT/kita-liste' ;; esac; done"
# curl antwortet mit ATTRAPPE_CODE, für /robots.txt mit ATTRAPPE_CODE_ROBOTS (Vorgabe: wie ATTRAPPE_CODE).
attrappe curl "case \"\$*\" in *robots.txt*) printf '%s' \"\${ATTRAPPE_CODE_ROBOTS:-\${ATTRAPPE_CODE:-200}}\" ;; *) printf '%s' \"\${ATTRAPPE_CODE:-200}\" ;; esac"
for befehl in systemctl ufw useradd timedatectl sshd a2enmod a2dismod a2enconf a2disconf a2ensite a2dissite apache2ctl; do attrappe "$befehl"; done
# apt-get heißt als Umgebungsvariable anders, deshalb eigene Attrappe:
cat >"$ATTRAPPEN/apt-get" <<EOF
#!/usr/bin/env bash
printf 'apt-get %s\n' "\$*" >>"$PROTOKOLL"
EOF
# apt-cache policy wie auf Ubuntu: die Kandidaten-Version aus main (neuere Fassung in -updates und -security),
# eine ältere Version aus universe, die nicht zählt. ATTRAPPE_OHNE_PAKET=NAME: das Paket fehlt;
# ATTRAPPE_UNIVERSE="NAME ...": der Kandidat dieser Pakete kommt aus universe, ATTRAPPE_MULTIVERSE="NAME ...":
# aus multiverse; ATTRAPPE_INSTALLIERT=1: mit ***.
# ATTRAPPE_FREMD="NAME ...": der Kandidat dieser Pakete kommt aus einer fremden Quelle, die ihren Bereich
# ebenfalls „main“ nennt (Ursprung o=Fremd); ATTRAPPE_FREMD_URSPRUNG=Ubuntu: sie gibt sich als Ubuntu aus.
# Ohne Paket (apt-cache policy) die Liste der Paketquellen mit ihrem Ursprung (o=) wie auf Ubuntu.
# ATTRAPPE_VIEL=1: danach noch viele ältere Versionen (mehr als ein Pipe-Puffer), wie auf dem echten Server:
# Wer die Ausgabe nicht ganz liest, lässt apt-cache an SIGPIPE enden.
cat >"$ATTRAPPEN/apt-cache" <<'EOF'
#!/usr/bin/env bash
if [ $# -eq 1 ]; then
  printf 'Package files:\n 100 /var/lib/dpkg/status\n     release a=now\n'
  for quelle in "http://archive.ubuntu.com/ubuntu resolute" "http://archive.ubuntu.com/ubuntu resolute-updates" \
    "http://security.ubuntu.com/ubuntu resolute-security"; do
    for teil in main universe multiverse; do
      suite="${quelle#* }"
      printf ' 500 %s/%s amd64 Packages\n     release v=26.04,o=Ubuntu,a=%s,n=resolute,l=Ubuntu,c=%s,b=amd64\n     origin %s\n' \
        "$quelle" "$teil" "$suite" "$teil" "$(printf '%s' "$quelle" | sed 's#^http://##; s#/.*##')"
    done
  done
  printf ' 500 http://pakete.example.org/ubuntu resolute/main amd64 Packages\n     release o=%s,a=resolute,n=resolute,l=Fremd,c=main,b=amd64\n     origin pakete.example.org\n' \
    "${ATTRAPPE_FREMD_URSPRUNG-Fremd}"
  printf 'Pinned packages:\n'
  exit 0
fi
if [ "$2" = "${ATTRAPPE_OHNE_PAKET:-}" ]; then
  printf '%s:\n  Installed: (none)\n  Candidate: (none)\n  Version table:\n' "$2"
  exit 0
fi
bereich=main
[[ " ${ATTRAPPE_UNIVERSE:-} " == *" $2 "* ]] && bereich=universe
[[ " ${ATTRAPPE_MULTIVERSE:-} " == *" $2 "* ]] && bereich=multiverse
stern="    "
[ "${ATTRAPPE_INSTALLIERT:-0}" = 1 ] && stern=" ***"
printf '%s:\n  Installed: (none)\n  Candidate: 1.2.3-1ubuntu1.2\n  Version table:\n' "$2"
printf '%s 1.2.3-1ubuntu1.2 500\n' "$stern"
if [[ " ${ATTRAPPE_FREMD:-} " == *" $2 "* ]]; then
  printf '        500 http://pakete.example.org/ubuntu resolute/main amd64 Packages\n'
  exit 0
fi
printf '        500 http://archive.ubuntu.com/ubuntu resolute-updates/%s amd64 Packages\n' "$bereich"
printf '        500 http://security.ubuntu.com/ubuntu resolute-security/%s amd64 Packages\n' "$bereich"
[ "${ATTRAPPE_INSTALLIERT:-0}" = 1 ] && printf '        100 /var/lib/dpkg/status\n'
printf '     1.2.3-1 500\n'
printf '        500 http://archive.ubuntu.com/ubuntu resolute/universe amd64 Packages\n'
if [ "${ATTRAPPE_VIEL:-0}" = 1 ]; then
  # shellcheck disable=SC2046  # je Zahl eine Version
  printf '     0.%s-1 100\n        100 http://archive.ubuntu.com/ubuntu resolute/universe amd64 Packages\n' $(seq 1 3000)
fi
EOF
chmod +x "$ATTRAPPEN/apt-get" "$ATTRAPPEN/apt-cache"

# Das echte rsync, für den Test der Rechte beim Übertragen (vor den Attrappen gesucht).
ECHTES_RSYNC="$(command -v rsync || true)"

PATH="$ATTRAPPEN:$PATH"
export PATH

leeren() { : >"$PROTOKOLL"; }

# --- Ein kleines Repository als Vorlage ------------------------------------
REPO="$ARBEIT/repo"
mkdir -p "$REPO/public" "$REPO/server" "$REPO/privat"
(
  cd "$REPO" || exit 1
  git init -q -b main .
  git config user.name Test
  git config user.email test@example.org
  echo '<?php echo "hallo";' >public/index.php
  printf 'User-agent: *\nDisallow: /\n' >public/robots.txt
  mkdir -p bin
  printf '#!/bin/sh\n' >bin/lauf.sh
  chmod 755 bin/lauf.sh
  echo 'intern' >LIESMICH.md
  echo 'skript' >server/irgendwas.sh
  # Gehört nicht auf den Server:
  mkdir -p tests docs kita-beispiel
  echo '<?php' >tests/test_x.php
  echo '<html>' >docs/index.html
  echo 'NAME=Beispiel' >kita-beispiel/kita.txt
  printf 'privat/\n' >.gitignore
  git add -A
  git commit -q -m "Vorlage"
  # Der Ordner der Kita, nicht im Repository (privat/ ist ausgenommen).
  mkdir -p privat/kita
  printf 'PNG' >privat/kita/logo.png
  printf 'NAME=Kita Beispiel\n' >privat/kita/kita.txt
  printf 'Igelbau\n' >privat/kita/woerter.txt
  chmod 600 privat/kita/logo.png privat/kita/kita.txt
  # Ein erweitertes Attribut wie com.apple.provenance auf dem Mac: Es darf nicht ins Paket.
  if command -v xattr >/dev/null 2>&1; then xattr -w com.example.probe 1 privat/kita/kita.txt; fi
  git branch leer
  git checkout -q leer
  git rm -q -r public
  git commit -q -m "ohne public"
  git checkout -q main
  git checkout -q -b ohne-robots
  git rm -q public/robots.txt
  git commit -q -m "ohne robots.txt"
  git checkout -q main
)
touch "$ARBEIT/schluessel"
# Die Kontakt-Adresse für Let's Encrypt (MAIL ist Pflicht).
TEST_MAIL=technik@example.org
ZIEL="$ARBEIT/ziel.env"
cat >"$ZIEL" <<EOF
# Test
SERVER=root@203.0.113.10
SCHLUESSEL=$ARBEIT/schluessel
APP=beispiel-app
DOMAIN=app.example.org
MAIL=$TEST_MAIL
EOF

einspielen() { REPO_ORDNER="$REPO" bash "$SERVER_ORDNER/einspielen.sh" --ziel "$ZIEL" "$@" </dev/null; }
einrichten() { bash "$SERVER_ORDNER/einrichten.sh" --ziel "$ZIEL" "$@" </dev/null; }
zeile_von() { grep -n -- "$1" "$PROTOKOLL" | head -1 | cut -d: -f1; }

# ---------------------------------------------------------------------------
echo "Einspielen"

leeren
aus="$ARBEIT/aus1"
einspielen >"$aus" 2>&1
pruefe "läuft ohne Fehler durch" [ $? -eq 0 ]
sicherung="$(zeile_von 'ssh .*apps-sicherung beispiel-app')"
uebertragung="$(zeile_von '^rsync .*/app/$')"
kita_zeile="$(zeile_von '^rsync .*/kita/$')"
pruefe "sichert die Datenbank" [ -n "$sicherung" ]
pruefe "überträgt die App" [ -n "$uebertragung" ]
pruefe "sichert VOR dem Übertragen" [ "${sicherung:-99}" -lt "${uebertragung:-0}" ]
pruefe "Ziel ist nur der Code-Ordner der App" enthaelt "$PROTOKOLL" 'root@203.0.113.10:/srv/apps/beispiel-app/app/$'
pruefe "die Datenbank ist nie Ziel" enthaelt_nicht "$PROTOKOLL" '^rsync .*/data'
pruefe "die Env-Datei ist nie Ziel" enthaelt_nicht "$PROTOKOLL" '^rsync .*/config'
pruefe "lädt PHP neu" enthaelt "$PROTOKOLL" 'ssh .*systemctl reload'
pruefe "Ordner der Kita: Ziel liegt neben dem Code, nicht im Web-Ordner" enthaelt "$PROTOKOLL" '^rsync .* root@203\.0\.113\.10:/srv/apps/beispiel-app/kita/$'
pruefe "Ordner der Kita: nach der Sicherung, vor dem Code" [ "${sicherung:-99}" -lt "${kita_zeile:-0}" -a "${kita_zeile:-99}" -lt "${uebertragung:-0}" ]
pruefe "Ordner der Kita: nur logo.png und kita.txt" [ "$(awk '$2 != "ordner" {print $2}' "$ARBEIT/kita-liste" | sort | tr '\n' ' ')" = "kita.txt logo.png " ]
pruefe "Ordner der Kita: lesbar für die App (Ordner 755, Dateien 644)" \
  [ "$(awk '{print $1}' "$ARBEIT/kita-liste" | sed 's/[@+.]$//' | sort -u | tr '\n' ' ')" = "-rw-r--r-- drwxr-xr-x " ]
pruefe "Ordner der Kita: mit Rechten übertragen, alte Dateien dort fliegen raus" enthaelt "$PROTOKOLL" '^rsync -rtp --delete -e '
pruefe "prüft die Seite" enthaelt "$PROTOKOLL" 'curl .*https://app.example.org/'
pruefe "nimmt den angegebenen Schlüssel" enthaelt "$PROTOKOLL" "ssh .*-i $ARBEIT/schluessel"

leeren
ATTRAPPE_EXIT_ssh=1 einspielen >"$aus" 2>&1
pruefe "bricht ab, wenn die Sicherung scheitert" [ $? -ne 0 ]
pruefe "überträgt dann nichts" enthaelt_nicht "$PROTOKOLL" '^rsync '

leeren
einspielen --probe >"$aus" 2>&1
pruefe "Probelauf läuft durch" [ $? -eq 0 ]
pruefe "Probelauf überträgt nur zum Schein" enthaelt "$PROTOKOLL" '^rsync .*--dry-run'
pruefe "Probelauf: auch der Ordner der Kita nur zum Schein" enthaelt_nicht "$PROTOKOLL" '^rsync -rtp --delete -e .*/kita/$'
pruefe "Probelauf: zeigt den Ordner der Kita" enthaelt "$PROTOKOLL" '^rsync -rtp --delete --dry-run -v .*/kita/$'

pruefe "Probelauf sichert nicht und lädt nichts neu" enthaelt_nicht "$PROTOKOLL" '^ssh '
pruefe "Probelauf ruft die Seite nicht auf" enthaelt_nicht "$PROTOKOLL" '^curl '

# Ohne privat/kita/ bleibt der Ordner auf dem Server, wie er ist; das Paket wird weggeräumt.
leeren
mv "$REPO/privat/kita" "$REPO/privat/kita-weg"
mkdir -p "$ARBEIT/tmp-ohne"
TMPDIR="$ARBEIT/tmp-ohne" einspielen >"$aus" 2>&1
pruefe "ohne Ordner der Kita: läuft durch" [ $? -eq 0 ]
pruefe "ohne Ordner der Kita: überträgt ihn nicht" enthaelt_nicht "$PROTOKOLL" '^rsync .*/kita/$'
pruefe "ohne Ordner der Kita: sagt es" enthaelt "$aus" 'Kein Ordner privat/kita/: übersprungen'
pruefe "ohne Ordner der Kita: überträgt den Code" enthaelt "$PROTOKOLL" '^rsync .*/app/$'
mv "$REPO/privat/kita-weg" "$REPO/privat/kita"
leeren
mkdir -p "$ARBEIT/tmp-mit"
TMPDIR="$ARBEIT/tmp-mit" einspielen >"$aus" 2>&1
pruefe "mit Ordner der Kita: kein Paket bleibt liegen" [ -z "$(ls -A "$ARBEIT/tmp-mit")" ]

leeren
einspielen --zweig leer >"$aus" 2>&1
pruefe "weigert sich ohne Ordner public/" [ $? -ne 0 ]
pruefe "und überträgt dann nichts" [ ! -s "$PROTOKOLL" ]

leeren
einspielen --zweig gibt-es-nicht >"$aus" 2>&1
pruefe "weigert sich bei unbekanntem Zweig" [ $? -ne 0 ]

leeren
ATTRAPPE_CODE=502 einspielen >"$aus" 2>&1
pruefe "meldet einen Fehler, wenn die Seite danach nicht antwortet" [ $? -ne 0 ]

leeren
ATTRAPPE_CODE=000 einspielen >"$aus" 2>&1
pruefe "ohne Antwort über HTTPS: Fehler" [ $? -ne 0 ]
pruefe "  und nennt das Neuladen von Apache (erstes Zertifikat)" enthaelt "$aus" 'systemctl reload apache2'

leeren
ATTRAPPE_CODE=403 einspielen >"$aus" 2>&1
pruefe "403 ist kein Erfolg (so antwortet Apache, wenn er den Code nicht lesen darf)" [ $? -ne 0 ]

leeren
ATTRAPPE_CODE_ROBOTS=403 einspielen >"$aus" 2>&1
pruefe "meldet einen Fehler, wenn /robots.txt nicht mit 200 kommt" [ $? -ne 0 ]
pruefe "  und nennt die Rechte als Grund" enthaelt "$aus" 'Rechte unter /srv/apps/beispiel-app/app/'
pruefe "prüft /robots.txt" enthaelt "$PROTOKOLL" 'curl .*https://app\.example\.org/robots\.txt'

leeren
ATTRAPPE_CODE_ROBOTS=404 einspielen --zweig ohne-robots >"$aus" 2>&1
pruefe "ohne robots.txt im Zweig: läuft durch" [ $? -eq 0 ]
pruefe "ohne robots.txt im Zweig: ruft /robots.txt nicht auf" enthaelt_nicht "$PROTOKOLL" 'robots\.txt'

pruefe "Übertragung ohne Besitzer und Gruppe (kein -a, -o, -g)" enthaelt_nicht "$SERVER_ORDNER/einspielen.sh" '^RSYNC_OPT=\(-[a-zA-Z]*[aog]'

# Mit dem echten rsync in einen Ordner auf dem Mac, mit strenger umask wie im schlimmsten
# Fall: der Ordner der App und alles darin muss für Apache und den Benutzer der App lesbar sein.
if [ -n "$ECHTES_RSYNC" ]; then
  ECHT="$ARBEIT/echt"
  mkdir -p "$ECHT/attrappen" "$ECHT/server/beispiel-app"
  # rsync: das Ziel root@...:/srv/apps/... wird ein Ordner unter $ECHT/server; -e ssh fällt weg.
  cat >"$ECHT/attrappen/rsync" <<ENDE
#!/usr/bin/env bash
printf 'rsync %s\n' "\$*" >>"$PROTOKOLL"
neu=()
while [ \$# -gt 0 ]; do
  case "\$1" in
    -e) shift ;;
    *@*:/srv/apps/*) neu+=("$ECHT/server/\${1#*:/srv/apps/}") ;;
    *) neu+=("\$1") ;;
  esac
  shift
done
exec "$ECHTES_RSYNC" "\${neu[@]}"
ENDE
  chmod +x "$ECHT/attrappen/rsync"
  leeren
  (umask 077 && PATH="$ECHT/attrappen:$PATH" einspielen) >"$aus" 2>&1
  if [ $? -eq 0 ]; then ok "echtes rsync: läuft durch"; else fehl "echtes rsync: läuft durch" "$(tail -3 "$aus" | tr '\n' ' ')"; fi
  app_ordner="$ECHT/server/beispiel-app/app"
  rechte() { ls -ld "$1" 2>/dev/null | awk '{print substr($1, 1, 10)}'; }
  pruefe "echtes rsync: der Code ist angekommen" [ -f "$app_ordner/public/index.php" ]
  pruefe "echtes rsync: Ordner der App 755 (nicht 700 wie aus mktemp)" [ "$(rechte "$app_ordner")" = drwxr-xr-x ]
  pruefe "echtes rsync: Unterordner 755" [ "$(rechte "$app_ordner/public")" = drwxr-xr-x ]
  pruefe "echtes rsync: Dateien 644" [ "$(rechte "$app_ordner/public/index.php")" = -rw-r--r-- ]
  pruefe "echtes rsync: ausführbare Dateien bleiben ausführbar (755)" [ "$(rechte "$app_ordner/bin/lauf.sh")" = -rwxr-xr-x ]
  unlesbar="$(find "$app_ordner" ! -perm -044 2>/dev/null | sed "s|^$app_ordner||" | tr '\n' ' ')"
  if [ -z "$unlesbar" ]; then ok "echtes rsync: nichts darin ist für andere unlesbar"; else fehl "echtes rsync: nichts darin ist für andere unlesbar" "$unlesbar"; fi
  pruefe "echtes rsync: server/ und *.md bleiben draußen" [ ! -e "$app_ordner/server" -a ! -e "$app_ordner/LIESMICH.md" ]
  pruefe "echtes rsync: die Fassung steht in VERSION" [ -s "$app_ordner/VERSION" ]
  pruefe "echtes rsync: tests/, docs/ und kita-beispiel/ bleiben draußen" \
    [ ! -e "$app_ordner/tests" -a ! -e "$app_ordner/docs" -a ! -e "$app_ordner/kita-beispiel" ]
  # Zweiter Lauf auf einen Server, auf dem noch Reste liegen: von früher übertragene Doku und
  # eine Datei, die es im Zweig nicht mehr gibt.
  mkdir -p "$app_ordner/docs"
  echo alt >"$app_ordner/docs/alt.html"
  echo alt >"$app_ordner/weg.php"
  leeren
  (umask 077 && PATH="$ECHT/attrappen:$PATH" einspielen) >"$aus" 2>&1
  pruefe "echtes rsync: zweiter Lauf läuft durch" [ $? -eq 0 ]
  pruefe "echtes rsync: alte Dateien und alte Doku sind weg" [ ! -e "$app_ordner/weg.php" -a ! -e "$app_ordner/docs" ]
  pruefe "echtes rsync: der Code ist noch da" [ -f "$app_ordner/public/index.php" ]
  pruefe "echtes rsync: kein Zwischen-Ordner von --delay-updates bleibt liegen" [ -z "$(find "$app_ordner" -name '.~tmp~')" ]
  pruefe "echtes rsync: in einem Zug (--delay-updates, --delete-after)" enthaelt "$PROTOKOLL" '^rsync .*--delay-updates --delete-after '
else
  echo "  übersprungen: kein rsync für den Test der Rechte"
fi

for boese in 'APP=../etc' 'APP=a b' 'SERVER=root@host;rm' 'DOMAIN=x.org/$(id)' 'WEBROOT=../data'; do
  schlecht_ziel="$ARBEIT/ziel-schlecht.env"
  grep -v "^${boese%%=*}=" "$ZIEL" >"$schlecht_ziel"
  printf '%s\n' "$boese" >>"$schlecht_ziel"
  leeren
  REPO_ORDNER="$REPO" bash "$SERVER_ORDNER/einspielen.sh" --ziel "$schlecht_ziel" >"$aus" 2>&1 </dev/null
  pruefe "lehnt ab: $boese" [ $? -ne 0 ] && pruefe "  ohne etwas zu starten" [ ! -s "$PROTOKOLL" ]
done

pruefe "Dateirechte: .gitignore und die Beispiel-Zieldatei sind nicht ausführbar" \
  [ ! -x "$SERVER_ORDNER/../.gitignore" -a ! -x "$SERVER_ORDNER/ziel.beispiel.env" ]

for skript in einrichten.sh einspielen.sh; do
  bash "$SERVER_ORDNER/$skript" --help >"$aus" 2>&1
  pruefe "$skript --help: endet ohne Fehler" [ $? -eq 0 ] && pruefe "  und nennt --probe" enthaelt "$aus" '^  server/.* --probe '
  pruefe "$skript --help: nur die Hilfe, kein Code" enthaelt_nicht "$aus" 'set -euo|^#!'
done

# ---------------------------------------------------------------------------
echo "Einspielen über agent_server.py (Attrappe)"

# Die Attrappe von agent_server.py: put legt die Datei in ein „Home“ des Servers (nur Dateien aus
# dem Projekt), "-- BEFEHL" führt ihn dort aus, mit einem Ordner statt /srv/apps. Auf dem „Server“
# schreiben apps-sicherung und rsync mit (rsync als „server-rsync“), rsync arbeitet dann echt.
# ATTRAPPE_PUT_EXIT=1: put scheitert (ein halbes Paket bleibt liegen); ATTRAPPE_PUT_HALB=1: put
# meldet Erfolg, aber nur ein Teil kommt an; ATTRAPPE_SICHERUNG_EXIT=1: die Sicherung scheitert;
# ATTRAPPE_HELFER_EXIT=1: der Helfer (--betrieb) lehnt ab, bevor er paket-einspielen.sh startet.
AGENT="$ARBEIT/agent"
# So, wie das Skript den Ordner des Projekts nennt (git löst Links auf, etwa /var -> /private/var).
REPO_ECHT="$(git -C "$REPO" rev-parse --show-toplevel)"
AGENT_HOME="$AGENT/home"
AGENT_SRV="$AGENT/srv"
mkdir -p "$AGENT/bin" "$AGENT_HOME" "$AGENT_SRV/beispiel-app/app" "$AGENT_SRV/beispiel-app/kita"
cat >"$AGENT/agent_server.py" <<ENDE
#!/usr/bin/env bash
printf 'agent_server %s\n' "\$*" >>"$PROTOKOLL"
shift
case "\$1" in
  put)
    case "\$2" in "$REPO_ECHT"/*) ;; *) echo "put: nur Dateien aus dem Projektordner" >&2; exit 1 ;; esac
    ziel="$AGENT_HOME/\${3:-\$(basename "\$2")}"
    if [ "\${ATTRAPPE_PUT_EXIT:-0}" != 0 ]; then head -c 10 "\$2" >"\$ziel"; exit 1; fi
    if [ "\${ATTRAPPE_PUT_BEENDET:-0}" != 0 ]; then cp "\$2" "\$ziel"; kill -TERM "\$PPID"; exit 0; fi
    if [ "\${ATTRAPPE_PUT_HALB:-0}" != 0 ]; then head -c 10 "\$2" >"\$ziel"; exit 0; fi
    cp "\$2" "\$ziel"
    ;;
  --)
    shift
    cd "$AGENT_HOME" && HOME="$AGENT_HOME" APPS_ORDNER="$AGENT_SRV" PATH="$AGENT/bin:\$PATH" "\$@"
    ;;
  *) exit 2 ;;
esac
ENDE
cat >"$AGENT/bin/apps-sicherung" <<ENDE
#!/usr/bin/env bash
printf 'apps-sicherung %s\n' "\$*" >>"$PROTOKOLL"
exit "\${ATTRAPPE_SICHERUNG_EXIT:-0}"
ENDE
cat >"$AGENT/bin/rsync" <<ENDE
#!/usr/bin/env bash
printf 'server-rsync %s\n' "\$*" >>"$PROTOKOLL"
[ -n "$ECHTES_RSYNC" ] || exit 0
exec "$ECHTES_RSYNC" "\$@"
ENDE
# sudo: die Attrappe von „sudo -n HELFER ...“. Sie nimmt nur den festen Helfer an und startet statt seiner
# paket-einspielen.sh mit denselben Angaben (der echte Helfer prüft sie und ruft dieses Skript auf).
# Was auf stdin kommt, liest sie nicht: so würde ein gesendetes Skript auffallen (stdin-Zähler).
cat >"$AGENT/bin/sudo" <<ENDE
#!/usr/bin/env bash
printf 'sudo %s\n' "\$*" >>"$PROTOKOLL"
[ "\$1" = -n ] && [ "\$2" = /usr/local/sbin/apps-paket-einspielen ] || exit 1
[ "\${ATTRAPPE_HELFER_EXIT:-0}" = 0 ] || exit "\$ATTRAPPE_HELFER_EXIT"
shift 2
exec bash "$SERVER_ORDNER/remote/paket-einspielen.sh" "\$@" </dev/null
ENDE
chmod +x "$AGENT/agent_server.py" "$AGENT/bin/apps-sicherung" "$AGENT/bin/rsync" "$AGENT/bin/sudo"
APP_SRV="$AGENT_SRV/beispiel-app/app"
KITA_SRV="$AGENT_SRV/beispiel-app/kita"

einspielen_agent() {
  REPO_ORDNER="$REPO" AGENT_SERVER="$AGENT/agent_server.py" AGENT_PYTHON=bash \
    bash "$SERVER_ORDNER/einspielen.sh" --agent ampel --app beispiel-app --domain app.example.org "$@" </dev/null
}
rechte() { ls -ld "$1" 2>/dev/null | awk '{print substr($1, 1, 10)}'; }

leeren
echo alt >"$APP_SRV/weg.php"
mkdir -p "$APP_SRV/docs"
echo alt >"$APP_SRV/docs/alt.html"
echo alt >"$KITA_SRV/alt.txt"
einspielen_agent >"$aus" 2>&1
ergebnis=$?
if [ "$ergebnis" -eq 0 ]; then ok "agent: läuft ohne Fehler durch"; else fehl "agent: läuft ohne Fehler durch" "$(tail -5 "$aus" | tr '\n' ' ')"; fi
hoch="$(zeile_von '^agent_server ampel put ')"
skript="$(zeile_von '^agent_server ampel -- bash -s -- --app beispiel-app ')"
sicherung="$(zeile_von '^apps-sicherung beispiel-app$')"
kita_zeile="$(zeile_von '^server-rsync .*/kita/$')"
code_zeile="$(zeile_von '^server-rsync .*/app/$')"
pruefe "agent: lädt das Paket hoch" [ -n "$hoch" ]
pruefe "agent: aus dem Ordner .einspielen/ im Projekt, ins Home des Servers" \
  enthaelt "$PROTOKOLL" "^agent_server ampel put $REPO_ECHT/\\.einspielen/einspielen-beispiel-app\\.tar\\.gz einspielen-beispiel-app\\.tar\\.gz$"
pruefe "agent: startet das Skript am Server mit Prüfsumme und Kita" \
  enthaelt "$PROTOKOLL" '^agent_server ampel -- bash -s -- --app beispiel-app --paket einspielen-beispiel-app\.tar\.gz --pruefsumme [0-9a-f]{64} --kita$'
pruefe "agent: erst hochladen, dann das Skript" [ "${hoch:-99}" -lt "${skript:-0}" ]
pruefe "agent: sichert die Datenbank" [ -n "$sicherung" ]
pruefe "agent: sichert VOR Kita und Code" [ "${sicherung:-99}" -lt "${kita_zeile:-0}" -a "${sicherung:-99}" -lt "${code_zeile:-0}" ]
pruefe "agent: Kita vor dem Code" [ "${kita_zeile:-99}" -lt "${code_zeile:-0}" ]
pruefe "agent: Code in einem Zug (--delay-updates, --delete-after), ohne Besitzer und Gruppe" \
  enthaelt "$PROTOKOLL" '^server-rsync -rlpt --delay-updates --delete-after .*/app/ .*/beispiel-app/app/$'
pruefe "agent: Kita mit Rechten, alte Dateien dort fliegen raus" enthaelt "$PROTOKOLL" '^server-rsync -rtp --delete .*/kita/ .*/beispiel-app/kita/$'
pruefe "agent: lädt PHP neu" enthaelt "$PROTOKOLL" "^systemctl reload php\\*-fpm\\.service$"
pruefe "agent: prüft die Seite" enthaelt "$PROTOKOLL" '^curl .*https://app\.example\.org/'
pruefe "agent: keine Verbindung vom Mac außer agent_server.py" enthaelt_nicht "$PROTOKOLL" '^(s[s]h|rsync) '
pruefe "agent: das Paket ist auf dem Server gelöscht" [ -z "$(ls -A "$AGENT_HOME")" ]
pruefe "agent: das Paket ist im Projekt gelöscht" [ ! -e "$REPO/.einspielen" ]
pruefe "agent: der Ordner .einspielen/ ist in Git ausgenommen" git -C "$SERVER_ORDNER/.." check-ignore -q .einspielen/einspielen-app.tar.gz
if [ -n "$ECHTES_RSYNC" ]; then
  pruefe "agent: der Code ist angekommen" [ -f "$APP_SRV/public/index.php" ]
  pruefe "agent: die Fassung steht in VERSION" [ "$(cat "$APP_SRV/VERSION" 2>/dev/null)" = "$(git -C "$REPO" rev-parse --short main)" ]
  pruefe "agent: Ordner der App 755, Unterordner 755, Dateien 644" \
    [ "$(rechte "$APP_SRV")" = drwxr-xr-x -a "$(rechte "$APP_SRV/public")" = drwxr-xr-x -a "$(rechte "$APP_SRV/public/index.php")" = -rw-r--r-- ]
  pruefe "agent: ausführbare Dateien bleiben ausführbar (755)" [ "$(rechte "$APP_SRV/bin/lauf.sh")" = -rwxr-xr-x ]
  pruefe "agent: server/, tests/, docs/, kita-beispiel/, *.md und .gitignore bleiben draußen" \
    [ ! -e "$APP_SRV/server" -a ! -e "$APP_SRV/tests" -a ! -e "$APP_SRV/docs" -a ! -e "$APP_SRV/kita-beispiel" -a ! -e "$APP_SRV/LIESMICH.md" -a ! -e "$APP_SRV/.gitignore" ]
  pruefe "agent: alte Dateien sind weg" [ ! -e "$APP_SRV/weg.php" ]
  pruefe "agent: Ordner der Kita: nur logo.png und kita.txt" [ "$(ls -A "$KITA_SRV" | LC_ALL=C sort | tr '\n' ' ')" = "kita.txt logo.png " ]
  pruefe "agent: Ordner der Kita: Dateien 644" [ "$(rechte "$KITA_SRV/kita.txt")" = -rw-r--r-- -a "$(rechte "$KITA_SRV/logo.png")" = -rw-r--r-- ]
  pruefe "agent: kein Zwischen-Ordner von --delay-updates bleibt liegen" [ -z "$(find "$APP_SRV" -name '.~tmp~')" ]
else
  echo "  übersprungen: kein rsync für die Dateien am „Server“"
fi

# Strenge umask auf dem Mac: Das Paket bringt die Rechte trotzdem mit.
if [ -n "$ECHTES_RSYNC" ]; then
  leeren
  (umask 077 && einspielen_agent) >"$aus" 2>&1
  pruefe "agent: mit umask 077 läuft durch" [ $? -eq 0 ]
  unlesbar="$(find "$APP_SRV" "$KITA_SRV" ! -perm -044 2>/dev/null | tr '\n' ' ')"
  if [ -z "$unlesbar" ]; then ok "agent: mit umask 077 ist nichts für andere unlesbar"; else fehl "agent: mit umask 077 ist nichts für andere unlesbar" "$unlesbar"; fi
fi

leeren
cp -R "$AGENT_SRV" "$AGENT/srv-vorher"
einspielen_agent --probe >"$aus" 2>&1
pruefe "agent: Probelauf läuft durch" [ $? -eq 0 ]
pruefe "agent: Probelauf lädt nichts hoch" enthaelt_nicht "$PROTOKOLL" '^agent_server ampel put '
pruefe "agent: Probelauf startet das Skript am Server mit --probe" \
  enthaelt "$PROTOKOLL" '^agent_server ampel -- bash -s -- --probe --app beispiel-app --paket einspielen-beispiel-app\.tar\.gz --kita$'
pruefe "agent: Probelauf sichert nicht, überträgt nichts, lädt nichts neu" enthaelt_nicht "$PROTOKOLL" '^(apps-sicherung|server-rsync|systemctl|curl) '
pruefe "agent: Probelauf zeigt, was er täte" enthaelt "$aus" 'würde sichern: apps-sicherung beispiel-app'
pruefe "agent: Probelauf ändert am Server nichts" diff -r "$AGENT/srv-vorher" "$AGENT_SRV"
pruefe "agent: Probelauf lässt kein Paket liegen" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]
rm -rf "$AGENT/srv-vorher"

leeren
echo neu >"$APP_SRV/neu-seit-vorher.php"
ATTRAPPE_SICHERUNG_EXIT=1 einspielen_agent >"$aus" 2>&1
pruefe "agent: bricht ab, wenn die Sicherung scheitert" [ $? -ne 0 ]
pruefe "  und sagt es" enthaelt "$aus" '^ABBRUCH: Die Sicherung ist fehlgeschlagen\. Es wurde nichts übertragen\.$'
pruefe "  und spielt nichts ein" enthaelt_nicht "$PROTOKOLL" '^server-rsync '
pruefe "  der Code am Server ist unverändert" [ -e "$APP_SRV/neu-seit-vorher.php" ]
pruefe "  und ruft die Seite nicht auf" enthaelt_nicht "$PROTOKOLL" '^curl '
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]

leeren
ATTRAPPE_PUT_EXIT=1 einspielen_agent >"$aus" 2>&1
pruefe "agent: bricht ab, wenn das Hochladen scheitert" [ $? -ne 0 ]
pruefe "  und sagt es" enthaelt "$aus" '^ABBRUCH: Das Hochladen ist fehlgeschlagen'
pruefe "  und startet am Server nichts, sichert nicht" \
  bash -c '! grep -Eq "^agent_server ampel -- bash|^apps-sicherung|^server-rsync" "$1"' _ "$PROTOKOLL"
pruefe "  und löscht das halbe Paket am Server" enthaelt "$PROTOKOLL" '^agent_server ampel -- rm -f -- einspielen-beispiel-app\.tar\.gz$'
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]
pruefe "  der Code am Server ist unverändert" [ -e "$APP_SRV/neu-seit-vorher.php" ]

leeren
ATTRAPPE_PUT_HALB=1 einspielen_agent >"$aus" 2>&1
pruefe "agent: bricht ab, wenn nur ein Teil des Pakets ankommt (Prüfsumme)" [ $? -ne 0 ]
pruefe "  und sagt es" enthaelt "$aus" 'nicht vollständig angekommen'
pruefe "  und sichert nicht, spielt nichts ein" enthaelt_nicht "$PROTOKOLL" '^(apps-sicherung|server-rsync) '
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]
rm -f "$APP_SRV/neu-seit-vorher.php"

# --betrieb: der Helfer über sudo -n, kein Skript mehr auf stdin, kein bash -s.
leeren
einspielen_agent --betrieb >"$aus" 2>&1
ergebnis=$?
if [ "$ergebnis" -eq 0 ]; then ok "agent --betrieb: läuft ohne Fehler durch"; else fehl "agent --betrieb: läuft ohne Fehler durch" "$(tail -5 "$aus" | tr '\n' ' ')"; fi
pruefe "  lädt das Paket hoch" enthaelt "$PROTOKOLL" "^agent_server ampel put $REPO_ECHT/\\.einspielen/einspielen-beispiel-app\\.tar\\.gz einspielen-beispiel-app\\.tar\\.gz$"
pruefe "  ruft den Helfer über sudo -n auf" \
  enthaelt "$PROTOKOLL" '^agent_server ampel -- sudo -n /usr/local/sbin/apps-paket-einspielen --app beispiel-app --paket einspielen-beispiel-app\.tar\.gz --pruefsumme [0-9a-f]{64} --kita$'
pruefe "  startet kein bash -s" enthaelt_nicht "$PROTOKOLL" 'bash -s'
pruefe "  spielt ein (sichert, Kita, Code, PHP)" enthaelt "$PROTOKOLL" '^apps-sicherung beispiel-app$'
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]

# Die Fehlerwege mit --betrieb: dieselben Meldungen, nichts eingespielt, kein Paket bleibt liegen.
leeren
ATTRAPPE_SICHERUNG_EXIT=1 einspielen_agent --betrieb >"$aus" 2>&1
pruefe "agent --betrieb: bricht ab, wenn die Sicherung scheitert" [ $? -ne 0 ]
pruefe "  und sagt es" enthaelt "$aus" '^ABBRUCH: Die Sicherung ist fehlgeschlagen\. Es wurde nichts übertragen\.$'
pruefe "  und spielt nichts ein, ruft die Seite nicht auf" enthaelt_nicht "$PROTOKOLL" '^(server-rsync|curl) '
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]

leeren
ATTRAPPE_PUT_EXIT=1 einspielen_agent --betrieb >"$aus" 2>&1
pruefe "agent --betrieb: bricht ab, wenn das Hochladen scheitert" [ $? -ne 0 ]
pruefe "  und startet den Helfer nicht" enthaelt_nicht "$PROTOKOLL" 'sudo|^apps-sicherung|^server-rsync'
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]

# Von außen beendet, während das Paket hochlädt: Auch dann bleibt am Server nichts liegen.
leeren
ATTRAPPE_PUT_BEENDET=1 einspielen_agent >"$aus" 2>&1
pruefe "agent: wird das Skript beim Hochladen beendet, endet es mit Fehler" [ $? -ne 0 ]
pruefe "  und spielt nichts ein" enthaelt_nicht "$PROTOKOLL" '^(apps-sicherung|server-rsync) '
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]

leeren
ATTRAPPE_PUT_HALB=1 einspielen_agent --betrieb >"$aus" 2>&1
pruefe "agent --betrieb: bricht ab, wenn nur ein Teil des Pakets ankommt" [ $? -ne 0 ]
pruefe "  und sichert nicht, spielt nichts ein" enthaelt_nicht "$PROTOKOLL" '^(apps-sicherung|server-rsync) '
pruefe "  das Paket ist auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]

leeren
ATTRAPPE_HELFER_EXIT=1 einspielen_agent --betrieb >"$aus" 2>&1
pruefe "agent --betrieb: bricht ab, wenn der Helfer ablehnt" [ $? -ne 0 ]
pruefe "  und sagt es" enthaelt "$aus" '^ABBRUCH: Das Einspielen auf dem Server ist fehlgeschlagen'
pruefe "  und spielt nichts ein, ruft die Seite nicht auf" enthaelt_nicht "$PROTOKOLL" '^(apps-sicherung|server-rsync|curl) '
pruefe "  das Paket ist auch dann auf beiden Seiten gelöscht" [ -z "$(ls -A "$AGENT_HOME")" -a ! -e "$REPO/.einspielen" ]

leeren
einspielen_agent --betrieb --probe >"$aus" 2>&1
pruefe "agent --betrieb --probe: läuft durch" [ $? -eq 0 ]
pruefe "  ruft den Helfer mit --probe auf" \
  enthaelt "$PROTOKOLL" '^agent_server ampel -- sudo -n /usr/local/sbin/apps-paket-einspielen --probe --app beispiel-app --paket einspielen-beispiel-app\.tar\.gz --kita$'
pruefe "  lädt nichts hoch, kein bash -s" enthaelt_nicht "$PROTOKOLL" '^agent_server ampel put |bash -s'

leeren
einspielen_agent --betrieb --nur-paket >"$aus" 2>&1
pruefe "agent --betrieb --nur-paket: läuft durch, ruft agent_server.py nicht auf" [ $? -eq 0 -a ! -s "$PROTOKOLL" ]
pruefe "  nennt den Helfer über sudo -n" \
  enthaelt "$aus" '^  agent_server\.py ampel -- sudo -n /usr/local/sbin/apps-paket-einspielen --app beispiel-app --paket einspielen-beispiel-app\.tar\.gz --pruefsumme [0-9a-f]{64} --kita$'
pruefe "  nennt kein Skript auf stdin" enthaelt_nicht "$aus" 'bash -s|paket-einspielen\.sh'
pruefe "  nennt für den Fehlerfall das Löschen am Server" enthaelt "$aus" 'scheitert: agent_server\.py ampel -- rm -f -- einspielen-beispiel-app\.tar\.gz$'
rm -rf "$REPO/.einspielen"

leeren
einspielen_agent --betrieb --nur-paket --probe >"$aus" 2>&1
pruefe "agent --nur-paket --probe: nennt kein Hochladen (das Paket bliebe am Server liegen)" [ $? -eq 0 ]
pruefe "  kein put, aber den Probelauf" bash -c '! grep -q " put " "$1" && grep -q -- "--probe$" "$1"' _ "$aus"
rm -rf "$REPO/.einspielen"

leeren
einspielen --betrieb >"$aus" 2>&1
pruefe "ohne --agent: lehnt --betrieb ab" [ $? -ne 0 ] && pruefe "  ohne etwas zu starten" [ ! -s "$PROTOKOLL" ]

# Ohne privat/kita/: kein Ordner der Kita im Paket, am Server bleibt er, wie er ist.
leeren
mv "$REPO/privat/kita" "$REPO/privat/kita-weg"
einspielen_agent >"$aus" 2>&1
pruefe "agent: ohne Ordner der Kita: läuft durch" [ $? -eq 0 ]
pruefe "  ohne --kita" enthaelt_nicht "$PROTOKOLL" '^agent_server .* --kita'
pruefe "  und lässt ihn am Server, wie er ist" enthaelt_nicht "$PROTOKOLL" '^server-rsync .*/kita/$'
mv "$REPO/privat/kita-weg" "$REPO/privat/kita"

leeren
REPO_ORDNER="$REPO" bash "$SERVER_ORDNER/einspielen.sh" --agent ampel --app beispiel-app --domain app.example.org >"$aus" 2>&1 </dev/null
pruefe "agent: ohne AGENT_SERVER Abbruch" [ $? -ne 0 ]
pruefe "  und nennt AGENT_SERVER" enthaelt "$aus" '^ABBRUCH: AGENT_SERVER ist nicht gesetzt'
pruefe "  und startet nichts" [ ! -s "$PROTOKOLL" ]

for falsch in "--ziel $ZIEL" "--app" "--domain x" "--nur-pruefen --nur-paket"; do
  leeren
  # shellcheck disable=SC2086  # die Angaben sollen in einzelne Wörter zerfallen
  einspielen_agent $falsch >"$aus" 2>&1
  pruefe "agent: lehnt ab: $falsch" [ $? -ne 0 ] && pruefe "  ohne etwas zu starten" [ ! -s "$PROTOKOLL" ]
done
for falsch in "--app beispiel-app" "--nur-paket"; do
  leeren
  # shellcheck disable=SC2086
  einspielen $falsch >"$aus" 2>&1
  pruefe "ohne --agent: lehnt ab: $falsch" [ $? -ne 0 ] && pruefe "  ohne etwas zu starten" [ ! -s "$PROTOKOLL" ]
done

# --nur-paket: das Paket bleibt liegen, die Schritte mit agent_server.py stehen in der Ausgabe.
leeren
REPO_ORDNER="$REPO" bash "$SERVER_ORDNER/einspielen.sh" --agent ampel --app beispiel-app --domain app.example.org --nur-paket >"$aus" 2>&1 </dev/null
pruefe "agent --nur-paket: läuft ohne AGENT_SERVER durch" [ $? -eq 0 ]
pruefe "  und ruft agent_server.py nicht auf" [ ! -s "$PROTOKOLL" ]
pruefe "  das Paket liegt im Projekt" [ -s "$REPO/.einspielen/einspielen-beispiel-app.tar.gz" ]
pruefe "  nennt put" enthaelt "$aus" '^  agent_server\.py ampel put \.einspielen/einspielen-beispiel-app\.tar\.gz einspielen-beispiel-app\.tar\.gz$'
pruefe "  nennt das Skript am Server" enthaelt "$aus" '^  agent_server\.py ampel -- bash -s -- --app beispiel-app --paket einspielen-beispiel-app\.tar\.gz --pruefsumme [0-9a-f]{64} --kita < server/remote/paket-einspielen\.sh$'
pruefe "  nennt die Prüfung, mit dem Zweig" enthaelt "$aus" '--zweig main --nur-pruefen$'
if [ -s "$REPO/.einspielen/einspielen-beispiel-app.tar.gz" ]; then
  inhalt="$(tar -tzf "$REPO/.einspielen/einspielen-beispiel-app.tar.gz" | sed -e 's|^\./||' -e '/^$/d' -e '/\/$/d' | LC_ALL=C sort | tr '\n' ' ')"
  pruefe "  im Paket: app/ ohne Ausschlüsse, kita/ nur logo.png und kita.txt" \
    [ "$inhalt" = "app/VERSION app/bin/lauf.sh app/public/index.php app/public/robots.txt kita/kita.txt kita/logo.png " ]
  pruefe "  keine ._-Dateien vom Mac im Paket" bash -c '! tar -tzf "$1" | grep "/\._" >/dev/null' _ "$REPO/.einspielen/einspielen-beispiel-app.tar.gz"
  if command -v xattr >/dev/null 2>&1; then
    pruefe "  (kita.txt im Ordner der Kita trägt ein erweitertes Attribut)" xattr -p com.example.probe "$REPO/privat/kita/kita.txt"
  fi
  pruefe "  keine erweiterten Attribute im Paket (keine Köpfe LIBARCHIVE.xattr, keine Warnung am Server)" \
    bash -c '! gzip -dc "$1" | grep -aq "LIBARCHIVE\.xattr"' _ "$REPO/.einspielen/einspielen-beispiel-app.tar.gz"
fi
rm -rf "$REPO/.einspielen"

leeren
einspielen_agent --nur-pruefen >"$aus" 2>&1
pruefe "agent --nur-pruefen: prüft nur die Seite" [ $? -eq 0 ]
pruefe "  ruft agent_server.py nicht auf" enthaelt_nicht "$PROTOKOLL" '^agent_server '
pruefe "  behauptet keinen Stand, den es nicht geprüft hat" bash -c '! grep -Eq "läuft auf|ist übertragen" "$1" && grep -q "Welcher Stand am Server läuft" "$1"' _ "$aus"
pruefe "  prüft die Seite und /robots.txt" bash -c 'grep "^curl .*https://app\.example\.org/$" "$1" >/dev/null && grep "^curl .*robots\.txt" "$1" >/dev/null' _ "$PROTOKOLL"

pruefe "paket-einspielen.sh: letzte Zeile startet haupt()" [ "$(tail -1 "$SERVER_ORDNER/remote/paket-einspielen.sh")" = 'haupt "$@"' ]
pruefe "paket-einspielen.sh: ausführbar wie die anderen Server-Skripte" [ -x "$SERVER_ORDNER/remote/paket-einspielen.sh" ]
pruefe "einspielen.sh: nennt den Ordner des Starters nicht" enthaelt_nicht "$SERVER_ORDNER/einspielen.sh" '\.kal''mido'
pruefe "lib.sh: nennt den Ordner des Starters nicht" enthaelt_nicht "$SERVER_ORDNER/lib.sh" '\.kal''mido'
pruefe "server/README.md: nennt AGENT_SERVER" enthaelt "$SERVER_ORDNER/README.md" 'AGENT_SERVER'

# ---------------------------------------------------------------------------
echo "Einrichten vom Mac aus"

leeren
einrichten --probe >"$aus" 2>&1
pruefe "Probelauf läuft durch" [ $? -eq 0 ]
pruefe "Probelauf reicht --probe an beide Server-Skripte weiter" [ "$(grep -c 'ssh .*bash -s -- --probe' "$PROTOKOLL")" -eq 2 ]
pruefe "ohne --probe geht kein Aufruf hinaus, der --probe fehlt" enthaelt_nicht "$PROTOKOLL" 'ssh .*bash -s -- --name'

leeren
einrichten >"$aus" 2>&1
pruefe "echter Lauf läuft durch" [ $? -eq 0 ]
pruefe "gibt Name und Adresse der App weiter" enthaelt "$PROTOKOLL" 'bash -s -- --name beispiel-app --domain app.example.org --webroot public'

leeren
einrichten --nur-app >"$aus" 2>&1
pruefe "--nur-app startet nur das Anlegen der App" [ "$(grep -c '^ssh ' "$PROTOKOLL")" -eq 1 ]

# Ohne MAIL gibt es kein HTTPS-Zertifikat (mod_md: „No contact information“): Abbruch vor jeder Anmeldung.
ZIEL_OHNE_MAIL="$ARBEIT/ziel-ohne-mail.env"
grep -v '^MAIL=' "$ZIEL" >"$ZIEL_OHNE_MAIL"
printf 'MAIL=\n' >>"$ZIEL_OHNE_MAIL"
for angabe in --probe "" --nur-app; do
  leeren
  # shellcheck disable=SC2086  # eine leere Angabe soll wegfallen
  bash "$SERVER_ORDNER/einrichten.sh" --ziel "$ZIEL_OHNE_MAIL" $angabe >"$aus" 2>&1 </dev/null
  pruefe "ohne MAIL bricht einrichten.sh ab (${angabe:-echter Lauf})" [ $? -ne 0 ]
  pruefe "  und nennt MAIL und Let's Encrypt" enthaelt "$aus" "^ABBRUCH: MAIL fehlt .*Let's Encrypt"
  pruefe "  und meldet sich nicht am Server an" enthaelt_nicht "$PROTOKOLL" '^ssh '
done
leeren
einrichten >"$aus" 2>&1
pruefe "mit MAIL: gibt die Adresse an server-einrichten.sh weiter" enthaelt "$PROTOKOLL" "^ssh .*bash -s -- --mail $TEST_MAIL\$"

# ---------------------------------------------------------------------------
echo "Anmeldung: Schlüssel und Liste der bekannten Server"

mkdir -p "$ARBEIT/ziel2/ssh"
touch "$ARBEIT/ziel2/ssh/schluessel"
chmod 755 "$ARBEIT/ziel2/ssh/schluessel"
printf '203.0.113.10 ssh-ed25519 AAAABEISPIEL\n' >"$ARBEIT/ziel2/ssh/bekannt"
ZIEL2="$ARBEIT/ziel2/ziel.env"
# So, wie die Skripte den Ordner selbst auflösen (ohne doppelte Schrägstriche):
Z2="$(cd "$ARBEIT/ziel2" && pwd)"
cat >"$ZIEL2" <<EOF
SERVER=root@203.0.113.10
SCHLUESSEL=ssh/schluessel
BEKANNTE_SERVER=ssh/bekannt
APP=beispiel-app
DOMAIN=app.example.org
MAIL=$TEST_MAIL
EOF

leeren
(cd / && bash "$SERVER_ORDNER/einrichten.sh" --ziel "$ZIEL2" --nur-app) >"$aus" 2>&1
pruefe "läuft mit eigener Liste durch" [ $? -eq 0 ]
pruefe "sagt, dass auch das Einspielen die Ziel-Datei braucht (sonst ginge es in die erste App)" enthaelt "$aus" "Die App kommt mit server/einspielen.sh --ziel $ZIEL2 dorthin"
pruefe "Pfad des Schlüssels gilt ab dem Ordner der Ziel-Datei" enthaelt "$PROTOKOLL" "^ssh .*-i $Z2/ssh/schluessel "
pruefe "nimmt die eigene Liste der bekannten Server" enthaelt "$PROTOKOLL" "^ssh .*UserKnownHostsFile=$Z2/ssh/bekannt "
pruefe "lehnt unbekannte Server ab" enthaelt "$PROTOKOLL" '^ssh .*StrictHostKeyChecking=yes '
pruefe "lässt die eigenen SSH-Einstellungen außen vor" enthaelt "$PROTOKOLL" '^ssh -F /dev/null '
# Rechte aus ls -l statt find -perm +077 (nur BSD) oder -perm /077 (nur GNU): läuft auf macOS und Linux.
pruefe "andere können die Schlüssel-Datei danach nicht lesen" [ "$(ls -l "$ARBEIT/ziel2/ssh/schluessel" | cut -c5-10)" = ------ ]

leeren
REPO_ORDNER="$REPO" bash "$SERVER_ORDNER/einspielen.sh" --ziel "$ZIEL2" >"$aus" 2>&1
pruefe "Einspielen: auch die Übertragung nimmt die eigene Liste" enthaelt "$PROTOKOLL" "^rsync .*UserKnownHostsFile=$Z2/ssh/bekannt"

leeren
: >"$ARBEIT/ziel2/ssh/bekannt"
bash "$SERVER_ORDNER/einrichten.sh" --ziel "$ZIEL2" --nur-app >"$aus" 2>&1
pruefe "bricht ab, wenn die Liste leer ist" [ $? -ne 0 ]
pruefe "und meldet sich dann nicht am Server an" enthaelt_nicht "$PROTOKOLL" '^ssh '

leeren
einrichten --nur-app >"$aus" 2>&1
pruefe "ohne eigene Liste bleibt es bei der Vorgabe von SSH" enthaelt_nicht "$PROTOKOLL" 'UserKnownHostsFile|/dev/null'

# ---------------------------------------------------------------------------
echo "Server-Skripte im Probelauf"

OS="$ARBEIT/os-release"
printf 'ID=ubuntu\nVERSION_ID="26.04"\n' >"$OS"
touch "$ARBEIT/leer"

leeren
OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: Probelauf läuft durch" [ $? -eq 0 ]
pruefe "server-einrichten: Probelauf ändert nichts" enthaelt_nicht "$PROTOKOLL" '^(apt-get|systemctl|ufw|useradd|timedatectl set|a2en|a2dis|apache2ctl)'
pruefe "server-einrichten: zeigt die Firewall-Schritte" enthaelt "$aus" 'würde ausführen: ufw allow 443/tcp'
pruefe "Firewall: Freigaben, dann Vorgabe eingehend zu und ausgehend frei, dann einschalten" \
  bash -c '[ "$(grep "würde ausführen: ufw " "$1" | sed "s/.*würde ausführen: //" | tr "\n" ";")" = "ufw allow 22/tcp;ufw allow 80/tcp;ufw allow 443/tcp;ufw default deny incoming;ufw default allow outgoing;ufw --force enable;" ]' _ "$aus"
pruefe "Firewall: kein UDP offen (Apache bietet kein HTTP/3)" enthaelt_nicht "$aus" 'ufw allow .*udp'
pruefe "server-einrichten: sperrt das Passwort nicht ohne hinterlegten Schlüssel" enthaelt_nicht "$aus" '10-apps.conf'
pruefe "server-einrichten: begrenzt das Protokoll des Servers" enthaelt "$aus" 'würde schreiben: /etc/systemd/journald\.conf\.d/50-apps\.conf$'
pruefe "server-einrichten: schreibt die Einstellung für alle Apps (Apache)" enthaelt "$aus" 'würde schreiben: /etc/apache2/conf-available/apps\.conf$'
pruefe "server-einrichten: zeigt die Pakete aus main" enthaelt "$aus" '^  apache2: 1\.2\.3-1ubuntu1\.2 \(main\)$'
pruefe "server-einrichten: php8.5-fpm aus main" enthaelt "$aus" '^  php8\.5-fpm: 1\.2\.3-1ubuntu1\.2 \(main\)$'
cp "$aus" "$ARBEIT/aus-einrichten"
EINRICHTEN="$SERVER_ORDNER/remote/server-einrichten.sh"

# Ohne Kontakt-Adresse stellt Let's Encrypt kein Zertifikat aus: Abbruch, auch im Probelauf, vor jedem Schritt.
for angaben in "--probe" "--probe --mail" "--probe --mail ="; do
  leeren
  # shellcheck disable=SC2086  # die Angaben sollen in einzelne Wörter zerfallen
  OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" bash "$EINRICHTEN" $angaben >"$aus" 2>&1
  pruefe "server-einrichten: bricht ohne gültige Mail-Adresse ab ($angaben)" [ $? -ne 0 ]
  pruefe "  und zeigt keinen Schritt" enthaelt_nicht "$aus" '^(== |  würde)'
  pruefe "  und ändert nichts" [ ! -s "$PROTOKOLL" ]
done
OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" bash "$EINRICHTEN" --probe >"$aus" 2>&1
pruefe "server-einrichten: ohne --mail sagt es, warum (Let's Encrypt, MDContactEmail)" \
  enthaelt "$aus" "^ABBRUCH: --mail fehlt\\. Let's Encrypt braucht eine Kontakt-Adresse \\(MDContactEmail\\)"

# Auf dem echten Server (Ubuntu 26.04) ist die Ausgabe von apt-cache policy länger als ein Pipe-Puffer.
# Liest das Skript sie nicht ganz, endet apt-cache an SIGPIPE, und mit pipefail bricht es ohne Meldung ab.
ATTRAPPE_VIEL=1 OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$EINRICHTEN" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: Probelauf läuft auch bei langer Ausgabe von apt-cache durch" [ $? -eq 0 ]
pruefe "  und zeigt alle Pakete aus main" \
  [ "$(grep -c '^  [a-z0-9.+-]*: 1\.2\.3-1ubuntu1\.2 (main)$' "$aus")" -eq "$(sed -n 's/^PAKETE="\(.*\)"$/\1/p' "$EINRICHTEN" | wc -w)" ]
for skript in server-einrichten.sh app-anlegen.sh; do
  pruefe "$skript: keine Leitung, deren Leser früh endet (awk mit exit, head, grep -q)" \
    enthaelt_nicht "$SERVER_ORDNER/remote/$skript" '\|[[:space:]]*(awk[^|]*[{;[:space:]]exit[[:space:]}]|head([[:space:]]|$)|grep[[:space:]]+-[[:alpha:]]*[qm])'
done
# Die Prüfungen unten lesen die Ausgabe des ersten Probelaufs.
cp "$ARBEIT/aus-einrichten" "$aus"

# Die Skripte kommen über die Verbindung (bash -s). Kommt nur ein Teil an, läuft nichts davon.
aus_stdin="$ARBEIT/aus-stdin"
for skript in server-einrichten.sh app-anlegen.sh; do
  datei="$SERVER_ORDNER/remote/$skript"
  angaben=(--probe --mail "$TEST_MAIL")
  [ "$skript" = app-anlegen.sh ] && angaben=(--probe --name beispiel-app --domain app.example.org)
  pruefe "$skript: letzte Zeile startet haupt()" [ "$(tail -1 "$datei")" = 'haupt "$@"' ]
  leeren
  OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" bash -s -- "${angaben[@]}" <"$datei" >"$aus_stdin" 2>&1
  pruefe "$skript: läuft über stdin (bash -s) ganz durch" [ $? -eq 0 ]
  for teil in 2 3 4; do
    zeilen=$(($(wc -l <"$datei") * (teil - 1) / teil))
    leeren
    head -n "$zeilen" "$datei" |
      OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" bash -s -- "${angaben[@]}" >"$aus_stdin" 2>&1
    pruefe "$skript: nur $zeilen Zeilen angekommen: läuft nicht, führt nichts aus" \
      [ $? -ne 0 -a ! -s "$PROTOKOLL" ] && pruefe "  und zeigt keinen Schritt" enthaelt_nicht "$aus_stdin" '^(== |PROBELAUF|  würde)'
  done
done
APACHE_MODULE="$(sed -n 's/^APACHE_MODULE="\(.*\)"$/\1/p' "$EINRICHTEN")"
pruefe "server-einrichten: Module für mpm_event, PHP über FPM, mod_md, TLS, Kopfzeilen, Umschreiben" \
  enthaelt "$aus" 'würde ausführen: a2enmod -q mpm_event( [a-z_]+)* proxy_fcgi( [a-z_]+)*$'
pruefe "server-einrichten: schaltet genau die Liste APACHE_MODULE ein" enthaelt "$aus" "würde ausführen: a2enmod -q $APACHE_MODULE\$"
pruefe "server-einrichten: APACHE_MODULE enthält alles, was apps.conf und die Seiten der Apps brauchen" \
  bash -c 'for m in mpm_event authz_core dir alias headers rewrite ssl proxy proxy_fcgi reqtimeout socache_shmcb md mime setenvif; do [[ " $1 " == *" $m "* ]] || exit 1; done' _ "$APACHE_MODULE"
pruefe "server-einrichten: ohne Ordner mods-enabled schaltet es nichts aus" enthaelt_nicht "$aus" 'a2dismod'
# Wie früher die Admin-Schnittstelle von Caddy: Apache verrät nichts über
# sich, solange status und info aus sind und keine Seite sie aufruft.
pruefe "Apache: status und info bleiben aus (kein /server-status, kein /server-info)" \
  bash -c '[[ " $1 " != *" status "* && " $1 " != *" info "* ]]' _ "$APACHE_MODULE"
pruefe "Apache: keine Skript-Zeile nennt server-status oder server-info" \
  bash -c '! grep -Eq "server-(status|info)" "$1" "$2"' _ "$EINRICHTEN" "$SERVER_ORDNER/remote/app-anlegen.sh"
pruefe "Apache: kein HTTP/3 und kein Alt-Svc angeboten" \
  bash -c '! grep -Eqi "alt-svc|quic|^[[:space:]]*Protocols" "$1" "$2"' _ "$EINRICHTEN" "$SERVER_ORDNER/remote/app-anlegen.sh"

pruefe "server-einrichten: security.conf von Ubuntu geht aus (sonst gilt ServerTokens aus apps.conf nicht)" \
  bash -c 'a=$(grep -n "a2disconf -q security" "$1" | cut -d: -f1); b=$(grep -n "a2enconf -q apps" "$1" | cut -d: -f1); [ -n "$a" ] && [ "$a" -lt "$b" ]' _ "$EINRICHTEN"
pruefe "server-einrichten: /icons/ von Apache ist gesperrt" bash -c 'grep -A1 "Directory /usr/share/apache2/icons" "$1" | grep -q "Require all denied"' _ "$EINRICHTEN"
pruefe "server-einrichten: kein gemeinsames Zugriffsprotokoll" enthaelt "$aus" 'würde ausführen: a2disconf -q other-vhosts-access-log$'
pruefe "server-einrichten: keine Standard-Seite" enthaelt "$aus" 'würde ausführen: a2dissite -q 000-default$'
pruefe "server-einrichten: Timer zum nächtlichen Neuladen" enthaelt "$aus" 'würde schreiben: /etc/systemd/system/apps-apache-neuladen\.timer$'
PAKETE_ZEILE="$(grep '^PAKETE=' "$SERVER_ORDNER/remote/server-einrichten.sh")"
pruefe "server-einrichten: installiert apache2 und php8.5-fpm" enthaelt "$SERVER_ORDNER/remote/server-einrichten.sh" '^PAKETE="apache2 php8\.5-fpm '
pruefe "server-einrichten: php8.5-intl für die NFC-Angleichung der Namen" enthaelt "$SERVER_ORDNER/remote/server-einrichten.sh" '^PAKETE=".* php8\.5-intl( |")'
pruefe "server-einrichten: php8.5-mbstring" enthaelt "$SERVER_ORDNER/remote/server-einrichten.sh" '^PAKETE=".* php8\.5-mbstring( |")'
PAKETE_WOERTER="$(tr -d '"' <<<"${PAKETE_ZEILE#PAKETE=}")"
pruefe "server-einrichten: php-cli und php-sqlite3 bleiben" \
  bash -c '[[ " $1 " == *" php-cli "* && " $1 " == *" php-sqlite3 "* ]]' _ "$PAKETE_WOERTER"
pruefe "server-einrichten: keine Metapakete php-fpm, php-mbstring, php-intl mehr (sie liegen in universe)" \
  bash -c '[[ " $1 " != *" php-fpm "* && " $1 " != *" php-mbstring "* && " $1 " != *" php-intl "* ]]' _ "$PAKETE_WOERTER"
pruefe "server-einrichten: kein Certbot, kein mod_php, kein Caddy" \
  bash -c '[[ "$1" != *certbot* && "$1" != *libapache2-mod-php* && "$1" != *caddy* ]]' _ "$PAKETE_ZEILE"

# Ein Apache wie von Ubuntu: neben den gebrauchten Modulen sind status, autoindex und andere an,
# dazu mod_php mit mpm_prefork (wie nach einem früheren libapache2-mod-php).
MODS="$ARBEIT/mods-enabled"
mkdir -p "$MODS"
for m in $APACHE_MODULE access_compat auth_basic authn_core authn_file authz_host authz_user autoindex deflate env filter negotiation status php8.4 mpm_prefork; do
  [ "$m" = mpm_event ] || touch "$MODS/$m.load"
done
touch "$MODS/status.conf" "$MODS/autoindex.conf"
leeren
MODULE_AN="$MODS" OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$EINRICHTEN" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "Module: Probelauf läuft durch" [ $? -eq 0 ]
pruefe "Module: Probelauf ändert nichts" enthaelt_nicht "$PROTOKOLL" '^(a2en|a2dis)'
for m in status autoindex negotiation auth_basic authn_core authn_file authz_host authz_user access_compat env deflate filter; do
  pruefe "Module: schaltet $m aus" enthaelt "$aus" "würde ausführen: a2dismod -q -f $m\$"
done
pruefe "Module: schaltet mod_php und mpm_prefork aus" \
  bash -c 'grep -q "a2dismod -q php8\.4$" "$1" && grep -q "a2dismod -q mpm_prefork$" "$1"' _ "$aus"
for m in $APACHE_MODULE; do
  pruefe "Module: lässt $m an" enthaelt_nicht "$aus" "a2dismod -q( -f)? $m\$"
done
pruefe "Module: schaltet jedes nur einmal aus" [ -z "$(grep 'a2dismod' "$aus" | sort | uniq -d)" ]
zeile_mpm="$(grep -n 'a2dismod -q mpm_prefork$' "$aus" | cut -d: -f1)"
zeile_an="$(grep -n 'würde ausführen: a2enmod ' "$aus" | cut -d: -f1)"
zeile_status="$(grep -n 'a2dismod -q -f status$' "$aus" | cut -d: -f1)"
pruefe "Module: nie ohne MPM (prefork aus, gleich danach mpm_event an, erst dann die übrigen aus)" \
  bash -c '[ -n "$1" ] && [ -n "$2" ] && [ -n "$3" ] && [ $(($1 + 1)) -eq "$2" ] && [ "$2" -lt "$3" ]' _ "$zeile_mpm" "$zeile_an" "$zeile_status"

# Ein Modul, an dem ein anderes hängt, lehnt a2dismod zuerst ab; das Skript versucht es in einer
# zweiten Runde (echter Lauf, nur mit Attrappen: läuft nicht als root, deshalb als Ausschnitt).
AUS_TEIL="$ARBEIT/module-aus.sh"
{
  printf 'set -euo pipefail\nPROBE=0\nAPACHE_MODULE="%s"\nMODULE_AN="%s"\n' "$APACHE_MODULE" "$MODS"
  printf 'sag() { printf "%%s\\n" "$*"; }\nabbruch() { printf "ABBRUCH: %%s\\n" "$*" >&2; exit 1; }\ntu() { "$@"; }\n'
  awk '/^aus_liste=\(\)$/ {an=1} an {print} an && /^done$/ {exit}' "$EINRICHTEN"
} >"$AUS_TEIL"
attrappe a2dismod 'if [ "${!#}" = authn_core ] && [ ! -e "'"$ARBEIT"'/authn-weg" ]; then touch "'"$ARBEIT"'/authn-weg"; exit 1; fi'
leeren
PATH="$ATTRAPPEN:$PATH" bash "$AUS_TEIL" >"$aus" 2>&1
pruefe "Module: zweite Runde für ein abgelehntes Modul läuft durch" [ $? -eq 0 ]
pruefe "Module: authn_core zweimal versucht, status einmal" \
  [ "$(grep -c '^a2dismod -q -f authn_core$' "$PROTOKOLL")" -eq 2 -a "$(grep -c '^a2dismod -q -f status$' "$PROTOKOLL")" -eq 1 ]
attrappe a2dismod 'case "${!#}" in env) exit 1 ;; esac'
leeren
PATH="$ATTRAPPEN:$PATH" bash "$AUS_TEIL" >"$aus" 2>&1
pruefe "Module: bricht ab, wenn eines nie ausgeht" [ $? -ne 0 ]
pruefe "  und nennt es" enthaelt "$aus" '^ABBRUCH: .*: env \(a2dismod'
# Wie Ubuntu: ein „wichtiges“ Modul (env) schaltet a2dismod nur mit -f aus; ohne -f fragt es nach
# und lehnt ohne Eingabe ab.
attrappe a2dismod 'case " $* " in *" -f "*) ;; *) [ "${!#}" = env ] && exit 1 ;; esac'
leeren
PATH="$ATTRAPPEN:$PATH" bash "$AUS_TEIL" >"$aus" 2>&1
pruefe "Module: schaltet ein „wichtiges“ Modul (env) mit -f aus und läuft durch" [ $? -eq 0 ]
pruefe "  und ruft a2dismod für env mit -f" enthaelt "$PROTOKOLL" '^a2dismod -q -f env$'
attrappe a2dismod

# SSH: der echte Lauf des Abschnitts (als Ausschnitt, mit eigenem Ordner statt /etc/ssh/sshd_config.d).
# sshd -t endet mit ATTRAPPE_SSHD_T; sshd -T zeigt die Werte aus ATTRAPPE_SSHD_PW (Vorgabe no).
SSH_TEIL="$ARBEIT/ssh-teil.sh"
{
  printf 'set -euo pipefail\nPROBE=0\nSSHD_ORDNER="%s"\nROOT_SCHLUESSEL_DATEI="%s"\n' "$ARBEIT/sshd.d" "$ARBEIT/schluessel-root"
  awk '/^sag\(\)/ {print} /^abbruch\(\) \{$/,/^}$/ {print} /^schreibe\(\) \{$/,/^}$/ {print}' "$EINRICHTEN"
  awk '/^ssh_datei=/ {an=1} an {print} an && /^fi$/ {exit}' "$EINRICHTEN"
} >"$SSH_TEIL"
printf 'ssh-ed25519 AAAABEISPIEL test\n' >"$ARBEIT/schluessel-root"
attrappe sshd 'case "$1" in
  -t) exit "${ATTRAPPE_SSHD_T:-0}" ;;
  -T) printf "port 22\npasswordauthentication %s\nkbdinteractiveauthentication no\npermitrootlogin without-password\n" "${ATTRAPPE_SSHD_PW:-no}"
      if [ "${ATTRAPPE_SSHD_VIEL:-0}" = 1 ]; then printf "subsystem sftp-%s /usr/lib/openssh/sftp-server\n" $(seq 1 6000); fi ;;
esac'
ssh_lauf() { PATH="$ATTRAPPEN:$PATH" bash "$SSH_TEIL" >"$aus" 2>&1; }
SSHD_D="$ARBEIT/sshd.d"

mkdir -p "$SSHD_D"
leeren
ssh_lauf
pruefe "SSH: läuft durch, wenn sshd -T die Werte zeigt" [ $? -eq 0 ]
pruefe "SSH: schreibt die Datei" enthaelt "$SSHD_D/10-apps.conf" '^PasswordAuthentication no$'
pruefe "SSH: lädt neu und prüft danach mit sshd -T" \
  bash -c 'r=$(grep -n "^systemctl try-reload-or-restart ssh" "$1" | head -1 | cut -d: -f1); t=$(grep -n "^sshd -T" "$1" | tail -1 | cut -d: -f1); [ -n "$r" ] && [ -n "$t" ] && [ "$r" -lt "$t" ]' _ "$PROTOKOLL"
pruefe "SSH: meldet die wirksame Einstellung" enthaelt "$aus" 'wirksam \(sshd -T\)'

# Die Prüfung von sshd -T darf nicht an der Länge der Ausgabe scheitern (grep -q endet beim ersten Treffer).
leeren
ATTRAPPE_SSHD_VIEL=1 ssh_lauf
pruefe "SSH: läuft auch bei langer Ausgabe von sshd -T durch" [ $? -eq 0 ]
pruefe "  ohne Abbruch" enthaelt_nicht "$aus" '^ABBRUCH'
pruefe "SSH: keine Sicherungs-Datei bleibt liegen" [ -z "$(ls -A "$SSHD_D" | grep -v '^10-apps\.conf$')" ]

printf '# alte Fassung\nPasswordAuthentication no\n' >"$SSHD_D/10-apps.conf"
leeren
ATTRAPPE_SSHD_PW=yes ssh_lauf
pruefe "SSH: bricht ab, wenn nach dem Neuladen doch Passwörter gelten" [ $? -ne 0 ]
pruefe "  und nennt die Einstellung" enthaelt "$aus" '^ABBRUCH: .*PasswordAuthentication'
pruefe "  und legt die alte Datei zurück" enthaelt "$SSHD_D/10-apps.conf" '^# alte Fassung$'
pruefe "  und lädt damit neu" [ "$(grep -c '^systemctl try-reload-or-restart ssh' "$PROTOKOLL")" -eq 2 ]
pruefe "  und lässt keine Sicherungs-Datei liegen" [ -z "$(ls -A "$SSHD_D" | grep -v '^10-apps\.conf$')" ]

rm -f "$SSHD_D/10-apps.conf"
leeren
ATTRAPPE_SSHD_PW=yes ssh_lauf
pruefe "SSH: ohne alte Datei wird die neue bei Fehler entfernt" [ $? -ne 0 -a ! -e "$SSHD_D/10-apps.conf" ]

printf '# alte Fassung\n' >"$SSHD_D/10-apps.conf"
leeren
ATTRAPPE_SSHD_T=1 ssh_lauf
pruefe "SSH: bricht ab, wenn sshd -t die Datei ablehnt" [ $? -ne 0 ]
pruefe "  und lädt dann nicht neu" enthaelt_nicht "$PROTOKOLL" '^systemctl '
pruefe "  und legt die alte Datei zurück" enthaelt "$SSHD_D/10-apps.conf" '^# alte Fassung$'
attrappe sshd

# Sicherheits-Updates von selbst (unattended-upgrades), Neustart um NEUSTART_UM.
apt_text() {
  # apt_text DATEI: der Text, den das Skript in /etc/apt/apt.conf.d/DATEI schreibt
  local text
  text="$(awk -v m="/etc/apt/apt.conf.d/$1 644" 'index($0, m) {an=1; next} an && /^EOF$/ {exit} an {print}' "$EINRICHTEN")"
  NEUSTART_UM="$(sed -n 's/^NEUSTART_UM="\(.*\)"$/\1/p' "$EINRICHTEN")" bash -c 'eval "cat <<EOF
$1
EOF"' _ "$text"
}
AUTO="$ARBEIT/20auto-upgrades"
WARTUNG="$ARBEIT/52apps-wartung"
apt_text 20auto-upgrades >"$AUTO"
apt_text 52apps-wartung >"$WARTUNG"
NEUSTART_EINRICHTEN="$(sed -n 's/^NEUSTART_UM="\(.*\)"$/\1/p' "$EINRICHTEN")"
pruefe "Updates: unattended-upgrades steht in der Paketliste" enthaelt "$EINRICHTEN" '^PAKETE=".* unattended-upgrades( |")'
pruefe "Updates: Probelauf schreibt 20auto-upgrades und 52apps-wartung" \
  bash -c 'grep -q "würde schreiben: /etc/apt/apt.conf.d/20auto-upgrades$" "$1" && grep -q "würde schreiben: /etc/apt/apt.conf.d/52apps-wartung$" "$1"' _ "$ARBEIT/aus-einrichten"
pruefe "Updates: Paketlisten täglich auffrischen" enthaelt "$AUTO" '^APT::Periodic::Update-Package-Lists "1";$'
pruefe "Updates: unattended-upgrades läuft täglich" enthaelt "$AUTO" '^APT::Periodic::Unattended-Upgrade "1";$'
# Die Vorgabe von Ubuntu (50unattended-upgrades) nimmt -security aus allen Bereichen, also auch die
# Ausnahmen aus universe. Das Skript darf die Herkunft nicht einschränken.
pruefe "Updates: das Skript schränkt die Herkunft der Updates nicht ein (kein Allowed-Origins, Origins-Pattern)" \
  enthaelt_nicht "$EINRICHTEN" 'Allowed-Origins|Origins-Pattern|Package-Blacklist|Package-Whitelist'
pruefe "Updates: Neustart, wenn nötig" enthaelt "$WARTUNG" '^Unattended-Upgrade::Automatic-Reboot "true";$'
pruefe "Updates: Neustart um NEUSTART_UM ($NEUSTART_EINRICHTEN)" \
  enthaelt "$WARTUNG" "^Unattended-Upgrade::Automatic-Reboot-Time \"$NEUSTART_EINRICHTEN\";\$"
pruefe "Updates: NEUSTART_UM ist eine Uhrzeit" bash -c '[[ "$1" =~ ^[0-2][0-9]:[0-5][0-9]$ ]]' _ "$NEUSTART_EINRICHTEN"
pruefe "server/README.md: nennt die Uhrzeit des Neustarts" enthaelt "$SERVER_ORDNER/README.md" "nachts um $NEUSTART_EINRICHTEN neu"

leeren
ATTRAPPE_INSTALLIERT=1 OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: installierte Fassung (***, dpkg/status) zählt als main" [ $? -eq 0 ]

# Nur die feste Ausnahmeliste darf aus universe kommen; jedes andere Paket nicht, auch keines von PHP.
for paket in apache2 php8.5-mbstring php-cli php-sqlite3 sqlite3; do
  leeren
  ATTRAPPE_UNIVERSE="$paket" OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
    bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
  pruefe "server-einrichten: bricht ab, wenn $paket aus universe käme (auch im Probelauf)" [ $? -ne 0 ]
  pruefe "  und nennt Paket und Bereich" enthaelt "$aus" "^ABBRUCH: .* $paket \\(universe\\)"
  pruefe "  und richtet nichts ein" enthaelt_nicht "$aus" 'apt-get install|a2enmod'
done

# php8.5-fpm und php8.5-intl gibt es auf Ubuntu 26.04 nur in universe (gleiches Quellpaket php8.5 wie
# php8.5-cli aus main). Sie sind als Ausnahme zugelassen, die Ausgabe nennt das.
leeren
ATTRAPPE_UNIVERSE="php8.5-fpm php8.5-intl" OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: php8.5-fpm und php8.5-intl aus universe sind zugelassen (Probelauf läuft durch)" [ $? -eq 0 ]
pruefe "  ohne Abbruch" enthaelt_nicht "$aus" '^ABBRUCH'
for paket in php8.5-fpm php8.5-intl; do
  pruefe "  und nennt die Ausnahme für $paket" enthaelt "$aus" "^  $paket: 1\\.2\\.3-1ubuntu1\\.2 \\(universe, zugelassen: .*\\)\$"
done
pruefe "  und installiert weiter" enthaelt "$aus" 'würde ausführen: env DEBIAN_FRONTEND=noninteractive apt-get install -y -q apache2 php8\.5-fpm '
pruefe "  die übrigen Pakete stehen als main da" enthaelt "$aus" '^  php8\.5-mbstring: 1\.2\.3-1ubuntu1\.2 \(main\)$'

leeren
ATTRAPPE_UNIVERSE="php8.5-fpm php8.5-intl apache2" OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: Ausnahme plus ein anderes Paket aus universe bricht ab" [ $? -ne 0 ]
pruefe "  und nennt nur das andere Paket" \
  bash -c 'grep -Eq "^ABBRUCH: .* apache2 \(universe\)" "$1" && ! grep -Eq "^ABBRUCH: .*php8\.5-(fpm|intl)" "$1"' _ "$aus"
pruefe "  und richtet nichts ein" enthaelt_nicht "$aus" 'apt-get install|a2enmod'

for paket in php8.5-fpm php8.5-intl; do
  leeren
  ATTRAPPE_MULTIVERSE="$paket" OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
    bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
  pruefe "server-einrichten: bricht ab, wenn $paket aus multiverse käme (die Ausnahme gilt nur für universe)" [ $? -ne 0 ]
  pruefe "  und nennt Paket und Bereich" enthaelt "$aus" "^ABBRUCH: .* $paket \\(multiverse\\)"
  pruefe "  und richtet nichts ein" enthaelt_nicht "$aus" 'apt-get install|a2enmod'
done

# Eine fremde Paketquelle, die ihre Pakete ebenfalls „main“ nennt: Es zählt der Ursprung (o=Ubuntu), nicht der Name.
for paket in apache2 php8.5-fpm; do
  leeren
  ATTRAPPE_FREMD="$paket" OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
    bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
  pruefe "server-einrichten: bricht ab, wenn $paket aus einer fremden Quelle mit Bereich main käme (auch im Probelauf)" [ $? -ne 0 ]
  pruefe "  und nennt Paket und Ursprung" enthaelt "$aus" "^ABBRUCH: .* $paket \\(main \\(Ursprung Fremd\\)\\)"
  pruefe "  und richtet nichts ein" enthaelt_nicht "$aus" 'apt-get install|a2enmod'
done
leeren
ATTRAPPE_FREMD=apache2 ATTRAPPE_FREMD_URSPRUNG=Ubuntu OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: eine Quelle mit Ursprung Ubuntu (etwa ein Spiegel) zählt als main" [ $? -eq 0 ]
pruefe "  und nennt apache2 als main" enthaelt "$aus" '^  apache2: 1\.2\.3-1ubuntu1\.2 \(main\)$'
leeren
ATTRAPPE_FREMD=apache2 ATTRAPPE_FREMD_URSPRUNG= OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: bricht ab, wenn der Ursprung einer Quelle fehlt" [ $? -ne 0 ]
pruefe "  und sagt es" enthaelt "$aus" "^ABBRUCH: .* apache2 \\(main \\(Ursprung unbekannt\\)\\)"

leeren
printf 'ID=debian\nVERSION_ID="13"\n' >"$ARBEIT/os-fremd"
OS_RELEASE_DATEI="$ARBEIT/os-fremd" bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: bricht auf einem anderen System ab" [ $? -ne 0 ]

leeren
ATTRAPPE_OHNE_PAKET=apache2 OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten: meldet ein fehlendes Paket" enthaelt "$aus" 'apache2: NICHT in den Paketquellen'

leeren
bash "$SERVER_ORDNER/remote/app-anlegen.sh" --probe --name beispiel-app --domain app.example.org >"$aus" 2>&1
pruefe "app-anlegen: Probelauf läuft durch" [ $? -eq 0 ]
pruefe "app-anlegen: Probelauf ändert nichts" enthaelt_nicht "$PROTOKOLL" '^(systemctl|useradd|a2en|a2dis|apache2ctl)'
pruefe "app-anlegen: Datenbank-Ordner liegt neben dem Code" enthaelt "$aus" '/srv/apps/beispiel-app/data'
pruefe "app-anlegen: Ordner der Kita liegt neben dem Code" enthaelt "$aus" 'install -d -m 755 -o root -g root /srv/apps/beispiel-app/kita$'

# Am Ende des echten Laufs: ohne HTTPS-Zertifikat ein Fehler (nicht rc 0), mit der Zeile aus dem
# Fehlerprotokoll von Apache. Der echte Lauf braucht root, deshalb als Ausschnitt (zertifikat_pruefen).
ZERT_TEIL="$ARBEIT/zertifikat-teil.sh"
{
  printf 'set -euo pipefail\nDOMAIN=app.example.org\nZERTIFIKAT_WARTEN=120\nAPACHE_FEHLER_DATEI="%s"\n' "$ARBEIT/apache-error.log"
  awk '/^sag\(\)/ {print} /^abbruch\(\) \{$/,/^}$/ {print} /^zertifikat_pruefen\(\) \{$/,/^}$/ {print}' "$SERVER_ORDNER/remote/app-anlegen.sh"
  printf 'zertifikat_pruefen "$1"\necho "danach weiter"\n'
} >"$ZERT_TEIL"
cat >"$ARBEIT/apache-error.log" <<'EOF'
[Tue Dec 08 12:13:01.000000 2026] [md:warn] [pid 1] AH10046: andere.example.org: something else
[Tue Dec 08 12:14:02.000000 2026] [md:error] [pid 1] (22)Invalid argument: AH10301: No contact information is available for MD app.example.org. Configure one using the MDContactEmail or ServerAdmin directive.
[Tue Dec 08 12:14:03.000000 2026] [core:notice] [pid 1] AH00094: Command line: '/usr/sbin/apache2'
EOF
bash "$ZERT_TEIL" "$ARBEIT/gibt-es-nicht.pem" >"$aus" 2>&1
pruefe "app-anlegen: ohne Zertifikat ein Fehler (nicht rc 0)" [ $? -ne 0 ]
pruefe "  und sagt es" enthaelt "$aus" '^ABBRUCH: Kein HTTPS-Zertifikat für app\.example\.org'
pruefe "  und nennt die Zeile aus dem Fehlerprotokoll" enthaelt "$aus" 'Fehlerprotokoll von Apache: .*No contact information is available for MD app\.example\.org'
pruefe "  nur die Zeile zur Adresse" enthaelt_nicht "$aus" 'andere\.example\.org|AH00094'
pruefe "  und geht nicht weiter" enthaelt_nicht "$aus" 'danach weiter'
rm -f "$ARBEIT/apache-error.log"
bash "$ZERT_TEIL" "$ARBEIT/gibt-es-nicht.pem" >"$aus" 2>&1
pruefe "app-anlegen: ohne Zertifikat und ohne Fehlerprotokoll: auch ein Fehler" [ $? -ne 0 ]
pruefe "  und sagt, dass im Protokoll nichts steht" enthaelt "$aus" 'keine Zeile zu app\.example\.org'
printf 'ZERTIFIKAT' >"$ARBEIT/pubcert.pem"
bash "$ZERT_TEIL" "$ARBEIT/pubcert.pem" >"$aus" 2>&1
pruefe "app-anlegen: mit Zertifikat läuft es durch" [ $? -eq 0 ]
pruefe "  und sagt es" enthaelt "$aus" 'HTTPS-Zertifikat für app\.example\.org: da\.'
pruefe "app-anlegen: prüft das Zertifikat am Ende des echten Laufs" \
  enthaelt "$SERVER_ORDNER/remote/app-anlegen.sh" '^    zertifikat_pruefen "\$zertifikat"$'

# Eine Adresse gehört nur zu einer App: steht sie schon in der Apache-Datei einer anderen, Abbruch.
mkdir -p "$ARBEIT/apache/sites-available"
printf 'MDomain app.example.org\n<VirtualHost *:443>\n\tServerName app.example.org\n</VirtualHost>\n' \
  >"$ARBEIT/apache/sites-available/app-andere.conf"
leeren
APACHE_ORDNER="$ARBEIT/apache" bash "$SERVER_ORDNER/remote/app-anlegen.sh" --probe --name beispiel-app --domain app.example.org >"$aus" 2>&1
pruefe "app-anlegen: bricht ab, wenn die Adresse schon einer anderen App gehört" [ $? -ne 0 ]
pruefe "  und nennt die Datei der anderen App" enthaelt "$aus" 'app-andere\.conf'
leeren
APACHE_ORDNER="$ARBEIT/apache" bash "$SERVER_ORDNER/remote/app-anlegen.sh" --probe --name beispiel-app --domain appxexample.org >"$aus" 2>&1
pruefe "app-anlegen: eine ähnliche Adresse ist keine gleiche (Punkt ist kein Platzhalter)" [ $? -eq 0 ]
leeren
APACHE_ORDNER="$ARBEIT/apache" bash "$SERVER_ORDNER/remote/app-anlegen.sh" --probe --name andere --domain app.example.org >"$aus" 2>&1
pruefe "app-anlegen: die eigene Datei zählt nicht als andere App" [ $? -eq 0 ]

for boese in '../x' 'Gross' 'a' 'mit leer'; do
  leeren
  mkdir -p "$ARBEIT/systemd-boese"
  SYSTEMD_ORDNER="$ARBEIT/systemd-boese" \
    bash "$SERVER_ORDNER/remote/app-anlegen.sh" --probe --name "$boese" --domain app.example.org >"$aus" 2>&1
  pruefe "app-anlegen: lehnt den Namen ab: $boese" [ $? -ne 0 ]
  pruefe "app-anlegen: kein Zeitplan für den Namen: $boese" enthaelt_nicht "$aus" 'taeglich|würde schreiben'
  pruefe "app-anlegen: keine Datei für den Namen: $boese" [ -z "$(ls -A "$ARBEIT/systemd-boese")" ]
done

# ---------------------------------------------------------------------------
echo "Täglicher Lauf je App"

ANLEGEN="$SERVER_ORDNER/remote/app-anlegen.sh"
leeren
SYSTEMD_ORDNER="$ARBEIT/systemd" bash "$ANLEGEN" --probe --name beispiel-app --domain app.example.org >"$aus" 2>&1
pruefe "Zeitplan: Probelauf läuft durch" [ $? -eq 0 ]
cp "$aus" "$ARBEIT/aus-seite"
pruefe "Zeitplan: Probelauf ändert nichts" enthaelt_nicht "$PROTOKOLL" '^(systemctl|useradd)'
pruefe "Zeitplan: Probelauf legt keine Datei an" [ ! -e "$ARBEIT/systemd" ]
pruefe "Zeitplan: schreibt den Dienst der App" enthaelt "$aus" "würde schreiben: $ARBEIT/systemd/app-beispiel-app-taeglich\.service$"
pruefe "Zeitplan: schreibt den Timer der App" enthaelt "$aus" "würde schreiben: $ARBEIT/systemd/app-beispiel-app-taeglich\.timer$"
pruefe "Zeitplan: lädt systemd neu" enthaelt "$aus" 'würde ausführen: systemctl daemon-reload$'
pruefe "Zeitplan: schaltet den Timer ein" enthaelt "$aus" 'würde ausführen: systemctl enable --now app-beispiel-app-taeglich\.timer$'

# Die Texte von Dienst, Timer und PHP-Bereich aus dem Skript lösen und mit den
# Werten der Beispiel-App füllen (wie es das Skript selbst tut).
TAEGLICH_UM="$(sed -n 's/^TAEGLICH_UM="\(.*\)"$/\1/p' "$ANLEGEN")"
ANFRAGE_MB="$(sed -n 's/^ANFRAGE_MB=\([0-9]*\)$/\1/p' "$ANLEGEN")"
PHP_FEHLER_DATEI="$(sed -n 's/^PHP_FEHLER_DATEI="\(.*\)"$/\1/p' "$ANLEGEN")"
FEHLER_TAGE="$(sed -n 's/^FEHLER_TAGE=\([0-9]*\)$/\1/p' "$ANLEGEN")"
pruefe "Zeitplan: die Uhrzeit steht an einer Stelle (TAEGLICH_UM)" [ "$TAEGLICH_UM" = "04:10" ]
pruefe "Zeitplan: „04:10“ steht nur einmal im Skript" [ "$(grep -c '04:10' "$ANLEGEN")" = 1 ]
NEUSTART="$(sed -n 's/^NEUSTART_UM="\(.*\)"$/\1/p' "$SERVER_ORDNER/remote/server-einrichten.sh")"
SICHERUNG_UM="$(sed -n 's/^OnCalendar=\*-\*-\* \([0-9:]*\):00$/\1/p' "$SERVER_ORDNER/remote/server-einrichten.sh")"
pruefe "Zeitplan: nach der Sicherung ($SICHERUNG_UM) und dem Neustart ($NEUSTART)" \
  [ -n "$NEUSTART" -a -n "$SICHERUNG_UM" ]
pruefe "Zeitplan: läuft später als Sicherung und Neustart" \
  bash -c '[[ "$1" > "$2" && "$1" > "$3" ]]' _ "$TAEGLICH_UM" "$SICHERUNG_UM" "$NEUSTART"
fuellen() {
  # fuellen MUSTER: den Text zwischen der Zeile mit MUSTER und EOF, mit den Werten der Beispiel-App
  local text
  text="$(awk -v m="$1" 'index($0, m) {an=1; next} an && /^EOF$/ {exit} an {print}' "$ANLEGEN")"
  NAME=beispiel-app BENUTZER=app-beispiel-app BASIS=/srv/apps/beispiel-app ZEITZONE=Europe/Berlin TAEGLICH_UM="$TAEGLICH_UM" \
    DOMAIN=app.example.org WEBROOT=public ANFRAGE_MB="$ANFRAGE_MB" PHP_FEHLER_DATEI="$PHP_FEHLER_DATEI" FEHLER_TAGE="$FEHLER_TAGE" \
    bash -c 'eval "cat <<EOF
$1
EOF"' _ "$text"
}
mkdir -p "$ARBEIT/systemd"
DIENST="$ARBEIT/systemd/app-beispiel-app-taeglich.service"
TIMER="$ARBEIT/systemd/app-beispiel-app-taeglich.timer"
POOL="$ARBEIT/pool.conf"
fuellen '-taeglich.service" 644' >"$DIENST"
fuellen '-taeglich.timer" 644' >"$TIMER"
fuellen 'pool.d/$BENUTZER.conf" 644' >"$POOL"
pruefe "Zeitplan: Dienst und Timer lassen sich lösen" [ -s "$DIENST" -a -s "$TIMER" -a -s "$POOL" ]

pruefe "HTTPS-Zertifikat: das Warten endet auch, wenn es schon freigeschaltet ist" \
  bash -c 'awk "/while .*ZERTIFIKAT_WARTEN/ { g = 1 } g && /done/ { exit } g" "$1" | grep -qF "if [ -s \"\$zertifikat\" ]; then break; fi"' _ "$ANLEGEN"
warten="$(sed -n 's/^process_control_timeout = \([0-9]*\)s$/\1/p' "$ANLEGEN")"
pruefzeit="$(sed -n 's/.*curl .*-m \([0-9]*\).*/\1/p' "$SERVER_ORDNER/einspielen.sh" | sort -n | head -1)"
pruefe "PHP neu laden: laufende Anfragen dürfen fertig werden, aber kürzer, als einspielen.sh auf die Seite wartet" \
  [ "${warten:-0}" -ge 10 -a "${warten:-99}" -lt "${pruefzeit:-0}" ]

# Grenzen je Anfrage (PHP-Bereich und Apache) und die PHP-Fehlerdatei.
SEITE="$ARBEIT/app-beispiel-app.conf"
LOGROTATE="$ARBEIT/logrotate"
# Die Seite schreibt seite_text() im Skript; hier gelöst und mit den Werten der Beispiel-App gefüllt.
# seite_fuellen 0: mit HTTPS (Vorgabe), seite_fuellen 1: nur HTTP (--ohne-zertifikat).
SEITE_TEXT="$(awk '/^seite_text\(\) \{$/,/^}$/' "$ANLEGEN")"
seite_fuellen() {
  OHNE_ZERTIFIKAT="$1" NAME=beispiel-app BENUTZER=app-beispiel-app BASIS=/srv/apps/beispiel-app \
    DOMAIN=app.example.org WEBROOT=public ANFRAGE_MB="$ANFRAGE_MB" bash -c "$SEITE_TEXT
seite_text"
}
seite_fuellen 0 >"$SEITE"
fuellen '/etc/logrotate.d/$BENUTZER" 644' >"$LOGROTATE"
pruefe "Grenzen: Werte stehen oben im Skript (2 MB, php-fehler.log, 14 Tage)" [ "$ANFRAGE_MB" = 2 -a "$PHP_FEHLER_DATEI" = php-fehler.log -a "$FEHLER_TAGE" = 14 ]
pruefe "PHP-Bereich: eine Anfrage höchstens 60 s" enthaelt "$POOL" '^request_terminate_timeout = 60s$'
pruefe "PHP-Bereich: Prozesse werden regelmäßig frisch gestartet" enthaelt "$POOL" '^pm\.max_requests = [0-9]+$'
pruefe "PHP-Bereich: Anfrage höchstens 2M" enthaelt "$POOL" '^php_admin_value\[post_max_size\] = 2M$'
pruefe "PHP-Bereich: Upload höchstens 1M (Logo 500 KB passt)" enthaelt "$POOL" '^php_admin_value\[upload_max_filesize\] = 1M$'
pruefe "PHP-Bereich: Fehler in eine Datei im Datenordner" enthaelt "$POOL" '^php_admin_value\[error_log\] = /srv/apps/beispiel-app/data/php-fehler\.log$'
pruefe "PHP-Bereich: nicht die Fehlerdatei der App selbst (fehler.log)" enthaelt_nicht "$POOL" 'data/fehler\.log'
pruefe "logrotate: die PHP-Fehlerdatei der App" enthaelt "$LOGROTATE" '^/srv/apps/beispiel-app/data/php-fehler\.log \{$'
pruefe "logrotate: als Benutzer der App" enthaelt "$LOGROTATE" '^	su app-beispiel-app app-beispiel-app$'
pruefe "logrotate: nach 14 Tagen weg" enthaelt "$LOGROTATE" '^	maxage 14$'
pruefe "server-einrichten: logrotate kommt mit den Paketen" enthaelt "$SERVER_ORDNER/remote/server-einrichten.sh" '^PAKETE=".* logrotate '
EINRICHTEN="$SERVER_ORDNER/remote/server-einrichten.sh"
pruefe "Protokoll des Servers: 14 Tage" enthaelt "$EINRICHTEN" '^JOURNAL_TAGE=14$'
pruefe "Protokoll des Servers: MaxRetentionSec aus JOURNAL_TAGE" enthaelt "$EINRICHTEN" '^MaxRetentionSec=\$\{JOURNAL_TAGE\}day$'
pruefe "  jeden Tag eine neue Datei, sonst griffe die Frist erst später" enthaelt "$EINRICHTEN" '^MaxFileSec=1day$'
pruefe "PHP-Fehlerdatei: logrotate dreht auch eine leere (sonst prüft es maxage nicht)" \
  bash -c 'grep -qE "^[[:space:]]ifempty$" "$1" && ! grep -q notifempty "$1"' _ "$SERVER_ORDNER/remote/app-anlegen.sh"

# Die Apache-Datei der App (sites-available/app-NAME.conf), mit den Werten der Beispiel-App.
pruefe "Apache: die Datei der App lässt sich lösen" [ -s "$SEITE" ]
pruefe "Apache: Probelauf nennt die Datei unter sites-available" \
  enthaelt "$ARBEIT/aus-seite" 'würde schreiben: /etc/apache2/sites-available/app-beispiel-app\.conf$'
pruefe "Apache: Zertifikat über mod_md für die Adresse" enthaelt "$SEITE" '^MDomain app\.example\.org$'
pruefe "Apache: HTTP-Seite der Adresse" enthaelt "$SEITE" '^<VirtualHost \*:80>$'
pruefe "Apache: HTTP leitet auf HTTPS um" enthaelt "$SEITE" '^	Redirect permanent / https://app\.example\.org/$'
pruefe "Apache: HTTPS-Seite der Adresse" enthaelt "$SEITE" '^<VirtualHost \*:443>$'
pruefe "Apache: zwei Seiten, beide mit dem Namen der Adresse" [ "$(grep -c '^	ServerName app\.example\.org$' "$SEITE")" = 2 ]
pruefe "Apache: TLS an" enthaelt "$SEITE" '^	SSLEngine on$'
pruefe "Apache: kein eigenes Zertifikat (mod_md, kein Certbot)" enthaelt_nicht "$SEITE" 'SSLCertificate|letsencrypt/live|certbot'
pruefe "Apache: HSTS" enthaelt "$SEITE" '^	Header always set Strict-Transport-Security "max-age=[0-9]{8,}"$'
pruefe "Apache: HSTS nur einmal (die der App wird ersetzt, nicht ergänzt)" \
  bash -c '[ "$(grep -c "Strict-Transport-Security" "$1")" -eq 2 ] && grep -q "^	Header onsuccess unset Strict-Transport-Security$" "$1" && ! grep -Eq "Header (always )?(add|append|merge) Strict" "$1"' _ "$SEITE"
# nosniff auch für die festen Dateien in public/ (CSS, JS, robots.txt), die Apache ohne PHP ausliefert.
# Die App sendet die Kopfzeile auch: Sie soll genau einmal ankommen (ersetzt, nicht ergänzt).
nosniff_pruefen() {
  pruefe "Apache ($2): nosniff für jede Datei" enthaelt "$1" '^	Header always set X-Content-Type-Options "nosniff"$'
  pruefe "Apache ($2): nosniff nur einmal (die der App wird ersetzt, nicht ergänzt)" \
    bash -c '[ "$(grep -c "X-Content-Type-Options" "$1")" -eq 2 ] && grep -q "^	Header onsuccess unset X-Content-Type-Options$" "$1" && ! grep -Eq "Header (always )?(add|append|merge) X-Content" "$1"' _ "$1"
}
nosniff_pruefen "$SEITE" "mit HTTPS"
pruefe "Apache: im Netz nur public/" enthaelt "$SEITE" '^	DocumentRoot /srv/apps/beispiel-app/app/public$'
pruefe "Apache: Rechte nur für public/" [ "$(grep -c 'Require all granted' "$SEITE")" = 1 ]
pruefe "Apache: der Ordner-Abschnitt ist public/" enthaelt "$SEITE" '^	<Directory /srv/apps/beispiel-app/app/public>$'
pruefe "Apache: keine .htaccess, kein Ordner-Verzeichnis" \
  bash -c 'grep -q "^		AllowOverride None$" "$1" && grep -q "^		Options None$" "$1"' _ "$SEITE"
pruefe "Apache: Adressen ohne Datei gehen an index.php" enthaelt "$SEITE" '^		FallbackResource /index\.php$'
pruefe "Apache: PHP über den Socket der App" \
  enthaelt "$SEITE" '^			SetHandler "proxy:unix:/run/php/app-beispiel-app\.sock\|fcgi://app-beispiel-app/"$'
pruefe "Apache: Socket wie im PHP-Bereich" enthaelt "$POOL" '^listen = /run/php/app-beispiel-app\.sock$'
pruefe "Apache: nur Dateien mit .php gehen an PHP" enthaelt "$SEITE" '^	<FilesMatch "\\\.php\$">$'
pruefe "PHP-Bereich: der Socket gehört dem Webserver (www-data)" \
  bash -c 'grep -q "^listen.owner = www-data$" "$1" && grep -q "^listen.group = www-data$" "$1" && grep -q "^listen.mode = 0660$" "$1"' _ "$POOL"
pruefe "Apache: Anfragen höchstens 2 MB (LimitRequestBody)" enthaelt "$SEITE" '^	LimitRequestBody 2097152$'
pruefe "Apache: kein Zugriffsprotokoll (keine CustomLog-Zeile)" enthaelt_nicht "$SEITE" 'CustomLog|TransferLog'
pruefe "Apache: kein eigenes Protokoll je App" enthaelt_nicht "$SEITE" 'ErrorLog|LogLevel'
pruefe "Apache: fremde Adresse im Host-Kopf wird abgelehnt" \
  bash -c 'grep -q "^	RewriteCond %{HTTP_HOST} !=app\.example\.org \[NC\]$" "$1" && grep -q "^	RewriteRule \^ - \[F\]$" "$1"' _ "$SEITE"
pruefe "Apache: kein mod_php" enthaelt_nicht "$SEITE" 'php_value|php_flag|php_admin'

# Die Einstellung für alle Apps (conf-available/apps.conf), mit und ohne Mail-Adresse.
APPS_CONF_TEXT="$(awk '/^\{$/ {buf = ""; an = 1} an {buf = buf $0 "\n"} /^\} \| schreibe \/etc\/apache2\/conf-available\/apps\.conf 644$/ {printf "%s", buf; exit}' "$EINRICHTEN" | sed '$ s/^} |.*/}/')"
APPS_CONF="$ARBEIT/apps.conf"
MAIL="$TEST_MAIL" bash -c "$APPS_CONF_TEXT" >"$APPS_CONF"
pruefe "Apache für alle Apps: die Einstellung lässt sich lösen" [ -s "$APPS_CONF" ]
pruefe "Apache für alle Apps: Bedingungen von Let's Encrypt angenommen" enthaelt "$APPS_CONF" '^MDCertificateAgreement accepted$'
pruefe "Apache für alle Apps: die Kontakt-Adresse für Let's Encrypt (MAIL)" enthaelt "$APPS_CONF" '^MDContactEmail technik@example\.org$'
# Ohne MAIL keine Zeile MDContactEmail (nur auf einem Testserver ohne Zertifikat; sonst bricht das Skript vorher ab).
MAIL="" bash -c "$APPS_CONF_TEXT" >"$ARBEIT/apps-ohne-mail.conf"
pruefe "Apache für alle Apps: ohne MAIL keine leere Zeile MDContactEmail" enthaelt_nicht "$ARBEIT/apps-ohne-mail.conf" '^MDContactEmail'
pruefe "Apache für alle Apps: Fristen für Handschlag, Kopfzeilen und Inhalt" enthaelt "$APPS_CONF" '^RequestReadTimeout handshake=10 header=10 body=30$'
pruefe "Apache für alle Apps: auf eine Antwort höchstens 2 min" enthaelt "$APPS_CONF" '^Timeout 120$'
pruefe "Apache für alle Apps: kein Zugriffsprotokoll" enthaelt_nicht "$APPS_CONF" 'CustomLog|TransferLog'
# Ubuntu startet Apache mit ProtectSystem=full: /etc ist für Apache schreibgeschützt, mod_md braucht
# einen beschreibbaren Speicher, sonst startet Apache nicht (configtest meldet trotzdem Syntax OK).
MD_SPEICHER="$(sed -n 's/^MDStoreDir \(.*\)$/\1/p' "$APPS_CONF")"
pruefe "Apache für alle Apps: Zertifikatsspeicher von mod_md nicht unter /etc ($MD_SPEICHER)" \
  bash -c '[[ "$1" == /* && "$1" != /etc && "$1" != /etc/* ]]' _ "$MD_SPEICHER"
pruefe "Apache für alle Apps: app-anlegen.sh wartet im selben Zertifikatsspeicher wie apps.conf" \
  bash -c 'grep -qxF "MD_ORDNER=\"\${MD_ORDNER:-$1}\"" "$2" && grep -qF "zertifikat=\"\$MD_ORDNER/domains/\$DOMAIN/pubcert.pem\"" "$2" && grep -qF "\$MD_ORDNER/staging/\$DOMAIN/pubcert.pem" "$2" && ! grep -q "APACHE_ORDNER/md/" "$2"' _ "$MD_SPEICHER" "$ANLEGEN"
NEULADEN_UM="$(sed -n 's/^NEULADEN_UM="\(.*\)"$/\1/p' "$EINRICHTEN")"
pruefe "Neuladen von Apache: nach dem täglichen Lauf der Apps ($TAEGLICH_UM)" \
  bash -c '[[ -n "$1" && "$1" > "$2" ]]' _ "$NEULADEN_UM" "$TAEGLICH_UM"
pruefe "server/README.md: nennt die Uhrzeit des Neuladens" enthaelt "$SERVER_ORDNER/README.md" "$NEULADEN_UM"

# Mit einem Apache auf diesem Rechner: Syntax der Datei der App (apachectl configtest).
# mod_md gibt es dort meist nicht; die MD-Zeilen fallen dann weg, TLS bekommt ein Wegwerf-Zertifikat.
HTTPD="$(command -v apache2 || command -v httpd || true)"
MODULE=""
for ordner in /usr/lib/apache2/modules /usr/libexec/apache2 /usr/lib64/httpd/modules /opt/homebrew/lib/httpd/modules; do
  [ -f "$ordner/mod_proxy_fcgi.so" ] && MODULE="$ordner" && break
done
# apache_configtest DATEI NAME: die Seite DATEI mit apps.conf durch configtest.
apache_configtest() {
local seite_datei="$1" name="$2"
if [ -n "$HTTPD" ] && [ -n "$MODULE" ] && command -v openssl >/dev/null 2>&1; then
  CT="$ARBEIT/configtest-$name"
  mkdir -p "$CT/srv/apps/beispiel-app/app/public"
  openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=app.example.org' \
    -keyout "$CT/key.pem" -out "$CT/cert.pem" >/dev/null 2>&1
  {
    printf 'ServerRoot "%s"\nListen 127.0.0.1:18080\nListen 127.0.0.1:18443\nPidFile "%s/httpd.pid"\nErrorLog "%s/error.log"\n' "$CT" "$CT" "$CT"
    # Nur die Module, die server-einrichten.sh anlässt (APACHE_MODULE), dazu die bei Ubuntu fest eingebauten.
    for m in unixd watchdog $APACHE_MODULE; do
      if [ -f "$MODULE/mod_$m.so" ]; then
        printf 'LoadModule %s_module "%s/mod_%s.so"\n' "$m" "$MODULE" "$m"
      else
        printf '%s ' "$m" >>"$CT/fehlende-module"
      fi
    done
    printf 'SSLCertificateFile "%s/cert.pem"\nSSLCertificateKeyFile "%s/key.pem"\n' "$CT" "$CT"
    if [ -f "$MODULE/mod_md.so" ]; then
      sed "s|^MDStoreDir .*|MDStoreDir $CT/md|" "$APPS_CONF"
    else
      grep -v '^MD' "$APPS_CONF"
    fi
    if [ -f "$MODULE/mod_md.so" ]; then cat "$seite_datei"; else grep -v '^MD' "$seite_datei"; fi
  } | sed -e "s|/srv/apps/|$CT/srv/apps/|g" -e 's/^<VirtualHost \*:80>/<VirtualHost 127.0.0.1:18080>/' \
    -e 's/^<VirtualHost \*:443>/<VirtualHost 127.0.0.1:18443>/' >"$CT/httpd.conf"
  "$HTTPD" -t -f "$CT/httpd.conf" >"$CT/aus" 2>&1
  ergebnis=$?
  pruefe "Apache auf diesem Rechner: configtest der Datei der App, $name ($HTTPD)" [ "$ergebnis" -eq 0 ]
  [ "$ergebnis" -eq 0 ] || sed 's/^/         /' "$CT/aus"
  if [ -s "$CT/fehlende-module" ]; then
    echo "  Hinweis: auf diesem Rechner fehlen die Module: $(cat "$CT/fehlende-module")"
  fi
  if [ ! -f "$MODULE/mod_md.so" ]; then
    echo "  Hinweis: ohne mod_md geprüft (die MD-Zeilen prüft erst apache2ctl configtest am Server)"
  fi
else
  echo "  Hinweis: kein Apache auf diesem Rechner, configtest bleibt für den Server"
fi
}
apache_configtest "$SEITE" https

# ---------------------------------------------------------------------------
echo "Testserver ohne Zertifikat (--ohne-zertifikat)"

WARNSATZ='Ohne Zertifikat: Passwörter gehen unverschlüsselt durchs Netz\. Nur für Testdaten\.'

# Die Seite nur für HTTP: Port 80, kein MDomain, keine Umleitung, kein *:443.
SEITE_HTTP="$ARBEIT/app-beispiel-app-http.conf"
seite_fuellen 1 >"$SEITE_HTTP"
pruefe "ohne Zertifikat: die Seite lässt sich lösen" [ -s "$SEITE_HTTP" ]
pruefe "ohne Zertifikat: Seite auf Port 80" enthaelt "$SEITE_HTTP" '^<VirtualHost \*:80>$'
pruefe "ohne Zertifikat: nur eine Seite, mit dem Namen der Adresse" \
  [ "$(grep -c '^<VirtualHost' "$SEITE_HTTP")" = 1 -a "$(grep -c '^	ServerName app\.example\.org$' "$SEITE_HTTP")" = 1 ]
pruefe "ohne Zertifikat: kein MDomain" enthaelt_nicht "$SEITE_HTTP" '^[[:space:]]*MDomain'
pruefe "ohne Zertifikat: keine Umleitung" enthaelt_nicht "$SEITE_HTTP" 'Redirect|https://'
pruefe "ohne Zertifikat: kein *:443, kein TLS, kein HSTS" enthaelt_nicht "$SEITE_HTTP" ':443|SSLEngine|Strict-Transport-Security'
pruefe "ohne Zertifikat: die Seite sagt, dass sie nur für Testdaten ist" enthaelt "$SEITE_HTTP" '^# .*OHNE Zertifikat.*nur für Testdaten'
# Ab „Nur diese Adresse“ sind beide Seiten gleich: Host-Kopf, public/, PHP, Grenzen.
pruefe "ohne Zertifikat: dieselben Regeln wie mit HTTPS (Host-Kopf, public/, PHP, 2 MB)" \
  bash -c 'diff <(sed -n "/# Nur diese Adresse/,\$p" "$1") <(sed -n "/# Nur diese Adresse/,\$p" "$2") >/dev/null && grep -q "^	DocumentRoot /srv/apps/beispiel-app/app/public$" "$2" && grep -q "^	LimitRequestBody 2097152$" "$2"' _ "$SEITE" "$SEITE_HTTP"
nosniff_pruefen "$SEITE_HTTP" "ohne Zertifikat"
apache_configtest "$SEITE_HTTP" http

# app-anlegen.sh: Probelauf mit der Option; ein zweiter Lauf ohne sie schreibt wieder die Seite mit HTTPS.
APACHE_HTTP="$ARBEIT/apache-http"
mkdir -p "$APACHE_HTTP/sites-available"
cp "$SEITE_HTTP" "$APACHE_HTTP/sites-available/app-beispiel-app.conf"
leeren
APACHE_ORDNER="$APACHE_HTTP" bash "$ANLEGEN" --probe --ohne-zertifikat --name beispiel-app --domain app.example.org >"$aus" 2>&1
pruefe "app-anlegen --ohne-zertifikat: Probelauf läuft durch" [ $? -eq 0 ]
pruefe "  und zeigt den Warnsatz" enthaelt "$aus" "$WARNSATZ"
pruefe "  nennt die Adresse mit http://" enthaelt "$aus" 'App "beispiel-app" unter http://app\.example\.org$'
pruefe "  die Seite nur für HTTP steht schon so da (mehrfach startbar)" \
  enthaelt "$aus" "unverändert: $APACHE_HTTP/sites-available/app-beispiel-app\.conf$"
leeren
APACHE_ORDNER="$APACHE_HTTP" bash "$ANLEGEN" --probe --name beispiel-app --domain app.example.org >"$aus" 2>&1
pruefe "app-anlegen ohne die Option: schreibt wieder die Seite (mit HTTPS)" \
  enthaelt "$aus" "würde schreiben: $APACHE_HTTP/sites-available/app-beispiel-app\.conf$"
pruefe "  ohne Warnsatz, mit https://" bash -c '! grep -q "Ohne Zertifikat" "$1" && grep -q "unter https://app\.example\.org$" "$1"' _ "$aus"
# Der echte Lauf braucht root, deshalb am Text: ohne Zertifikat kein Warten und keine Prüfung.
pruefe "app-anlegen --ohne-zertifikat: wartet nicht auf ein Zertifikat" \
  enthaelt "$ANLEGEN" '^  if \[ "\$OHNE_ZERTIFIKAT" != 1 \] && \[ ! -s "\$zertifikat" \]; then$'
pruefe "app-anlegen --ohne-zertifikat: prüft kein Zertifikat (zertifikat_pruefen nur ohne die Option)" \
  bash -c 'awk "/^  if \\[ \"\\\$OHNE_ZERTIFIKAT\" = 1 \\]; then\$/ {an=1} an && /^  else\$/ {sonst=1} an && /zertifikat_pruefen/ {print sonst+0; exit}" "$1" | grep -qx 1' _ "$ANLEGEN"

# server-einrichten.sh: --mail ist mit der Option nicht Pflicht.
leeren
OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" bash "$EINRICHTEN" --probe --ohne-zertifikat >"$aus" 2>&1
pruefe "server-einrichten --ohne-zertifikat: Probelauf läuft ohne --mail durch" [ $? -eq 0 ]
pruefe "  und zeigt den Warnsatz" enthaelt "$aus" "$WARNSATZ"
pruefe "  und ändert nichts" enthaelt_nicht "$PROTOKOLL" '^(apt-get|systemctl|ufw|useradd|timedatectl set|a2en|a2dis|apache2ctl)'
leeren
OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" bash "$EINRICHTEN" --probe --ohne-zertifikat --mail = >"$aus" 2>&1
pruefe "server-einrichten --ohne-zertifikat: eine ungültige Adresse bleibt ein Fehler" [ $? -ne 0 ]
leeren
OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" bash "$EINRICHTEN" --probe --mail "$TEST_MAIL" >"$aus" 2>&1
pruefe "server-einrichten ohne die Option: kein Warnsatz" enthaelt_nicht "$aus" 'Ohne Zertifikat'

# einrichten.sh: ohne MAIL mit der Option kein Abbruch; die Option geht an beide Server-Skripte.
for angabe in --probe "" --nur-app; do
  leeren
  # shellcheck disable=SC2086  # eine leere Angabe soll wegfallen
  bash "$SERVER_ORDNER/einrichten.sh" --ziel "$ZIEL_OHNE_MAIL" --ohne-zertifikat $angabe >"$aus" 2>&1 </dev/null
  pruefe "einrichten --ohne-zertifikat ohne MAIL läuft durch (${angabe:-echter Lauf})" [ $? -eq 0 ]
  pruefe "  und zeigt den Warnsatz" enthaelt "$aus" "$WARNSATZ"
  pruefe "  app-anlegen.sh bekommt --ohne-zertifikat" enthaelt "$PROTOKOLL" '^ssh .*bash -s -- .*--name beispiel-app .*--ohne-zertifikat$'
  pruefe "  ohne --mail" enthaelt_nicht "$PROTOKOLL" '--mail'
  if [ "$angabe" != --nur-app ]; then
    pruefe "  server-einrichten.sh bekommt die Option" enthaelt "$PROTOKOLL" "^ssh .*bash -s -- ${angabe:+$angabe }--ohne-zertifikat\$"
  fi
done
leeren
einrichten --ohne-zertifikat >"$aus" 2>&1
pruefe "einrichten --ohne-zertifikat mit MAIL: server-einrichten.sh bekommt Adresse und Option" \
  enthaelt "$PROTOKOLL" "^ssh .*bash -s -- --mail $TEST_MAIL --ohne-zertifikat\$"
leeren
einrichten >"$aus" 2>&1
pruefe "einrichten ohne die Option: kein --ohne-zertifikat an den Server, kein Warnsatz" \
  bash -c '! grep -q -- "--ohne-zertifikat" "$1" && ! grep -q "Ohne Zertifikat" "$2"' _ "$PROTOKOLL" "$aus"

# einspielen.sh: mit der Option prüft es http:// statt https://, auf beiden Wegen.
leeren
einspielen --ohne-zertifikat >"$aus" 2>&1
pruefe "einspielen --ohne-zertifikat: läuft durch" [ $? -eq 0 ]
pruefe "  prüft http://DOMAIN/" enthaelt "$PROTOKOLL" '^curl .*http://app\.example\.org/$'
pruefe "  prüft http://DOMAIN/robots.txt" enthaelt "$PROTOKOLL" '^curl .*http://app\.example\.org/robots\.txt$'
pruefe "  kein https://" enthaelt_nicht "$PROTOKOLL" 'https://'
pruefe "  meldet die Adresse mit http://" enthaelt "$aus" 'läuft auf http://app\.example\.org/$'
pruefe "  und zeigt den Warnsatz" enthaelt "$aus" "$WARNSATZ"
leeren
einspielen --ohne-zertifikat --probe >"$aus" 2>&1
pruefe "einspielen --ohne-zertifikat --probe: zeigt den Warnsatz" enthaelt "$aus" "$WARNSATZ"
leeren
ATTRAPPE_CODE=200 ATTRAPPE_CODE_ROBOTS=301 einspielen --ohne-zertifikat >"$aus" 2>&1
pruefe "einspielen --ohne-zertifikat: leitet robots.txt um, bricht es ab" [ $? -ne 0 ]
pruefe "  und sagt, dass die Seite am Server noch HTTPS hat" enthaelt "$aus" 'noch die Seite mit HTTPS.*--ohne-zertifikat'
leeren
ATTRAPPE_CODE=000 einspielen --ohne-zertifikat >"$aus" 2>&1
pruefe "einspielen --ohne-zertifikat: ohne Antwort ein Abbruch über HTTP, ohne Hinweis aufs Zertifikat" \
  bash -c 'grep -q "keine Antwort über HTTP)" "$1" && ! grep -q "HTTPS-Zertifikat" "$1"' _ "$aus"
leeren
einspielen >"$aus" 2>&1
pruefe "einspielen ohne die Option: kein http:// und kein Warnsatz" \
  bash -c '! grep -q "http://" "$1" && ! grep -q "Ohne Zertifikat" "$2"' _ "$PROTOKOLL" "$aus"

leeren
einspielen_agent --ohne-zertifikat >"$aus" 2>&1
pruefe "einspielen --agent --ohne-zertifikat: läuft durch" [ $? -eq 0 ]
pruefe "  prüft http:// statt https://" \
  bash -c 'grep -q "^curl .*http://app\.example\.org/$" "$1" && ! grep -q "https://" "$1"' _ "$PROTOKOLL"
pruefe "  und zeigt den Warnsatz" enthaelt "$aus" "$WARNSATZ"
leeren
einspielen_agent --ohne-zertifikat --nur-paket >"$aus" 2>&1
pruefe "einspielen --agent --nur-paket --ohne-zertifikat: der Befehl zum Prüfen behält die Option" \
  enthaelt "$aus" '--nur-pruefen --ohne-zertifikat$'
rm -rf "$REPO/.einspielen"
leeren
einspielen_agent --ohne-zertifikat --nur-pruefen >"$aus" 2>&1
pruefe "einspielen --agent --nur-pruefen --ohne-zertifikat: prüft nur http://" \
  bash -c 'grep -q "^curl .*http://app\.example\.org/" "$1" && ! grep -q "https://" "$1" && ! grep -q "^agent_server" "$1"' _ "$PROTOKOLL"
pruefe "server/README.md: Abschnitt „Testserver ohne Zertifikat“" enthaelt "$SERVER_ORDNER/README.md" '^## Testserver ohne Zertifikat$'


pruefe "Dienst: läuft als Benutzer der App" enthaelt "$DIENST" '^User=app-beispiel-app$'
pruefe "Dienst: mit der Gruppe der App" enthaelt "$DIENST" '^Group=app-beispiel-app$'
pruefe "Dienst: nicht als root" enthaelt_nicht "$DIENST" '^(User|Group)=root'
pruefe "Dienst: im Ordner der App" enthaelt "$DIENST" '^WorkingDirectory=/srv/apps/beispiel-app/app$'
pruefe "Dienst: startet bin/schliessen.php der App" \
  enthaelt "$DIENST" '^ExecStart=/usr/bin/php -d date\.timezone=Europe/Berlin /srv/apps/beispiel-app/app/bin/schliessen\.php$'
pruefe "Dienst: nennt APP_DATA_DIR" enthaelt "$DIENST" '^Environment=APP_DATA_DIR=/srv/apps/beispiel-app/data$'
pruefe "Dienst: nennt APP_ENV_FILE" enthaelt "$DIENST" '^Environment=APP_ENV_FILE=/srv/apps/beispiel-app/config/env$'
pruefe "PHP-Bereich: nennt APP_KITA_DIR neben den Daten" enthaelt "$POOL" '^env\[APP_KITA_DIR\] = /srv/apps/beispiel-app/kita$'
pruefe "Dienst: tut nichts bei einer App ohne bin/schliessen.php (kein Fehler)" \
  enthaelt "$DIENST" '^ConditionPathExists=/srv/apps/beispiel-app/app/bin/schliessen\.php$'
# Dieselben Angaben wie die Web-App: jede env[...] des PHP-Bereichs steht als Environment= im Dienst, nicht mehr.
gleiche_umgebung=1
while IFS= read -r zeile; do
  grep -qxF "$zeile" "$DIENST" || gleiche_umgebung=0
done < <(sed -n 's/^env\[\([A-Z_]*\)\] = \(.*\)$/Environment=\1=\2/p' "$POOL")
[ "$(grep -c '^env\[' "$POOL")" = "$(grep -c '^Environment=' "$DIENST")" ] || gleiche_umgebung=0
pruefe "Dienst: dieselben Angaben wie der PHP-Bereich der Web-App" [ "$gleiche_umgebung" = 1 ]
pruefe "Dienst: dieselbe Zeitzone wie der PHP-Bereich" enthaelt "$POOL" '^php_admin_value\[date\.timezone\] = Europe/Berlin$'
pruefe "Dienst: kein eigenes APP_TIMEZONE (die Web-App hat keins)" enthaelt_nicht "$DIENST" 'APP_TIMEZONE'
pruefe "Timer: jede Nacht um 04:10 in der Zeitzone der App" enthaelt "$TIMER" '^OnCalendar=\*-\*-\* 04:10:00 Europe/Berlin$'
pruefe "Timer: verpasste Läufe werden nachgeholt" enthaelt "$TIMER" '^Persistent=true$'
pruefe "Timer: wird beim Start eingeschaltet" enthaelt "$TIMER" '^WantedBy=timers\.target$'
pruefe "server/README.md: nennt Timer und Uhrzeit wie im Skript" \
  enthaelt "$SERVER_ORDNER/README.md" "jede Nacht um $TAEGLICH_UM \(\`TAEGLICH_UM\`"
pruefe "server/README.md: sagt, wie man ihn abschaltet" enthaelt "$SERVER_ORDNER/README.md" 'systemctl disable --now app-NAME-taeglich\.timer'
pruefe "die Notbetreuung bringt bin/schliessen.php mit" git -C "$SERVER_ORDNER/.." ls-files --error-unmatch bin/schliessen.php

# Ein zweiter Lauf ändert nichts: Dienst und Timer stehen schon so da.
leeren
SYSTEMD_ORDNER="$ARBEIT/systemd" bash "$ANLEGEN" --probe --name beispiel-app --domain app.example.org >"$aus" 2>&1
pruefe "Zeitplan: zweiter Lauf: Dienst unverändert" enthaelt "$aus" "unverändert: $DIENST$"
pruefe "Zeitplan: zweiter Lauf: Timer unverändert" enthaelt "$aus" "unverändert: $TIMER$"
pruefe "Zeitplan: zweiter Lauf: keine Datei neu geschrieben" enthaelt_nicht "$aus" 'würde schreiben: .*taeglich'

# ---------------------------------------------------------------------------
echo "Sicherung (das Skript, das auf dem Server liegt, hier mit einer echten Datenbank)"

# Das Sicherungs-Skript steckt in server-einrichten.sh; für den Test wird es
# herausgelöst und auf Ordner im Arbeitsverzeichnis umgebogen.
SICH="$ARBEIT/apps-sicherung"
awk '/apps-sicherung 755$/ {an=1; next} an && /^EOF$/ {exit} an {print}' \
  "$SERVER_ORDNER/remote/server-einrichten.sh" |
  sed -e "s|^APPS=.*|APPS=$ARBEIT/srv|" -e "s|^ZIEL=.*|ZIEL=$ARBEIT/backups|" -e 's|@TAGE@|30|' -e 's|@KOPIE_TAGE@|1|' >"$SICH"
pruefe "das Skript lässt sich herauslösen" [ -s "$SICH" ]

if command -v sqlite3 >/dev/null 2>&1; then
  mkdir -p "$ARBEIT/srv/eins/data" "$ARBEIT/srv/zwei/data" "$ARBEIT/srv/ohne-db/data"
  sqlite3 "$ARBEIT/srv/eins/data/app.sqlite" "create table t(x); insert into t values ('aus eins');"
  sqlite3 "$ARBEIT/srv/zwei/data/app.sqlite" "create table t(x); insert into t values ('aus zwei');"

  bash "$SICH" eins >"$aus" 2>&1
  pruefe "sichert eine einzelne App" [ $? -eq 0 ]
  datei="$(find "$ARBEIT/backups/eins" -name '*.gz' 2>/dev/null | head -1)"
  pruefe "legt die Sicherung ab" [ -n "$datei" ]
  pruefe "fasst dabei die andere App nicht an" [ ! -d "$ARBEIT/backups/zwei" ]
  if [ -n "$datei" ]; then
    gunzip -c "$datei" >"$ARBEIT/zurueck.sqlite"
    pruefe "die Sicherung lässt sich zurücklesen" [ "$(sqlite3 "$ARBEIT/zurueck.sqlite" 'select x from t;')" = "aus eins" ]
  fi
  pruefe "das Original bleibt unverändert" [ "$(sqlite3 "$ARBEIT/srv/eins/data/app.sqlite" 'select x from t;')" = "aus eins" ]

  bash "$SICH" >"$aus" 2>&1
  pruefe "ohne Angabe: sichert alle Apps" [ -n "$(find "$ARBEIT/backups/zwei" -name '*.gz' 2>/dev/null | head -1)" ]

  bash "$SICH" ohne-db >"$aus" 2>&1
  pruefe "App ohne Datenbank ist kein Fehler" [ $? -eq 0 ]

  # Eine App, die es nicht mehr gibt: ihre Sicherungen gehen nach 30 Tagen, jüngere bleiben.
  mkdir -p "$ARBEIT/backups/entfernt"
  touch "$ARBEIT/backups/entfernt/neu.sqlite.gz"
  touch -t 202001010000 "$ARBEIT/backups/entfernt/alt.sqlite.gz"
  bash "$SICH" >"$aus" 2>&1
  pruefe "entfernte App: alte Sicherungen gehen, jüngere bleiben" [ ! -e "$ARBEIT/backups/entfernt/alt.sqlite.gz" -a -e "$ARBEIT/backups/entfernt/neu.sqlite.gz" ]
  rm -rf "$ARBEIT/backups/entfernt"

  bash "$SICH" gibt-es-nicht >"$aus" 2>&1
  pruefe "unbekannte App ist ein Fehler" [ $? -ne 0 ]

  bash "$SICH" '../eins' >"$aus" 2>&1
  pruefe "lehnt einen Namen mit Pfad ab" [ $? -ne 0 ]

  touch -t 202001010000 "$ARBEIT/backups/eins/alt.sqlite.gz"
  bash "$SICH" eins >"$aus" 2>&1
  pruefe "räumt Sicherungen auf, die älter als 30 Tage sind" [ ! -e "$ARBEIT/backups/eins/alt.sqlite.gz" ]
  pruefe "und behält die neuen" [ -n "$(find "$ARBEIT/backups/eins" -name '*.gz' | head -1)" ]

  # Als root liest das Skript den Ordner der App nur mit deren Rechten (id und chown als Attrappe, runuser schreibt mit).
  mkdir -p "$ARBEIT/als-root"
  printf '#!/bin/sh\n[ "$1" = -u ] && echo 0\n' >"$ARBEIT/als-root/id"
  printf '#!/bin/sh\nexit 0\n' >"$ARBEIT/als-root/chown"
  printf '#!/usr/bin/env bash\necho "$*" >>"%s"\nshift 3\nexec "$@"\n' "$ARBEIT/als-root/runuser.log" >"$ARBEIT/als-root/runuser"
  chmod +x "$ARBEIT/als-root/"*
  printf 'LOGO' >"$ARBEIT/srv/eins/data/favicon.png"
  PATH="$ARBEIT/als-root:$PATH" bash "$SICH" eins >"$aus" 2>&1
  pruefe "als root: die Sicherung läuft durch" [ $? -eq 0 ]
  pruefe "als root: Datenbank, Kopie und Bilder liest der Benutzer der App" \
    bash -c 'grep -q "^-u app-eins -- sqlite3 " "$1" && grep -q "^-u app-eins -- cat " "$1" && grep -q "^-u app-eins -- tar " "$1"' _ "$ARBEIT/als-root/runuser.log"
  # Ein Ordner ohne eigenen Benutzer (von Hand angelegt): die Apps danach werden trotzdem gesichert.
  mkdir -p "$ARBEIT/srv/aaa-ohne/data" "$ARBEIT/backups/aaa-ohne"
  touch -t 202001010000 "$ARBEIT/backups/aaa-ohne/alt.sqlite.gz"
  printf '#!/bin/sh\n[ "$1" != app-aaa-ohne ]\n' >"$ARBEIT/als-root/chown"
  rm -rf "$ARBEIT/backups/eins"
  PATH="$ARBEIT/als-root:$PATH" bash "$SICH" >"$aus" 2>&1
  pruefe "als root: ein Ordner ohne Benutzer meldet einen Fehler" [ $? -ne 0 ]
  pruefe "als root: und nennt den Benutzer" enthaelt "$aus" 'FEHLER beim Sichern: den Benutzer app-aaa-ohne gibt es nicht'
  pruefe "als root: die Apps danach sind trotzdem gesichert" [ -n "$(find "$ARBEIT/backups/eins" -name '*-app.sqlite.gz' 2>/dev/null | head -1)" ]
  pruefe "als root: alte Sicherungen des Ordners ohne Benutzer gehen auch" [ ! -e "$ARBEIT/backups/aaa-ohne/alt.sqlite.gz" ]
  rm -rf "$ARBEIT/srv/aaa-ohne" "$ARBEIT/backups/aaa-ohne"
  pruefe "kein sqlite3, cat oder tar im Datenordner ohne als_app" \
    bash -c '! grep -E "sqlite3 -cmd|tar -c|cat .*kopie" "$1" | grep -v als_app | grep -q .' _ "$SICH"
  rm -f "$ARBEIT/srv/eins/data/favicon.png"

  # Schalter je App „keine nächtliche Sicherung“: die Merker-Datei im Code der App.
  MERKER="$(sed -n 's/^MERKER=//p' "$SICH")"
  pruefe "Schalter: der Name der Merker-Datei steht im Skript" [ -n "$MERKER" ]
  pruefe "Schalter: die Notbetreuung bringt die Merker-Datei in ihrem Code mit" [ -f "$SERVER_ORDNER/../${MERKER:-fehlt}" ]
  pruefe "Schalter: die Merker-Datei ist im Repository eingetragen, geht also mit ins Paket" \
    git -C "$SERVER_ORDNER/.." ls-files --error-unmatch "${MERKER:-fehlt}"
  pruefe "Schalter: rsync lässt die Merker-Datei nicht aus" enthaelt_nicht "$SERVER_ORDNER/einspielen.sh" "exclude '/${MERKER:-fehlt}'"
  rm -rf "$ARBEIT/srv" "$ARBEIT/backups"
  mkdir -p "$ARBEIT/srv/fluechtig/data" "$ARBEIT/srv/fluechtig/app" "$ARBEIT/srv/normal/data" "$ARBEIT/srv/normal/app"
  sqlite3 "$ARBEIT/srv/fluechtig/data/app.sqlite" "create table t(x); insert into t values ('aus fluechtig');"
  sqlite3 "$ARBEIT/srv/normal/data/app.sqlite" "create table t(x); insert into t values ('aus normal');"
  printf 'Merker\n' >"$ARBEIT/srv/fluechtig/app/${MERKER:-fehlt}"

  bash "$SICH" >"$aus" 2>&1
  pruefe "nächtlicher Lauf mit zwei Apps läuft durch" [ $? -eq 0 ]
  pruefe "nächtlicher Lauf: die App ohne Schalter bekommt eine Sicherung" [ -n "$(find "$ARBEIT/backups/normal" -name '*.gz' 2>/dev/null | head -1)" ]
  pruefe "nächtlicher Lauf: die App mit Schalter bekommt keine" [ -z "$(find "$ARBEIT/backups/fluechtig" -name '*.gz' 2>/dev/null | head -1)" ]
  pruefe "nächtlicher Lauf: sagt, dass er die App mit Schalter auslässt" enthaelt "$aus" 'keine nächtliche Sicherung: fluechtig'

  bash "$SICH" fluechtig >"$aus" 2>&1
  pruefe "vor dem Einspielen: die App mit Schalter wird gesichert" [ $? -eq 0 ]
  kopie="$(find "$ARBEIT/backups/fluechtig" -name '*.gz' 2>/dev/null | head -1)"
  pruefe "vor dem Einspielen: die Kopie liegt da" [ -n "$kopie" ]
  if [ -n "$kopie" ]; then
    gunzip -c "$kopie" >"$ARBEIT/zurueck-fluechtig.sqlite"
    pruefe "vor dem Einspielen: die Kopie lässt sich zurücklesen" [ "$(sqlite3 "$ARBEIT/zurueck-fluechtig.sqlite" 'select x from t;')" = "aus fluechtig" ]
  fi

  # Alter der Kopien (KOPIE_TAGE=1): eine von vor 2 Tagen, eine von vor 25 Stunden, eine von vor
  # 12 Stunden, dazu ein Rest ohne Kompression von vor 2 Tagen (und bei der App ohne Schalter eine
  # von vor 3, eine von vor 29 und eine von vor 31 Tagen).
  vor_tagen() { date -v-"$1"d +%Y%m%d%H%M 2>/dev/null || date -d "-$1 days" +%Y%m%d%H%M; }
  vor_stunden() { date -v-"$1"H +%Y%m%d%H%M 2>/dev/null || date -d "-$1 hours" +%Y%m%d%H%M; }
  touch -t "$(vor_tagen 2)" "$ARBEIT/backups/fluechtig/vor2.sqlite.gz"
  touch -t "$(vor_stunden 25)" "$ARBEIT/backups/fluechtig/vor25h.sqlite.gz"
  touch -t "$(vor_stunden 12)" "$ARBEIT/backups/fluechtig/vor12h.sqlite.gz"
  touch -t "$(vor_tagen 2)" "$ARBEIT/backups/fluechtig/rest.sqlite"
  touch -t "$(vor_tagen 3)" "$ARBEIT/backups/normal/vor3.sqlite.gz"
  touch -t "$(vor_tagen 29)" "$ARBEIT/backups/normal/vor29.sqlite.gz"
  touch -t "$(vor_tagen 31)" "$ARBEIT/backups/normal/vor31.sqlite.gz"
  bash "$SICH" >"$aus" 2>&1
  pruefe "App mit Schalter: die Kopie von vor 2 Tagen ist nach dem nächtlichen Lauf weg" [ ! -e "$ARBEIT/backups/fluechtig/vor2.sqlite.gz" ]
  pruefe "App mit Schalter: die Kopie von vor 25 Stunden ist weg (älter als 1 Tag)" [ ! -e "$ARBEIT/backups/fluechtig/vor25h.sqlite.gz" ]
  pruefe "App mit Schalter: auch ein alter Rest ohne Kompression ist weg" [ ! -e "$ARBEIT/backups/fluechtig/rest.sqlite" ]
  pruefe "App mit Schalter: die Kopie von vor 12 Stunden bleibt" [ -e "$ARBEIT/backups/fluechtig/vor12h.sqlite.gz" ]
  pruefe "App mit Schalter: auch die Kopie vor dem Einspielen bleibt (jünger als 1 Tag)" [ -e "$kopie" ]
  pruefe "App mit Schalter: der nächtliche Lauf hat wieder keine Sicherung geschrieben" [ "$(find "$ARBEIT/backups/fluechtig" -name '*.gz' | wc -l | tr -d ' ')" -eq 2 ]
  pruefe "App ohne Schalter: 30 Tage wie bisher, die von vor 3 Tagen bleibt" [ -e "$ARBEIT/backups/normal/vor3.sqlite.gz" ]
  pruefe "App ohne Schalter: die von vor 29 Tagen bleibt" [ -e "$ARBEIT/backups/normal/vor29.sqlite.gz" ]
  pruefe "App ohne Schalter: die von vor 31 Tagen ist weg" [ ! -e "$ARBEIT/backups/normal/vor31.sqlite.gz" ]

  pruefe "der 1 Tag steht an einer Stelle im Skript (KOPIE_TAGE)" [ "$(grep -c '^KOPIE_TAGE=1$' "$SERVER_ORDNER/remote/server-einrichten.sh")" -eq 1 ]
  pruefe "server/README.md: Kopie spätestens nach 2 Tagen weg (KOPIE_TAGE + 1)" enthaelt "$SERVER_ORDNER/README.md" 'spätestens nach 2 Tagen'

  # Scheitert das Komprimieren, bleibt keine Kopie ohne Kompression liegen (sie enthält IP-Adressen).
  mkdir -p "$ARBEIT/gzip-kaputt"
  printf '#!/bin/sh\nexit 1\n' >"$ARBEIT/gzip-kaputt/gzip"
  chmod +x "$ARBEIT/gzip-kaputt/gzip"
  rm -rf "$ARBEIT/backups/normal"
  PATH="$ARBEIT/gzip-kaputt:$PATH" bash "$SICH" normal >"$aus" 2>&1
  pruefe "gzip scheitert: ein Fehler des Laufs" [ $? -ne 0 ]
  pruefe "gzip scheitert: und sagt es" enthaelt "$aus" 'FEHLER beim Sichern: '
  pruefe "gzip scheitert: behauptet nicht, es gebe keine Datenbank" enthaelt_nicht "$aus" 'Keine Datenbank gefunden'
  pruefe "gzip scheitert: keine Kopie ohne Kompression bleibt liegen" [ -z "$(ls -A "$ARBEIT/backups/normal")" ]

  # Auch ein Rest ohne Kompression bei einer App ohne Schalter geht nach TAGE Tagen.
  touch -t "$(vor_tagen 31)" "$ARBEIT/backups/normal/rest-alt.sqlite"
  bash "$SICH" normal >"$aus" 2>&1
  pruefe "App ohne Schalter: ein Rest ohne Kompression von vor 31 Tagen ist weg" [ ! -e "$ARBEIT/backups/normal/rest-alt.sqlite" ]

  # Hochgeladenes Logo und Favicon: eine eigene Datei STEMPEL-bilder.tar.gz neben der Datenbank.
  mkdir -p "$ARBEIT/srv/bilder/data"
  sqlite3 "$ARBEIT/srv/bilder/data/app.sqlite" "create table t(x); insert into t values ('aus bilder');"
  printf 'LOGO' >"$ARBEIT/srv/bilder/data/logo-hochgeladen.png"
  printf 'ICON' >"$ARBEIT/srv/bilder/data/favicon.ico"
  printf 'rest' >"$ARBEIT/srv/bilder/data/favicon-neu-abc.tmp"
  printf 'nein' >"$ARBEIT/srv/bilder/data/fehler.log"
  bash "$SICH" bilder >"$aus" 2>&1
  pruefe "Bilder: der Lauf mit Logo und Favicon läuft durch" [ $? -eq 0 ]
  bilder="$(find "$ARBEIT/backups/bilder" -name '*-bilder.tar.gz' 2>/dev/null | head -1)"
  pruefe "Bilder: legt STEMPEL-bilder.tar.gz an" [ -n "$bilder" ]
  pruefe "Bilder: mit demselben Stempel wie die Datenbank" \
    [ -n "$bilder" -a -e "${bilder%-bilder.tar.gz}-app.sqlite.gz" ]
  pruefe "Bilder: Rechte 600" [ -n "$(find "${bilder:-/gibt-es-nicht}" -perm 600 2>/dev/null)" ]
  pruefe "Bilder: nur Logo und Favicon darin, keine anderen Dateien" \
    [ "$(tar -tzf "$bilder" 2>/dev/null | sort | tr '\n' ' ')" = "favicon.ico logo-hochgeladen.png " ]
  pruefe "Bilder: sagt, was gesichert ist" enthaelt "$aus" 'gesichert: .*-bilder\.tar\.gz$'

  # Der Befehl aus server/README.md holt sie zurück (hier ohne chown, mit Ordnern im Arbeitsverzeichnis).
  befehl="$(grep -E '^cd /srv/apps/NAME/data && tar -tzf /root/bilder\.tar\.gz && rm ' "$SERVER_ORDNER/README.md" | head -1)"
  pruefe "Bilder: server/README.md nennt den Befehl zum Zurückholen" [ -n "$befehl" ]
  pruefe "Bilder: der Befehl gibt die Dateien der App zurück" enthaelt "$SERVER_ORDNER/README.md" 'chown -h app-NAME:app-NAME \$\(tar -tzf /root/bilder\.tar\.gz\)'
  # Beiseitegelegt wird die Datei vor „apps-sicherung NAME“: das räumt alte Sicherungen weg.
  beiseite="$(sed -n 's|^ *\(cp /var/backups/apps/NAME/STEMPEL-bilder\.tar\.gz /root/bilder\.tar\.gz\)$|\1|p' "$SERVER_ORDNER/README.md")"
  pruefe "Bilder: server/README.md legt die Datei vor dem Sichern beiseite" \
    [ -n "$beiseite" -a "$(grep -n '^ *cp /var/backups/apps/NAME/STEMPEL-bilder' "$SERVER_ORDNER/README.md" | cut -d: -f1)" -lt "$(grep -n '^   apps-sicherung NAME$' "$SERVER_ORDNER/README.md" | cut -d: -f1)" ]
  mkdir -p "$ARBEIT/zurueck-bilder"
  # Inzwischen ist ein Logo in einem anderen Format hochgeladen: die App nähme es zuerst.
  printf 'NEU' >"$ARBEIT/zurueck-bilder/logo-hochgeladen.jpg"
  printf 'NEU' >"$ARBEIT/zurueck-bilder/favicon.png"
  stempel_bilder="$(basename "${bilder:-x}" -bilder.tar.gz)"
  befehl="$beiseite && ${befehl%% && chown *}"
  befehl="${befehl//\/srv\/apps\/NAME\/data/$ARBEIT/zurueck-bilder}"
  befehl="${befehl//\/var\/backups\/apps\/NAME/$ARBEIT/backups/bilder}"
  befehl="${befehl//\/root\/bilder/$ARBEIT/root-bilder}"
  befehl="${befehl//STEMPEL/$stempel_bilder}"
  (eval "$befehl") >"$aus" 2>&1
  pruefe "Bilder: der Befehl aus dem README läuft" [ $? -eq 0 ]
  pruefe "Bilder: das Logo ist wieder da" cmp -s "$ARBEIT/srv/bilder/data/logo-hochgeladen.png" "$ARBEIT/zurueck-bilder/logo-hochgeladen.png"
  pruefe "Bilder: das Favicon ist wieder da" cmp -s "$ARBEIT/srv/bilder/data/favicon.ico" "$ARBEIT/zurueck-bilder/favicon.ico"
  pruefe "Bilder: das inzwischen hochgeladene Format ist weg" [ ! -e "$ARBEIT/zurueck-bilder/logo-hochgeladen.jpg" -a ! -e "$ARBEIT/zurueck-bilder/favicon.png" ]

  # Datenbank zurückholen nach server/README.md: erst in app.sqlite.neu entpacken und prüfen, dann austauschen.
  readme_befehl() {
    # readme_befehl ANFANG: die Zeile aus server/README.md, mit Ordnern im Arbeitsverzeichnis, ohne chown
    local b
    b="$(sed -n "s|^ *\\($1.*\\)$|\\1|p" "$SERVER_ORDNER/README.md" | head -1)"
    b="${b//\/srv\/apps\/NAME\/data/$ARBEIT/zurueck-db}"
    b="${b//\/var\/backups\/apps\/NAME/$ARBEIT/backups/normal}"
    b="${b// && chown app-NAME:app-NAME app.sqlite.neu/}"
    b="${b//runuser -u app-NAME -- /}" # den Benutzer der App gibt es hier nicht
    printf '%s' "$b"
  }
  rm -rf "$ARBEIT/backups/normal" "$ARBEIT/zurueck-db"
  mkdir -p "$ARBEIT/zurueck-db"
  sqlite3 "$ARBEIT/srv/normal/data/app.sqlite" "delete from t; insert into t values ('aus der Sicherung');"
  bash "$SICH" normal >"$aus" 2>&1
  db_sicherung="$(basename "$(find "$ARBEIT/backups/normal" -name '*-app.sqlite.gz' | head -1)")"
  sqlite3 "$ARBEIT/zurueck-db/app.sqlite" "create table t(x); insert into t values ('laufend');"
  printf 'alt' >"$ARBEIT/zurueck-db/app.sqlite-journal"
  pruefen="$(readme_befehl 'cd /srv/apps/NAME/data && gunzip -c')"
  tauschen="$(readme_befehl 'cd /srv/apps/NAME/data && rm -f app.sqlite-journal')"
  pruefe "Zurückholen: server/README.md nennt Prüfen und Austauschen" [ -n "$pruefen" -a -n "$tauschen" ]
  pruefe "Zurückholen: server/README.md hält PHP und den täglichen Lauf an" enthaelt "$SERVER_ORDNER/README.md" 'systemctl stop app-NAME-taeglich\.timer "\$PHP_DIENST"'
  pruefe "Zurückholen: server/README.md sichert vorher den jetzigen Stand" enthaelt "$SERVER_ORDNER/README.md" '^   apps-sicherung NAME$'
  # Eine kaputte Sicherung: die Prüfung sagt nicht ok, die laufende Datenbank bleibt.
  printf 'kein sqlite' | gzip >"$ARBEIT/backups/normal/kaputt.gz"
  (eval "${pruefen//DATEI.gz/kaputt.gz}") >"$aus" 2>&1
  pruefe "Zurückholen: eine kaputte Sicherung besteht die Prüfung nicht" enthaelt_nicht "$aus" 'Prüfung ok'
  pruefe "Zurückholen: die laufende Datenbank ist dabei unberührt" [ "$(sqlite3 "$ARBEIT/zurueck-db/app.sqlite" 'select x from t;')" = laufend ]
  (eval "${pruefen//DATEI.gz/$db_sicherung}") >"$aus" 2>&1
  pruefe "Zurückholen: eine gute Sicherung besteht die Prüfung" enthaelt "$aus" '^Prüfung ok$'
  (eval "$tauschen") >"$aus" 2>&1
  pruefe "Zurückholen: Austauschen läuft" [ $? -eq 0 ]
  pruefe "Zurückholen: die Datenbank hat den Stand der Sicherung" [ "$(sqlite3 "$ARBEIT/zurueck-db/app.sqlite" 'select x from t;')" = 'aus der Sicherung' ]
  pruefe "Zurückholen: das alte Journal ist weg, app.sqlite.neu auch" [ ! -e "$ARBEIT/zurueck-db/app.sqlite-journal" -a ! -e "$ARBEIT/zurueck-db/app.sqlite.neu" ]

  # Notweg bei der Gesamtbremse: löscht nur die falschen Versuche von Leitung und Technik.
  notweg="$(sed -n "s|^\\(sqlite3 -cmd '.timeout 5000' /srv/apps/NAME/data/app.sqlite \"DELETE FROM versuche .*\\)$|\\1|p" "$SERVER_ORDNER/README.md")"
  pruefe "Notweg: server/README.md nennt den Befehl" [ -n "$notweg" ]
  sqlite3 "$ARBEIT/zurueck-db/app.sqlite" "create table versuche (id integer primary key autoincrement, art text not null, ip text not null, zeit integer not null);
    insert into versuche (art, ip, zeit) values ('admin', '192.0.2.1', 1), ('technik', '192.0.2.2', 1), ('eltern', '192.0.2.3', 1), ('link', '192.0.2.4', 1);"
  (eval "${notweg//\/srv\/apps\/NAME\/data/$ARBEIT/zurueck-db}") >"$aus" 2>&1
  pruefe "Notweg: der Befehl läuft" [ $? -eq 0 ]
  pruefe "Notweg: die Versuche von Leitung und Technik sind weg, die anderen bleiben" \
    [ "$(sqlite3 "$ARBEIT/zurueck-db/app.sqlite" 'select art from versuche order by art;' | tr '\n' ' ')" = "eltern link " ]

  # Ohne Bilder: keine Bild-Datei, der Lauf ist trotzdem erfolgreich.
  bash "$SICH" normal >"$aus" 2>&1
  pruefe "Bilder: ohne Logo und Favicon läuft die Sicherung durch" [ $? -eq 0 ]
  pruefe "Bilder: ohne Logo und Favicon entsteht keine Bild-Datei" [ -z "$(find "$ARBEIT/backups/normal" -name '*-bilder.tar.gz' | head -1)" ]

  # Die Frist erfasst die Bild-Dateien wie die Datenbank-Sicherungen.
  touch -t "$(vor_tagen 31)" "$ARBEIT/backups/bilder/alt-bilder.tar.gz"
  touch -t "$(vor_tagen 29)" "$ARBEIT/backups/bilder/jung-bilder.tar.gz"
  bash "$SICH" bilder >"$aus" 2>&1
  pruefe "Bilder: eine Bild-Datei von vor 31 Tagen ist weg" [ ! -e "$ARBEIT/backups/bilder/alt-bilder.tar.gz" ]
  pruefe "Bilder: eine von vor 29 Tagen bleibt" [ -e "$ARBEIT/backups/bilder/jung-bilder.tar.gz" ]

  # Ein Fehler beim Packen ist ein Fehler des Laufs; es bleibt keine halbe Datei liegen.
  rm -rf "$ARBEIT/backups/bilder"
  chmod 000 "$ARBEIT/srv/bilder/data/favicon.ico"
  bash "$SICH" bilder >"$aus" 2>&1
  pruefe "Bilder: ein Fehler beim Packen ist ein Fehler des Laufs" [ $? -ne 0 ]
  pruefe "Bilder: und sagt es" enthaelt "$aus" 'FEHLER beim Sichern der Bilder: bilder'
  pruefe "Bilder: es bleibt keine halbe Bild-Datei liegen" [ -z "$(find "$ARBEIT/backups/bilder" -name '*-bilder.tar.gz' | head -1)" ]
  pruefe "Bilder: die Datenbank ist trotzdem gesichert" [ -n "$(find "$ARBEIT/backups/bilder" -name '*-app.sqlite.gz' | head -1)" ]
  chmod 600 "$ARBEIT/srv/bilder/data/favicon.ico"
else
  echo "  übersprungen: sqlite3 fehlt"
fi

# ---------------------------------------------------------------------------
echo
echo "Betriebs-Benutzer: Helfer und Einrichtung"

BETRIEB_DIR="$SERVER_ORDNER/remote/betrieb"
for datei in "$BETRIEB_DIR/apps-paket-einspielen" "$BETRIEB_DIR/apps-status" "$BETRIEB_DIR/setup-zugang-sperren" "$SERVER_ORDNER/remote/betrieb-einrichten.sh"; do
  pruefe "$(basename "$datei"): ausführbar, Syntax in Ordnung" bash -c '[ -x "$1" ] && bash -n "$1"' _ "$datei"
done

# --- setup-zugang-sperren --------------------------------------------------
# Mit falschen sshd und systemctl. sshd -t endet mit ZS_T; sshd -T zeigt permitrootlogin aus ZS_WIRKSAM,
# ohne Vorgabe "no", wenn 05-root-gesperrt.conf im Ordner PermitRootLogin no enthält, sonst prohibit-password.
SZS="$BETRIEB_DIR/setup-zugang-sperren"
ZS_ATT="$ARBEIT/zs-attrappen"
ZS_D="$ARBEIT/zs-sshd.d"
mkdir -p "$ZS_ATT"
cat >"$ZS_ATT/sshd" <<'EOF'
#!/usr/bin/env bash
case "$1" in
  -t) exit "${ZS_T:-0}" ;;
  -T)
    printf 'port 22\n'
    if [ -n "${ZS_WIRKSAM:-}" ]; then printf 'permitrootlogin %s\n' "$ZS_WIRKSAM"
    elif grep -qx 'PermitRootLogin no' "$SSHD_ORDNER/05-root-gesperrt.conf" 2>/dev/null; then printf 'permitrootlogin no\n'
    else printf 'permitrootlogin prohibit-password\n'; fi ;;
esac
EOF
cat >"$ZS_ATT/systemctl" <<EOF
#!/usr/bin/env bash
printf 'systemctl %s\n' "\$*" >>"$PROTOKOLL"
EOF
chmod +x "$ZS_ATT/sshd" "$ZS_ATT/systemctl"
# zs [VAR=WERT ...] -- ARGUMENTE: läuft als "root" (Ersatz) mit SUDO_USER aus ZS_VON (Vorgabe betrieb).
zs() {
  PATH="$ZS_ATT:$PATH" NICHT_ROOT_ERLAUBT=1 SSHD_ORDNER="$ZS_D" SUDO_USER="${ZS_VON-betrieb}" bash "$SZS" "$@" >"$aus" 2>&1
}
zs_neu() { rm -rf "$ZS_D"; mkdir -p "$ZS_D"; printf 'PasswordAuthentication no\nPermitRootLogin prohibit-password\n' >"$ZS_D/10-apps.conf"; leeren; }
zs_neuladen() { grep -c '^systemctl try-reload-or-restart ssh$' "$PROTOKOLL" || true; }

# (a) Ablehnung
for von in "" root anderer; do
  zs_neu
  ZS_VON="$von" zs
  rc=$?
  pruefe "setup-zugang-sperren: SUDO_USER='$von' wird abgelehnt, nichts geändert" \
    bash -c '[ "$1" -ne 0 ] && [ "$(ls -A "$2" | tr "\n" " ")" = "10-apps.conf " ] && [ "$3" = 0 ]' _ "$rc" "$ZS_D" "$(zs_neuladen)"
done
zs_neu
zs "--force"
rc=$?
pruefe "  mit Argument: Abbruch, Ordner unverändert, kein Neuladen" \
  bash -c '[ "$1" -ne 0 ] && [ "$(ls -A "$2" | tr "\n" " ")" = "10-apps.conf " ] && [ "$3" = 0 ]' _ "$rc" "$ZS_D" "$(zs_neuladen)"
zs_neu
PATH="$ZS_ATT:$PATH" SSHD_ORDNER="$ZS_D" SUDO_USER=betrieb bash "$SZS" >"$aus" 2>&1
pruefe "  nicht als root (ohne Ersatz): Abbruch, nichts geändert" \
  bash -c '[ "$(id -u)" = 0 ] || { [ "$1" -ne 0 ] && [ "$(ls -A "$2" | tr "\n" " ")" = "10-apps.conf " ]; }' _ $? "$ZS_D"

# (b) Erfolg
zs_neu
zs
rc=$?
pruefe "setup-zugang-sperren: sperrt, Exit 0" [ "$rc" -eq 0 ]
pruefe "  die Datei steht da mit PermitRootLogin no" enthaelt "$ZS_D/05-root-gesperrt.conf" '^PermitRootLogin no$'
pruefe "  sortiert vor 10-apps.conf" [ "$(ls "$ZS_D" | head -1)" = "05-root-gesperrt.conf" ]
pruefe "  der SSH-Dienst wurde genau einmal neu geladen" [ "$(zs_neuladen)" = 1 ]
pruefe "  der Rückweg steht in der Ausgabe (Datei löschen, Dienst neu laden, Konsole des Anbieters)" \
  bash -c 'grep -q "rm -f .*05-root-gesperrt.conf" "$1" && grep -q "systemctl try-reload-or-restart ssh" "$1" && grep -q "Konsole des Anbieters" "$1"' _ "$aus"
pruefe "  kein Schlüssel wird genannt oder angefasst" enthaelt_nicht "$SZS" 'authorized_keys|\.ssh'
pruefe "  10-apps.conf bleibt unverändert" enthaelt "$ZS_D/10-apps.conf" '^PermitRootLogin prohibit-password$'

# (b2) Die Datei gab es schon: Kopie daneben, Pfad in der Ausgabe
zs_neu
printf '# alt\nPermitRootLogin yes\n' >"$ZS_D/05-root-gesperrt.conf"
zs
rc=$?
pruefe "  gab es die Datei schon: Kopie daneben, Pfad in der Ausgabe" \
  bash -c '[ "$1" -eq 0 ] && grep -q "Kopie daneben: .*05-root-gesperrt.conf.alt" "$2" && grep -q "^PermitRootLogin yes$" "$3"/.05-root-gesperrt.conf.alt.*' _ "$rc" "$aus" "$ZS_D"

# (c) Rücknahme: sshd -T zeigt danach nicht no
zs_neu
ZS_WIRKSAM=prohibit-password zs
rc=$?
pruefe "setup-zugang-sperren: gilt danach nicht no: Datei wieder weg, Exit ≠ 0" bash -c '[ "$1" -ne 0 ] && [ ! -e "$2/05-root-gesperrt.conf" ]' _ "$rc" "$ZS_D"
pruefe "  der Dienst wurde zurück neu geladen (zweimal)" [ "$(zs_neuladen)" = 2 ]
zs_neu
printf '# alt\nPermitRootLogin yes\n' >"$ZS_D/05-root-gesperrt.conf"
ZS_WIRKSAM=prohibit-password zs
rc=$?
pruefe "  gab es die Datei: die alte Fassung liegt wieder da, keine Kopie bleibt" \
  bash -c '[ "$1" -ne 0 ] && grep -q "^PermitRootLogin yes$" "$2/05-root-gesperrt.conf" && [ "$(ls -A "$2" | wc -l | tr -d " ")" = 2 ]' _ "$rc" "$ZS_D"

# (d) Schon gesperrt
zs_neu
ZS_WIRKSAM=no zs
rc=$?
pruefe "setup-zugang-sperren: schon gesperrt: Exit 0, Meldung, nichts geschrieben, nicht neu geladen" \
  bash -c '[ "$1" -eq 0 ] && grep -q "Schon gesperrt" "$2" && [ ! -e "$3/05-root-gesperrt.conf" ] && [ "$4" = 0 ]' _ "$rc" "$aus" "$ZS_D" "$(zs_neuladen)"

# (e) sshd -t schlägt fehl
zs_neu
ZS_T=1 zs
rc=$?
pruefe "setup-zugang-sperren: sshd -t schlägt fehl: Abbruch, nichts bleibt liegen, kein Neuladen" \
  bash -c '[ "$1" -ne 0 ] && [ "$(ls -A "$2" | tr "\n" " ")" = "10-apps.conf " ] && [ "$3" = 0 ]' _ "$rc" "$ZS_D" "$(zs_neuladen)"

# (f) server-einrichten.sh nimmt permitrootlogin no an (der SSH-Ausschnitt weiter oben)
leeren
ATTRAPPE_SSHD_PW=no ssh_lauf
pruefe "server-einrichten.sh: akzeptiert auch permitrootlogin no (strenger)" \
  bash -c 'grep -Eq "permitrootlogin \(no\|prohibit-password\|without-password\)" "$1"' _ "$EINRICHTEN"
SSH_NO_ATT="$ARBEIT/ssh-no-attrappen"
mkdir -p "$SSH_NO_ATT"
cp "$ATTRAPPEN/systemctl" "$SSH_NO_ATT/systemctl"
printf '#!/usr/bin/env bash\ncase "$1" in -t) exit 0 ;; -T) printf "port 22\\npasswordauthentication no\\nkbdinteractiveauthentication no\\npermitrootlogin no\\n" ;; esac\n' >"$SSH_NO_ATT/sshd"
chmod +x "$SSH_NO_ATT/sshd"
leeren
PATH="$SSH_NO_ATT:$ATTRAPPEN:$PATH" bash "$SSH_TEIL" >"$aus" 2>&1
pruefe "  der SSH-Lauf mit sshd -T permitrootlogin no läuft durch, ohne Abbruch" bash -c '[ "$1" -eq 0 ] && ! grep -q "^ABBRUCH" "$2"' _ $? "$aus"

# --- apps-status -----------------------------------------------------------
pruefe "apps-status: ruft nur lesende Befehle auf" enthaelt_nicht "$BETRIEB_DIR/apps-status" '(systemctl|service)[[:space:]]+(start|stop|restart|reload|enable|disable|mask|kill)'
bash "$BETRIEB_DIR/apps-status" "../x" >"$aus" 2>&1
pruefe "apps-status: ein Name mit \"..\" wird abgelehnt" [ $? -ne 0 ]
bash "$BETRIEB_DIR/apps-status" a b >"$aus" 2>&1
pruefe "apps-status: mehr als ein Name wird abgelehnt" [ $? -ne 0 ]

# --- apps-paket-einspielen -------------------------------------------------
APE="$BETRIEB_DIR/apps-paket-einspielen"
APE_DIR="$ARBEIT/ape"
rm -rf "$APE_DIR"
mkdir -p "$APE_DIR/home" "$APE_DIR/apps/meine-app/app"
printf '#!/usr/bin/env bash\nprintf "%%s\\n" "$*" >"%s/aufruf"\nprintf "%%s\\n" "${PAKET_ORDNER:-}" >"%s/ordner"\nprintf "%%s\\n" "${HOME:-}" >"%s/home-wert"\n' "$APE_DIR" "$APE_DIR" "$APE_DIR" >"$APE_DIR/skript.sh"
printf 'x' >"$APE_DIR/home/paket.tar.gz"
SUMME_X="$(printf '0%.0s' $(seq 64))"
ape() {
  rm -f "$APE_DIR/aufruf" "$APE_DIR/ordner"
  PAKET_ORDNER="$APE_DIR/home" APPS_ORDNER="$APE_DIR/apps" EINSPIELEN_SKRIPT="$APE_DIR/skript.sh" bash "$APE" "$@" >"$aus" 2>&1
}
ape --app meine-app --paket paket.tar.gz --pruefsumme "$SUMME_X" --kita
pruefe "apps-paket-einspielen: gültige Angaben rufen das Einspielen auf" erfolg_und $? [ -s "$APE_DIR/aufruf" ]
pruefe "  mit denselben Angaben" enthaelt "$APE_DIR/aufruf" '^--app meine-app --paket paket\.tar\.gz --pruefsumme 0{64} --kita$'
pruefe "  und dem festen Ordner des Pakets" [ "$(cat "$APE_DIR/ordner")" = "$APE_DIR/home" ]
pruefe "  mit dem Home von root, nicht dem des Aufrufers" [ "$(cat "$APE_DIR/home-wert")" = /root ]
ape --app meine-app --paket ../paket.tar.gz --pruefsumme "$SUMME_X"
pruefe "  ein Paket mit \"..\" im Namen wird abgelehnt" abgelehnt_und $? [ ! -e "$APE_DIR/aufruf" ]
ape --app meine-app --paket /etc/paket.tar.gz --pruefsumme "$SUMME_X"
pruefe "  ein Paket mit Pfad wird abgelehnt" abgelehnt_und $? [ ! -e "$APE_DIR/aufruf" ]
ln -s /etc/passwd "$APE_DIR/home/link.tar.gz"
ape --app meine-app --paket link.tar.gz --pruefsumme "$SUMME_X"
pruefe "  ein Paket als Link wird abgelehnt" abgelehnt_und $? [ ! -e "$APE_DIR/aufruf" ]
ape --app gibt-es-nicht --paket paket.tar.gz --pruefsumme "$SUMME_X"
pruefe "  eine App, die es nicht gibt, wird abgelehnt" abgelehnt_und $? [ ! -e "$APE_DIR/aufruf" ]
ape --app "../meine-app" --paket paket.tar.gz --pruefsumme "$SUMME_X"
pruefe "  ein App-Name mit Pfad wird abgelehnt" abgelehnt_und $? [ ! -e "$APE_DIR/aufruf" ]
ape --app meine-app --paket paket.tar.gz --pruefsumme abc
pruefe "  eine falsche Prüfsumme wird abgelehnt" abgelehnt_und $? [ ! -e "$APE_DIR/aufruf" ]
ape --app meine-app --paket paket.tar.gz --pruefsumme "$SUMME_X" --unbekannt
pruefe "  eine unbekannte Angabe wird abgelehnt" abgelehnt_und $? [ ! -e "$APE_DIR/aufruf" ]

# --- paket-einspielen.sh: Einträge des Pakets -----------------------------
PE="$SERVER_ORDNER/remote/paket-einspielen.sh"
pruefe "paket-einspielen.sh: prüft die Einträge vor dem Auspacken" bash -c 'a=$(grep -n "Einträge geprüft" "$1" | head -1 | cut -d: -f1); b=$(grep -n "tar --no-same-owner" "$1" | head -1 | cut -d: -f1); [ -n "$a" ] && [ -n "$b" ] && [ "$a" -lt "$b" ]' _ "$PE"
pruefe "paket-einspielen.sh: folgt beim Kopieren keinem Link" enthaelt "$PE" '^cp -P -- "\$PAKET_PFAD"'
pruefe "paket-einspielen.sh: packt nur die geprüfte Kopie aus" enthaelt "$PE" 'tar --no-same-owner -xpzf "\$KOPIE/paket\.tar\.gz"'

PE_DIR="$ARBEIT/pe"
attrappe apps-sicherung
paket_pruefen() {
  # paket_pruefen DATEI: läuft nur bis zur Prüfung der Einträge (die Datenbank-Sicherung ist abgeschaltet).
  rm -rf "$PE_DIR/apps" "$PE_DIR/home"
  mkdir -p "$PE_DIR/apps/meine-app/app" "$PE_DIR/home"
  cp "$1" "$PE_DIR/home/paket.tar.gz"
  local summe
  summe="$(shasum -a 256 "$1" | awk '{print $1}')"
  APPS_ORDNER="$PE_DIR/apps" PAKET_ORDNER="$PE_DIR/home" HOME="$PE_DIR/home" \
    bash "$PE" --app meine-app --paket paket.tar.gz --pruefsumme "$summe" >"$aus" 2>&1 </dev/null
}
mkdir -p "$PE_DIR/gut/app" "$PE_DIR/pakete"
printf 'x' >"$PE_DIR/gut/app/datei"
tar -czf "$PE_DIR/pakete/gut.tar.gz" -C "$PE_DIR/gut" app
paket_pruefen "$PE_DIR/pakete/gut.tar.gz"
pruefe "paket-einspielen.sh: ein gewöhnliches Paket besteht die Prüfung der Einträge" enthaelt "$aus" 'Einträge geprüft'

# Ein Paket mit Link: weist auf eine Datei außerhalb.
mkdir -p "$PE_DIR/link/app"
ln -s /etc/passwd "$PE_DIR/link/app/passwd"
tar -czf "$PE_DIR/pakete/link.tar.gz" -C "$PE_DIR/link" app
paket_pruefen "$PE_DIR/pakete/link.tar.gz"
pruefe "  ein Link im Paket wird abgelehnt, nichts eingespielt" abgelehnt_und $? enthaelt "$aus" 'Links oder Sonderdateien'

# Ein Paket mit hartem Link.
mkdir -p "$PE_DIR/hart/app"
printf 'x' >"$PE_DIR/hart/app/a"
ln "$PE_DIR/hart/app/a" "$PE_DIR/hart/app/b"
tar -czf "$PE_DIR/pakete/hart.tar.gz" -C "$PE_DIR/hart" app
paket_pruefen "$PE_DIR/pakete/hart.tar.gz"
pruefe "  ein harter Link im Paket wird abgelehnt" abgelehnt_und $? enthaelt "$aus" 'Links oder Sonderdateien'

# Ein Paket mit ".." im Pfad (mit Python gebaut, tar auf dem Mac schreibt sie nicht).
if command -v python3 >/dev/null 2>&1; then
  python3 - "$PE_DIR/pakete" <<'PYEOF'
import io, sys, tarfile
ziel = sys.argv[1]
for name, pfad in (("punkte", "../ausserhalb"), ("absolut", "/tmp/ausserhalb-absolut"), ("mitte", "app/../../x")):
    with tarfile.open(f"{ziel}/{name}.tar.gz", "w:gz") as t:
        info = tarfile.TarInfo(pfad)
        info.size = 1
        t.addfile(info, io.BytesIO(b"x"))
PYEOF
  python3 - "$PE_DIR/pakete" <<'PYEOF'
import io, sys, tarfile
for name, art, rechte in (("sonder-datei", tarfile.REGTYPE, 0o4755), ("sonder-gruppe", tarfile.REGTYPE, 0o2755), ("sonder-ordner", tarfile.DIRTYPE, 0o1777)):
    with tarfile.open(f"{sys.argv[1]}/{name}.tar.gz", "w:gz") as t:
        info = tarfile.TarInfo("app/x")
        info.type, info.mode, info.size = art, rechte, 1 if art == tarfile.REGTYPE else 0
        t.addfile(info, io.BytesIO(b"x" * info.size))
PYEOF
  for name in sonder-datei sonder-gruppe sonder-ordner; do
    paket_pruefen "$PE_DIR/pakete/$name.tar.gz"
    pruefe "  Sonderrechte ($name) werden abgelehnt" abgelehnt_und $? enthaelt "$aus" 'Sonderrechten'
    pruefe "  und nichts wird eingespielt ($name)" [ -z "$(ls -A "$PE_DIR/apps/meine-app/app")" ]
  done
  for name in punkte absolut mitte; do
    paket_pruefen "$PE_DIR/pakete/$name.tar.gz"
    pruefe "  Pfad außerhalb ($name) wird abgelehnt" abgelehnt_und $? enthaelt "$aus" 'außerhalb des Zielordners'
    pruefe "  und nichts entsteht außerhalb ($name)" [ ! -e "$PE_DIR/ausserhalb" ] && [ ! -e /tmp/ausserhalb-absolut ]
  done
else
  echo "  übersprungen: python3 fehlt"
fi

# Ein Paket als Link im Ordner des Pakets.
rm -rf "$PE_DIR/apps" "$PE_DIR/home"
mkdir -p "$PE_DIR/apps/meine-app/app" "$PE_DIR/home"
ln -s "$PE_DIR/pakete/gut.tar.gz" "$PE_DIR/home/paket.tar.gz"
APPS_ORDNER="$PE_DIR/apps" PAKET_ORDNER="$PE_DIR/home" HOME="$PE_DIR/home" \
  bash "$PE" --app meine-app --paket paket.tar.gz --pruefsumme "$(shasum -a 256 "$PE_DIR/pakete/gut.tar.gz" | awk '{print $1}')" >"$aus" 2>&1 </dev/null
pruefe "paket-einspielen.sh: ein Paket als Link wird abgelehnt" abgelehnt_und $? enthaelt "$aus" 'Paket ist ein Link'

# Eine Angabe ohne Wert am Ende: überall Abbruch mit Meldung, nie still.
for lauf in "einspielen.sh --agent" "einspielen.sh --agent x --app" "einspielen.sh --zweig" "einrichten.sh --ziel" \
  "remote/server-einrichten.sh --mail" "remote/app-anlegen.sh --name" "remote/paket-einspielen.sh --app" "remote/betrieb-einrichten.sh --schluessel"; do
  # shellcheck disable=SC2086  # die Angaben sollen in einzelne Wörter zerfallen
  bash "$SERVER_ORDNER/"$lauf >"$aus" 2>&1 </dev/null
  pruefe "$lauf (ohne Wert): Abbruch mit Meldung" abgelehnt_und $? enthaelt "$aus" "^ABBRUCH: --[a-z]+ braucht einen Wert\\.$"
done

# Ein vergessener Wert darf --probe nicht schlucken: sonst liefe der Probelauf echt.
bash "$SERVER_ORDNER/remote/app-anlegen.sh" --name eins --domain app.example.org --webroot --probe >"$aus" 2>&1 </dev/null
pruefe "app-anlegen.sh --webroot --probe: Abbruch" abgelehnt_und $? enthaelt "$aus" '^ABBRUCH: --webroot'
bash "$SERVER_ORDNER/remote/app-anlegen.sh" --name eins --domain app.example.org --zeitzone --probe >"$aus" 2>&1 </dev/null
pruefe "app-anlegen.sh --zeitzone --probe: Abbruch" abgelehnt_und $? enthaelt "$aus" '^ABBRUCH: --zeitzone'

# --- betrieb-einrichten.sh --------------------------------------------------
BE="$SERVER_ORDNER/remote/betrieb-einrichten.sh"
pruefe "betrieb-einrichten.sh: der Ordner des Schlüssels darf kein Link sein, geprüft vor dem Anlegen" \
  bash -c 'a=$(grep -n "! -L \"\$SSH_ORDNER\"" "$1" | cut -d: -f1); b=$(grep -n "mkdir -p \"\$SSH_ORDNER\"" "$1" | cut -d: -f1); [ -n "$a" ] && [ "$a" -lt "$b" ]' _ "$BE"
pruefe "  und muss root gehören, geprüft vor dem Anlegen" \
  bash -c 'a=$(grep -n "SSH_ORDNER gehört" "$1" | cut -d: -f1); b=$(grep -n "mkdir -p \"\$SSH_ORDNER\"" "$1" | cut -d: -f1); [ -n "$a" ] && [ "$a" -lt "$b" ]' _ "$BE"
BE_KEY="ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIL3mLuFyG11lQvnsAmIvkNhTEKtppJK8QMuYI0VfOA0X agent"
bash "$BE" --probe --schluessel "$BE_KEY" >"$aus" 2>&1 </dev/null
pruefe "betrieb-einrichten.sh: ohne root bricht es ab" [ $? -ne 0 ]
NICHT_ROOT_ERLAUBT=1 bash "$BE" --probe --schluessel "$BE_KEY" >"$aus" 2>&1 </dev/null
pruefe "betrieb-einrichten.sh: der Probelauf läuft durch" [ $? -eq 0 ]
pruefe "  und sagt, dass nichts geändert wurde" enthaelt "$aus" 'Geändert wurde nichts'
pruefe "  nennt die sudo-Datei mit visudo -cf" enthaelt "$aus" 'visudo -cf'
for schlecht_key in "ssh-rsa AAAAB3NzaC1yc2E x" "$BE_KEY"$'\n'"$BE_KEY" "restrict $BE_KEY" "ssh-ed25519 AAAA kurz"; do
  NICHT_ROOT_ERLAUBT=1 bash "$BE" --probe --schluessel "$schlecht_key" >"$aus" 2>&1 </dev/null
  pruefe "  ein ungültiger Schlüssel wird abgelehnt" [ $? -ne 0 ]
done
NICHT_ROOT_ERLAUBT=1 bash "$BE" --probe >"$aus" 2>&1 </dev/null
pruefe "  ohne Schlüssel wird abgelehnt" [ $? -ne 0 ]
pruefe "  die sudo-Datei nennt nur die drei Helfer" bash -c 'grep -c "NOPASSWD:" "$1" | grep -qx 1 && grep "NOPASSWD:" "$1" | grep -q "apps-paket-einspielen, .*apps-status, .*setup-zugang-sperren [^,]*$" && ! grep "NOPASSWD:" "$1" | grep -q "ALL$"' _ "$BE"

pruefe "  setup-zugang-sperren ist nur ohne Argumente erlaubt (\"\" in der sudo-Regel)" \
  bash -c 'grep "NOPASSWD:" "$1" | grep -q "/setup-zugang-sperren \\\\\"\\\\\"\"$"' _ "$BE"

# Als root gelten im Helfer die festen Werte: SSHD_ORDNER und NICHT_ROOT_ERLAUBT zählen nur ohne root.
# Die Funktion pruefe_aufrufer allein, mit einem id, das 0 (root) oder 1000 sagt.
zs_aufrufer() {
  # zs_aufrufer UID: druckt SSHD_ORDNER und PATH nach pruefe_aufrufer
  local funktion
  funktion="$(sed -n '/^FESTER_SSHD_ORDNER=/p; /^abbruch() {/,/^}/p; /^pruefe_aufrufer() {/,/^}/p' "$SZS")"
  SZS_UID="$1" SZS_FUNKTION="$funktion" SUDO_USER=betrieb NICHT_ROOT_ERLAUBT=1 SSHD_ORDNER="$ARBEIT/falsch" PATH="$ARBEIT/falsch-bin:$PATH" \
    bash -c 'id() { echo "$SZS_UID"; }; eval "$SZS_FUNKTION"; pruefe_aufrufer; printf "%s\n%s\n" "$SSHD_ORDNER" "$PATH"' >"$aus" 2>&1
}
zs_aufrufer 0
pruefe "setup-zugang-sperren als root: fester Ordner /etc/ssh/sshd_config.d, SSHD_ORDNER zählt nicht" \
  bash -c '[ "$(sed -n 1p "$1")" = /etc/ssh/sshd_config.d ]' _ "$aus"
pruefe "  als root: fester PATH, der PATH des Aufrufers zählt nicht" \
  bash -c '[ "$(sed -n 2p "$1")" = /usr/sbin:/usr/bin:/sbin:/bin ]' _ "$aus"
zs_aufrufer 1000
pruefe "  ohne root (nur Tests): SSHD_ORDNER zählt" bash -c '[ "$(sed -n 1p "$1")" = "$2" ]' _ "$aus" "$ARBEIT/falsch"
SZS_UID=1000 SZS_FUNKTION="$(sed -n '/^FESTER_SSHD_ORDNER=/p; /^abbruch() {/,/^}/p; /^pruefe_aufrufer() {/,/^}/p' "$SZS")" SUDO_USER=betrieb \
  bash -c 'id() { echo "$SZS_UID"; }; eval "$SZS_FUNKTION"; pruefe_aufrufer' >"$aus" 2>&1
pruefe "  ohne root und ohne NICHT_ROOT_ERLAUBT: Abbruch" abgelehnt_und $? enthaelt "$aus" 'nur als root'

# Ein echter Lauf (kein Probelauf) mit Attrappen für useradd, usermod, getent, chown und visudo.
# chown schreibt nur mit; Besitzer ist darum der Aufrufer (BESITZ_SOLL ohne root), die Rechte sind echt.
BE_ATT="$ARBEIT/be-attrappen"
BE_DIR="$ARBEIT/be"
mkdir -p "$BE_ATT"
for befehl in useradd usermod chown; do
  printf '#!/usr/bin/env bash\nprintf "%%s %%s\\n" "%s" "$*" >>"%s"\n' "$befehl" "$PROTOKOLL" >"$BE_ATT/$befehl"
done
printf '#!/usr/bin/env bash\nexit 2\n' >"$BE_ATT/getent"
printf '#!/usr/bin/env bash\nexit 0\n' >"$BE_ATT/visudo"
chmod +x "$BE_ATT"/*
be_lauf() {
  local summen=() datei
  for datei in apps-paket-einspielen apps-status setup-zugang-sperren paket-einspielen.sh; do
    summen+=(--summe "$datei=$(shasum -a 256 "$BE_DIR/quelle/$datei" | awk '{print $1}')")
  done
  (umask 022 && PATH="$BE_ATT:$PATH" NICHT_ROOT_ERLAUBT=1 SBIN_ORDNER="$BE_DIR/usr/local/sbin" LIB_ORDNER="$BE_DIR/usr/local/lib/apps" \
    SUDOERS_ORDNER="$BE_DIR/sudoers.d" HOME_ORDNER="$BE_DIR/home/betrieb" \
    bash "$BE" --schluessel "$BE_KEY" --quelle "$BE_DIR/quelle" "${summen[@]}") >"$aus" 2>&1 </dev/null
}
be_neu() {
  rm -rf "$BE_DIR"
  mkdir -p "$BE_DIR/quelle" "$BE_DIR/sudoers.d" "$BE_DIR/home/betrieb"
  cp "$BETRIEB_DIR/apps-paket-einspielen" "$BETRIEB_DIR/apps-status" "$BETRIEB_DIR/setup-zugang-sperren" "$SERVER_ORDNER/remote/paket-einspielen.sh" "$BE_DIR/quelle/"
  leeren
}
be_neu
mkdir -p "$BE_DIR/usr/local/sbin"
chmod 777 "$BE_DIR/usr/local/sbin"
be_lauf
rc=$?
pruefe "betrieb-einrichten.sh: der echte Lauf (mit Attrappen) läuft durch" [ "$rc" -eq 0 ]
pruefe "  setzt den Besitzer von \$SBIN_ORDNER auf root:root" enthaelt "$PROTOKOLL" "^chown root:root $BE_DIR/usr/local/sbin $BE_DIR/usr/local/lib/apps$"
pruefe "  setzt \$SBIN_ORDNER auf 755, auch wenn er vorher 777 war" [ "$(stat -f '%Lp' "$BE_DIR/usr/local/sbin" 2>/dev/null || stat -c '%a' "$BE_DIR/usr/local/sbin")" = 755 ]
for helfer in apps-paket-einspielen apps-status setup-zugang-sperren; do
  pruefe "  $helfer: Besitzer root:root gesetzt, Rechte 755" \
    bash -c 'grep -qx "chown root:root $1.neu" "$2" && [ "$(stat -f %Lp "$1" 2>/dev/null || stat -c %a "$1")" = 755 ]' _ "$BE_DIR/usr/local/sbin/$helfer" "$PROTOKOLL"
done
pruefe "  prüft am Ende Besitzer und Rechte der Ordner, der Helfer und der Ordner darüber" \
  bash -c 'grep -q "Besitzer und Rechte prüfen" "$1" && [ "$(grep -c "^  755 .*/usr/local/sbin" "$1")" = 4 ] && grep -q "Ordner darüber gehören root" "$1" && grep -q "^  440 .*sudoers.d/betrieb$" "$1"' _ "$aus"
pruefe "  die sudo-Datei steht mit 440 und \"\" hinter setup-zugang-sperren" \
  bash -c '[ "$(stat -f %Lp "$1" 2>/dev/null || stat -c %a "$1")" = 440 ] && grep -q "/setup-zugang-sperren \"\"$" "$1"' _ "$BE_DIR/sudoers.d/betrieb"

if [ -x /usr/sbin/visudo ]; then
  pruefe "  das echte visudo -cf nimmt die geschriebene sudo-Datei an" /usr/sbin/visudo -cf "$BE_DIR/sudoers.d/betrieb"
else
  echo "  übersprungen: visudo fehlt"
fi
be_neu
mkdir -p "$BE_DIR/usr/local/sbin"
chmod 775 "$BE_DIR/usr/local"
be_lauf
pruefe "  ein Ordner darüber ist für die Gruppe schreibbar: Abbruch" abgelehnt_und $? enthaelt "$aus" "ABBRUCH: $BE_DIR/usr/local ist für Gruppe oder andere schreibbar"
be_neu
mkdir -p "$BE_DIR/echt-sbin" "$BE_DIR/usr/local"
ln -s "$BE_DIR/echt-sbin" "$BE_DIR/usr/local/sbin"
be_lauf
pruefe "  \$SBIN_ORDNER als Link: Abbruch" abgelehnt_und $? enthaelt "$aus" 'sbin ist ein Link'

# ---------------------------------------------------------------------------
echo
echo "$gut bestanden, $schlecht fehlgeschlagen"
[ "$schlecht" -eq 0 ]
