#!/usr/bin/env bash
# Legt auf dem eingerichteten Server den Platz für EINE App an:
# eigener Benutzer, eigener Ordner, eigener PHP-Bereich, eigene Adresse.
#
# Läuft AUF DEM SERVER als root. Gestartet wird es vom Mac aus mit server/einrichten.sh.
# Es lässt sich gefahrlos mehrfach starten und fasst andere Apps nicht an.
# Mit --probe zeigt es nur, was es tun würde.
# Mit --ohne-zertifikat bekommt die App eine Seite nur über HTTP (Port 80), ohne HTTPS-Zertifikat:
# ein Testserver nur mit Testdaten. Ein Lauf ohne die Option schreibt wieder die Seite mit HTTPS.
#
# Aufbau je App:
#   /srv/apps/NAME/app/      der Code (wird beim Einspielen ersetzt), im Netz sichtbar ist nur app/WEBROOT
#   /srv/apps/NAME/data/     die Datenbank; wird beim Einspielen nie angefasst
#   /srv/apps/NAME/config/   die Env-Datei mit Zugangsdaten; wird beim Einspielen nie angefasst
#   /srv/apps/NAME/kita/     der Ordner der Kita (Logo, Name), kommt beim Einspielen aus privat/kita/
#
# Dazu je App ein Zeitplan: app-NAME-taeglich.timer startet jede Nacht um
# TAEGLICH_UM app-NAME-taeglich.service, das ist bin/schliessen.php der App, als
# Benutzer der App. Eine App ohne bin/schliessen.php lässt er aus (kein Fehler).
set -euo pipefail

PROBE=0
OHNE_ZERTIFIKAT=0
WARNUNG="Ohne Zertifikat: Passwörter gehen unverschlüsselt durchs Netz. Nur für Testdaten."
NAME=""
DOMAIN=""
WEBROOT="public"
ZEITZONE="Europe/Berlin"
# Der tägliche Lauf, nach der Sicherung (01:30) und dem möglichen Neustart (03:30).
TAEGLICH_UM="04:10"
# Größte Anfrage in MB (Apache LimitRequestBody, PHP post_max_size). Der größte echte Upload ist ein Logo (500 KB).
ANFRAGE_MB=2
# Die PHP-Fehler einer App: diese Datei im Datenordner, so viele Tage aufgehoben.
PHP_FEHLER_DATEI="php-fehler.log"
FEHLER_TAGE=14
# So lange wartet der echte Lauf höchstens auf das erste HTTPS-Zertifikat (Sekunden).
ZERTIFIKAT_WARTEN=120

# Nur für die Tests überschreibbar:
SYSTEMD_ORDNER="${SYSTEMD_ORDNER:-/etc/systemd/system}"
APACHE_ORDNER="${APACHE_ORDNER:-/etc/apache2}"
# Der Zertifikatsspeicher von mod_md (MDStoreDir in apps.conf von server-einrichten.sh).
MD_ORDNER="${MD_ORDNER:-/var/lib/apache2/md}"
# Das Fehlerprotokoll von Apache; dort sagt mod_md, warum es kein Zertifikat gibt.
APACHE_FEHLER_DATEI="${APACHE_FEHLER_DATEI:-/var/log/apache2/error.log}"

sag() { printf '%s\n' "$*"; }
schritt() { printf '\n== %s\n' "$*"; }
abbruch() {
  printf 'ABBRUCH: %s\n' "$*" >&2
  exit 1
}

tu() {
  if [ "$PROBE" = 1 ]; then
    printf '  würde ausführen: %s\n' "$*"
  else
    "$@"
  fi
}

schreibe() {
  local ziel="$1" rechte="$2" neu
  neu="$(cat)"
  if [ -f "$ziel" ] && [ "$(cat "$ziel")" = "$neu" ]; then
    sag "  unverändert: $ziel"
    return 0
  fi
  if [ "$PROBE" = 1 ]; then
    sag "  würde schreiben: $ziel"
    return 0
  fi
  printf '%s\n' "$neu" >"$ziel.neu"
  chmod "$rechte" "$ziel.neu"
  mv "$ziel.neu" "$ziel"
  sag "  geschrieben: $ziel"
}

# zertifikat_pruefen DATEI: Ist das Zertifikat da, gut. Sonst ein Fehler (nicht rc 0) mit der
# letzten Zeile zur Adresse aus dem Fehlerprotokoll von Apache, z. B. „No contact information“.
zertifikat_pruefen() {
  local zertifikat="$1" zeile=""
  if [ -s "$zertifikat" ]; then
    sag "  HTTPS-Zertifikat für $DOMAIN: da."
    return 0
  fi
  if [ -r "$APACHE_FEHLER_DATEI" ]; then
    zeile="$(grep -F -- "$DOMAIN" "$APACHE_FEHLER_DATEI" | tail -n 1 || true)"
  fi
  [ -n "$zeile" ] || zeile="(keine Zeile zu $DOMAIN in $APACHE_FEHLER_DATEI)"
  abbruch "Kein HTTPS-Zertifikat für $DOMAIN nach $ZERTIFIKAT_WARTEN s. Ohne Zertifikat ist die Seite nicht erreichbar (HTTP leitet auf HTTPS um).
  Fehlerprotokoll von Apache: $zeile
  Prüfen: Zeigt die Adresse per DNS auf diesen Server? Steht MDContactEmail in /etc/apache2/conf-available/apps.conf (MAIL in der Ziel-Datei, dann server/einrichten.sh)?
  Alles andere ist angelegt. Kommt das Zertifikat später, gilt es nach systemctl reload apache2 (sonst nachts von selbst)."
}

# seite_text: die Apache-Seite der App (sites-available/app-NAME.conf). Vorgabe: HTTPS mit einem
# Zertifikat von mod_md, HTTP leitet um. Mit OHNE_ZERTIFIKAT=1 nur HTTP auf Port 80: kein MDomain,
# keine Umleitung, kein *:443. Der Teil ab „Nur diese Adresse“ ist für beide gleich.
seite_text() {
if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
cat <<EOF
# Verwaltet von app-anlegen.sh
# Die App $NAME unter http://$DOMAIN, OHNE Zertifikat (--ohne-zertifikat): nur für Testdaten.
# Passwörter gehen unverschlüsselt durchs Netz. Ein Lauf ohne --ohne-zertifikat schreibt die Seite mit HTTPS.

<VirtualHost *:80>
	ServerName $DOMAIN
EOF
else
cat <<EOF
# Verwaltet von app-anlegen.sh
# Die App $NAME unter https://$DOMAIN. Das Zertifikat holt und erneuert mod_md.
MDomain $DOMAIN

<VirtualHost *:80>
	ServerName $DOMAIN
	# Alles auf HTTPS. Die Prüfung von Let's Encrypt beantwortet mod_md vorher selbst.
	Redirect permanent / https://$DOMAIN/
</VirtualHost>

<VirtualHost *:443>
	ServerName $DOMAIN
	SSLEngine on
	# HSTS genau einmal, auch für Dateien, die Apache selbst ausliefert. Die App sendet die Kopfzeile
	# auch; Kopfzeilen von PHP (proxy_fcgi) stehen in der Tabelle von "always" und werden hier
	# ersetzt. Die Zeile mit unset räumt die andere Tabelle, falls doch eine dort steht.
	Header onsuccess unset Strict-Transport-Security
	Header always set Strict-Transport-Security "max-age=31536000"
EOF
fi
cat <<EOF

	# nosniff genau einmal, auch für die festen Dateien (CSS, JS, robots.txt), die Apache selbst
	# ausliefert. Die App sendet die Kopfzeile auch; wie bei HSTS ersetzt "always" die von PHP,
	# und die Zeile mit unset räumt die andere Tabelle.
	Header onsuccess unset X-Content-Type-Options
	Header always set X-Content-Type-Options "nosniff"

	# Nur diese Adresse: Eine fremde im Host-Kopf käme sonst in Links, Mails und QR-Codes der App.
	RewriteEngine on
	RewriteCond %{HTTP_HOST} !=$DOMAIN [NC]
	RewriteRule ^ - [F]

	# Im Netz ist nur dieser Ordner; Adressen ohne Datei gehen an index.php.
	DocumentRoot $BASIS/app/$WEBROOT
	<Directory $BASIS/app/$WEBROOT>
		Options None
		AllowOverride None
		Require all granted
		DirectoryIndex index.php index.html
		FallbackResource /index.php
	</Directory>

	# PHP über den eigenen PHP-Bereich der App, nur für Dateien, die es gibt.
	<FilesMatch "\.php\$">
		<If "-f %{REQUEST_FILENAME}">
			SetHandler "proxy:unix:/run/php/$BENUTZER.sock|fcgi://$BENUTZER/"
		</If>
	</FilesMatch>

	LimitRequestBody $((ANFRAGE_MB * 1024 * 1024))
</VirtualHost>
EOF
}

# Der ganze Ablauf steht in haupt() und läuft erst in der letzten Zeile. Das Skript kommt
# über die Verbindung (bash -s): Bricht sie mittendrin ab, liest bash die Funktion nicht zu
# Ende und führt nichts davon aus. Und kein Befehl darin kann den Rest des Skripts von der
# Eingabe lesen. Der Rumpf ist der Übersicht halber nicht eingerückt.
haupt() {

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --name)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      NAME="${2:-}"
      shift
      ;;
    --domain)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      DOMAIN="${2:-}"
      shift
      ;;
    --webroot)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      WEBROOT="${2:-}"
      shift
      ;;
    --zeitzone)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      ZEITZONE="${2:-}"
      shift
      ;;
    --ohne-zertifikat) OHNE_ZERTIFIKAT=1 ;;
    *)
      printf 'Unbekannte Angabe: %s\n' "$1" >&2
      exit 2
      ;;
  esac
  shift
done

re='^[a-z][a-z0-9-]{1,27}$'
[[ "$NAME" =~ $re ]] || abbruch "--name: nur Kleinbuchstaben, Ziffern, Bindestriche (2 bis 28 Zeichen, vorn ein Buchstabe)"
re='^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$'
[[ "$DOMAIN" =~ $re ]] || abbruch "--domain ist keine gültige Adresse"
re='^[a-z0-9][a-z0-9_-]*$'
[[ "$WEBROOT" =~ $re ]] || abbruch "--webroot darf nur ein einfacher Ordnername sein"
re='^[A-Za-z][A-Za-z0-9_+-]*(/[A-Za-z0-9_+-]+)*$'
[[ "$ZEITZONE" =~ $re ]] || abbruch "--zeitzone ist ungültig"

BENUTZER="app-$NAME"
BASIS="/srv/apps/$NAME"

[ "$PROBE" = 1 ] && sag "PROBELAUF: Es wird nichts geändert."
ADRESSE="https://$DOMAIN"
if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
  ADRESSE="http://$DOMAIN"
  printf '\n!!! %s\n\n' "$WARNUNG" >&2
fi

# ---------------------------------------------------------------------------
schritt "Prüfen"

if [ "$(id -u)" != 0 ] && [ "$PROBE" != 1 ]; then
  abbruch "Dieses Skript muss als root laufen."
fi

php_version=""
if command -v php >/dev/null 2>&1; then
  php_version="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;' 2>/dev/null || true)"
fi
if [ -z "$php_version" ] || [ ! -f "$APACHE_ORDNER/conf-available/apps.conf" ]; then
  if [ "$PROBE" = 1 ]; then
    sag "  Hinweis: Der Server ist noch nicht eingerichtet (PHP oder Apache fehlt)."
    php_version="${php_version:-X.Y}"
  else
    abbruch "Der Server ist noch nicht eingerichtet (PHP oder Apache fehlt). Zuerst server-einrichten.sh."
  fi
fi
sag "  PHP $php_version, App \"$NAME\" unter $ADRESSE"

# Eine Adresse darf nur zu einer App gehören.
SEITE="$APACHE_ORDNER/sites-available/$BENUTZER.conf"
for andere in "$APACHE_ORDNER"/sites-available/app-*.conf; do
  [ -f "$andere" ] || continue
  [ "$andere" = "$SEITE" ] && continue
  if grep -Eq "^[[:space:]]*(ServerName|MDomain)[[:space:]]+${DOMAIN//./\\.}\$" "$andere"; then
    abbruch "Die Adresse $DOMAIN gehört schon zu einer anderen App: $andere"
  fi
done

# ---------------------------------------------------------------------------
schritt "Benutzer und Ordner"

if id "$BENUTZER" >/dev/null 2>&1; then
  sag "  unverändert: Benutzer $BENUTZER"
else
  tu useradd --system --user-group --home-dir "$BASIS" --no-create-home --shell /usr/sbin/nologin "$BENUTZER"
fi

tu install -d -m 755 -o root -g root "$BASIS"
tu install -d -m 755 -o root -g root "$BASIS/app"
tu install -d -m 755 -o root -g root "$BASIS/app/$WEBROOT"
tu install -d -m 750 -o "$BENUTZER" -g "$BENUTZER" "$BASIS/data"
tu install -d -m 700 -o "$BENUTZER" -g "$BENUTZER" "$BASIS/data/sessions"
tu install -d -m 750 -o root -g "$BENUTZER" "$BASIS/config"
tu install -d -m 755 -o root -g root "$BASIS/kita"

if [ -e "$BASIS/config/env" ]; then
  sag "  unverändert: $BASIS/config/env (wird nie überschrieben)"
else
  tu install -m 640 -o root -g "$BENUTZER" /dev/null "$BASIS/config/env"
fi

# Platzhalter, bis die App zum ersten Mal eingespielt ist.
if [ -z "$(ls -A "$BASIS/app/$WEBROOT" 2>/dev/null || true)" ]; then
  schreibe "$BASIS/app/$WEBROOT/index.html" 644 <<'EOF'
<!doctype html>
<html lang="de">
<head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow"><title>Noch leer</title></head>
<body><p>Hier wird bald eine App eingespielt.</p></body>
</html>
EOF
fi

# ---------------------------------------------------------------------------
schritt "Eigener PHP-Bereich"

# Für alle Apps: Beim Neuladen von PHP (Einspielen, neue App) dürfen laufende Anfragen fertig werden, etwa ein Auslösen,
# das gerade die Mail schickt. Die Vorgabe von PHP-FPM bricht sie sofort ab. Solange eine läuft, warten neue Anfragen aller
# Apps: darum höchstens 15 Sekunden, weniger als die Prüfung der Seite in einspielen.sh wartet.
schreibe "/etc/php/$php_version/fpm/pool.d/00-alle-apps.conf" 644 <<'EOF'
; Verwaltet von app-anlegen.sh
[global]
process_control_timeout = 15s
EOF

schreibe "/etc/php/$php_version/fpm/pool.d/$BENUTZER.conf" 644 <<EOF
; Verwaltet von app-anlegen.sh
[$BENUTZER]
user = $BENUTZER
group = $BENUTZER
listen = /run/php/$BENUTZER.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = ondemand
pm.max_children = 5
pm.process_idle_timeout = 60s
; Ein Prozess wird nach so vielen Anfragen frisch gestartet (falls Speicher hängen bleibt).
pm.max_requests = 500
; Länger darf eine Anfrage nicht laufen; dann beendet PHP-FPM den Prozess.
request_terminate_timeout = 60s

; Die App erfährt ihre Pfade hierüber; im Code ist kein Pfad fest eingebaut.
env[APP_NAME] = $NAME
env[APP_DATA_DIR] = $BASIS/data
env[APP_ENV_FILE] = $BASIS/config/env
env[APP_KITA_DIR] = $BASIS/kita

php_admin_value[open_basedir] = $BASIS/:/tmp/
php_admin_value[session.save_path] = $BASIS/data/sessions
php_admin_value[date.timezone] = $ZEITZONE
php_admin_flag[display_errors] = off
php_admin_flag[log_errors] = on
; Fehler in eine Datei im Datenordner, nicht ins Protokoll des Servers (Aufräumen: logrotate, unten).
php_admin_value[error_log] = $BASIS/data/$PHP_FEHLER_DATEI
; Der größte Upload ist ein Logo (500 KB); Apache nimmt höchstens $ANFRAGE_MB MB an.
php_admin_value[upload_max_filesize] = 1M
php_admin_value[post_max_size] = ${ANFRAGE_MB}M
EOF

# Die PHP-Fehlerdatei: täglich gekürzt, nach $FEHLER_TAGE Tagen weg (wie die IP-Adressen in der App).
# ifempty: logrotate prüft das Alter (maxage) nur, wenn es die Datei auch dreht, also auch eine leere.
schreibe "/etc/logrotate.d/$BENUTZER" 644 <<EOF
# Verwaltet von app-anlegen.sh
$BASIS/data/$PHP_FEHLER_DATEI {
	su $BENUTZER $BENUTZER
	daily
	rotate $FEHLER_TAGE
	maxage $FEHLER_TAGE
	missingok
	ifempty
	copytruncate
	nocompress
}
EOF

if [ "$PROBE" = 1 ]; then
  sag "  würde prüfen und neu laden: PHP"
else
  "php-fpm$php_version" -t >/dev/null 2>&1 ||
    abbruch "Die PHP-Einstellung ist fehlerhaft: php-fpm$php_version -t"
  systemctl enable "php$php_version-fpm" >/dev/null 2>&1 || true
  systemctl reload-or-restart "php$php_version-fpm"
fi

# ---------------------------------------------------------------------------
schritt "Adresse im Webserver"

# Kein Zugriffsprotokoll: Es würde die IP-Adressen der Besucher speichern (keine CustomLog-Zeile;
# das gemeinsame other-vhosts-access-log schaltet server-einrichten.sh ab). Größere Anfragen lehnt
# Apache mit 413 ab, bevor sie PHP erreichen. Die Fristen für langsame Verbindungen stehen für alle
# Apps in /etc/apache2/conf-available/apps.conf (server-einrichten.sh).
seite_text | schreibe "$SEITE" 644

zertifikat="$MD_ORDNER/domains/$DOMAIN/pubcert.pem"
if [ "$PROBE" = 1 ]; then
  sag "  würde einschalten, prüfen und neu laden: Apache (a2ensite $BENUTZER)"
else
  schon_an=0
  [ -e "$APACHE_ORDNER/sites-enabled/$BENUTZER.conf" ] && schon_an=1
  a2ensite -q "$BENUTZER"
  if ! apache2ctl configtest >/dev/null 2>&1; then
    # Eine neue App wieder ausschalten, damit das Neuladen für die anderen Apps weiter klappt.
    # Eine schon laufende bleibt an; Apache läuft mit der alten Einstellung weiter.
    [ "$schon_an" = 1 ] || a2dissite -q "$BENUTZER" || true
    abbruch "Die Apache-Einstellung ist fehlerhaft: apache2ctl configtest. Apache wurde NICHT neu geladen."
  fi
  systemctl reload-or-restart apache2
  # Beim ersten Mal holt mod_md das Zertifikat nach dem Neuladen; es gilt erst nach einem
  # weiteren Neuladen. Sonst übernimmt das der nächtliche Timer apps-apache-neuladen.
  # Ohne Zertifikat (--ohne-zertifikat) gibt es nichts zu warten.
  if [ "$OHNE_ZERTIFIKAT" != 1 ] && [ ! -s "$zertifikat" ]; then
    sag "  Warte bis zu $ZERTIFIKAT_WARTEN s auf das erste HTTPS-Zertifikat für $DOMAIN ..."
    gewartet=0
    while [ "$gewartet" -lt "$ZERTIFIKAT_WARTEN" ]; do
      sleep 5
      gewartet=$((gewartet + 5))
      # Lag es vom vorigen Lauf schon bereit, hat das Neuladen oben es freigeschaltet: dann ist nichts mehr zu tun.
      if [ -s "$zertifikat" ]; then break; fi
      if [ -s "$MD_ORDNER/staging/$DOMAIN/pubcert.pem" ]; then
        systemctl reload apache2
        sleep 2
        break
      fi
    done
  fi
fi

# ---------------------------------------------------------------------------
schritt "Täglicher Lauf um $TAEGLICH_UM"

# Schließt verpasste Tage und räumt einmal am Tag auf (IP-Adressen, alte Tage,
# Fehlversuche), auch wenn niemand die App öffnet. Dieselben Angaben wie der
# PHP-Bereich oben (APP_*, Zeitzone), damit der Lauf denselben Tag sieht.
# Bringt die App kein bin/schliessen.php mit, überspringt systemd den Dienst.
schreibe "$SYSTEMD_ORDNER/$BENUTZER-taeglich.service" 644 <<EOF
# Verwaltet von app-anlegen.sh
[Unit]
Description=Täglicher Lauf der App $NAME (bin/schliessen.php)
ConditionPathExists=$BASIS/app/bin/schliessen.php

[Service]
Type=oneshot
User=$BENUTZER
Group=$BENUTZER
WorkingDirectory=$BASIS/app
Environment=APP_NAME=$NAME
Environment=APP_DATA_DIR=$BASIS/data
Environment=APP_ENV_FILE=$BASIS/config/env
Environment=APP_KITA_DIR=$BASIS/kita
ExecStart=/usr/bin/php -d date.timezone=$ZEITZONE $BASIS/app/bin/schliessen.php
EOF

schreibe "$SYSTEMD_ORDNER/$BENUTZER-taeglich.timer" 644 <<EOF
# Verwaltet von app-anlegen.sh
[Unit]
Description=Täglicher Lauf der App $NAME, jede Nacht um $TAEGLICH_UM

[Timer]
OnCalendar=*-*-* $TAEGLICH_UM:00 $ZEITZONE
Persistent=true

[Install]
WantedBy=timers.target
EOF

tu systemctl daemon-reload
tu systemctl enable --now "$BENUTZER-taeglich.timer"

# ---------------------------------------------------------------------------
schritt "Fertig"

if [ "$PROBE" = 1 ]; then
  sag "  Das war der Probelauf. Geändert wurde nichts."
else
  sag "  Die App \"$NAME\" hat ihren Platz: $BASIS"
  if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
    sag "  Ohne Zertifikat: erreichbar nur unter $ADRESSE/"
  else
    zertifikat_pruefen "$zertifikat"
  fi
fi
if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
  printf '\n!!! %s\n\n' "$WARNUNG" >&2
fi
}

haupt "$@"
