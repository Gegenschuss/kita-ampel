#!/usr/bin/env bash
# Macht aus einem frischen Ubuntu 26.04 einen Server für mehrere kleine PHP-Web-Apps.
#
# Läuft AUF DEM SERVER als root. Gestartet wird es vom Mac aus mit server/einrichten.sh.
# Es lässt sich gefahrlos mehrfach starten. Mit --probe zeigt es nur, was es tun würde.
# Mit --ohne-zertifikat (Testserver über reines HTTP, nur Testdaten) ist --mail nicht Pflicht.
#
# Alles kommt aus den Paketen von Ubuntu; das Skript trägt keine fremde Paketquelle ein.
set -euo pipefail

PROBE=0
MAIL=""
OHNE_ZERTIFIKAT=0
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
# Nur diese Apache-Module bleiben an; alle anderen unter mods-enabled schaltet das Skript aus.
# Gebraucht von apps.conf und den Seiten der Apps (app-anlegen.sh). unixd, watchdog und
# log_config sind im Apache von Ubuntu fest eingebaut (keine .load-Datei) und fehlen deshalb.
APACHE_MODULE="mpm_event authz_core dir alias headers rewrite ssl proxy proxy_fcgi reqtimeout socache_shmcb md mime setenvif"

# Nur für die Tests überschreibbar:
OS_RELEASE_DATEI="${OS_RELEASE_DATEI:-/etc/os-release}"
MODULE_AN="${MODULE_AN:-/etc/apache2/mods-enabled}"
ROOT_SCHLUESSEL_DATEI="${ROOT_SCHLUESSEL_DATEI:-/root/.ssh/authorized_keys}"
SSHD_ORDNER="${SSHD_ORDNER:-/etc/ssh/sshd_config.d}"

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

# Liest die ganze Ausgabe (kein exit in awk): Endet der Leser früher, endet apt-cache an SIGPIPE,
# und mit pipefail bricht das Skript dann ohne Meldung ab.
kandidat() {
  LC_ALL=C apt-cache policy "$1" 2>/dev/null | awk '/Candidate:/ && !gesehen {print $2; gesehen = 1}'
}

# herkuenfte: je Paketquelle aus apt-cache policy (ohne Paket) eine Zeile
# „URL Suite/Bereich Architektur<Tab>Ursprung“; der Ursprung ist das Feld o= aus der Release-Datei
# der Quelle (Ubuntu und seine Spiegel: „Ubuntu“). Die Zeile mit /var/lib/dpkg/status zählt nicht.
herkuenfte() {
  LC_ALL=C apt-cache policy 2>/dev/null | awk '
    /^ *-?[0-9]+ / { quelle = ($2 ~ /^\// ? "" : $2 " " $3 " " $4); next }
    quelle != "" && /^ +release / {
      r = $0; sub(/^ +release /, "", r)
      o = ""; n = split(r, feld, ",")
      for (i = 1; i <= n; i++) if (feld[i] ~ /^o=/) o = substr(feld[i], 3)
      print quelle "\t" o
      quelle = ""
    }'
}

# bereiche PAKET: die Bereiche (main, universe, ...), aus denen die Version kommt, die apt
# installieren würde; eine Zeile je Paketquelle. Die Zeile mit /var/lib/dpkg/status zählt nicht.
# Ist der Ursprung der Quelle nicht Ubuntu (siehe herkuenfte, in HERKUENFTE), steht er dahinter:
# „main (Ursprung Fremd)“. Eine fremde Quelle, die ihre Pakete auch „main“ nennt, zählt so nicht als main.
bereiche() {
  LC_ALL=C apt-cache policy "$1" 2>/dev/null | HERKUENFTE="${HERKUENFTE:-}" awk '
    BEGIN {
      n = split(ENVIRON["HERKUENFTE"], zeile, "\n")
      for (i = 1; i <= n; i++) if (split(zeile[i], t, "\t") == 2) ursprung[t[1]] = t[2]
    }
    /^  Candidate:/ { kandidat = $2; next }
    /^  Version table:/ { tabelle = 1; next }
    !tabelle { next }
    /^ \*\*\* / || /^     [^ ]/ { v = $0; sub(/^ (\*\*\*)? */, "", v); split(v, f, " "); drin = (f[1] == kandidat); next }
    drin && /^        [0-9-]+ / {
      if ($2 ~ /^\//) next
      n = split($3, teil, "/")
      b = (n >= 2 ? teil[n] : "?")
      q = $2 " " $3 " " $4
      if (!(q in ursprung) || ursprung[q] == "") b = b " (Ursprung unbekannt)"
      else if (ursprung[q] != "Ubuntu") b = b " (Ursprung " ursprung[q] ")"
      print b
    }'
}

# Der ganze Ablauf steht in haupt() und läuft erst in der letzten Zeile. Das Skript kommt
# über die Verbindung (bash -s): Bricht sie mittendrin ab, liest bash die Funktion nicht zu
# Ende und führt nichts davon aus. Und kein Befehl darin kann den Rest des Skripts von der
# Eingabe lesen. Der Rumpf ist der Übersicht halber nicht eingerückt.
haupt() {

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --mail)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      MAIL="${2:-}"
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

# Auch im Probelauf ein Abbruch: Ohne Kontakt-Adresse stellt Let's Encrypt kein Zertifikat aus
# (mod_md: „No contact information is available“), und die Seiten wären über HTTPS nicht erreichbar.
# Nur ein Testserver ohne Zertifikat (--ohne-zertifikat) braucht keine.
if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
  printf '\n!!! Ohne Zertifikat: Passwörter gehen unverschlüsselt durchs Netz. Nur für Testdaten.\n\n' >&2
else
  [ -n "$MAIL" ] || abbruch "--mail fehlt. Let's Encrypt braucht eine Kontakt-Adresse (MDContactEmail), sonst gibt es kein HTTPS-Zertifikat. Es wurde nichts geändert."
fi
re='^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+$'
[ -z "$MAIL" ] || [[ "$MAIL" =~ $re ]] || abbruch "--mail ist keine gültige Adresse"
re='^[A-Za-z][A-Za-z0-9_+-]*(/[A-Za-z0-9_+-]+)*$'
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
# Dazu muss die Quelle von Ubuntu sein (Ursprung o=Ubuntu in ihrer Release-Datei, auch bei Spiegeln),
# nicht nur ihr Bereich „main“ heißen: Den Namen des Bereichs kann sich jede fremde Quelle geben.
# mod_md (HTTPS-Zertifikate) steckt in apache2. Kein mod_php: PHP läuft als php-fpm.
# php8.5-intl: Normalizer, damit Namen gleich verglichen werden (NFC, src/kern.php).
# Die echten Paketnamen statt der Metapakete php-fpm, php-mbstring, php-intl: die liegen in universe.
PAKETE="apache2 php8.5-fpm php-cli php-sqlite3 php8.5-mbstring php8.5-intl sqlite3 ufw unattended-upgrades logrotate rsync curl ca-certificates"
# Die einzigen Ausnahmen von main, fest und kurz; sie dürfen nur aus universe kommen (nicht aus
# multiverse oder anderswoher). Gleiches Quellpaket wie php8.5-cli (main), Sicherheits-Updates
# über resolute-security.
AUSNAHMEN_UNIVERSE="php8.5-fpm php8.5-intl"
AUSNAHME_GRUND="gleiches Quellpaket wie php8.5-cli (main), Sicherheits-Updates über resolute-security"

tu apt-get update -q
# Der Ursprung jeder Paketquelle, einmal für alle Pakete (siehe bereiche).
HERKUENFTE="$(herkuenfte)"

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
  elif [ "$bereich" = universe ] && [[ " $AUSNAHMEN_UNIVERSE " == *" $paket "* ]]; then
    sag "  $paket: $version (universe, zugelassen: $AUSNAHME_GRUND)"
  else
    nicht_main="$nicht_main $paket (${bereich:-Bereich unbekannt})"
    sag "  $paket: $version, NICHT aus main von Ubuntu: ${bereich:-Bereich unbekannt}"
  fi
done
# Auch im Probelauf ein Abbruch: Genau das soll der Probelauf vorher zeigen.
if [ -n "$nicht_main" ]; then
  abbruch "Diese Pakete kämen nicht aus dem Bereich main von Ubuntu:$nicht_main
  Zugelassen sind sonst nur $AUSNAHMEN_UNIVERSE aus universe. Für andere Bereiche gibt es Sicherheits-Updates im Regelfall nur mit Ubuntu Pro. Es wird nichts installiert. Bitte melden."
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
# Gelöscht werden nur abgeschlossene Dateien: jeden Tag eine neue, sonst bliebe Altes bis zu einem Monat länger.
MaxFileSec=1day
EOF
tu systemctl restart systemd-journald

# ---------------------------------------------------------------------------
schritt "Anmeldung nur noch per Schlüssel"

ssh_port=22
if command -v sshd >/dev/null 2>&1; then
  gefunden="$(sshd -T 2>/dev/null | awk '$1=="port" && !gesehen {print $2; gesehen = 1}' || true)"
  [ -n "$gefunden" ] && ssh_port="$gefunden"
fi

ssh_datei="$SSHD_ORDNER/10-apps.conf"
if [ ! -d "$SSHD_ORDNER" ]; then
  sag "  übersprungen: kein SSH-Dienst mit $SSHD_ORDNER gefunden."
elif [ ! -s "$ROOT_SCHLUESSEL_DATEI" ]; then
  sag "  ÜBERSPRUNGEN: Für root ist kein Schlüssel hinterlegt ($ROOT_SCHLUESSEL_DATEI)."
  sag "  Die Anmeldung mit Passwort bleibt deshalb an, sonst käme niemand mehr auf den Server."
else
  # Die bisherige Datei (oder dass es keine gab) merken: Scheitert eine Prüfung, kommt sie zurück.
  ssh_alt=""
  if [ "$PROBE" != 1 ] && [ -f "$ssh_datei" ]; then
    ssh_alt="$(mktemp "$SSHD_ORDNER/.10-apps.conf.alt.XXXXXX")"
    cp -p "$ssh_datei" "$ssh_alt"
  fi
  ssh_zuruecklegen() {
    if [ -n "$ssh_alt" ]; then mv -f "$ssh_alt" "$ssh_datei"; else rm -f "$ssh_datei"; fi
  }
  # Der Name beginnt mit 10, damit die Datei vor den Vorgaben des Anbieters gilt.
  schreibe "$ssh_datei" 644 <<'EOF'
# Verwaltet von server-einrichten.sh
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin prohibit-password
EOF
  if [ "$PROBE" = 1 ]; then
    sag "  würde prüfen, neu laden und die wirksame Einstellung prüfen (sshd -T): SSH-Dienst"
  else
    if ! sshd -t; then
      ssh_zuruecklegen
      abbruch "Die SSH-Einstellung ist fehlerhaft; die bisherige Datei liegt wieder da, der Dienst wurde NICHT neu geladen."
    fi
    if ! systemctl try-reload-or-restart ssh; then
      ssh_zuruecklegen
      abbruch "Der SSH-Dienst ließ sich nicht neu laden; die bisherige Datei liegt wieder da. Bitte melden."
    fi
    # Was sshd wirklich nimmt: Eine Datei des Anbieters mit kleinerer Nummer oder ein Eintrag
    # in sshd_config selbst ginge vor. sshd -T zeigt prohibit-password unter dem alten Namen.
    wirksam="$(sshd -T 2>/dev/null || true)"
    falsch=""
    # Ohne Leitung: grep -q endet beim ersten Treffer, ein printf davor endete dann an SIGPIPE.
    grep -qx 'passwordauthentication no' <<<"$wirksam" || falsch="$falsch PasswordAuthentication"
    grep -qx 'kbdinteractiveauthentication no' <<<"$wirksam" || falsch="$falsch KbdInteractiveAuthentication"
    grep -Eqx 'permitrootlogin (no|prohibit-password|without-password)' <<<"$wirksam" || falsch="$falsch PermitRootLogin"
    if [ -n "$falsch" ]; then
      ssh_zuruecklegen
      systemctl try-reload-or-restart ssh || true
      abbruch "Nach dem Neuladen gilt nicht, was in $ssh_datei steht:$falsch (sshd -T zeigt es). Die bisherige Datei liegt wieder da, der SSH-Dienst ist damit neu geladen. Bitte melden."
    fi
    [ -z "$ssh_alt" ] || rm -f "$ssh_alt"
    sag "  wirksam (sshd -T): keine Anmeldung mit Passwort, root nur per Schlüssel oder gar nicht."
  fi
fi

# ---------------------------------------------------------------------------
schritt "Firewall: eingehend nur SSH ($ssh_port), 80 und 443, für IPv4 und IPv6"

# Erst die Freigaben, dann die Vorgabe: Alles andere, das hereinwill, bleibt draußen; hinaus darf
# der Server (Updates, Zertifikate, Mail und Ntfy der Apps). HTTP/3 (443/udp) bietet Apache
# nicht an, deshalb bleibt UDP zu.
tu ufw allow "$ssh_port/tcp"
tu ufw allow 80/tcp
tu ufw allow 443/tcp
tu ufw default deny incoming
tu ufw default allow outgoing
tu ufw --force enable

# ---------------------------------------------------------------------------
schritt "Ordner für Apps und Sicherungen"

tu install -d -m 755 -o root -g root /srv/apps
tu install -d -m 700 -o root -g root /var/backups/apps

# ---------------------------------------------------------------------------
schritt "Webserver Apache: eine Datei je App, HTTPS-Zertifikate von selbst (mod_md)"

# mpm_event mit PHP über php-fpm (proxy_fcgi); mod_php und die anderen MPM bleiben aus.
# Sie müssen vor a2enmod mpm_event aus sein (a2enmod lehnt zwei MPM ab); gleich danach ist
# mpm_event an. Erst dann gehen die übrigen Module aus, so steht Apache nie ohne MPM da.
if [ -d "$MODULE_AN" ]; then
  for modul in "$MODULE_AN"/php*.load "$MODULE_AN"/mpm_*.load; do
    [ -e "$modul" ] || continue
    [ "$(basename "$modul" .load)" = mpm_event ] && continue
    tu a2dismod -q "$(basename "$modul" .load)"
  done
fi
# shellcheck disable=SC2086 # die Liste soll in einzelne Namen zerfallen
tu a2enmod -q $APACHE_MODULE

# Alle anderen Module aus (bei Ubuntu von Haus aus an: z. B. status, autoindex, negotiation,
# auth_basic, env, deflate). Hängt ein Modul an einem anderen, das auch ausgeht, lehnt
# a2dismod das andere vorerst ab; deshalb mehrere Runden, bis keines mehr übrig ist.
aus_liste=()
if [ -d "$MODULE_AN" ]; then
  for modul in "$MODULE_AN"/*.load; do
    [ -e "$modul" ] || continue
    name="$(basename "$modul" .load)"
    case "$name" in php* | mpm_*) continue ;; esac
    case " $APACHE_MODULE " in *" $name "*) continue ;; esac
    aus_liste+=("$name")
  done
fi
[ "${#aus_liste[@]}" -gt 0 ] || sag "  Keine weiteren Module an."
while [ "${#aus_liste[@]}" -gt 0 ]; do
  uebrig=()
  for name in "${aus_liste[@]}"; do
    # -f: Ubuntu stuft einige dieser Module als „essential“ ein (z. B. auth_basic, autoindex,
    # deflate, env, negotiation) und fragt vor dem Ausschalten nach „Yes, do as I say!“; ohne
    # Eingabe lehnt es ab. Diese Module braucht hier keine Seite, -f schaltet sie ohne Frage aus.
    # </dev/null bleibt als Schutz: Fragt a2dismod doch nach, wartet es nicht, sondern lehnt ab.
    tu a2dismod -q -f "$name" </dev/null 2>/dev/null || uebrig+=("$name")
  done
  [ "${#uebrig[@]}" -lt "${#aus_liste[@]}" ] ||
    abbruch "Diese Apache-Module lassen sich nicht ausschalten: ${uebrig[*]} (a2dismod NAME zeigt, warum)"
  aus_liste=()
  [ "${#uebrig[@]}" -eq 0 ] || aus_liste=("${uebrig[@]}")
done
# Kein Zugriffsprotokoll (es würde die IP-Adressen der Besucher speichern), keine Standard-Seite.
tu a2disconf -q other-vhosts-access-log
# security.conf von Ubuntu käme nach apps.conf und stellte ServerTokens und ServerSignature wieder zurück.
if [ -e /etc/apache2/conf-enabled/security.conf ]; then tu a2disconf -q security; fi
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
  # Der Speicher liegt unter /var/lib: Ubuntu startet Apache mit ProtectSystem=full, dort ist
  # /etc für Apache schreibgeschützt, und mod_md bricht beim Laden ab (Read-only file system).
  printf 'MDStoreDir /var/lib/apache2/md\n'
  # Leer nur auf einem Testserver ohne Zertifikat (--ohne-zertifikat); sonst bricht das Skript oben ab.
  [ -z "$MAIL" ] || printf 'MDContactEmail %s\n' "$MAIL"
  printf '\nRequestReadTimeout handshake=10 header=10 body=30\n'
  printf 'Timeout 120\n'
  printf '\n# Wenig über den Server verraten.\n'
  printf 'ServerTokens Prod\nServerSignature Off\nTraceEnable Off\n'
  printf '\n# Das Modul alias gibt sonst unter jeder Adresse die Symbole von Apache frei (/icons/).\n'
  printf '<Directory /usr/share/apache2/icons>\n\tRequire all denied\n</Directory>\n'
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
schritt "Nächtliche Sicherung der Datenbanken (01:30, $SICHERUNG_TAGE Tage aufbewahrt; Apps mit Merker-Datei: keine, Kopie vor dem Einspielen höchstens $((KOPIE_TAGE + 1)) Tage)"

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

# als_app NAME BEFEHL...: Der Ordner data/ gehört der App. Was darin liegt, liest nur ihr Benutzer, nie root.
als_app() {
  local benutzer="app-$1"
  shift
  if [ "$(id -u)" = 0 ]; then runuser -u "$benutzer" -- "$@"; else "$@"; fi
}

# Hier legt die App ihre Kopie ab; root nimmt sie von dort, komprimiert, nach ZIEL.
zwischen="$(mktemp -d)"
trap 'rm -rf "$zwischen"' EXIT
chmod 711 "$zwischen"

stempel="$(date +%Y%m%d-%H%M%S)"
fehler=0
anzahl=0
ausgelassen=0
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
      ausgelassen=$((ausgelassen + 1))
      [ -d "$ZIEL/$name" ] && find "$ZIEL/$name" -type f "${alt[@]}" -delete
      continue
    fi
  else
    alt=(-mmin +"$((TAGE * 24 * 60))")
  fi
  install -d -m 700 "$ZIEL/$name" "$zwischen/$name"
  # Ein Ordner ohne den Benutzer app-NAME (von Hand angelegt oder übrig): die anderen Apps werden trotzdem gesichert.
  if [ "$(id -u)" = 0 ] && ! chown "app-$name" "$zwischen/$name"; then
    echo "FEHLER beim Sichern: den Benutzer app-$name gibt es nicht" >&2
    fehler=1
    find "$ZIEL/$name" -type f "${alt[@]}" -delete
    continue
  fi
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
    kopie="$zwischen/$name/$(basename "$db")"
    if als_app "$name" sqlite3 -cmd '.timeout 5000' "$db" ".backup '$kopie'" &&
      (umask 077 && als_app "$name" cat "$kopie" | gzip >"$aus.gz"); then
      echo "gesichert: $aus.gz"
      anzahl=$((anzahl + 1))
    else
      rm -f "$aus.gz" # keine halbe .gz liegen lassen
      echo "FEHLER beim Sichern: $db" >&2
      fehler=1
    fi
    rm -f "$kopie"
  done
  # Hochgeladenes Logo und Favicon aus dem Datenordner: eine eigene Datei, nur wenn es sie gibt.
  bilder=()
  for bild in logo-hochgeladen.png logo-hochgeladen.jpg favicon.png favicon.ico; do
    if [ -f "${ordner}data/$bild" ]; then bilder+=("$bild"); fi
  done
  if [ "${#bilder[@]}" -gt 0 ]; then
    aus="$ZIEL/$name/$stempel-bilder.tar.gz"
    if (umask 077 && als_app "$name" tar -cz -C "${ordner}data" -- "${bilder[@]}" >"$aus"); then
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
# Sicherungen einer App, die es nicht mehr gibt: auch sie gehen nach TAGE Tagen.
if [ -z "$nur" ]; then
  for ordner in "$ZIEL"/*/; do
    [ -d "$ordner" ] && [ ! -d "$APPS/$(basename "$ordner")/data" ] || continue
    find "$ordner" -type f -mmin +"$((TAGE * 24 * 60))" -delete
  done
fi
[ "$anzahl" -gt 0 ] || [ "$fehler" -ne 0 ] || [ "$ausgelassen" -gt 0 ] || echo "Keine Datenbank gefunden, nichts zu sichern."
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
# Nicht zwischen 2 und 3 Uhr: Die gibt es in der Nacht auf die Sommerzeit nicht.
OnCalendar=*-*-* 01:30:00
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
if [ "$OHNE_ZERTIFIKAT" = 1 ]; then
  printf '\n!!! Ohne Zertifikat: Passwörter gehen unverschlüsselt durchs Netz. Nur für Testdaten.\n\n' >&2
fi
}

haupt "$@"
