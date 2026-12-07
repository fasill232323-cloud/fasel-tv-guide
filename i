#!/usr/bin/env bash
# FASEL installer, started by the owner's single hPanel cron line until the system is installed.
#   no keys yet   -> (re)creates the one-time setup page https://fasel23.com/fasel-setup/ (removes itself after use)
#   keys present  -> removes the setup page, downloads boot.sh with the read-only code key, starts the system
# Published (non-secret) in the public fasel-tv-guide repo (as file "i"); the cron line verifies its full SHA-256
# before running it. Cron line (hPanel counts length after shell escaping, limit 255):
#   cd;bash .fr&&exit;curl -sfo .fi <raw url of i>&&sha256sum .fi|grep -q <sha256>&&bash .fi
# ~/.fr is the launcher written below once the system is installed; while it is missing (or boot.sh is gone)
# the line falls through to this installer, which repairs it.
set -uo pipefail
umask 077
H="${HOME:-/home/u864882967}"; [ -d "$H/domains" ] || H=/home/u864882967
WEB="$H/domains/fasel23.com/public_html"
F="$H/.fasel"; ENVF="$F/env"; LOG="$H/fasel-runner/logs/install.log"
SRC="https://raw.githubusercontent.com/fasill232323-cloud/fasel-tv-guide/main/installer"
mkdir -p "$F" "$H/fasel-runner/logs" "$H/fasel-app"; chmod 700 "$F"
log() { printf '%s %s\n' "$(date -u +%FT%TZ)" "$*" >> "$LOG"; }
rm -f "$H/.fi"   # the verified copy of this installer; bash keeps reading it after unlink

if [ -f "$ENVF" ] && grep -q '^FASEL_CODE_TOKEN=.' "$ENVF"; then
  chmod 600 "$ENVF"
  rm -rf "$WEB/fasel-setup"
  set -a; . "$ENVF"; set +a
  tmp=$(mktemp)
  if curl -sfL -m 60 -H "Authorization: Bearer $FASEL_CODE_TOKEN" -H "Accept: application/vnd.github.raw" \
       "https://api.github.com/repos/fasill232323-cloud/fasel-ai-newsroom/contents/ops/hostinger/boot.sh?ref=main" -o "$tmp" \
     && head -1 "$tmp" | grep -q '^#!/usr/bin/env bash'; then
    mv "$tmp" "$H/fasel-app/boot.sh"; chmod 700 "$H/fasel-app/boot.sh"
    # launcher used by the cron line from now on: runs the system, exits 1 only if boot.sh is missing
    printf '%s\n' '#!/bin/bash' '# FASEL cron launcher (written by the installer)' \
      'B="${HOME:-/home/u864882967}/fasel-app/boot.sh"' '[ -s "$B" ] || exit 1' '/bin/bash "$B" tick' 'exit 0' > "$H/.fr.tmp"
    chmod 700 "$H/.fr.tmp"; mv "$H/.fr.tmp" "$H/.fr"
    log "keys found: boot.sh installed, starting the system"
    exec /bin/bash "$H/fasel-app/boot.sh" tick
  fi
  rm -f "$tmp"; log "keys found but the code could not be downloaded (code key / network) - retry in 10 min"
  exit 1
fi

# no keys yet: provide the one-time setup page (fresh copy every 72 h, or after 10 failed attempts + 1 h)
D="$WEB/fasel-setup"
fails=$(cat "$F/setup-failures" 2>/dev/null || echo 0)
if [ "$fails" -ge 10 ]; then
  [ $(( $(date +%s) - $(stat -c %Y "$F/setup-failures") )) -gt 3600 ] && rm -f "$F/setup-failures" || exit 0
fi
if [ ! -f "$D/index.php" ] || [ $(( $(date +%s) - $(cat "$D/.created" 2>/dev/null || echo 0) )) -gt $((71 * 3600)) ]; then
  tmp=$(mktemp)
  curl -sfL -m 60 "$SRC/setup.php" -o "$tmp" || { log "setup page download failed"; rm -f "$tmp"; exit 1; }
  echo "32228390b7ff92e54681d35bdd09ef5271fcd6181c692183fbda3e7d97bb1e7a  $tmp" | sha256sum -c --quiet || { log "setup page checksum mismatch - refused"; rm -f "$tmp"; exit 1; }
  mkdir -p "$D"; chmod 755 "$D"
  sed "s#__HOME__#$H#" "$tmp" > "$D/index.php"; rm -f "$tmp"
  date +%s > "$D/.created"
  printf '%s\n' 'DirectoryIndex index.php' 'Options -Indexes' 'Header set X-Robots-Tag "noindex, nofollow"' \
    '<FilesMatch "^\.">' 'Require all denied' '</FilesMatch>' > "$D/.htaccess"
  chmod 644 "$D/index.php" "$D/.htaccess"; chmod 600 "$D/.created"
  log "setup page ready at https://fasel23.com/fasel-setup/"
fi
