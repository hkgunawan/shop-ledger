#!/bin/sh
# Signs in to a running demo the way a visitor would, and checks what they see.
# Run by .github/workflows/demo.yml. Usage: sh docker/smoke-test.sh http://localhost:8080
set -eu

base="$1"
jar="$(mktemp)"
body="$(mktemp)"
reply="$(mktemp)"

fail() {
    echo "FAIL: $1"
    exit 1
}

# Pages carry JSON with backslashes, which echo may rewrite. printf keeps them.
find_in() {
    printf '%s\n' "$1" | grep -o "$2" | head -n 1
}

# A container moves the demo data to today before its server starts listening.
tries=0
until curl -fs -o /dev/null "$base/up"; do
    tries=$((tries + 1))
    [ "$tries" -lt 60 ] || fail "the demo did not answer on $base/up"
    sleep 2
done

login="$(curl -fsS -c "$jar" -b "$jar" "$base/login")"
[ -n "$(find_in "$login" 'data-test="demo-login-owner"')" ] || fail "no one-click logins on the login page"

token="$(find_in "$login" 'name="_token" value="[^"]*"' | cut -d '"' -f 4)"
[ -n "$token" ] || fail "no CSRF token on the login page"

# One click as the owner. Flatten the page so a match can't break across lines.
dashboard="$(curl -fsS -c "$jar" -b "$jar" -L --data-urlencode "_token=$token" "$base/demo/login/owner" | tr -s '\n\t' '  ')"
[ -n "$(find_in "$dashboard" 'Sample Farm Supply')" ] || fail "the owner's one-click login did not reach the dashboard"
[ -n "$(find_in "$dashboard" 'data-test="demo-banner"')" ] || fail "no demo banner on the dashboard"
printf '%s\n' "$dashboard" | grep -Eq 'data-test="sales-today-count"[^>]*>[[:space:]]*[1-9][0-9]* sales' || fail "no sales today: the demo data was not moved to today"

# Every button and form talks to Livewire, at addresses made from the app key,
# with component state signed by it. Plain pages work even when those break, so
# send the dashboard's own state back with a refresh, as a button press would.
# livewire.js with APP_DEBUG=true, livewire.min.js without.
script="$(find_in "$dashboard" '<script src="[^"]*/livewire[.a-z]*js[^"]*"' | cut -d '"' -f 2)"
update="$(find_in "$dashboard" 'data-update-uri="[^"]*"' | cut -d '"' -f 2)"
csrf="$(find_in "$dashboard" 'data-csrf="[^"]*"' | cut -d '"' -f 2)"
# The state is HTML-escaped JSON on the page: unescape it, then quote it as a JSON string.
snapshot="$(find_in "$dashboard" 'wire:snapshot="[^"]*"' | cut -d '"' -f 2 \
    | sed -e 's/&quot;/"/g' -e "s/&#039;/'/g" -e 's/&lt;/</g' -e 's/&gt;/>/g' -e 's/&amp;/\&/g' \
    | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g')"
[ -n "$script" ] && [ -n "$update" ] && [ -n "$csrf" ] && [ -n "$snapshot" ] || fail "no Livewire component on the dashboard"

curl -fs -o /dev/null "$script" || fail "Livewire's script did not load from $script"

printf '{"components":[{"snapshot":"%s","updates":{},"calls":[{"method":"$refresh","params":[],"metadata":{}}]}]}' "$snapshot" > "$body"
status="$(curl -sS -o "$reply" -w '%{http_code}' -c "$jar" -b "$jar" \
    -H 'Content-Type: application/json' -H 'X-Livewire: 1' -H "X-CSRF-TOKEN: $csrf" \
    --data-binary "@$body" "$update")"
[ "$status" = "200" ] && grep -q '"effects"' "$reply" || fail "a Livewire request answered $status, so no button would work"

curl -fsS -I "$base/login" | grep -qi '^x-robots-tag: noindex' || fail "search engines are not asked to leave the demo out"

echo "OK: one click signs in, the dashboard shows today's sales, and Livewire answers"
