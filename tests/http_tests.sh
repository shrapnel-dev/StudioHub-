#!/usr/bin/env bash
# StudioHub — HTTP acceptance tests (RBAC server-side, page rendering, login flows)
# Usage: start server first: php -S 127.0.0.1:8080 -t public
#        then: bash tests/http_tests.sh [BASE_URL]
set -u
BASE="${1:-http://127.0.0.1:8080}"
PASS=0; FAIL=0

# Reset database to fresh seed (uses app DB user from config.php)
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DBHOST=$(php -r "\$c=require '$ROOT/config/config.php'; echo \$c['db']['host'];")
DBPORT=$(php -r "\$c=require '$ROOT/config/config.php'; echo \$c['db']['port'];")
DBNAME=$(php -r "\$c=require '$ROOT/config/config.php'; echo \$c['db']['name'];")
DBUSER=$(php -r "\$c=require '$ROOT/config/config.php'; echo \$c['db']['user'];")
DBPASS=$(php -r "\$c=require '$ROOT/config/config.php'; echo \$c['db']['pass'];")
sed '/^CREATE DATABASE/,/;$/d;/^USE /d' "$ROOT/database/schema.sql" > /tmp/sh_schema_test.sql
mariadb -h"$DBHOST" -P"$DBPORT" -u"$DBUSER" -p"$DBPASS" "$DBNAME" < /tmp/sh_schema_test.sql
mariadb -h"$DBHOST" -P"$DBPORT" -u"$DBUSER" -p"$DBPASS" "$DBNAME" < "$ROOT/database/seed.sql"
echo "(database reset to fresh seed)"

ok()   { PASS=$((PASS+1)); echo "  ✅ $1"; }
bad()  { FAIL=$((FAIL+1)); echo "  ❌ $1 — $2"; }
check() { if [ "$2" = "$3" ]; then ok "$1"; else bad "$1" "expected $3 got $2"; fi; }

# login as a user, save cookies to $2 jar; echoes final HTTP code of login POST
login() {
  local user="$1" jar="$2"
  rm -f "$jar"
  local token
  token=$(curl -s -c "$jar" "$BASE/login.php" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
  curl -s -b "$jar" -c "$jar" -o /dev/null -w "%{http_code}" \
    --data-urlencode "csrf_token=$token" \
    --data-urlencode "username=$user" \
    --data-urlencode "password=demo1234" \
    "$BASE/login.php"
}

# GET page with jar, print http code
get() { curl -s -b "$1" -o /dev/null -w "%{http_code}" "$BASE/$2"; }
# GET page body
body() { curl -s -b "$1" "$BASE/$2"; }

echo "=== StudioHub HTTP Tests ==="

# ---------- T7: server-side RBAC (direct URL access) ----------
echo "--- T7: RBAC server-side enforcement ---"
declare -A JARS
for role in client frontdesk photographer manager admin; do
  user="$role@studiohub.demo"
  [ "$role" = "frontdesk" ] && user="frontdesk@studiohub.demo"
  [ "$role" = "photographer" ] && user="photographer@studiohub.demo"
  [ "$role" = "manager" ] && user="manager@studiohub.demo"
  [ "$role" = "admin" ] && user="admin@studiohub.demo"
  code=$(login "$user" "/tmp/sh_$role.jar")
  check "login $role" "$code" "302"
  JARS[$role]="/tmp/sh_$role.jar"
done

# client tries admin page -> should be redirected (302) or 403, NOT 200 with content
code=$(get "${JARS[client]}" "admin/dashboard.php")
if [ "$code" = "403" ] || [ "$code" = "302" ]; then ok "client blocked from admin/dashboard.php ($code)"; else bad "client blocked from admin" "got $code"; fi
code=$(get "${JARS[client]}" "admin/users.php")
if [ "$code" = "403" ] || [ "$code" = "302" ]; then ok "client blocked from admin/users.php ($code)"; else bad "client blocked from admin/users" "got $code"; fi
code=$(get "${JARS[frontdesk]}" "admin/reports.php")
if [ "$code" = "403" ] || [ "$code" = "302" ]; then ok "frontdesk blocked from admin/reports.php ($code)"; else bad "frontdesk blocked from admin/reports" "got $code"; fi
code=$(get "${JARS[photographer]}" "frontdesk/today.php")
if [ "$code" = "403" ] || [ "$code" = "302" ]; then ok "photographer blocked from frontdesk/today.php ($code)"; else bad "photographer blocked from frontdesk" "got $code"; fi
code=$(get "${JARS[manager]}" "client/book.php")
if [ "$code" = "403" ] || [ "$code" = "302" ]; then ok "manager blocked from client/book.php ($code)"; else bad "manager blocked from client area" "got $code"; fi
# backup is admin-only
code=$(get "${JARS[manager]}" "admin/backup.php")
if [ "$code" = "403" ] || [ "$code" = "302" ]; then ok "manager blocked from admin/backup.php ($code)"; else bad "manager blocked from backup" "got $code"; fi
code=$(get "${JARS[admin]}" "admin/backup.php")
check "admin allowed backup.php" "$code" "200"

# ---------- pages render for each role ----------
echo "--- Pages render per role ---"
declare -A PAGES
PAGES[client]="client/bookings.php client/book.php client/notifications.php client/settings.php"
PAGES[frontdesk]="frontdesk/today.php frontdesk/walkin.php frontdesk/checkin.php frontdesk/search.php frontdesk/payments.php"
PAGES[photographer]="photographer/sessions.php photographer/schedule.php photographer/profile.php"
PAGES[manager]="admin/dashboard.php admin/catalog.php admin/bookings.php admin/payments.php admin/reports.php admin/audit.php admin/users.php admin/settings.php"
PAGES[admin]="admin/dashboard.php admin/catalog.php admin/bookings.php admin/payments.php admin/reports.php admin/audit.php admin/users.php admin/settings.php admin/backup.php"

for role in client frontdesk photographer manager admin; do
  for page in ${PAGES[$role]}; do
    code=$(get "${JARS[$role]}" "$page")
    check "$role: $page" "$code" "200"
  done
done

# guest pages
echo "--- Guest pages ---"
for page in index.php login.php register.php; do
  code=$(curl -s -o /dev/null -w "%{http_code}" "$BASE/$page")
  check "guest: $page" "$code" "200"
done
# guest blocked from client area
code=$(curl -s -o /dev/null -w "%{http_code}" "$BASE/client/bookings.php")
if [ "$code" = "302" ] || [ "$code" = "403" ]; then ok "guest blocked from client/bookings.php ($code)"; else bad "guest blocked from client area" "got $code"; fi

# ---------- RTL markup ----------
echo "--- RTL / Arabic markup ---"
html=$(curl -s "$BASE/index.php")
if echo "$html" | grep -q 'lang="ar" dir="rtl"'; then ok "html lang=ar dir=rtl"; else bad "RTL markup" "missing"; fi
if echo "$html" | grep -q "استوديوهاتنا"; then ok "Arabic UI content rendered"; else bad "Arabic content" "missing"; fi
if echo "$html" | grep -q 'name="viewport"'; then ok "responsive viewport meta"; else bad "viewport" "missing"; fi

# ---------- full HTTP booking flow as client ----------
echo "--- Full booking flow over HTTP (client) ---"
JAR="${JARS[client]}"
# step 1: choose session
token=$(body "$JAR" "client/book.php" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
DATE=$(date -d "+5 days" +%F)
code=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w "%{http_code}" \
  --data-urlencode "csrf_token=$token" --data-urlencode "action=step1" \
  --data-urlencode "studioId=1" --data-urlencode "packageId=1" --data-urlencode "photographerId=1" \
  --data-urlencode "sessionDate=$DATE" --data-urlencode "startTime=10:00" --data-urlencode "endTime=11:00" \
  "$BASE/client/book.php")
check "booking step1 accepted" "$code" "200"
# step 2: equipment
token=$(body "$JAR" "client/book.php" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null \
  --data-urlencode "csrf_token=$token" --data-urlencode "action=step2" \
  --data-urlencode "qty[1]=2" "$BASE/client/book.php"
# step 3: submit with deposit
# total = PK1 25000 + PH1 12000×1h + EQ1 1500×2 = 40000 → 30% = 12000
token=$(body "$JAR" "client/book.php" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
body_out=$(curl -s -b "$JAR" -c "$JAR" \
  --data-urlencode "csrf_token=$token" --data-urlencode "action=submit" \
  --data-urlencode "deposit=12000" --data-urlencode "method=Cash" \
  "$BASE/client/book.php")
if echo "$body_out" | grep -q "تم تأكيد حجزك"; then ok "booking confirmed over HTTP + QR e-ticket page"; else bad "HTTP booking confirm" "confirmation text missing"; fi
if echo "$body_out" | grep -q "canvas data-qr"; then ok "scannable QR canvas rendered in e-ticket"; else bad "QR canvas" "missing"; fi
if echo "$body_out" | grep -q "SH-"; then ok "QRCodeRef shown on e-ticket"; else bad "QRCodeRef" "missing"; fi
# bookings list shows the confirmed booking (status badge class, not filter tab label)
list=$(body "$JAR" "client/bookings.php")
if echo "$list" | grep -q "status-confirmed"; then ok "confirmed booking listed in حجوزاتي"; else bad "bookings list" "missing status badge"; fi

# ---------- persistence across "restart" (new session, same DB) ----------
echo "--- Persistence across sessions ---"
JAR2="/tmp/sh_client2.jar"
login "client@studiohub.demo" "$JAR2" >/dev/null
list2=$(body "$JAR2" "client/bookings.php")
if echo "$list2" | grep -q "status-confirmed"; then ok "second browser session sees same bookings (shared MySQL)"; else bad "cross-session persistence" "missing"; fi

echo ""
echo "=== Result: $PASS passed, $FAIL failed ==="
[ "$FAIL" -eq 0 ]
