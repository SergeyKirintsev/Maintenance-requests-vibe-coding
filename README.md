# Веб-сервис "Заявки в ремонтную службу"

Стартовый документ для разработки проекта по ТЗ из `Задание.txt`.

## 1) Цель проекта

Сделать сервис обработки заявок с ролями:
- диспетчер
- мастер

Требования:
- Backend: PHP 8.x + Laravel (в Docker)
- Frontend: Vue 3 + Vite
- БД: PostgreSQL
- Авторизация по логину/паролю на базе JWT
- Хранение токена на фронтенде: `localStorage`
- Проверка гонки для действия "Взять в работу"
- История действий по заявке (audit log / events)
- Автотесты на backend и frontend-валидацию (Zod)

## 2) Функциональные роли и сценарии

### Клиент/оператор создания заявки
- Создает заявку с полями:
  - `clientName` (required)
  - `phone` (required)
  - `address` (required)
  - `problemText` (required)
- После создания статус: `new`

### Диспетчер
- Видит список всех заявок
- Фильтрует по статусу
- Назначает мастера (статус `assigned`)
- Отменяет заявку (статус `canceled`)

### Мастер
- Видит только свои заявки
- `assigned -> in_progress` через "Взять в работу"
- `in_progress -> done` через "Завершить"

## 3) Модель данных (черновик)

## users
- `id`
- `name` (unique)
- `password_hash`
- `role` (`dispatcher | master`)
- `created_at`, `updated_at`

## requests
- `id`
- `client_name`
- `phone`
- `address`
- `problem_text`
- `status` (`new | assigned | in_progress | done | canceled`)
- `assigned_to` (FK -> users.id, nullable)
- `created_at`, `updated_at`

## request_events (audit log)
- `id`
- `request_id` (FK -> requests.id)
- `actor_user_id` (FK -> users.id, nullable для системных событий)
- `event_type` (например: `created | assigned | taken_to_work | completed | canceled`)
- `from_status` (nullable)
- `to_status` (nullable)
- `payload` (jsonb, nullable: причина, комментарии, служебные данные)
- `created_at`

Рекомендованный индекс:
- `requests(status)`
- `requests(assigned_to, status)`
- `request_events(request_id, created_at desc)`

## 4) API (первый контракт)

## Auth
- `POST /api/auth/login`
  - input: `name`, `password`
  - output: `token`, `user`
- `POST /api/auth/logout` (optional revoke)
- `GET /api/auth/me`

## Requests
- `POST /api/requests` - создание заявки
- `GET /api/requests` - список (роль-зависимый + фильтр по статусу)
- `PATCH /api/requests/{id}/assign` - назначить мастера (`dispatcher`)
- `PATCH /api/requests/{id}/cancel` - отменить (`dispatcher`)
- `PATCH /api/requests/{id}/take` - взять в работу (`master`)
- `PATCH /api/requests/{id}/complete` - завершить (`master`)
- `GET /api/requests/{id}/events` - история действий по заявке

Формат ошибок API (утвержден):
- единый ответ: `{ code, message, details }`

## 5) Оптимальная защита от гонки ("Взять в работу")

Для этого кейса оптимален **атомарный conditional update в БД**, а не долгие блокировки на уровне приложения.

Идея:
- один SQL-запрос обновляет запись только если она еще в нужном состоянии;
- если строка не обновилась (`affected rows = 0`) - возвращаем `409 Conflict`.

Пример логики:
- условие: `id = :id AND status = 'assigned' AND assigned_to = :masterId`
- изменение: `status = 'in_progress', updated_at = now()`

Почему это оптимально:
- минимальное время удержания row lock внутри PostgreSQL;
- нет "read-then-write" окна гонки;
- простой и быстрый путь для high-concurrency сценария;
- прозрачная обработка конфликта через HTTP `409`.

Альтернатива:
- `SELECT ... FOR UPDATE` + последующий update в транзакции.
Подходит, если в операции много шагов, но для текущего сценария обычно тяжелее и не дает преимуществ.

## 6) Проверка гонки (обязательно)

Нужен отдельный скрипт, который одновременно отправляет 2+ запроса на `PATCH /api/requests/{id}/take` одним и тем же мастером/разными мастерами.

Ожидаемое поведение:
- один запрос: `200 OK` (или `204`)
- второй: `409 Conflict` + сообщение "already taken" / "status changed"

Варианты реализации скрипта:
- shell + `curl` + параллельный запуск
- k6 / Artillery (предпочтительно для воспроизводимости)

## 7) Тестирование (минимум)

Backend tests (Laravel):
- создание заявки -> статус `new`
- назначение мастера -> `assigned`
- мастер может взять только `assigned`
- гонка на take: один успех, второй `409`

Frontend tests:
- валидация формы через Zod (required поля; для `phone` пока без форматных ограничений)
- базовые role-based сценарии UI

## 8) Сидирование (обязательно)

Seeder должен создать:
- 1 диспетчера
- 2 мастеров
- несколько заявок в разных статусах

## 9) План разработки (по шагам)

1. Поднять инфраструктуру: Docker, Laravel, Postgres, Vue.
2. Реализовать auth + роли + middleware/policies.
3. Реализовать CRUD/статусные action endpoints.
4. Добавить race-safe `take` через атомарный update.
5. Написать seeders и race-check script.
6. Покрыть ключевые автотесты.
7. Собрать frontend страницы: create, dispatcher panel, master panel.
8. Завести документацию API и инструкции запуска.

## 10) Уточнения перед стартом реализации

Принятые решения:
1. Токены: JWT.
2. Хранение токена на фронтенде: `localStorage`.
3. Поле `phone`: только required (без строгого форматного паттерна).
4. Добавляем историю действий по заявке (`request_events`).
5. По заявкам используем только смену статуса на `canceled` (без soft delete).
6. Формат ошибок API: единый `{ code, message, details }`.

## 11) Что уже подготовлено в репозитории

- `backend/` - Laravel 12 каркас
- `frontend/` - Vue 3 + Vite каркас
- `docker-compose.yml` - PostgreSQL + backend + frontend
- `docker/backend/Dockerfile` и `docker/backend/start.sh` - сборка и запуск backend
- Миграции:
  - `users` (добавлено поле `role`, логин по `name`)
  - `requests`
  - `request_events`
- Сидеры:
  - `UserSeeder` (1 диспетчер + 2 мастера)
  - `RepairRequestSeeder` (тестовые заявки в разных статусах)
- Скрипт проверки гонки:
  - `backend/scripts/race_take.sh`

## 12) Как запустить

1. Убедиться, что Docker daemon запущен.
2. Выполнить в корне проекта:
   - `docker compose up --build`
3. Backend API будет на:
   - `http://localhost:8000`
4. Frontend будет на:
   - `http://localhost:5173`

## 13) Что сделать сразу после первого запуска

- Войти пользователем-диспетчером и мастерами (seeded users).
- Проверить создание заявки и базовые переходы статусов.
- Запустить race-check:
  - `backend/scripts/race_take.sh <request_id> <token_1> <token_2>`

## 14) Seeded пользователи

- Диспетчер: `dispatcher1` / `password`
- Мастер 1: `master1` / `password`
- Мастер 2: `master2` / `password`

## 15) Готовая документация запросов

- HTTP-коллекция для ручной проверки API:
  - `docs/api.http`
- Postman коллекция:
  - `docs/postman_collection.json`

## 16) Автотесты

- Запуск backend тестов:
  - `docker compose exec backend php artisan test --env=testing`
- Тесты используют отдельную БД:
  - `backend/.env.testing` + `backend/database/testing.sqlite`

## 17) Smoke-проверка (быстрый e2e сценарий)

- Скрипт:
  - `scripts/smoke.sh`
- Запуск:
  - `./scripts/smoke.sh`
- Что проверяет:
  - login dispatcher/master
  - create -> assign -> take -> complete
  - загрузку событий по заявке

## 18) Пагинация и сортировка списка заявок

- Endpoint `GET /api/requests` поддерживает:
  - `page` (default `1`)
  - `perPage` (default `10`, max `100`)
  - `status` (`new|assigned|in_progress|done|canceled`)
  - `sortBy` (`id|status|created_at|updated_at`)
  - `sortDir` (`asc|desc`)
- В ответе возвращается:
  - `data` (массив заявок)
  - `meta` (`currentPage`, `lastPage`, `perPage`, `total`, `sortBy`, `sortDir`)
