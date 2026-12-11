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

## Структура

```
Docker/        Dockerfile и конфиг PHP
db/            SQL-скрипты инициализации БД
docs/          ТЗ и материалы отчёта
src/           корень сайта (DocumentRoot)
  static/      загружаемые файлы
```
