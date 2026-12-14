# РГР 1. Сайт города: камеры наблюдения (Хабаровск)

REST API городского реестра камер видеонаблюдения на PHP 8.3 и MySQL 8.4.

- Дисциплина: веб-программирование
- Автор: Губченко А. П.

## Содержание

- [Описание проекта](#описание-проекта)
- [Цель](#цель)
- [Задачи](#задачи)
- [Возможности](#возможности)
- [Стек](#стек)
- [Структура проекта](#структура-проекта)
- [Модель данных](#модель-данных)
- [API](#api)
- [Примеры](#примеры)
- [Запуск](#запуск)
- [Тестирование](#тестирование)
- [Тестовые учётные записи](#тестовые-учётные-записи)
- [Экспорт базы данных](#экспорт-базы-данных)

## Описание проекта

Проект — серверная часть (REST API) сайта города «Камеры наблюдения» для Хабаровска. В базе хранится реестр камер: название, адрес, координаты, район, статус, тип, разрешение, дата установки, признак публичности. У каждой камеры может быть несколько категорий (перекрёсток, парковка, двор и т. д.), а одна категория объединяет много камер — это связь «многие ко многим».

API отдаёт данные в формате JSON и рассчитан на то, что к нему будет обращаться клиент: сайт, мобильное приложение или программа проверки (curl, Postman, Yaak). Просматривать камеры может любой посетитель, изменять данные — только администратор.

Всё окружение (PHP с Apache, MySQL, phpMyAdmin) описано в Docker Compose, поэтому проект запускается одной командой. При необходимости его можно запустить и без Docker, на обычном PHP (см. раздел [Запуск](#запуск)).

## Цель

Разработать REST API на PHP для городского сайта «Камеры наблюдения», который предоставляет программный интерфейс для работы с реестром камер видеонаблюдения, районами, категориями и пользователями, с аутентификацией и разграничением прав доступа.

## Задачи

- спроектировать базу данных: камеры, районы, категории, пользователи, связь «многие ко многим» между камерами и категориями;
- реализовать операции CRUD (создание, чтение, изменение, удаление) для камер, категорий, районов и пользователей;
- реализовать поиск, фильтрацию, сортировку и постраничный вывод списка камер;
- реализовать регистрацию, вход, выход и проверку сессии на основе сессий PHP;
- разграничить права трёх уровней: гость, зарегистрированный пользователь (роль `user`), администратор (роль `admin`);
- скрыть служебные камеры (`is_public = 0`) от всех, кроме администратора;
- возвращать ошибки в едином формате с правильными HTTP-кодами;
- выполнить требования чек-листа безопасности из задания: подготовленные запросы, хеширование паролей, безопасные cookie сессии, проверка прав, валидация входных данных, транзакции, отсутствие секретов в коде;
- проверить работу API автоматическими тестами.

## Возможности

- Список камер с поиском по названию и адресу (`search` или `s`), фильтрами по району, категории и статусу, сортировкой и пагинацией.
- Карточка камеры с вложенным районом и списком категорий.
- Категории и районы: списки с числом камер, просмотр одной записи вместе с её камерами; категорию можно получить по `id` или по `slug`.
- Создание, изменение и удаление камер (вместе с категориями, в транзакции), категорий и районов — только администратор.
- Регистрация пользователей (роль всегда `user`), управление пользователями и ролями — только администратор.
- Вход, выход, проверка текущей сессии; ограничение числа неудачных попыток входа.
- Служебные камеры видны только администратору, для остальных они выглядят как несуществующие (404).
- Единый формат ошибок, корректные коды ответов (400, 401, 403, 404, 405, 409, 413, 415, 429, 500).

## Стек

| Компонент | Технология |
|-----------|------------|
| Язык | PHP 8.3 (без фреймворков) |
| Веб-сервер | Apache 2.4 (образ `php:8.3-apache`), `.htaccess` |
| СУБД | MySQL 8.4, InnoDB, utf8mb4 |
| Доступ к БД | PDO (`pdo_mysql`), подготовленные запросы |
| Формат данных | JSON |
| Аутентификация | сессии PHP, cookie `CAMSESSID` |
| Администрирование БД | phpMyAdmin |
| Контейнеризация | Docker, Docker Compose |
| Тесты | `curl` + `bash` (`tests/api.sh`), Postman / Yaak |

## Структура проекта

```
city-cameras-api/
├── Docker/
│   ├── Dockerfile.prod        # образ PHP 8.3 + Apache, pdo_mysql, mod_rewrite
│   └── uploads.ini            # настройки PHP: лимиты загрузки, ошибки в лог
├── db/
│   ├── 01_schema.sql          # создание таблиц gubchenko_*
│   ├── 02_seed.sql            # тестовые данные и учебные учётные записи
│   └── tests/03_test_queries.sql   # проверочные SQL-запросы
├── docs/                      # ТЗ и материалы отчёта
├── src/                       # корень сайта (DocumentRoot)
│   ├── api/
│   │   ├── index.php          # корень API: сведения о сервисе и проверка БД
│   │   ├── config/database.php    # класс Database: подключение PDO
│   │   ├── core/              # общее ядро: bootstrap, Response, Request, Validator,
│   │   │                      #   Auth, Pagination, CameraInput, DictionaryHelpers, LoginThrottle
│   │   ├── objects/           # модели (весь SQL): Camera, Category, District, User
│   │   ├── camera/            # index.php — коллекция, item.php — одна запись
│   │   ├── category/
│   │   ├── district/
│   │   ├── user/
│   │   └── auth/              # login.php, logout.php, check.php
│   ├── static/                # загружаемые файлы
│   └── index.php              # главная страница (заглушка)
├── tests/
│   ├── api.sh                 # автотесты API через curl
│   └── yaak_collection.postman.json   # коллекция запросов для Postman / Yaak
├── docker-compose.yml
├── .env.example               # шаблон локального .env без секретов
├── .env.test                  # окружение CI: другие пароли, чем в локальном .env
└── README.md
```

Каталоги `src/api/config`, `src/api/core` и `src/api/objects` закрыты от прямых HTTP-запросов файлами `.htaccess` (`Require all denied`): PHP подключает эти файлы сам.

## Модель данных

Все таблицы имеют префикс `gubchenko_`.

| Таблица | Назначение |
|---------|------------|
| `gubchenko_users` | Пользователи: логин, bcrypt-хеш пароля, роль (`user` или `admin`) |
| `gubchenko_districts` | Районы города (название уникально) |
| `gubchenko_categories` | Категории камер (уникальные название и `slug`) |
| `gubchenko_cameras` | Камеры: адрес, координаты, район, статус (`active`, `maintenance`, `offline`), тип (`dome`, `bullet`, `ptz`), признак `is_public` |
| `gubchenko_camera_categories` | Связь «многие ко многим» между камерами и категориями |
| `gubchenko_favorites` | Избранные камеры пользователей (задел на будущее, приоритет 2) |

Связи: камера принадлежит одному району (`ON DELETE RESTRICT` — район с камерами удалить нельзя); связи камеры с категориями и избранное удаляются вместе с камерой (`ON DELETE CASCADE`).

## API

Все ответы в формате JSON (`Content-Type: application/json; charset=UTF-8`). Тело запросов POST и PUT передаётся только как JSON с заголовком `Content-Type: application/json`. Аутентификация — по сессии: после входа сервер выдаёт cookie `CAMSESSID`, которую клиент отправляет в следующих запросах.

### Эндпоинты

| Метод | Адрес | Доступ | Описание |
|-------|-------|--------|----------|
| GET | `/api/` | все | Сведения о сервисе, проверка подключения к БД |
| GET | `/api/camera/` | все | Список камер: `page`, `per_page` (до 50), `search` (или `s`), `district_id`, `category_id`, `status`, `sort` (`id`, `title`, `installed_at`), `order` (`asc`, `desc`) |
| POST | `/api/camera/` | admin | Создание камеры, в том числе с `category_ids` |
| GET | `/api/camera/item.php?id=N` | все | Одна камера с районом и категориями |
| PUT | `/api/camera/item.php?id=N` | admin | Полное изменение камеры и её категорий |
| DELETE | `/api/camera/item.php?id=N` | admin | Удаление камеры |
| GET | `/api/category/` | все | Список категорий с числом камер |
| POST | `/api/category/` | admin | Создание категории |
| GET | `/api/category/item.php?id=N` (или `?slug=parking`) | все | Категория и её камеры (постранично) |
| PUT | `/api/category/item.php?id=N` | admin | Изменение категории |
| DELETE | `/api/category/item.php?id=N` | admin | Удаление категории (связи с камерами удаляются, камеры остаются) |
| GET | `/api/district/` | все | Список районов с числом камер |
| POST | `/api/district/` | admin | Создание района |
| GET | `/api/district/item.php?id=N` | все | Район и его камеры (постранично) |
| PUT | `/api/district/item.php?id=N` | admin | Изменение района |
| DELETE | `/api/district/item.php?id=N` | admin | Удаление района (409, если в районе есть камеры) |
| POST | `/api/user/` | все | Регистрация (роль всегда `user`) |
| GET | `/api/user/` | admin | Список пользователей |
| GET | `/api/user/item.php?id=N` | admin | Один пользователь |
| PUT | `/api/user/item.php?id=N` | admin | Смена роли: `{"role": "admin"}` |
| DELETE | `/api/user/item.php?id=N` | admin | Удаление пользователя |
| POST | `/api/auth/login.php` | все | Вход: `{"username": "...", "password": "..."}` |
| POST | `/api/auth/logout.php` | вошедшие | Выход |
| GET | `/api/auth/check.php` | все | Текущий пользователь или `{"authenticated": false}` |

Адреса коллекций (`/api/camera/` и т. п.) указываются с завершающим слэшем.

### Формат ответов

Список с пагинацией:

```json
{
  "records": [ ... ],
  "paging": {
    "page": 1,
    "per_page": 2,
    "total_records": 21,
    "total_pages": 11,
    "first": "/api/camera/?per_page=2&page=1",
    "prev": null,
    "next": "/api/camera/?per_page=2&page=2",
    "last": "/api/camera/?per_page=2&page=11"
  }
}
```

Создание и изменение возвращают `{"message": "...", "record": {...}}`, удаление — `{"message": "..."}`.

Ошибка всегда имеет одну форму (поле `details` есть не всегда):

```json
{
  "error": {
    "code": 400,
    "message": "Ошибка в данных запроса",
    "details": { "title": "Поле обязательно" }
  }
}
```

### Коды ответов

| Код | Когда возвращается |
|-----|--------------------|
| 200 | Успешное чтение, изменение или удаление |
| 201 | Запись создана (заголовок `Location` указывает на неё) |
| 400 | Ошибка во входных данных: пустое или битое тело, неверные поля, неверные параметры адреса, несуществующий район или категория |
| 401 | Требуется вход |
| 403 | Пользователь вошёл, но его роли недостаточно |
| 404 | Запись не найдена (или скрыта от этого пользователя) |
| 405 | Метод не поддерживается (заголовок `Allow`) |
| 409 | Конфликт: занятый логин, название или slug; удаление района с камерами; удаление самого себя |
| 413 | Тело запроса больше 1 МБ |
| 415 | `Content-Type` не `application/json` |
| 429 | Слишком много неудачных попыток входа (заголовок `Retry-After`) |
| 500 | Внутренняя ошибка сервера (подробности только в логе) |
| 503 | Корень `/api/`: нет подключения к БД |

## Примеры

Примеры ниже получены на работающем стенде. Числа `total_records`, `cameras_count` и `id` новых записей зависят от текущего содержимого базы. Если порт `WEB_PORT` в `.env` изменён, подставьте его вместо 8080.

### Вход администратора

```bash
curl -s -c cookies.txt -H 'Content-Type: application/json' \
     -d '{"username":"admin","password":"admin123"}' \
     http://localhost:8080/api/auth/login.php
```

Ответ `200 OK` (cookie `CAMSESSID` сохраняется в `cookies.txt`):

```json
{
  "message": "Вход выполнен",
  "user": { "id": 1, "username": "admin", "role": "admin" }
}
```

Проверка сессии и выход:

```bash
curl -s -b cookies.txt http://localhost:8080/api/auth/check.php
curl -s -b cookies.txt -c cookies.txt -X POST http://localhost:8080/api/auth/logout.php
```

### GET: список камер с фильтрами

```bash
curl -s -G http://localhost:8080/api/camera/ \
     --data-urlencode 'district_id=1' \
     --data-urlencode 'category_id=1' \
     --data-urlencode 'status=active' \
     --data-urlencode 'sort=title' \
     --data-urlencode 'order=desc' \
     --data-urlencode 'per_page=1'
```

Поиск по подстроке: `curl -s -G http://localhost:8080/api/camera/ --data-urlencode 'search=бульвар'`.

### POST: создание камеры (администратор)

```bash
curl -s -b cookies.txt -H 'Content-Type: application/json' -d '{
  "title": "Перекрёсток Ленина и Шеронова",
  "address": "ул. Ленина, пересечение с ул. Шеронова",
  "latitude": 48.4801,
  "longitude": 135.0802,
  "district_id": 1,
  "status": "active",
  "camera_type": "bullet",
  "is_public": true,
  "category_ids": [1, 5]
}' http://localhost:8080/api/camera/
```

Ответ `201 Created` с заголовком `Location: /api/camera/item.php?id=N`:

```json
{
  "message": "Камера создана",
  "record": { "id": 23, "title": "Перекрёсток Ленина и Шеронова", "...": "..." }
}
```

### PUT: изменение камеры

PUT — полное обновление: в теле должны быть все обязательные поля, а также `status`, `camera_type`, `is_public` и `category_ids`.

```bash
curl -s -b cookies.txt -X PUT -H 'Content-Type: application/json' -d '{
  "title": "Перекрёсток Ленина и Шеронова (изменена)",
  "address": "ул. Ленина, пересечение с ул. Шеронова",
  "latitude": 48.4801,
  "longitude": 135.0802,
  "district_id": 1,
  "status": "maintenance",
  "camera_type": "ptz",
  "is_public": true,
  "category_ids": [1]
}' 'http://localhost:8080/api/camera/item.php?id=23'
```

### DELETE: удаление камеры

```bash
curl -s -b cookies.txt -X DELETE 'http://localhost:8080/api/camera/item.php?id=23'
```

```json
{ "message": "Камера удалена" }
```

### Ошибки доступа

```bash
# без входа: 401
curl -s -X POST -H 'Content-Type: application/json' \
     -d '{"title":"x","address":"y","district_id":1}' http://localhost:8080/api/camera/
```

```json
{ "error": { "code": 401, "message": "Требуется вход в систему" } }
```

### Примеры из кода

Создание камеры вместе со связями с категориями в одной транзакции (`src/api/objects/Camera.php`):

```php
public function create(array $data, array $categoryIds, ?int $userId): int
{
    $columns      = implode(', ', self::WRITABLE);
    $placeholders = implode(', ', array_map(static fn (string $c): string => ':' . $c, self::WRITABLE));

    $this->conn->beginTransaction();
    try {
        $stmt = $this->conn->prepare(
            "INSERT INTO {$this->table} ({$columns}, created_by) VALUES ({$placeholders}, :created_by)"
        );
        $this->bindAll($stmt, $this->fieldParams($data) + [':created_by' => $userId]);
        $stmt->execute();

        $id = (int) $this->conn->lastInsertId();
        $this->replaceCategories($id, $categoryIds);

        $this->conn->commit();

        return $id;
    } catch (Throwable $e) {
        $this->conn->rollBack();
        throw $e;
    }
}
```

Новый идентификатор сессии после входа и проверка роли администратора (`src/api/core/Auth.php`):

```php
// Новый идентификатор сессии после входа, старый удаляется (защита от фиксации сессии)
session_regenerate_id(true);
```

```php
/** Требует роль администратора. Не вошёл: 401. Вошёл, но не админ: 403. */
public static function requireAdmin(): array
{
    $user = self::requireLogin();

    if ($user['role'] !== 'admin') {
        Response::error('Недостаточно прав', 403);
    }

    return $user;
}
```

Единый формат ошибки (`src/api/core/Response.php`):

```php
public static function error(string $message, int $code, array $details = []): never
{
    $error = ['code' => $code, 'message' => $message];

    if ($details !== []) {
        $error['details'] = $details;
    }

    self::json(['error' => $error], $code);
}
```

Подключение к БД (`src/api/config/database.php`): параметры читаются из переменных окружения, паролей в коде нет:

```php
$host     = $this->env('DB_HOST');
$port     = $this->env('DB_PORT', '3306');
$name     = $this->env('DB_NAME');
$user     = $this->env('DB_USER');
$password = $this->env('DB_PASSWORD');
```

## Запуск

### 1. Docker Compose (основной способ)

Нужны Docker и Docker Compose (плагин `docker compose`).

```bash
cp .env.example .env
# открыть .env и задать свои пароли, а также HOST_UID и HOST_GID (команды: id -u, id -g)
docker compose up -d --build
```

Переменные в `.env`: `HOST_UID`, `HOST_GID`, `WEB_PORT`, `PMA_PORT`, `DB_PORT`, `MYSQL_ROOT_PASSWORD`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`. Файл `.env` не попадает в git. Для CI используется отдельный [`.env.test`](.env.test): те же переменные, но другие пароли.

| Сервис | Контейнер | Адрес |
|--------|-----------|-------|
| Сайт и API (`web`) | `rgr_1_web` | http://localhost:8080 (API: http://localhost:8080/api/) |
| phpMyAdmin (`phpmyadmin`) | `rgr_1_pma` | http://127.0.0.1:8081 |
| MySQL (`db`) | `rgr_1_db` | 127.0.0.1:3307 |

Порты MySQL и phpMyAdmin привязаны к `127.0.0.1` и доступны только с этой машины. В phpMyAdmin вход выполняется вручную под `DB_USER` или `root` с паролем из `.env`.

**Инициализация БД.** Каталог `db/` монтируется в `/docker-entrypoint-initdb.d`, поэтому при **первом** создании тома `db_data` MySQL выполняет `db/01_schema.sql` и `db/02_seed.sql` (по алфавиту). При следующих запусках скрипты не выполняются, данные сохраняются в томе.

**Проверка:**

```bash
docker compose ps
curl http://localhost:8080/api/
```

Ожидаемый ответ: `{"name":"City Cameras API", ..., "status":"ok", "db":"ok", ...}`.

**Пересоздать базу с нуля** (удаляет том с данными):

```bash
docker compose down -v
docker compose up -d
```

**Логи и остановка:**

```bash
docker compose logs -f web     # логи PHP и Apache
docker compose logs -f db      # логи MySQL
docker compose stop            # остановить контейнеры (данные сохраняются)
docker compose down            # остановить и удалить контейнеры (том БД сохраняется)
```

### 2. Без Docker, на обычном PHP

Нужны:

- PHP 8.3 с расширениями `pdo_mysql` и `mbstring` (в коде используются функции `mb_*`);
- MySQL 8.x (подойдёт и контейнер `db` из Docker Compose, см. вариант Б ниже);
- клиент `mysql` для создания базы и импорта скриптов.

Встроенный сервер PHP не читает файлы `.htaccess`, поэтому правила запрета прямого доступа к `src/api/config`, `core`, `objects` и к служебным файлам при таком запуске **не действуют**. Для разработки и проверки API этого достаточно, но для постоянной работы используйте Apache (Docker или раздел 3). Адреса-каталоги (`/api/`, `/api/camera/`) встроенный сервер обрабатывает сам, открывая `index.php`; отдельный router-скрипт не нужен. Завершающий слэш в адресах коллекций обязателен.

**Шаг 1. Создать базу и пользователя** (от имени администратора MySQL, пароль будет запрошен):

```bash
mysql -u root -p <<'SQL'
CREATE DATABASE gubchenko_city_cameras CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gubchenko_app'@'localhost' IDENTIFIED BY 'свой_пароль';
GRANT ALL PRIVILEGES ON gubchenko_city_cameras.* TO 'gubchenko_app'@'localhost';
SQL
```

**Шаг 2. Импортировать схему и тестовые данные:**

```bash
mysql -u root -p gubchenko_city_cameras < db/01_schema.sql
mysql -u root -p gubchenko_city_cameras < db/02_seed.sql
```

**Шаг 3. Задать переменные окружения и запустить сервер.** Код читает параметры БД только из переменных окружения (`getenv`) и не читает файл `.env`, поэтому их нужно экспортировать перед запуском:

```bash
export DB_HOST=127.0.0.1
export DB_PORT=3306
export DB_NAME=gubchenko_city_cameras
export DB_USER=gubchenko_app
export DB_PASSWORD='свой_пароль'

php -S localhost:8080 -t src
```

Корень сайта — каталог `src`, поэтому API доступен по адресу http://localhost:8080/api/. `DB_PORT` можно не задавать: по умолчанию 3306. Остальные переменные обязательны; если какой-то нет, API вернёт ошибку 500, а в логе сервера будет указано имя недостающей переменной.

**Вариант Б: PHP на хосте, а MySQL в Docker.** Можно поднять только базу из Compose и подключиться к ней с хоста через порт 3307:

```bash
docker compose up -d db          # база создаётся и заполняется при первом запуске

set -a; . ./.env; set +a         # взять DB_NAME, DB_USER, DB_PASSWORD, DB_PORT из .env
export DB_HOST=127.0.0.1
export DB_PORT="${DB_PORT:-3307}" # в .env это порт на хосте (3307), а не 3306 внутри контейнера

php -S localhost:8080 -t src
```

Для этого варианта на хосте нужен только PHP; клиент `mysql` не требуется, так как база уже создана контейнером.

### 3. Apache (XAMPP, OpenServer и т. п.)

1. Установить PHP 8.3 с `pdo_mysql` и `mbstring`, MySQL 8.x и Apache с включённым `mod_rewrite` и `AllowOverride All` для каталога сайта (иначе файлы `.htaccess` не будут применяться).
2. Сделать корнем сайта (`DocumentRoot`) каталог `src` проекта.
3. Создать базу и импортировать `db/01_schema.sql` и `db/02_seed.sql` (шаги 1–2 раздела 2).
4. Передать Apache переменные `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, например директивами `SetEnv` в конфигурации виртуального хоста (не в каталоге сайта):

```apache
SetEnv DB_HOST 127.0.0.1
SetEnv DB_PORT 3306
SetEnv DB_NAME gubchenko_city_cameras
SetEnv DB_USER gubchenko_app
SetEnv DB_PASSWORD свой_пароль
```

Если PHP работает через PHP-FPM или CGI, переменные окружения до PHP могут не доходить; надёжнее запускать проект в Docker.

## Тестирование

**Автотесты API.** Скрипт `tests/api.sh` отправляет запросы через `curl` и проверяет коды ответов, заголовки и поля JSON. Всего 247 проверок в 11 группах: корень API и служебные файлы, аутентификация, список камер, видимость служебных камер, права доступа, CRUD камер, категории, районы, пользователи и роли, выход, ограничение попыток входа. Записи, созданные тестом, в конце удаляются.

```bash
bash tests/api.sh                              # API на http://localhost:8080/api
bash tests/api.sh http://localhost:8080/api    # другой адрес
API_BASE=http://localhost:8080/api bash tests/api.sh
```

Для разбора JSON нужен `python3` (если его нет, используется PHP из контейнера `rgr_1_web`). Учётные записи можно переопределить переменными `ADMIN_USER`, `ADMIN_PASS`, `USER_USER`, `USER_PASS`. Часть проверок рассчитана на исходные тестовые данные из `db/02_seed.sql`: если в базе есть другие записи, некоторые проверки списков могут не пройти.

**Проверка синтаксиса PHP:**

```bash
# в Docker
docker compose exec web sh -c 'find /var/www/html -name "*.php" -print0 | xargs -0 -n1 php -l'
# без Docker
find src -name '*.php' -print0 | xargs -0 -n1 php -l
```

**GitHub Actions.** Workflow [`.github/workflows/ci.yml`](.github/workflows/ci.yml) запускается на push и pull request в `main`. Compose читает [`.env.test`](.env.test) (`--env-file`), собирает образ `web`, поднимает сервисы `web` и `db` и выполняет проверку синтаксиса PHP (`php -l`) и `tests/api.sh`. Локальный `.env` в этом запуске не используется.

Если тесты прошли, образ `city-cameras-api-web:latest` (в нём уже лежит код из `src/`) сохраняется артефактом `city-cameras-web` на 14 дней. Скачанный архив — это zip с файлом `city-cameras-web.tar.gz`:

```bash
gzip -dc city-cameras-web.tar.gz | docker load
```

База по-прежнему берётся из `docker-compose.yml` (`mysql:8.4`), в этот архив она не входит. При обычном `docker compose up` каталог `src/` монтируется поверх кода в образе.

**Проверочные SQL-запросы** к схеме и данным: `db/tests/03_test_queries.sql`.

**Postman / Yaak.** Коллекция `tests/yaak_collection.postman.json` (формат Postman Collection v2.1) содержит все запросы API, включая запросы с ошибками. Импортируйте её в Postman или Yaak; адрес по умолчанию — http://localhost:8080/api. Вход сохраняет cookie сессии, поэтому защищённые запросы после него выполняются от имени вошедшего пользователя.

## Тестовые учётные записи

Создаются скриптом `db/02_seed.sql` и предназначены только для разработки:

| Логин | Пароль | Роль |
|-------|--------|------|
| `admin` | `admin123` | admin |
| `user` | `user123` | user |

На реальном сервере эти пароли нужно заменить.

## Экспорт базы данных

Дамп базы из контейнера. Пароль берётся из переменной окружения контейнера и не записывается в команду:

```bash
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --default-character-set=utf8mb4 -u "$MYSQL_USER" "$MYSQL_DATABASE"' > city_cameras_dump.sql
```

Восстановление из дампа (в существующую базу):

```bash
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql --default-character-set=utf8mb4 -u "$MYSQL_USER" "$MYSQL_DATABASE"' < city_cameras_dump.sql
```

Без Docker:

```bash
mysqldump -u gubchenko_app -p --default-character-set=utf8mb4 gubchenko_city_cameras > city_cameras_dump.sql
```
