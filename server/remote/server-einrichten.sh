#!/usr/bin/env bash
# Macht aus einem frischen Ubuntu 26.04 einen Server für mehrere kleine PHP-Web-Apps.
#
# Läuft AUF DEM SERVER als root. Gestartet wird es vom Mac aus mit server/einrichten.sh.
# Es lässt sich gefahrlos mehrfach starten. Mit --probe zeigt es nur, was es tun würde.
#
# Alles kommt aus den Paketen von Ubuntu; das Skript trägt keine fremde Paketquelle ein.
set -euo pipefail

PROBE=0
MAIL=""
ZEITZONE="Europe/Berlin"
NEUSTART_UM="03:30"
SICHERUNG_TAGE=30
# Apps mit der Merker-Datei (siehe unten) bekommen keine nächtliche Sicherung;
# ihre Kopie vor dem Einspielen wird beim ersten nächtlichen Lauf entfernt, an dem sie
# älter als so viele Tage ist, also spätestens nach KOPIE_TAGE + 1 Tagen. Die Zahl steht
# auch im Satz der Datenschutz-Seite der Notbetreuung (Ansicht::SICHERUNG_SATZ);
# tests/test_datenschutz.php vergleicht beide.
KOPIE_TAGE=1
# Das Protokoll des Servers (journald) hebt Einträge so viele Tage auf, wie die App IP-Adressen.
JOURNAL_TAGE=14
# Apache lädt sich jede Nacht um diese Uhrzeit neu: Erst dann gilt ein Zertifikat, das
# mod_md neu geholt hat. Nach dem Neustart (03:30) und dem täglichen Lauf der Apps (04:10).
NEULADEN_UM="04:30"

# Nur für die Tests überschreibbar:
OS_RELEASE_DATEI="${OS_RELEASE_DATEI:-/etc/os-release}"
ROOT_SCHLUESSEL_DATEI="${ROOT_SCHLUESSEL_DATEI:-/root/.ssh/authorized_keys}"

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --mail)
      MAIL="${2:-}"
      shift
      ;;
    --zeitzone)
      ZEITZONE="${2:-}"
      shift
      ;;
    *)
      printf 'Unbekannte Angabe: %s\n' "$1" >&2
      exit 2
      ;;
  esac
  shift
done

sag() { printf '%s\n' "$*"; }
schritt() { printf '\n== %s\n' "$*"; }
abbruch() {
  printf 'ABBRUCH: %s\n' "$*" >&2
  exit 1
}

# Führt einen Befehl aus, im Probelauf zeigt es ihn nur.
tu() {
  if [ "$PROBE" = 1 ]; then
    printf '  würde ausführen: %s\n' "$*"
  else
    "$@"
  fi
}

# schreibe ZIEL RECHTE: schreibt den Text von der Eingabe in die Datei,
# aber nur, wenn sich der Inhalt ändert.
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

kandidat() {
  LC_ALL=C apt-cache policy "$1" 2>/dev/null | awk '/Candidate:/ {print $2; exit}'
}

# bereiche PAKET: die Bereiche (main, universe, ...), aus denen die Version kommt, die apt
# installieren würde; eine Zeile je Paketquelle. Die Zeile mit /var/lib/dpkg/status zählt nicht.
bereiche() {
  LC_ALL=C apt-cache policy "$1" 2>/dev/null | awk '
    /^  Candidate:/ { kandidat = $2; next }
    /^  Version table:/ { tabelle = 1; next }
    !tabelle { next }
    /^ \*\*\* / || /^     [^ ]/ { v = $0; sub(/^ (\*\*\*)? */, "", v); split(v, f, " "); drin = (f[1] == kandidat); next }
    drin && /^        [0-9-]+ / {
      if ($2 ~ /^\//) next
      n = split($3, teil, "/")
      print (n >= 2 ? teil[n] : "?")
    }'
}

re='^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+$'
if [ -n "$MAIL" ]; then
  [[ "$MAIL" =~ $re ]] || abbruch "--mail ist keine gültige Adresse"
fi
re='^[A-Za-z0-9_+-]+(/[A-Za-z0-9_+-]+)*$'
[[ "$ZEITZONE" =~ $re ]] || abbruch "--zeitzone ist ungültig"

[ "$PROBE" = 1 ] && sag "PROBELAUF: Es wird nichts geändert."

# ---------------------------------------------------------------------------
schritt "Prüfen: System und Rechte"

if [ "$(id -u)" != 0 ]; then
  if [ "$PROBE" = 1 ]; then
    sag "  Hinweis: läuft nicht als root. Der echte Lauf braucht root."
  else
    abbruch "Dieses Skript muss als root laufen."
  fi
fi

[ -f "$OS_RELEASE_DATEI" ] || abbruch "$OS_RELEASE_DATEI fehlt: Das ist kein Ubuntu."
os_id="$(awk -F= '$1=="ID" {gsub(/"/,"",$2); print $2}' "$OS_RELEASE_DATEI")"
os_version="$(awk -F= '$1=="VERSION_ID" {gsub(/"/,"",$2); print $2}' "$OS_RELEASE_DATEI")"
[ "$os_id" = "ubuntu" ] || abbruch "Das Skript ist für Ubuntu gebaut, hier läuft: ${os_id:-unbekannt}"
if [ "$os_version" = "26.04" ]; then
  sag "  Ubuntu $os_version: passt."
else
  sag "  WARNUNG: gebaut und geprüft für Ubuntu 26.04, hier läuft $os_version."
fi

# ---------------------------------------------------------------------------
schritt "Pakete aus den Ubuntu-Quellen"

# Nur Pakete aus dem Bereich „main“: Für sie gibt es Sicherheits-Updates ohne Ubuntu Pro.
# mod_md (HTTPS-Zertifikate) steckt in apache2. Kein mod_php: PHP läuft als php-fpm.
PAKETE="apache2 php-fpm php-cli php-sqlite3 php-mbstring sqlite3 ufw unattended-upgrades logrotate rsync curl ca-certificates"

tu apt-get update -q

fehlend=""
nicht_main=""
for paket in $PAKETE; do
  version="$(kandidat "$paket")"
  if [ -z "$version" ] || [ "$version" = "(none)" ]; then
    fehlend="$fehlend $paket"
    sag "  $paket: NICHT in den Paketquellen"
    continue
  fi
  bereich="$(bereiche "$paket" | sort -u | tr '\n' ' ' | sed 's/ $//')"
  if [ "$bereich" = main ]; then
    sag "  $paket: $version (main)"
  else
    nicht_main="$nicht_main $paket (${bereich:-Bereich unbekannt})"
    sag "  $paket: $version, NICHT aus main: ${bereich:-Bereich unbekannt}"
  fi
done
# Auch im Probelauf ein Abbruch: Genau das soll der Probelauf vorher zeigen.
if [ -n "$nicht_main" ]; then
  abbruch "Diese Pakete kämen nicht aus dem Bereich main von Ubuntu:$nicht_main
  Für andere Bereiche gibt es Sicherheits-Updates im Regelfall nur mit Ubuntu Pro. Es wird nichts installiert. Bitte melden."
fi
if [ -n "$fehlend" ]; then
  if [ "$PROBE" = 1 ]; then
    sag "  WARNUNG: nicht gefunden:$fehlend"
    sag "  Im Probelauf werden die Paketlisten nicht aufgefrischt; das kann auch an alten Listen liegen."
  else
    abbruch "Diese Pakete bringt Ubuntu hier nicht mit:$fehlend
  Es wird keine fremde Paketquelle eingetragen. Bitte melden."
  fi
fi

# shellcheck disable=SC2086  # die Paketliste soll in einzelne Wörter zerfallen
tu env DEBIAN_FRONTEND=noninteractive apt-get install -y -q $PAKETE

# ---------------------------------------------------------------------------
schritt "Zeitzone"

aktuelle_zone="$(timedatectl show -p Timezone --value 2>/dev/null || true)"
if [ "$aktuelle_zone" = "$ZEITZONE" ]; then
  sag "  unverändert: $ZEITZONE"
else
  tu timedatectl set-timezone "$ZEITZONE"
fi

# ---------------------------------------------------------------------------
schritt "Sicherheits-Updates von selbst, Neustart nachts um $NEUSTART_UM"

schreibe /etc/apt/apt.conf.d/20auto-upgrades 644 <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
APT::Periodic::AutocleanInterval "7";
EOF

schreibe /etc/apt/apt.conf.d/52apps-wartung 644 <<EOF
// Verwaltet von server-einrichten.sh
Unattended-Upgrade::Automatic-Reboot "true";
Unattended-Upgrade::Automatic-Reboot-Time "$NEUSTART_UM";
Unattended-Upgrade::Remove-Unused-Kernel-Packages "true";
Unattended-Upgrade::Remove-Unused-Dependencies "true";
EOF

# ---------------------------------------------------------------------------
schritt "Protokoll des Servers: $JOURNAL_TAGE Tage"

# Fehler von Diensten können IP-Adressen und Adressen enthalten.
tu install -d -m 755 -o root -g root /etc/systemd/journald.conf.d
schreibe /etc/systemd/journald.conf.d/50-apps.conf 644 <<EOF
# Verwaltet von server-einrichten.sh
[Journal]
MaxRetentionSec=${JOURNAL_TAGE}day
EOF
tu systemctl restart systemd-journald

# ---------------------------------------------------------------------------
schritt "Anmeldung nur noch per Schlüssel"

ssh_port=22
if command -v sshd >/dev/null 2>&1; then
  gefunden="$(sshd -T 2>/dev/null | awk '$1=="port" {print $2; exit}' || true)"
  [ -n "$gefunden" ] && ssh_port="$gefunden"
fi

if [ ! -d /etc/ssh/sshd_config.d ]; then
  sag "  übersprungen: kein SSH-Dienst mit /etc/ssh/sshd_config.d gefunden."
elif [ ! -s "$ROOT_SCHLUESSEL_DATEI" ]; then
  sag "  ÜBERSPRUNGEN: Für root ist kein Schlüssel hinterlegt ($ROOT_SCHLUESSEL_DATEI)."
  sag "  Die Anmeldung mit Passwort bleibt deshalb an, sonst käme niemand mehr auf den Server."
else
  # Der Name beginnt mit 10, damit die Datei vor den Vorgaben des Anbieters gilt.
  schreibe /etc/ssh/sshd_config.d/10-apps.conf 644 <<'EOF'
# Verwaltet von server-einrichten.sh
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin prohibit-password
EOF
  if [ "$PROBE" = 1 ]; then
    sag "  würde prüfen und neu laden: SSH-Dienst"
  else
    sshd -t || abbruch "Die SSH-Einstellung ist fehlerhaft; der Dienst wurde NICHT neu geladen."
    systemctl try-reload-or-restart ssh
  fi
fi

# ---------------------------------------------------------------------------
schritt "Firewall: nur SSH ($ssh_port), 80 und 443, für IPv4 und IPv6"

tu ufw allow "$ssh_port/tcp"
tu ufw allow 80/tcp
tu ufw allow 443/tcp
tu ufw --force enable

# ---------------------------------------------------------------------------
schritt "Ordner für Apps und Sicherungen"

tu install -d -m 755 -o root -g root /srv/apps
tu install -d -m 700 -o root -g root /var/backups/apps

# ---------------------------------------------------------------------------
schritt "Webserver Apache: eine Datei je App, HTTPS-Zertifikate von selbst (mod_md)"

# mpm_event mit PHP über php-fpm (proxy_fcgi); mod_php und mpm_prefork bleiben aus.
if [ -d /etc/apache2/mods-enabled ]; then
  for modul in /etc/apache2/mods-enabled/php*.load /etc/apache2/mods-enabled/mpm_prefork.load /etc/apache2/mods-enabled/mpm_worker.load; do
    [ -e "$modul" ] || continue
    tu a2dismod -q "$(basename "$modul" .load)"
  done
fi
tu a2enmod -q mpm_event proxy_fcgi md ssl headers rewrite reqtimeout
# Kein Zugriffsprotokoll (es würde die IP-Adressen der Besucher speichern), keine Standard-Seite.
tu a2disconf -q other-vhosts-access-log
tu a2dissite -q 000-default
# Die Vorlage von php-fpm schickt PHP an den gemeinsamen Bereich www-data; jede App hat ihren eigenen.
for vorlage in /etc/apache2/conf-enabled/php*-fpm.conf; do
  [ -e "$vorlage" ] || continue
  tu a2disconf -q "$(basename "$vorlage" .conf)"
done

# Fristen für langsame Verbindungen, für alle Apps: TLS-Handschlag und Kopfzeilen je 10 s,
# der Inhalt einer Anfrage 30 s (ein Logo von 500 KB braucht dafür rund 140 kbit/s), sonst
# wartet Apache höchstens 2 min auf eine Antwort (PHP bricht schon nach 60 s ab).
{
  printf '# Verwaltet von server-einrichten.sh. Nicht von Hand ändern.\n'
  printf '# Jede App hat ihre eigene Datei: /etc/apache2/sites-available/app-NAME.conf (app-anlegen.sh).\n\n'
  printf '# HTTPS-Zertifikate von Let'"'"'s Encrypt, geholt und erneuert von mod_md.\n'
  printf 'MDCertificateAgreement accepted\n'
  printf 'MDStoreDir /etc/apache2/md\n'
  if [ -n "$MAIL" ]; then
    printf 'MDContactEmail %s\n' "$MAIL"
  fi
  printf '\nRequestReadTimeout handshake=10 header=10 body=30\n'
  printf 'Timeout 120\n'
  printf '\n# Wenig über den Server verraten.\n'
  printf 'ServerTokens Prod\nServerSignature Off\nTraceEnable Off\n'
} | schreibe /etc/apache2/conf-available/apps.conf 644
tu a2enconf -q apps

# Ein neues Zertifikat gilt erst, wenn Apache neu geladen ist; mod_md tut das nicht selbst.
schreibe /etc/systemd/system/apps-apache-neuladen.service 644 <<'EOF'
# Verwaltet von server-einrichten.sh
[Unit]
Description=Apache neu laden (neue HTTPS-Zertifikate von mod_md gelten dann)

[Service]
Type=oneshot
ExecStart=/usr/bin/systemctl reload apache2.service
EOF

schreibe /etc/systemd/system/apps-apache-neuladen.timer 644 <<EOF
# Verwaltet von server-einrichten.sh
[Unit]
Description=Apache jede Nacht um $NEULADEN_UM neu laden

[Timer]
OnCalendar=*-*-* $NEULADEN_UM:00
Persistent=true

[Install]
WantedBy=timers.target
EOF

# Fehler von Apache stehen in /var/log/apache2/error.log (mit IP-Adressen). Ubuntu kürzt die
# Datei täglich und hebt so viele Tage auf, wie in /etc/logrotate.d/apache2 steht.
if [ -f /etc/logrotate.d/apache2 ]; then
  if grep -Eq "^[[:space:]]*rotate $JOURNAL_TAGE\$" /etc/logrotate.d/apache2 &&
    grep -Eq '^[[:space:]]*daily$' /etc/logrotate.d/apache2; then
    sag "  Fehlerprotokoll von Apache: täglich gekürzt, $JOURNAL_TAGE Tage."
  else
    sag "  WARNUNG: /etc/logrotate.d/apache2 hebt das Fehlerprotokoll nicht genau $JOURNAL_TAGE Tage auf. Bitte melden."
  fi
fi

if [ "$PROBE" = 1 ]; then
  sag "  würde prüfen und neu laden: Apache"
else
  apache2ctl configtest >/dev/null 2>&1 ||
    abbruch "Die Apache-Einstellung ist fehlerhaft: apache2ctl configtest"
  systemctl enable apache2 >/dev/null 2>&1 || true
  # restart statt reload: Ein Wechsel des MPM gilt erst nach einem Neustart.
  systemctl restart apache2
  systemctl daemon-reload
  systemctl enable --now apps-apache-neuladen.timer
fi

# ---------------------------------------------------------------------------
schritt "Nächtliche Sicherung der Datenbanken (02:30, $SICHERUNG_TAGE Tage aufbewahrt; Apps mit Merker-Datei: keine, Kopie vor dem Einspielen höchstens $((KOPIE_TAGE + 1)) Tage)"

sed -e "s/@TAGE@/$SICHERUNG_TAGE/" -e "s/@KOPIE_TAGE@/$KOPIE_TAGE/" <<'EOF' | schreibe /usr/local/sbin/apps-sicherung 755
#!/usr/bin/env bash
# Verwaltet von server-einrichten.sh
# Sichert die SQLite-Datenbanken aller Apps nach /var/backups/apps.
# Mit einem App-Namen als Angabe: nur diese App (so vor jedem Einspielen).
# Eine App, deren Code die Datei MERKER enthält (/srv/apps/NAME/app/MERKER),
# bekommt nachts keine Sicherung; mit ihrem Namen als Angabe wird sie gesichert
# wie jede andere. Ihre Kopien werden beim ersten Lauf entfernt, an dem sie älter
# als KOPIE_TAGE Tage sind, die der anderen Apps nach TAGE Tagen. Aufgeräumt werden
# alle Dateien im Ordner der App, auch Reste eines Laufs, der mittendrin abbrach.
set -euo pipefail

APPS=/srv/apps
ZIEL=/var/backups/apps
TAGE=@TAGE@
KOPIE_TAGE=@KOPIE_TAGE@
MERKER=keine-nachtsicherung

nur="${1:-}"
case "$nur" in
  *[!a-z0-9-]*)
    echo "Ungültiger App-Name." >&2
    exit 2
    ;;
esac
if [ -n "$nur" ] && [ ! -d "$APPS/$nur" ]; then
  echo "Diese App gibt es nicht: $nur" >&2
  exit 2
fi

stempel="$(date +%Y%m%d-%H%M%S)"
fehler=0
anzahl=0
for ordner in "$APPS"/*/; do
  [ -d "$ordner" ] || continue
  name="$(basename "$ordner")"
  if [ -n "$nur" ] && [ "$nur" != "$name" ]; then continue; fi
  [ -d "${ordner}data" ] || continue
  if [ -e "${ordner}app/$MERKER" ]; then
    # Älter als KOPIE_TAGE Tage (auf die Minute gerechnet): weg.
    alt=(-mmin +"$((KOPIE_TAGE * 24 * 60))")
    if [ -z "$nur" ]; then
      echo "keine nächtliche Sicherung: $name"
      [ -d "$ZIEL/$name" ] && find "$ZIEL/$name" -type f "${alt[@]}" -delete
      continue
    fi
  else
    alt=(-mtime +"$TAGE")
  fi
  install -d -m 700 "$ZIEL/$name"
  for db in "${ordner}data"/*.sqlite "${ordner}data"/*.sqlite3 "${ordner}data"/*.db; do
    [ -f "$db" ] || continue
    case "$db" in
      *"'"*)
        echo "FEHLER: Dateiname mit Anführungszeichen wird nicht gesichert: $db" >&2
        fehler=1
        continue
        ;;
    esac
    aus="$ZIEL/$name/$stempel-$(basename "$db")"
    if sqlite3 "$db" ".backup '$aus'" && gzip -f "$aus"; then
      chmod 600 "$aus.gz"
      echo "gesichert: $aus.gz"
      anzahl=$((anzahl + 1))
    else
      # Keine Kopie ohne Kompression und keine halbe .gz liegen lassen.
      rm -f "$aus" "$aus.gz"
      echo "FEHLER beim Sichern: $db" >&2
      fehler=1
    fi
  done
  # Hochgeladenes Logo und Favicon aus dem Datenordner: eine eigene Datei, nur wenn es sie gibt.
  bilder=()
  for bild in logo-hochgeladen.png logo-hochgeladen.jpg favicon.png favicon.ico; do
    if [ -f "${ordner}data/$bild" ]; then bilder+=("$bild"); fi
  done
  if [ "${#bilder[@]}" -gt 0 ]; then
    aus="$ZIEL/$name/$stempel-bilder.tar.gz"
    if (umask 077 && tar -czf "$aus" -C "${ordner}data" -- "${bilder[@]}") && chmod 600 "$aus"; then
      echo "gesichert: $aus"
    else
      rm -f "$aus"
      echo "FEHLER beim Sichern der Bilder: $name" >&2
      fehler=1
    fi
  fi
  # Dateien, die älter als TAGE (mit Merker: KOPIE_TAGE) Tage sind, werden entfernt.
  find "$ZIEL/$name" -type f "${alt[@]}" -delete
done
[ "$anzahl" -gt 0 ] || echo "Keine Datenbank gefunden, nichts zu sichern."
exit "$fehler"
EOF

schreibe /etc/systemd/system/apps-sicherung.service 644 <<'EOF'
[Unit]
Description=Sicherung der App-Datenbanken

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/apps-sicherung
EOF

schreibe /etc/systemd/system/apps-sicherung.timer 644 <<'EOF'
[Unit]
Description=Sicherung der App-Datenbanken, jede Nacht (außer Apps mit Merker-Datei)

[Timer]
OnCalendar=*-*-* 02:30:00
Persistent=true

[Install]
WantedBy=timers.target
EOF

tu systemctl daemon-reload
tu systemctl enable --now apps-sicherung.timer

# ---------------------------------------------------------------------------
schritt "Fertig"

if command -v php >/dev/null 2>&1; then
  sag "  PHP: $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo unbekannt)"
else
  sag "  PHP: noch nicht installiert"
fi
if [ "$PROBE" = 1 ]; then
  sag "  Das war der Probelauf. Geändert wurde nichts."
else
  sag "  Der Server ist eingerichtet. Als Nächstes wird die App angelegt."
fi
