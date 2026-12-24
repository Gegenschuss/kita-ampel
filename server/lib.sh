#!/usr/bin/env bash
# Gemeinsame Funktionen der Skripte, die auf dem Mac gestartet werden
# (einrichten.sh, einspielen.sh). Wird eingebunden, nicht selbst gestartet.
# Läuft mit dem bash 3.2 von macOS.

sag() { printf '%s\n' "$*"; }
schritt() { printf '\n== %s\n' "$*"; }
abbruch() {
  printf 'ABBRUCH: %s\n' "$*" >&2
  exit 1
}
# Die Hilfe: der Kommentar oben im Skript (ab Zeile 2 bis zur ersten Zeile ohne #).
hilfe() { awk 'NR == 1 { next } /^#/ { sub(/^# ?/, ""); print; next } { exit }' "$1"; }

# --ohne-zertifikat: ein Testserver über reines HTTP, ohne HTTPS-Zertifikat (nur mit Testdaten).
# Ohne die Option ist MAIL Pflicht, und ein fehlendes Zertifikat ist ein Fehler.
OHNE_ZERTIFIKAT=0
OHNE_ZERTIFIKAT_WARNUNG="Ohne Zertifikat: Passwörter gehen unverschlüsselt durchs Netz. Nur für Testdaten."
warne_ohne_zertifikat() { printf '\n!!! %s\n\n' "$OHNE_ZERTIFIKAT_WARNUNG" >&2; }

# Angaben zum Ziel. Sie stehen in einer eigenen Datei außerhalb des Repositorys
# (Vorgabe: privat/ziel.env), Muster siehe server/ziel.beispiel.env.
SERVER=""
SCHLUESSEL=""
BEKANNTE_SERVER=""
APP=""
DOMAIN=""
MAIL=""
ZWEIG="main"
WEBROOT="public"
# Ordner, in dem die Datei mit den Angaben liegt (setzt lies_ziel).
ZIEL_DATEI_ORDNER=""

# Macht aus einem Pfad der Ziel-Datei einen vollen Pfad: ~/ ist der eigene
# Ordner, ein Pfad ohne / vorn gilt ab dem Ordner der Ziel-Datei.
voller_pfad() {
  case "$1" in
    '~/'*) printf '%s\n' "$HOME/${1#\~/}" ;;
    /*) printf '%s\n' "$1" ;;
    *) printf '%s\n' "$ZIEL_DATEI_ORDNER/$1" ;;
  esac
}

# Die Datei wird gelesen, nicht ausgeführt: nur Zeilen der Form NAME=Wert.
lies_ziel() {
  local datei="$1" zeile name wert
  [ -f "$datei" ] || abbruch "Die Datei mit den Angaben zum Ziel fehlt: $datei
  Lege sie nach dem Muster server/ziel.beispiel.env an."
  ZIEL_DATEI_ORDNER="$(cd "$(dirname "$datei")" && pwd)"
  while IFS= read -r zeile || [ -n "$zeile" ]; do
    case "$zeile" in
      '' | '#'*) continue ;;
      *=*) ;;
      *) abbruch "Zeile in $datei nicht verstanden: $zeile" ;;
    esac
    name="${zeile%%=*}"
    wert="${zeile#*=}"
    case "$name" in
      SERVER) SERVER="$wert" ;;
      SCHLUESSEL) SCHLUESSEL="$wert" ;;
      BEKANNTE_SERVER) BEKANNTE_SERVER="$wert" ;;
      APP) APP="$wert" ;;
      DOMAIN) DOMAIN="$wert" ;;
      MAIL) MAIL="$wert" ;;
      ZWEIG) ZWEIG="$wert" ;;
      WEBROOT) WEBROOT="$wert" ;;
      *) abbruch "Unbekannte Angabe in $datei: $name" ;;
    esac
  done <"$datei"
}

# Jede Angabe wird geprüft, bevor sie in einen Befehl kommt.
pruefe_ziel() {
  local re
  re='^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$'
  [[ "$SERVER" =~ $re ]] || abbruch "SERVER muss die Form benutzer@adresse haben, z. B. root@203.0.113.10"
  pruefe_angaben
  pruefe_ssh
}

# Die Angaben zur App (für beide Wege zum Server).
pruefe_angaben() {
  local re
  re='^[a-z][a-z0-9-]{1,27}$'
  [[ "$APP" =~ $re ]] || abbruch "APP darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten (2 bis 28 Zeichen, vorn ein Buchstabe)"
  re='^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$'
  [[ "$DOMAIN" =~ $re ]] || abbruch "DOMAIN ist keine gültige Adresse: $DOMAIN"
  re='^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+$'
  if [ -n "$MAIL" ]; then
    [[ "$MAIL" =~ $re ]] || abbruch "MAIL ist keine gültige Adresse"
  fi
  re='^[A-Za-z0-9._/-]+$'
  [[ "$ZWEIG" =~ $re ]] || abbruch "ZWEIG enthält unerlaubte Zeichen: $ZWEIG"
  re='^[a-z0-9][a-z0-9_-]*$'
  [[ "$WEBROOT" =~ $re ]] || abbruch "WEBROOT darf nur ein einfacher Ordnername sein: $WEBROOT"
}

# Schlüssel und Liste der bekannten Server für ssh und rsync.
pruefe_ssh() {
  SSH_OPT=(-o ConnectTimeout=15)
  if [ -n "$SCHLUESSEL" ]; then
    SCHLUESSEL="$(voller_pfad "$SCHLUESSEL")"
    case "$SCHLUESSEL" in
      *[[:space:]]*) abbruch "Der Pfad zur Schlüssel-Datei darf kein Leerzeichen enthalten." ;;
    esac
    [ -f "$SCHLUESSEL" ] || abbruch "Die Schlüssel-Datei gibt es nicht: $SCHLUESSEL"
    # SSH nimmt einen Schlüssel nicht an, den andere Benutzer lesen können.
    chmod go-rwx "$SCHLUESSEL" || abbruch "Die Rechte der Schlüssel-Datei lassen sich nicht setzen: $SCHLUESSEL"
    SSH_OPT=("${SSH_OPT[@]}" -i "$SCHLUESSEL" -o IdentitiesOnly=yes)
  fi
  # Eigene Liste der bekannten Server: Dann zählt nur sie, und die eigenen
  # SSH-Einstellungen des Benutzers bleiben außen vor. Ein Server, der nicht
  # in der Liste steht oder sich anders ausweist, wird abgelehnt.
  if [ -n "$BEKANNTE_SERVER" ]; then
    BEKANNTE_SERVER="$(voller_pfad "$BEKANNTE_SERVER")"
    case "$BEKANNTE_SERVER" in
      *[[:space:]]*) abbruch "Der Pfad zur Liste der bekannten Server darf kein Leerzeichen enthalten." ;;
    esac
    [ -s "$BEKANNTE_SERVER" ] || abbruch "Die Liste der bekannten Server fehlt oder ist leer: $BEKANNTE_SERVER
  Der Server muss dort einmal eingetragen werden, siehe server/README.md."
    SSH_OPT=(-F /dev/null "${SSH_OPT[@]}" -o "UserKnownHostsFile=$BEKANNTE_SERVER" -o StrictHostKeyChecking=yes)
  fi
}

# Der zweite Weg zum Server: agent_server.py des Agenten-Starters statt ssh und rsync vom Mac
# (server/einspielen.sh --agent NAME). NAME ist der Name des Servers beim Starter. Den Pfad
# zum Programm nennt AGENT_SERVER, den Python-Interpreter AGENT_PYTHON (Vorgabe python3);
# beides steht nicht im Code, siehe server/README.md.
AGENT_NAME=""
pruefe_agent_name() {
  local re='^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$'
  [[ "$AGENT_NAME" =~ $re ]] || abbruch "--agent: der Name des Servers darf nur Buchstaben, Ziffern, Punkt, Bindestrich und Unterstrich enthalten"
}
pruefe_agent() {
  pruefe_agent_name
  [ -n "${AGENT_SERVER:-}" ] || abbruch "AGENT_SERVER ist nicht gesetzt: der volle Pfad zu agent_server.py des Starters (siehe server/README.md, „Über agent_server.py“)."
  [ -f "$AGENT_SERVER" ] || abbruch "AGENT_SERVER zeigt auf keine Datei: $AGENT_SERVER"
}
# agent_server ANGABEN...: startet agent_server.py für den Server AGENT_NAME.
agent_server() { "${AGENT_PYTHON:-python3}" "$AGENT_SERVER" "$AGENT_NAME" "$@"; }

# pruefsumme DATEI: SHA-256 als Hex (sha256sum unter Linux, shasum auf dem Mac).
pruefsumme() {
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$1" | awk '{print $1}'
  else
    shasum -a 256 "$1" | awk '{print $1}'
  fi
}
