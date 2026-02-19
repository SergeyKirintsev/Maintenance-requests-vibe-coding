# Сервис заявок в ремонтную службу

Небольшой fullstack-проект:
- backend: Laravel 12 + JWT auth
- frontend: Vue 3 + Vite
- БД: PostgreSQL

## Что умеет система

- Роли: `dispatcher` и `master`
- Создание заявок
- Назначение мастера, смена статусов, завершение/отмена
- История событий по заявке (`request_events`)
- Защита от гонки при действии "взять в работу" (`take`) через атомарный update

## Требования

- Docker + Docker Compose

## Быстрый старт

1. В корне проекта поднимите сервисы:

```bash
docker compose up --build
```

2. Дождитесь запуска контейнеров:
   - backend: `http://localhost:8000`
   - frontend: `http://localhost:5173`
   - postgres: `localhost:5432`

При первом старте backend автоматически:
- создаёт `.env` (если его нет),
- генерирует `APP_KEY` и `JWT_SECRET`,
- выполняет миграции,
- выполняет сидирование.

## Тестовые пользователи (seed)

- Диспетчер: `dispatcher1` / `password`
- Мастер 1: `master1` / `password`
- Мастер 2: `master2` / `password`

## Проверка основного сценария (smoke)

Есть готовый скрипт:

```bash
./scripts/smoke.sh
```

Скрипт проверяет:
- login диспетчера и мастера,
- создание заявки,
- назначение мастера,
- переходы `assigned -> in_progress -> done`,
- чтение событий заявки.

По умолчанию он использует `http://localhost:8000/api`.

## Как проверить "гонку" (race condition) на `take`

В проекте есть отдельный скрипт:

```bash
backend/scripts/race_take.sh <request_id> <token_1> <token_2> [base_url]
```

Пример:

```bash
backend/scripts/race_take.sh 2 "$TOKEN_MASTER_1" "$TOKEN_MASTER_2" http://localhost:8000/api
```

Ожидаемый результат:
- один запрос успешно переводит заявку в `in_progress`,
- второй получает конфликт (например, `REQUEST_ALREADY_TAKEN`, HTTP `409`).

Важно:
- для чистого эксперимента нужна заявка в статусе `assigned`,
- она должна быть назначена на мастера, чьим токеном вызывается `take`.

## Быстро получить токены для race-теста

```bash
curl -sS -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"name":"master1","password":"password"}'
```

```bash
curl -sS -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"name":"master2","password":"password"}'
```

Из ответа берите поле `token`.

## Полезные API-материалы

- HTTP-запросы для ручной проверки: `docs/api.http`
- Postman-коллекция: `docs/postman_collection.json`

## Backend тесты

Запуск:

```bash
docker compose exec backend php artisan test --env=testing
```

Если получите ошибку про sqlite-файл для тестов, создайте его:

```bash
docker compose exec backend sh -lc "mkdir -p database && touch database/testing.sqlite"
```

## Частые проблемы

- `INVALID_CREDENTIALS` при входе:
  - убедитесь, что контейнер backend уже отработал сиды;
  - при необходимости пересидируйте:
  ```bash
  docker compose exec backend php artisan db:seed --force
  ```
- frontend не открывается:
  - проверьте, что контейнер `frontend` поднялся и `npm install` завершился.
- backend недоступен:
  - проверьте логи:
  ```bash
  docker compose logs -f backend
  ```

