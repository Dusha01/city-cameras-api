# РГР 1. Сайт города: камеры наблюдения

Автор: Губченко Андрей Павлович.

REST API на PHP 8.3 + MySQL 8.4, всё окружение в Docker.

## Запуск

```bash
cp .env.example .env    # и задать свои пароли, HOST_UID/HOST_GID (id -u, id -g)
docker compose up -d --build
```

| Сервис     | Адрес                  |
|------------|------------------------|
| Сайт / API | http://localhost:8080  |
| phpMyAdmin | http://localhost:8081  |
| MySQL      | 127.0.0.1:3307         |

SQL-скрипты из `db/` выполняются только при первом создании тома БД.
Чтобы пересоздать базу с нуля: `docker compose down -v && docker compose up -d`.

Учётные записи для разработки (из `db/02_seed.sql`): `admin` / `admin123`, `user` / `user123`.

## API

Все ответы в JSON. Ошибки в единой форме: `{"error": {"code": 404, "message": "...", "details": {...}}}`.
Аутентификация на сессиях (cookie `CAMSESSID`), тело запросов POST и PUT только с `Content-Type: application/json`.

| Метод | Адрес | Описание | Доступ |
|-------|-------|----------|--------|
| GET | `/api/` | Сведения о сервисе, проверка БД | все |
| GET | `/api/camera/` | Список камер: `search` (или `s`), `district_id`, `category_id`, `status`, `sort` (id, title, installed_at), `order` (asc, desc), `page`, `per_page` (до 50) | все |
| POST | `/api/camera/` | Создание камеры с `category_ids` | admin |
| GET / PUT / DELETE | `/api/camera/item.php?id=N` | Одна камера с районом и категориями | GET все, остальное admin |
| GET / POST | `/api/category/` | Категории с числом камер / создание | GET все, POST admin |
| GET / PUT / DELETE | `/api/category/item.php?id=N` (или `?slug=parking`) | Категория и её камеры (постранично) | GET все, остальное admin |
| GET / POST | `/api/district/` | Районы с числом камер / создание | GET все, POST admin |
| GET / PUT / DELETE | `/api/district/item.php?id=N` | Район и его камеры; удаление района с камерами даёт 409 | GET все, остальное admin |
| POST | `/api/user/` | Регистрация (роль всегда `user`) | все |
| GET | `/api/user/` | Список пользователей | admin |
| GET / PUT / DELETE | `/api/user/item.php?id=N` | Пользователь, смена роли `{"role": "admin"}`, удаление | admin |
| POST | `/api/auth/login.php` | Вход `{"username": "...", "password": "..."}` (5 неудачных попыток за 5 минут дают 429) | все |
| POST | `/api/auth/logout.php` | Выход | вошедшие |
| GET | `/api/auth/check.php` | Текущий пользователь | все |

Служебные камеры (`is_public = 0`) видит только администратор, для остальных они выглядят как несуществующие (404).

Пример: вход и создание камеры через curl.

```bash
curl -c jar.txt -H 'Content-Type: application/json' \
     -d '{"username":"admin","password":"admin123"}' http://localhost:8080/api/auth/login.php

curl -b jar.txt -H 'Content-Type: application/json' -d '{
  "title": "Перекрёсток Ленина и Шеронова", "address": "ул. Ленина, пересечение с ул. Шеронова",
  "latitude": 48.4801, "longitude": 135.0802, "district_id": 1, "status": "active",
  "camera_type": "bullet", "is_public": true, "category_ids": [1, 5]
}' http://localhost:8080/api/camera/
```

## Тесты

```bash
bash tests/api.sh    # автотесты API через curl (нужен python3), созданные записи удаляются
```

Проверочные SQL-запросы к схеме: см. `docs/02_database.md`, шаг 7 (`db/tests/03_test_queries.sql`).

## Структура

```
Docker/        Dockerfile и конфиг PHP
db/            SQL-скрипты инициализации БД и проверочные запросы
docs/          ТЗ и материалы отчёта
src/           корень сайта (DocumentRoot)
  api/         REST API (config, core, objects, camera, category, district, user, auth)
  static/      загружаемые файлы
tests/         автотесты API (api.sh)
```
