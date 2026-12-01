#!/usr/bin/env bash
set -euo pipefail

BASE="${BASE_URL:-http://127.0.0.1:8000/api/v1}"
EMAIL="${E2E_EMAIL:-owner.a@demo.squrtx.test}"
PASSWORD="${E2E_PASSWORD:-DemoPass123!}"

TOKEN=$(curl -fsS -X POST "$BASE/auth/login" -H 'Content-Type: application/json' \
  -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}" | jq -r '.data.token')
TENANT=$(curl -fsS "$BASE/auth/me" -H "Authorization: Bearer $TOKEN" | jq -r '.data.memberships[0].tenant.id')
DOCTOR=$(curl -fsS "$BASE/doctors" -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" | jq -r '.data[0].user_id')
BRANCH=$(curl -fsS "$BASE/branches" -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" | jq -r '.data[] | select(.code == "MAIN") | .id')

PATIENT=$(curl -fsS -X POST "$BASE/patients" -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" \
  -H 'Content-Type: application/json' \
  -d "{\"first_name\":\"Concurrency\",\"last_name\":\"$(date +%s)\",\"sex\":\"male\",\"phone\":\"+9677$(date +%s | tail -c 9)\"}" | jq -r '.data.id')

START="$(date -u -d '+2 days' +%Y-%m-%dT10:%S)"
BODY="{\"patient_id\":\"$PATIENT\",\"branch_id\":\"$BRANCH\",\"doctor_user_id\":\"$DOCTOR\",\"starts_at\":\"$START\",\"duration_minutes\":30}"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

for i in 1 2; do
  (curl -sS -o "$TMP/body-$i" -w '%{http_code}' -X POST "$BASE/appointments" \
    -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" -H 'Content-Type: application/json' \
    -d "$BODY" > "$TMP/status-$i") &
done
wait

S1=$(cat "$TMP/status-1"); S2=$(cat "$TMP/status-2")
echo "statuses: $S1 $S2"
grep -q '"code":"APPOINTMENT_CONFLICT"' "$TMP/body-1" "$TMP/body-2" || {
  echo "Expected one APPOINTMENT_CONFLICT response" >&2
  cat "$TMP/body-1" "$TMP/body-2" >&2
  exit 1
}

if ! { [ "$S1" = "201" ] && [ "$S2" = "409" ]; } && ! { [ "$S1" = "409" ] && [ "$S2" = "201" ]; }; then
  echo "Expected exactly one 201 and one 409" >&2
  exit 1
fi

echo "CONCURRENCY_OK one booking accepted, one conflict rejected"
