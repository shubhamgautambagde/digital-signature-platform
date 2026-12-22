#!/usr/bin/env bash
# HTTP smoke: php -S on 1837 + curl cookie jar. Temp SQLite via env.
set -u
cd "$(dirname "$0")/.."
PORT=1837; BASE="http://127.0.0.1:$PORT/index.php"
TMP="$(mktemp -d)"; JAR="$TMP/cookies.txt"; JAR2="$TMP/anon.txt"
export APP_SQLITE_PATH="$TMP/demo.sqlite" APP_STORAGE_PRIVATE="$TMP/private"
mkdir -p "$TMP/private"
php -S 127.0.0.1:$PORT -t public >"$TMP/server.log" 2>&1 &
SRV=$!; trap 'kill $SRV 2>/dev/null; rm -rf "$TMP"' EXIT
sleep 1
PASS=0; FAIL=0
check(){ if echo "$2" | grep -q "$3"; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1"; fi; }
csrf(){ grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }

HOME=$(curl -s "$BASE?r=home"); check "home + legal banner" "$HOME" "NOT.*legally certified DSC"
check "demo banner" "$HOME" "DEMO MODE"
REG=$(curl -s -c "$JAR" "$BASE?r=register"); T=$(echo "$REG"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T&name=Smoke+Owner&email=smoke@example.com&password=password123" "$BASE?r=register"
DASH=$(curl -s -b "$JAR" "$BASE?r=dashboard"); check "register+dashboard" "$DASH" "Dashboard"
printf 'Smoke agreement text\n' > "$TMP/agreement.txt"
NEW=$(curl -s -b "$JAR" "$BASE?r=envelope_new"); T=$(echo "$NEW"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -F "_csrf=$T" -F "title=Smoke Agreement" -F "message=Please sign" \
  -F "document=@$TMP/agreement.txt;type=text/plain" -F "order_mode=parallel" -F "expiry_days=7" \
  -F "signer_name[]=Alice Signer" -F "signer_email[]=alice@example.com" -F "signer_placement[]=bottom" \
  -F "signer_name[]=" -F "signer_email[]=" -F "signer_placement[]=" "$BASE?r=envelope_new"
LIST=$(curl -s -b "$JAR" "$BASE?r=envelopes"); check "envelope listed" "$LIST" "Smoke Agreement"
ENV_ID=$(echo "$LIST" | grep -o 'r=envelope&id=[0-9]*' | head -1 | grep -o '[0-9]*$')
DETAIL=$(curl -s -b "$JAR" "$BASE?r=envelope&id=$ENV_ID")
TOKEN=$(echo "$DETAIL" | grep -o 'token=[a-f0-9]\{64\}' | head -1 | cut -d= -f2)
check "invite link shown once" "$TOKEN" "^[a-f0-9]\{64\}$"
SIGNPAGE=$(curl -s -c "$JAR2" "$BASE?r=sign&token=$TOKEN")
check "signer page unauthenticated" "$SIGNPAGE" "Consent"
check "OTP labeled not connected" "$SIGNPAGE" "NOT connected"
T=$(echo "$SIGNPAGE"|csrf)
# 1x1 jpeg signature data URL
SIG="data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAAQABADAREAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q=="
SIGNED=$(curl -s -b "$JAR2" -c "$JAR2" --data-urlencode "_csrf=$T" --data-urlencode "token=$TOKEN" \
  --data-urlencode "consent=1" --data-urlencode "typed_name=Alice Signer" \
  --data-urlencode "signature_data=$SIG" --data-urlencode "action=sign" "$BASE?r=sign")
check "signer signs, completed" "$SIGNED" "completed"
DETAIL2=$(curl -s -b "$JAR" "$BASE?r=envelope&id=$ENV_ID")
check "owner sees completed" "$DETAIL2" "completed"
check "audit chain valid" "$DETAIL2" "Audit chain: Audit chain and document hash verified"
curl -s -b "$JAR" -o "$TMP/pkg.zip" "$BASE?r=download_package&id=$ENV_ID"
check "package downloads" "$(unzip -l "$TMP/pkg.zip")" "completion-certificate.pdf"
check "package has audit json" "$(unzip -l "$TMP/pkg.zip")" "audit-trail.json"
curl -s -b "$JAR" -o "$TMP/cert.pdf" "$BASE?r=download_cert&id=$ENV_ID"
check "certificate PDF" "$(head -c 8 "$TMP/cert.pdf")" "%PDF-1.4"
# logout then login
T=$(curl -s -b "$JAR" "$BASE?r=dashboard" | csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T" "$BASE?r=logout"
LOGIN=$(curl -s -c "$JAR" "$BASE?r=login"); T=$(echo "$LOGIN"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T&email=smoke@example.com&password=password123" "$BASE?r=login"
DASH2=$(curl -s -b "$JAR" "$BASE?r=dashboard"); check "logout+login" "$DASH2" "Envelopes"
echo; echo "Smoke: $PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
