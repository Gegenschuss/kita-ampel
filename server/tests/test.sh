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
# ATTRAPPE_UNIVERSE=NAME: der Kandidat kommt aus universe; ATTRAPPE_INSTALLIERT=1: mit ***.
cat >"$ATTRAPPEN/apt-cache" <<'EOF'
#!/usr/bin/env bash
if [ "$2" = "${ATTRAPPE_OHNE_PAKET:-}" ]; then
  printf '%s:\n  Installed: (none)\n  Candidate: (none)\n  Version table:\n' "$2"
  exit 0
fi
bereich=main
[ "$2" = "${ATTRAPPE_UNIVERSE:-}" ] && bereich=universe
stern="    "
[ "${ATTRAPPE_INSTALLIERT:-0}" = 1 ] && stern=" ***"
printf '%s:\n  Installed: (none)\n  Candidate: 1.2.3-1ubuntu1.2\n  Version table:\n' "$2"
printf '%s 1.2.3-1ubuntu1.2 500\n' "$stern"
printf '        500 http://archive.ubuntu.com/ubuntu resolute-updates/%s amd64 Packages\n' "$bereich"
printf '        500 http://security.ubuntu.com/ubuntu resolute-security/%s amd64 Packages\n' "$bereich"
[ "${ATTRAPPE_INSTALLIERT:-0}" = 1 ] && printf '        100 /var/lib/dpkg/status\n'
printf '     1.2.3-1 500\n'
printf '        500 http://archive.ubuntu.com/ubuntu resolute/universe amd64 Packages\n'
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
  printf 'privat/\n' >.gitignore
  git add -A
  git commit -q -m "Vorlage"
  # Der Ordner der Kita, nicht im Repository (privat/ ist ausgenommen).
  mkdir -p privat/kita
  printf 'PNG' >privat/kita/logo.png
  printf 'NAME=Kita Beispiel\n' >privat/kita/kita.txt
  printf 'Igelbau\n' >privat/kita/woerter.txt
  chmod 600 privat/kita/logo.png privat/kita/kita.txt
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
ZIEL="$ARBEIT/ziel.env"
cat >"$ZIEL" <<EOF
# Test
SERVER=root@203.0.113.10
SCHLUESSEL=$ARBEIT/schluessel
APP=beispiel-app
DOMAIN=app.example.org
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
EOF

leeren
(cd / && bash "$SERVER_ORDNER/einrichten.sh" --ziel "$ZIEL2" --nur-app) >"$aus" 2>&1
pruefe "läuft mit eigener Liste durch" [ $? -eq 0 ]
pruefe "Pfad des Schlüssels gilt ab dem Ordner der Ziel-Datei" enthaelt "$PROTOKOLL" "^ssh .*-i $Z2/ssh/schluessel "
pruefe "nimmt die eigene Liste der bekannten Server" enthaelt "$PROTOKOLL" "^ssh .*UserKnownHostsFile=$Z2/ssh/bekannt "
pruefe "lehnt unbekannte Server ab" enthaelt "$PROTOKOLL" '^ssh .*StrictHostKeyChecking=yes '
pruefe "lässt die eigenen SSH-Einstellungen außen vor" enthaelt "$PROTOKOLL" '^ssh -F /dev/null '
pruefe "andere können die Schlüssel-Datei danach nicht lesen" [ -z "$(find "$ARBEIT/ziel2/ssh/schluessel" -perm +077)" ]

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
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe >"$aus" 2>&1
pruefe "server-einrichten: Probelauf läuft durch" [ $? -eq 0 ]
pruefe "server-einrichten: Probelauf ändert nichts" enthaelt_nicht "$PROTOKOLL" '^(apt-get|systemctl|ufw|useradd|timedatectl set|a2en|a2dis|apache2ctl)'
pruefe "server-einrichten: zeigt die Firewall-Schritte" enthaelt "$aus" 'würde ausführen: ufw allow 443/tcp'
pruefe "server-einrichten: sperrt das Passwort nicht ohne hinterlegten Schlüssel" enthaelt_nicht "$aus" '10-apps.conf'
pruefe "server-einrichten: begrenzt das Protokoll des Servers" enthaelt "$aus" 'würde schreiben: /etc/systemd/journald\.conf\.d/50-apps\.conf$'
pruefe "server-einrichten: schreibt die Einstellung für alle Apps (Apache)" enthaelt "$aus" 'würde schreiben: /etc/apache2/conf-available/apps\.conf$'
pruefe "server-einrichten: zeigt die Pakete aus main" enthaelt "$aus" '^  apache2: 1\.2\.3-1ubuntu1\.2 \(main\)$'
pruefe "server-einrichten: php-fpm aus main" enthaelt "$aus" '^  php-fpm: 1\.2\.3-1ubuntu1\.2 \(main\)$'
pruefe "server-einrichten: Module für mpm_event, PHP über FPM, mod_md, TLS, Kopfzeilen, Umschreiben" \
  enthaelt "$aus" 'würde ausführen: a2enmod -q mpm_event proxy_fcgi md ssl headers rewrite reqtimeout$'
pruefe "server-einrichten: kein gemeinsames Zugriffsprotokoll" enthaelt "$aus" 'würde ausführen: a2disconf -q other-vhosts-access-log$'
pruefe "server-einrichten: keine Standard-Seite" enthaelt "$aus" 'würde ausführen: a2dissite -q 000-default$'
pruefe "server-einrichten: Timer zum nächtlichen Neuladen" enthaelt "$aus" 'würde schreiben: /etc/systemd/system/apps-apache-neuladen\.timer$'
PAKETE_ZEILE="$(grep '^PAKETE=' "$SERVER_ORDNER/remote/server-einrichten.sh")"
pruefe "server-einrichten: installiert apache2 und php-fpm" enthaelt "$SERVER_ORDNER/remote/server-einrichten.sh" '^PAKETE="apache2 php-fpm '
pruefe "server-einrichten: kein Certbot, kein mod_php, kein Caddy" \
  bash -c '[[ "$1" != *certbot* && "$1" != *libapache2-mod-php* && "$1" != *caddy* ]]' _ "$PAKETE_ZEILE"

leeren
ATTRAPPE_INSTALLIERT=1 OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe >"$aus" 2>&1
pruefe "server-einrichten: installierte Fassung (***, dpkg/status) zählt als main" [ $? -eq 0 ]

for paket in apache2 php-fpm sqlite3; do
  leeren
  ATTRAPPE_UNIVERSE="$paket" OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
    bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe >"$aus" 2>&1
  pruefe "server-einrichten: bricht ab, wenn $paket aus universe käme (auch im Probelauf)" [ $? -ne 0 ]
  pruefe "  und nennt Paket und Bereich" enthaelt "$aus" "^ABBRUCH: .* $paket \\(universe\\)"
  pruefe "  und richtet nichts ein" enthaelt_nicht "$aus" 'apt-get install|a2enmod'
done

leeren
printf 'ID=debian\nVERSION_ID="13"\n' >"$ARBEIT/os-fremd"
OS_RELEASE_DATEI="$ARBEIT/os-fremd" bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe >"$aus" 2>&1
pruefe "server-einrichten: bricht auf einem anderen System ab" [ $? -ne 0 ]

leeren
ATTRAPPE_OHNE_PAKET=apache2 OS_RELEASE_DATEI="$OS" ROOT_SCHLUESSEL_DATEI="$ARBEIT/leer" \
  bash "$SERVER_ORDNER/remote/server-einrichten.sh" --probe >"$aus" 2>&1
pruefe "server-einrichten: meldet ein fehlendes Paket" enthaelt "$aus" 'apache2: NICHT in den Paketquellen'

leeren
bash "$SERVER_ORDNER/remote/app-anlegen.sh" --probe --name beispiel-app --domain app.example.org >"$aus" 2>&1
pruefe "app-anlegen: Probelauf läuft durch" [ $? -eq 0 ]
pruefe "app-anlegen: Probelauf ändert nichts" enthaelt_nicht "$PROTOKOLL" '^(systemctl|useradd|a2en|a2dis|apache2ctl)'
pruefe "app-anlegen: Datenbank-Ordner liegt neben dem Code" enthaelt "$aus" '/srv/apps/beispiel-app/data'
pruefe "app-anlegen: Ordner der Kita liegt neben dem Code" enthaelt "$aus" 'install -d -m 755 -o root -g root /srv/apps/beispiel-app/kita$'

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

# Grenzen je Anfrage (PHP-Bereich und Apache) und die PHP-Fehlerdatei.
SEITE="$ARBEIT/app-beispiel-app.conf"
LOGROTATE="$ARBEIT/logrotate"
fuellen 'schreibe "$SEITE" 644' >"$SEITE"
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
APPS_CONF_MAIL="$ARBEIT/apps-mail.conf"
MAIL='' bash -c "$APPS_CONF_TEXT" >"$APPS_CONF"
MAIL='technik@example.org' bash -c "$APPS_CONF_TEXT" >"$APPS_CONF_MAIL"
pruefe "Apache für alle Apps: die Einstellung lässt sich lösen" [ -s "$APPS_CONF" ]
pruefe "Apache für alle Apps: Bedingungen von Let's Encrypt angenommen" enthaelt "$APPS_CONF" '^MDCertificateAgreement accepted$'
pruefe "Apache für alle Apps: ohne MAIL keine Kontakt-Adresse" enthaelt_nicht "$APPS_CONF" 'MDContactEmail'
pruefe "Apache für alle Apps: mit MAIL die Kontakt-Adresse" enthaelt "$APPS_CONF_MAIL" '^MDContactEmail technik@example\.org$'
pruefe "Apache für alle Apps: Fristen für Handschlag, Kopfzeilen und Inhalt" enthaelt "$APPS_CONF" '^RequestReadTimeout handshake=10 header=10 body=30$'
pruefe "Apache für alle Apps: auf eine Antwort höchstens 2 min" enthaelt "$APPS_CONF" '^Timeout 120$'
pruefe "Apache für alle Apps: kein Zugriffsprotokoll" enthaelt_nicht "$APPS_CONF" 'CustomLog|TransferLog'
pruefe "Apache für alle Apps: Zertifikate dort, wo app-anlegen.sh wartet" \
  bash -c 'grep -q "^MDStoreDir /etc/apache2/md$" "$1" && grep -q "md/domains/\$DOMAIN/pubcert.pem" "$2"' _ "$APPS_CONF" "$ANLEGEN"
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
if [ -n "$HTTPD" ] && [ -n "$MODULE" ] && command -v openssl >/dev/null 2>&1; then
  CT="$ARBEIT/configtest"
  mkdir -p "$CT/srv/apps/beispiel-app/app/public"
  openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=app.example.org' \
    -keyout "$CT/key.pem" -out "$CT/cert.pem" >/dev/null 2>&1
  {
    printf 'ServerRoot "%s"\nListen 127.0.0.1:18080\nListen 127.0.0.1:18443\nPidFile "%s/httpd.pid"\nErrorLog "%s/error.log"\n' "$CT" "$CT" "$CT"
    for m in mpm_event authz_core unixd dir alias headers rewrite ssl proxy proxy_fcgi reqtimeout socache_shmcb; do
      [ -f "$MODULE/mod_$m.so" ] && printf 'LoadModule %s_module "%s/mod_%s.so"\n' "$m" "$MODULE" "$m"
    done
    if [ -f "$MODULE/mod_md.so" ]; then printf 'LoadModule md_module "%s/mod_md.so"\n' "$MODULE"; fi
    printf 'SSLCertificateFile "%s/cert.pem"\nSSLCertificateKeyFile "%s/key.pem"\n' "$CT" "$CT"
    if [ -f "$MODULE/mod_md.so" ]; then
      sed "s|/etc/apache2/md|$CT/md|" "$APPS_CONF"
    else
      grep -v '^MD' "$APPS_CONF"
    fi
    if [ -f "$MODULE/mod_md.so" ]; then cat "$SEITE"; else grep -v '^MD' "$SEITE"; fi
  } | sed -e "s|/srv/apps/|$CT/srv/apps/|g" -e 's/^<VirtualHost \*:80>/<VirtualHost 127.0.0.1:18080>/' \
    -e 's/^<VirtualHost \*:443>/<VirtualHost 127.0.0.1:18443>/' >"$CT/httpd.conf"
  "$HTTPD" -t -f "$CT/httpd.conf" >"$CT/aus" 2>&1
  ergebnis=$?
  pruefe "Apache auf diesem Rechner: configtest der Datei der App ($HTTPD)" [ "$ergebnis" -eq 0 ]
  [ "$ergebnis" -eq 0 ] || sed 's/^/         /' "$CT/aus"
  if [ ! -f "$MODULE/mod_md.so" ]; then
    echo "  Hinweis: ohne mod_md geprüft (die MD-Zeilen prüft erst apache2ctl configtest am Server)"
  fi
else
  echo "  Hinweis: kein Apache auf diesem Rechner, configtest bleibt für den Server"
fi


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

  bash "$SICH" gibt-es-nicht >"$aus" 2>&1
  pruefe "unbekannte App ist ein Fehler" [ $? -ne 0 ]

  bash "$SICH" '../eins' >"$aus" 2>&1
  pruefe "lehnt einen Namen mit Pfad ab" [ $? -ne 0 ]

  touch -t 202001010000 "$ARBEIT/backups/eins/alt.sqlite.gz"
  bash "$SICH" eins >"$aus" 2>&1
  pruefe "räumt Sicherungen auf, die älter als 30 Tage sind" [ ! -e "$ARBEIT/backups/eins/alt.sqlite.gz" ]
  pruefe "und behält die neuen" [ -n "$(find "$ARBEIT/backups/eins" -name '*.gz' | head -1)" ]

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
  befehl="$(grep -E '^cd /srv/apps/NAME/data && tar -xzf .*-bilder\.tar\.gz' "$SERVER_ORDNER/README.md" | head -1)"
  pruefe "Bilder: server/README.md nennt den Befehl zum Zurückholen" [ -n "$befehl" ]
  pruefe "Bilder: der Befehl gibt die Dateien der App zurück" enthaelt "$SERVER_ORDNER/README.md" 'chown -h app-NAME:app-NAME \$\(tar -tzf /var/backups/apps/NAME/STEMPEL-bilder\.tar\.gz\)'
  mkdir -p "$ARBEIT/zurueck-bilder"
  stempel_bilder="$(basename "${bilder:-x}" -bilder.tar.gz)"
  befehl="${befehl%% && chown *}"
  befehl="${befehl//\/srv\/apps\/NAME\/data/$ARBEIT/zurueck-bilder}"
  befehl="${befehl//\/var\/backups\/apps\/NAME/$ARBEIT/backups/bilder}"
  befehl="${befehl//STEMPEL/$stempel_bilder}"
  (eval "$befehl") >"$aus" 2>&1
  pruefe "Bilder: der Befehl aus dem README läuft" [ $? -eq 0 ]
  pruefe "Bilder: das Logo ist wieder da" cmp -s "$ARBEIT/srv/bilder/data/logo-hochgeladen.png" "$ARBEIT/zurueck-bilder/logo-hochgeladen.png"
  pruefe "Bilder: das Favicon ist wieder da" cmp -s "$ARBEIT/srv/bilder/data/favicon.ico" "$ARBEIT/zurueck-bilder/favicon.ico"

  # Datenbank zurückholen nach server/README.md: erst in app.sqlite.neu entpacken und prüfen, dann austauschen.
  readme_befehl() {
    # readme_befehl ANFANG: die Zeile aus server/README.md, mit Ordnern im Arbeitsverzeichnis, ohne chown
    local b
    b="$(sed -n "s|^ *\\($1.*\\)$|\\1|p" "$SERVER_ORDNER/README.md" | head -1)"
    b="${b//\/srv\/apps\/NAME\/data/$ARBEIT/zurueck-db}"
    b="${b//\/var\/backups\/apps\/NAME/$ARBEIT/backups/normal}"
    b="${b// && chown app-NAME:app-NAME app.sqlite.neu/}"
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
echo "$gut bestanden, $schlecht fehlgeschlagen"
[ "$schlecht" -eq 0 ]
