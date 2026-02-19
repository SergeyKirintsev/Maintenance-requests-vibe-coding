#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 3 ]]; then
  echo "Usage: $0 <request_id> <token_1> <token_2> [base_url]"
  echo "Example: $0 2 TOKEN_A TOKEN_B http://localhost:8000/api"
  exit 1
fi

REQUEST_ID="$1"
TOKEN_1="$2"
TOKEN_2="$3"
BASE_URL="${4:-http://localhost:8000/api}"

echo "Running race test for request ${REQUEST_ID}"

curl -sS -X PATCH \
  -H "Authorization: Bearer ${TOKEN_1}" \
  -H "Accept: application/json" \
  "${BASE_URL}/requests/${REQUEST_ID}/take" > /tmp/take_1.json &
PID_1=$!

curl -sS -X PATCH \
  -H "Authorization: Bearer ${TOKEN_2}" \
  -H "Accept: application/json" \
  "${BASE_URL}/requests/${REQUEST_ID}/take" > /tmp/take_2.json &
PID_2=$!

wait "${PID_1}" || true
wait "${PID_2}" || true

echo "Response #1:"
cat /tmp/take_1.json
echo
echo "Response #2:"
cat /tmp/take_2.json
echo
