#!/usr/bin/env bash
# HTTP smoke test: php -S on port 1831 + curl cookie jar.
# Usage: bash tests/smoke.sh   (from the app root)
set -u
cd "$(dirname "$0")/.."
PORT=1831
TMP="$(mktemp -d)"
JAR="$TMP/cookies.txt"
PASS=0; FAIL=0
check() { if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "PASS  $1"; else FAIL=$((FAIL+1)); echo "FAIL  $1 (expected [$3] got [$2])"; fi; }
contains() { case "$2" in *"$3"*) PASS=$((PASS+1)); echo "PASS  $1";; *) FAIL=$((FAIL+1)); echo "FAIL  $1 (missing [$3])";; esac; }
csrf() { curl -s -b "$JAR" -c "$JAR" "http://127.0.0.1:$PORT/index.php?r=$1" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }

# JPEG fixture (24x16)
printf '%s' '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAAQABgDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDkKKKK8U/TAooooA//2Q==' | base64 -d > "$TMP/photo.jpg"

mkdir -p "$TMP/private"
APP_SQLITE_PATH="$TMP/smoke.sqlite" APP_STORAGE_PATH="$TMP/private" php -S 127.0.0.1:$PORT -t public >"$TMP/server.log" 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null; rm -rf "$TMP"' EXIT
for i in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/index.php" && break; sleep 0.2; done

CODE=$(curl -s -o "$TMP/home.html" -w '%{http_code}' -c "$JAR" "http://127.0.0.1:$PORT/index.php?r=home")
check "home returns 200" "$CODE" "200"
contains "home shows demo banner" "$(cat "$TMP/home.html")" "DEMO MODE"
contains "home honest about merge" "$(cat "$TMP/home.html")" "NOT available in this build"

# Guest text-to-PDF download
TOKEN=$(csrf text_pdf)
curl -s -b "$JAR" -c "$JAR" -o "$TMP/guest.pdf" -X POST "http://127.0.0.1:$PORT/index.php?r=text_pdf" \
  --data-urlencode "csrf=$TOKEN" --data-urlencode "title=Guest Doc" --data-urlencode "body=Hello from smoke test" --data-urlencode "font_size=11"
check "guest text PDF starts with %PDF" "$(head -c 4 "$TMP/guest.pdf")" "%PDF"

# Register (first user = admin) -> dashboard
TOKEN=$(csrf register)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "http://127.0.0.1:$PORT/index.php?r=register" \
  --data-urlencode "csrf=$TOKEN" --data-urlencode "name=Smoke User" --data-urlencode "email=smoke@example.com" --data-urlencode "password=password123"
DASH=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=dashboard")
contains "dashboard after register" "$DASH" "Saved PDFs"
ADMIN=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=admin")
contains "first user can open admin" "$ADMIN" "Audit log"

# Image-to-PDF (direct JPEG, logged in -> saved)
TOKEN=$(csrf image_pdf)
curl -s -b "$JAR" -c "$JAR" -o "$TMP/img.html" -X POST "http://127.0.0.1:$PORT/index.php?r=image_pdf" \
  -F "csrf=$TOKEN" -F "title=Smoke Scans" -F "page_size=a4" -F "orientation=portrait" -F "margin=36" \
  -F "images[]=@$TMP/photo.jpg;type=image/jpeg" -F "images[]=@$TMP/photo.jpg;type=image/jpeg" -L
contains "image PDF saved + detail page" "$(cat "$TMP/img.html")" "Smoke Scans"
DOCID=$(grep -o 'r=download&amp;id=[0-9]*' "$TMP/img.html" | head -1 | grep -o '[0-9]*$')
curl -s -b "$JAR" -o "$TMP/dl.pdf" "http://127.0.0.1:$PORT/index.php?r=download&id=$DOCID"
check "downloaded image PDF starts with %PDF" "$(head -c 4 "$TMP/dl.pdf")" "%PDF"
contains "downloaded PDF embeds DCTDecode image" "$(cat "$TMP/dl.pdf")" "DCTDecode"

# Upload that PDF back
TOKEN=$(csrf upload)
curl -s -b "$JAR" -c "$JAR" -o "$TMP/up.html" -X POST "http://127.0.0.1:$PORT/index.php?r=upload" \
  -F "csrf=$TOKEN" -F "title=Uploaded Copy" -F "pdf=@$TMP/dl.pdf;type=application/pdf" -L
contains "uploaded PDF detail page" "$(cat "$TMP/up.html")" "Uploaded Copy"
HIST=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=history")
contains "history lists documents" "$HIST" "Smoke Scans"

# CSRF rejection
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "http://127.0.0.1:$PORT/index.php?r=delete" --data-urlencode "csrf=bogus" --data-urlencode "id=1")
check "bad CSRF rejected (419)" "$CODE" "419"

# Logout -> dashboard redirects to login; login again
TOKEN=$(csrf dashboard)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "http://127.0.0.1:$PORT/index.php?r=logout" --data-urlencode "csrf=$TOKEN"
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=dashboard")
check "dashboard after logout redirects (302)" "$CODE" "302"
TOKEN=$(csrf login)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "http://127.0.0.1:$PORT/index.php?r=login" \
  --data-urlencode "csrf=$TOKEN" --data-urlencode "email=smoke@example.com" --data-urlencode "password=password123"
DASH=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=dashboard")
contains "dashboard after re-login" "$DASH" "Saved PDFs"

echo
echo "Smoke: $PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
