#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Login security and "Remember me", for every copy of the app on the account.
# Downloads the changed files pinned to commit b469255, checks each SHA-256, backs up the current
# files and replaces them. Also makes sure each .env runs in production mode with debug off, secure
# cookies, and the one-time /install page switched off. Never prints .env values.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/b4692556e463c0a181e045a7b03abbce5e028ae9
FILES="1e08e15442c8ad8460ef0b50e4b348b4a2ab7cc9808cb9b186ebbb43175c7d69:app/Http/Controllers/AuthController.php a7c705a1a009e45b243b5f65694d2df2ded6332d18a7937cee10db0df9232b28:app/Http/Controllers/InstallController.php b81569e3f85ef71f52bef391313add9668ce9c0d3eb47083e7fb72ec6360fb14:app/Http/Controllers/UserController.php 14367dfa28583ee028b4a30892f4513c4d7a824ca9b045a60949279f588798b8:app/Http/Middleware/SecurityHeaders.php abe1c3ef89c08f245e7e007ea38b7f4e2b35cf0015385ee5ae9a7f7a15e92aaa:bootstrap/app.php 036018e87ff6e10b1e5eb6e121159510fdd33431a9f3209d6696e3a1cee1271b:public/assets/app.css 9ea368977546eea7cd93efd293002ea4ff6450e3af536a0cfc7172fc99c69d1b:public/assets/app.js c9ee7868c77ba2a06b608bc7fb5a79db9b97e4e7aeda4dd247706aa57b6862d3:routes/web.php"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
T=$(mktemp -d)
for e in $FILES; do
  h=$(echo "$e" | cut -d: -f1); f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
  curl -fsSL --max-time 60 "$R/$f" -o "$T/$n"
  echo "$h  $T/$n" | sha256sum -c --quiet
done
setenv() { # file key value: replace the line, or add it
  if grep -q "^$2=" "$1"; then sed -i "s#^$2=.*#$2=$3#" "$1"; else printf '%s=%s\n' "$2" "$3" >> "$1"; fi
}
RES=""
for site in mfd.barbooks.net coqtales.barbooks.net green-hawk-688585.hostingersite.com melodic-saddlebrown-cat-62.hostingersite.com; do
  D="${SITES_ROOT:-/home/u505258865/domains}/$site/public_html"
  M="$D/storage/app/update-20261201-security.done"
  if [ -f "$M" ]; then RES="$RES ${site%%.*}=already"; continue; fi
  if [ ! -f "$D/artisan" ] || [ ! -f "$D/.env" ]; then RES="$RES ${site%%.*}=skipped"; continue; fi
  B="$D/storage/app/update-backup-20261201-security"
  mkdir -p "$B"
  cp -p "$D/.env" "$B/env.txt"; chmod 600 "$B/env.txt"
  for e in $FILES; do
    f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
    if [ -f "$D/$f" ]; then cp -p "$D/$f" "$B/$n"; fi
    mkdir -p "$(dirname "$D/$f")"
    cp "$T/$n" "$D/$f"
  done
  setenv "$D/.env" APP_ENV production
  setenv "$D/.env" APP_DEBUG false
  setenv "$D/.env" SESSION_SECURE_COOKIE true
  setenv "$D/.env" SESSION_HTTP_ONLY true
  setenv "$D/.env" INSTALL_TOKEN ""
  chmod 600 "$D/.env"
  rm -f "$D/storage/app/u.sh" "$D/storage/app/u2.sh" "$D/storage/app/u3.sh" "$D/storage/app/t.txt" "$D/../mv.sh"
  (cd "$D" && "$P" artisan config:clear >/dev/null && "$P" artisan route:clear >/dev/null && "$P" artisan view:clear >/dev/null)
  touch "$M"
  RES="$RES ${site%%.*}=updated"
done
rm -rf "$T"
echo "ALL-DONE$RES"
