#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${1:-http://localhost:8000/api}"
RUN_SEED="${RUN_SEED:-1}"

if [[ "${RUN_SEED}" == "1" ]]; then
  echo "[0/8] Seed database"
  docker compose exec backend php artisan db:seed --force > /dev/null
fi

echo "[1/8] Login dispatcher"
dispatcher_login=$(curl -sS -X POST "${BASE_URL}/auth/login" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"name":"dispatcher1","password":"password"}')
dispatcher_token=$(python3 -c 'import json,sys; print(json.loads(sys.stdin.read()).get("token",""))' <<< "$dispatcher_login")
if [[ -z "${dispatcher_token}" ]]; then
  echo "Dispatcher login failed: ${dispatcher_login}"
  exit 1
fi

echo "[2/8] Login master"
master_login=$(curl -sS -X POST "${BASE_URL}/auth/login" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"name":"master1","password":"password"}')
master_token=$(python3 -c 'import json,sys; print(json.loads(sys.stdin.read()).get("token",""))' <<< "$master_login")
if [[ -z "${master_token}" ]]; then
  echo "Master login failed: ${master_login}"
  exit 1
fi

echo "[3/8] Create request"
created=$(curl -sS -X POST "${BASE_URL}/requests" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${dispatcher_token}" \
  -d '{"clientName":"Smoke Test","phone":"+79990000001","address":"Smoke st. 1","problemText":"Smoke test flow"}')
request_id=$(python3 -c 'import json,sys; print(json.loads(sys.stdin.read())["data"]["id"])' <<< "$created")
echo "Created request id=${request_id}"

echo "[4/8] Load masters"
masters=$(curl -sS -X GET "${BASE_URL}/masters" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${dispatcher_token}")
master_id=$(python3 -c 'import json,sys; print(json.loads(sys.stdin.read())["data"][0]["id"])' <<< "$masters")
echo "Using master id=${master_id}"

echo "[5/8] Assign request"
curl -sS -X PATCH "${BASE_URL}/requests/${request_id}/assign" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${dispatcher_token}" \
  -d "{\"assignedTo\":${master_id}}" > /dev/null

echo "[6/8] Take request (master)"
curl -sS -X PATCH "${BASE_URL}/requests/${request_id}/take" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${master_token}" > /dev/null

echo "[7/8] Complete request (master)"
curl -sS -X PATCH "${BASE_URL}/requests/${request_id}/complete" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${master_token}" > /dev/null

echo "[8/8] Load events"
events=$(curl -sS -X GET "${BASE_URL}/requests/${request_id}/events" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${dispatcher_token}")
events_count=$(python3 -c 'import json,sys; print(len(json.loads(sys.stdin.read())["data"]))' <<< "$events")

echo "Smoke flow OK. request_id=${request_id}, events=${events_count}"
