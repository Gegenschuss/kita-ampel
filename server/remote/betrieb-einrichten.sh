#!/usr/bin/env bash
# Richtet auf dem Server den Betriebs-Benutzer "betrieb" ein, mit eng begrenztem sudo.
#
# Läuft AUF DEM SERVER als root. Gestartet wird es vom Agenten im Chat-Lauf über agent_server.py
# (bash -s); die Helfer hat er vorher mit agent_server.py put in einen Ordner im Home von root gelegt
# (Schritte: server/README.md, Abschnitt „Betriebs-Benutzer“).
#
#   bash -s -- --schluessel "ssh-ed25519 AAAA… [Name]" \
#     --summe apps-paket-einspielen=SHA256 --summe apps-status=SHA256 \
#     --summe setup-zugang-sperren=SHA256 --summe paket-einspielen.sh=SHA256 \
#     [--quelle ORDNER] [--probe]
#
# Es legt an:
#   - den Benutzer betrieb: Passwort gesperrt, nicht in sudo oder adm, Home 750, Anmeldung nur mit
#     dem übergebenen Schlüssel (davor "restrict": keine Weiterleitung, kein Terminal),
#   - drei Helfer in /usr/local/sbin/ (root, 755): apps-paket-einspielen, apps-status,
#     setup-zugang-sperren (sperrt die Anmeldung als root, trägt keinen Schlüssel aus), dazu /usr/local/lib/apps/paket-einspielen.sh, das der erste aufruft,
#   - /etc/sudoers.d/betrieb: betrieb darf ohne Passwort genau diese drei Helfer, sonst nichts.
# Die Helfer sind die Dateien aus dem Repository (server/remote/betrieb/ und paket-einspielen.sh),
# geprüft gegen die übergebene SHA-256. Ein zweites Exemplar des Codes gibt es hier nicht.
#
# Es lässt sich gefahrlos mehrfach starten: ein zweiter Lauf ändert nichts. Mit --probe zeigt es
# nur, was es tun würde.
set -euo pipefail

BENUTZER="betrieb"
PROBE=0
SCHLUESSEL=""
QUELLE=""
SUMMEN=()
HELFER=(apps-paket-einspielen apps-status setup-zugang-sperren)
LIB_DATEI="paket-einspielen.sh"

# Nur für die Tests überschreibbar:
SBIN_ORDNER="${SBIN_ORDNER:-/usr/local/sbin}"
LIB_ORDNER="${LIB_ORDNER:-/usr/local/lib/apps}"
SUDOERS_ORDNER="${SUDOERS_ORDNER:-/etc/sudoers.d}"
HOME_ORDNER="${HOME_ORDNER:-/home/$BENUTZER}"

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

# rechte_von DATEI: "755 root:root" (stat von Linux, sonst das vom Mac der Tests).
rechte_von() {
  stat -c '%a %U:%G' "$1" 2>/dev/null || stat -f '%Lp %Su:%Sg' "$1" 2>/dev/null || echo -
}

pruefsumme() {
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$1" | awk '{print $1}'
  else
    shasum -a 256 "$1" | awk '{print $1}'
  fi
}

# schreibe ZIEL RECHTE: der Inhalt kommt von stdin; ist er schon so da (mit denselben Rechten
# und demselben Besitzer), ändert sich nichts. Besitzer root:GRUPPE mit GRUPPE in $BESITZ_GRUPPE.
BESITZ_GRUPPE="root"
schreibe() {
  local ziel="$1" rechte="$2" neu
  neu="$(cat)"
  if [ -f "$ziel" ] && [ ! -L "$ziel" ] && [ "$(cat "$ziel")" = "$neu" ] && [ "$(rechte_von "$ziel")" = "$rechte root:$BESITZ_GRUPPE" ]; then
    sag "  unverändert: $ziel"
    return 0
  fi
  if [ "$PROBE" = 1 ]; then
    sag "  würde schreiben: $ziel"
    return 0
  fi
  printf '%s\n' "$neu" >"$ziel.neu"
  chmod "$rechte" "$ziel.neu"
  chown "root:$BESITZ_GRUPPE" "$ziel.neu"
  mv -f "$ziel.neu" "$ziel"
  sag "  geschrieben: $ziel"
}

# modus_von DATEI: die Rechte mit Sonderbits als Oktalzahl, z. B. 0755 oder 1777.
modus_von() {
  local m
  m="$(stat -c '%a' "$1" 2>/dev/null || stat -f '%p' "$1" 2>/dev/null)" || m=""
  m="000${m}"
  printf '%s\n' "${m: -4}"
}

# pruefe_fest PFAD RECHTE: genau diese Rechte, Besitzer $BESITZ_SOLL, kein Link.
pruefe_fest() {
  local pfad="$1" rechte="$2" ist
  [ ! -L "$pfad" ] || abbruch "$pfad ist ein Link. Das gehört nicht dazu; bitte von Hand klären."
  ist="$(rechte_von "$pfad")"
  [ "$ist" = "$rechte $BESITZ_SOLL" ] || abbruch "$pfad hat $ist statt $rechte $BESITZ_SOLL."
  sag "  $rechte $BESITZ_SOLL: $pfad"
}

# pruefe_darueber ORDNER: jeder Ordner darüber bis / gehört root und ist für niemand anderen schreibbar
# (Ausnahme: Sticky-Bit wie bei /tmp). Sonst könnte betrieb den Ordner der Helfer austauschen.
pruefe_darueber() {
  local d="$1" besitzer m
  while [ "$d" != / ]; do
    d="$(dirname "$d")"
    besitzer="$(rechte_von "$d")"
    besitzer="${besitzer#* }"
    besitzer="${besitzer%%:*}"
    [ "$besitzer" = root ] || [ "$besitzer" = "${BESITZ_SOLL%%:*}" ] || abbruch "$d gehört $besitzer, nicht root."
    m=$((8#$(modus_von "$d")))
    # 18 = Schreibrecht für Gruppe oder andere, 512 = Sticky-Bit
    if [ $((m & 18)) -ne 0 ] && [ $((m & 512)) -eq 0 ]; then
      abbruch "$d ist für Gruppe oder andere schreibbar ($(modus_von "$d"))."
    fi
  done
}

# installiere QUELLE ZIEL: die Datei aus dem Repository, root, 755. Gleicher Inhalt und gleiche
# Rechte: nichts zu tun.
installiere() {
  local quelle="$1" ziel="$2"
  if [ -f "$ziel" ] && [ ! -L "$ziel" ] && cmp -s "$quelle" "$ziel" && [ "$(rechte_von "$ziel")" = "755 root:root" ]; then
    sag "  unverändert: $ziel"
    return 0
  fi
  if [ "$PROBE" = 1 ]; then
    sag "  würde installieren: $ziel"
    return 0
  fi
  cp -- "$quelle" "$ziel.neu"
  chmod 755 "$ziel.neu"
  chown root:root "$ziel.neu"
  mv -f "$ziel.neu" "$ziel"
  sag "  installiert: $ziel"
}

# Der ganze Ablauf steht in haupt() und läuft erst in der letzten Zeile (das Skript kommt über
# die Verbindung: bricht sie ab, führt bash nichts davon aus). Der Rumpf ist nicht eingerückt.
haupt() {

while [ $# -gt 0 ]; do
  case "$1" in
    --probe) PROBE=1 ;;
    --schluessel)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      SCHLUESSEL="${2:-}"
      shift
      ;;
    --quelle)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      QUELLE="${2:-}"
      shift
      ;;
    --summe)
      [ $# -ge 2 ] || abbruch "$1 braucht einen Wert."
      SUMMEN+=("${2:-}")
      shift
      ;;
    *)
      printf 'Unbekannte Angabe: %s\n' "$1" >&2
      exit 2
      ;;
  esac
  shift
done

[ "$(id -u)" = 0 ] || [ -n "${NICHT_ROOT_ERLAUBT:-}" ] || abbruch "Das Skript läuft nur als root."
# Wem die Helfer am Ende gehören müssen: root. Nur ohne root (in den Tests) dem Aufrufer.
if [ "$(id -u)" = 0 ]; then BESITZ_SOLL="root:root"; else BESITZ_SOLL="$(id -un):$(id -gn)"; fi
[ "$PROBE" != 1 ] || sag "PROBELAUF: Es wird nichts geändert."

# ---------------------------------------------------------------------------
schritt "Angaben prüfen"

[ -n "$SCHLUESSEL" ] || abbruch "--schluessel fehlt: die öffentliche Zeile des Schlüssels (ssh-ed25519 …)."
case "$SCHLUESSEL" in *$'\n'*|*$'\r'*) abbruch "--schluessel: genau eine Zeile." ;; esac
# Art, Schlüsseltext (ein ed25519-Schlüssel ist immer 68 Zeichen lang: 24 feste, 44 weitere) und höchstens ein Name.
re='^ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAA[A-Za-z0-9+/]{44}( [A-Za-z0-9@._:=-]{1,64})?$'
[[ "$SCHLUESSEL" =~ $re ]] || abbruch "--schluessel: nur ein Schlüssel der Art ssh-ed25519, genau eine Zeile, höchstens ein Name dahinter."
sag "  Schlüssel: ssh-ed25519, eine Zeile"

# Jede Datei hat ihre Summe; ohne --quelle liegen sie im Ordner betrieb-helfer im Home von root.
[ -n "$QUELLE" ] || QUELLE="${HOME:-/root}/betrieb-helfer"
re='^[0-9a-f]{64}$'
alle=("${HELFER[@]}" "$LIB_DATEI")
for datei in "${alle[@]}"; do
  summe=""
  for eintrag in ${SUMMEN[@]+"${SUMMEN[@]}"}; do
    [ "${eintrag%%=*}" = "$datei" ] && summe="${eintrag#*=}"
  done
  if [ -z "$summe" ]; then
    [ "$PROBE" = 1 ] || abbruch "--summe $datei=SHA256 fehlt."
    sag "  ohne Summe (Probelauf): $datei"
    continue
  fi
  [[ "$summe" =~ $re ]] || abbruch "--summe $datei: SHA-256 als 64 Zeichen 0-9a-f."
  if [ ! -f "$QUELLE/$datei" ] || [ -L "$QUELLE/$datei" ]; then
    [ "$PROBE" = 1 ] || abbruch "$QUELLE/$datei fehlt (agent_server.py put, siehe README)."
    sag "  fehlt noch (Probelauf): $QUELLE/$datei"
    continue
  fi
  ist="$(pruefsumme "$QUELLE/$datei")"
  [ "$ist" = "$summe" ] || abbruch "$datei ist nicht vollständig oder verändert angekommen (Prüfsumme $ist statt $summe). Es wurde nichts geändert."
  sag "  $datei: Prüfsumme stimmt"
done

# ---------------------------------------------------------------------------
schritt "Benutzer $BENUTZER"

if getent passwd "$BENUTZER" >/dev/null 2>&1; then
  sag "  Benutzer $BENUTZER gibt es schon"
  gruppen=" $(id -nG "$BENUTZER" 2>/dev/null) "
  case "$gruppen" in
    *" sudo "* | *" adm "* | *" root "*) abbruch "$BENUTZER ist in der Gruppe sudo, adm oder root. Das gehört nicht dazu; bitte von Hand klären." ;;
  esac
else
  tu useradd --create-home --home-dir "$HOME_ORDNER" --shell /bin/bash --user-group --comment "Betrieb der Apps" "$BENUTZER"
fi
# Passwort gesperrt ("*"): Anmeldung nur mit Schlüssel, kein Passwort passt je.
tu usermod -p '*' "$BENUTZER"
tu chown "$BENUTZER:$BENUTZER" "$HOME_ORDNER"
tu chmod 750 "$HOME_ORDNER"
sag "  Passwort gesperrt, Home $HOME_ORDNER (750)"

# ---------------------------------------------------------------------------
schritt "Schlüssel für die Anmeldung"

# Der Ordner und die Datei gehören root: der Benutzer kann seinen Schlüssel nicht selbst ändern.
SSH_ORDNER="$HOME_ORDNER/.ssh"
[ ! -L "$SSH_ORDNER" ] || abbruch "$SSH_ORDNER ist ein Link. Das gehört nicht dazu; bitte von Hand klären."
if [ -e "$SSH_ORDNER" ]; then
  besitzer="$(rechte_von "$SSH_ORDNER")"
  besitzer="${besitzer#* }"
  [ "${besitzer%%:*}" = root ] || [ "${besitzer%%:*}" = "${BESITZ_SOLL%%:*}" ] ||
    abbruch "$SSH_ORDNER gehört ${besitzer%%:*}, nicht root. Das hat dieses Skript nicht angelegt; bitte von Hand klären."
fi
if [ "$PROBE" != 1 ]; then
  mkdir -p "$SSH_ORDNER"
  chown "root:$BENUTZER" "$SSH_ORDNER"
  chmod 750 "$SSH_ORDNER"
fi
BESITZ_GRUPPE="$BENUTZER"
printf 'restrict %s\n' "$SCHLUESSEL" | schreibe "$SSH_ORDNER/authorized_keys" 640
BESITZ_GRUPPE="root"
sag "  genau dieser Schlüssel, mit restrict davor (keine Weiterleitung, kein Terminal)"

# ---------------------------------------------------------------------------
schritt "Helfer in $SBIN_ORDNER"

if [ "$PROBE" != 1 ]; then
  mkdir -p "$SBIN_ORDNER" "$LIB_ORDNER"
  chown root:root "$SBIN_ORDNER" "$LIB_ORDNER"
  chmod 755 "$SBIN_ORDNER" "$LIB_ORDNER"
fi
for helfer in "${HELFER[@]}"; do
  if [ -f "$QUELLE/$helfer" ]; then installiere "$QUELLE/$helfer" "$SBIN_ORDNER/$helfer"; else sag "  würde installieren: $SBIN_ORDNER/$helfer"; fi
done
if [ -f "$QUELLE/$LIB_DATEI" ]; then installiere "$QUELLE/$LIB_DATEI" "$LIB_ORDNER/$LIB_DATEI"; else sag "  würde installieren: $LIB_ORDNER/$LIB_DATEI"; fi

# ---------------------------------------------------------------------------
schritt "sudo für $BENUTZER"

inhalt="# Von server/remote/betrieb-einrichten.sh angelegt. Nicht von Hand ändern.
# $BENUTZER darf genau diese drei Helfer als root, ohne Passwort, sonst nichts.
Defaults:$BENUTZER env_reset
Defaults:$BENUTZER !setenv
$BENUTZER ALL=(root) NOPASSWD: $SBIN_ORDNER/apps-paket-einspielen, $SBIN_ORDNER/apps-status, $SBIN_ORDNER/setup-zugang-sperren \"\""
ziel="$SUDOERS_ORDNER/$BENUTZER"
if [ -f "$ziel" ] && [ "$(cat "$ziel")" = "$inhalt" ] && [ "$(rechte_von "$ziel")" = "440 root:root" ]; then
  sag "  unverändert: $ziel"
elif [ "$PROBE" = 1 ]; then
  sag "  würde schreiben (nach visudo -cf): $ziel"
else
  # Erst prüfen, dann einsetzen: eine kaputte sudoers-Datei sperrt sonst alle aus.
  pruef="$(mktemp)"
  printf '%s\n' "$inhalt" >"$pruef"
  if ! visudo -cf "$pruef" >/dev/null; then
    rm -f "$pruef"
    abbruch "Die sudo-Datei besteht visudo -cf nicht. Es wurde nichts eingesetzt."
  fi
  chmod 440 "$pruef"
  chown root:root "$pruef"
  mv -f "$pruef" "$ziel"
  sag "  geschrieben (visudo -cf bestanden): $ziel"
fi

# ---------------------------------------------------------------------------
schritt "Besitzer und Rechte prüfen"

# betrieb darf nichts davon ändern: alles gehört root, nur root darf schreiben, auch in den Ordnern darüber.
if [ "$PROBE" = 1 ]; then
  sag "  würde prüfen: $SBIN_ORDNER, $LIB_ORDNER und die Helfer (755 root:root), die Ordner darüber, die sudo-Datei (440 root:root)"
else
  pruefe_fest "$SBIN_ORDNER" 755
  pruefe_fest "$LIB_ORDNER" 755
  for helfer in "${HELFER[@]}"; do pruefe_fest "$SBIN_ORDNER/$helfer" 755; done
  pruefe_fest "$LIB_ORDNER/$LIB_DATEI" 755
  pruefe_darueber "$SBIN_ORDNER"
  pruefe_darueber "$LIB_ORDNER"
  sag "  die Ordner darüber gehören root und sind für niemand anderen schreibbar"
  pruefe_fest "$SUDOERS_ORDNER/$BENUTZER" 440
fi

schritt "Erledigt"
if [ "$PROBE" = 1 ]; then
  sag "  Das war der Probelauf. Geändert wurde nichts."
else
  sag "  Der Benutzer $BENUTZER ist eingerichtet. Als Nächstes: der Server-Zugang des Agenten auf „Betrieb“,"
  sag "  dann sudo setup-zugang-sperren als $BENUTZER (README, Abschnitt „Betriebs-Benutzer“)."
fi
}

haupt "$@"
