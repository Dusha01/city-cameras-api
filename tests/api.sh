#!/usr/bin/env bash
# Автоматическая проверка REST API «City Cameras API» через curl.
#
# Запуск из корня проекта (стек docker compose должен быть запущен):
#   bash tests/api.sh                          # API на http://localhost:8080/api
#   bash tests/api.sh http://localhost:8080/api
#
# Учётные записи берутся из тестовых данных db/02_seed.sql (admin/admin123, user/user123),
# их можно переопределить переменными ADMIN_USER, ADMIN_PASS, USER_USER, USER_PASS.
# Для разбора JSON нужен python3 (или запущенный контейнер rgr_1_web с PHP).
# Все записи, созданные тестом, в конце удаляются: тестовые данные остаются нетронутыми.

set -u

BASE="${1:-${API_BASE:-http://localhost:8080/api}}"
BASE="${BASE%/}"
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-admin123}"
USER_USER="${USER_USER:-user}"
USER_PASS="${USER_PASS:-user123}"
WEB_CONTAINER="${WEB_CONTAINER:-rgr_1_web}"

RUN="$(date +%s)$RANDOM"
TMP="$(mktemp -d)"
PASS=0
FAIL=0
STATUS=""
BODY=""
CREATED_CAMERAS=()
CREATED_CATEGORIES=()
CREATED_DISTRICTS=()
CREATED_USERS=()

GUEST="-"
ADMIN_JAR="$TMP/admin.jar"
USER_JAR="$TMP/user.jar"
NEW_JAR="$TMP/new.jar"
touch "$ADMIN_JAR" "$USER_JAR" "$NEW_JAR"

# --- Разбор JSON ----------------------------------------------------------------------
# json_get <путь> — значение из последнего ответа ($BODY).
#   records.0.id      — поле по пути (индексы списков числами)
#   records.#         — длина списка
#   records.*id       — значения поля у всех элементов списка через запятую
#   отсутствующее поле — <missing>, null — null, true/false — как есть

if command -v python3 >/dev/null 2>&1; then
    cat > "$TMP/jget.py" <<'PY'
import json, sys

class Missing:
    pass

MISSING = Missing()

def fmt(v):
    if isinstance(v, Missing):
        return '<missing>'
    if v is None:
        return 'null'
    if isinstance(v, bool):
        return 'true' if v else 'false'
    if isinstance(v, (dict, list)):
        return json.dumps(v, ensure_ascii=False, separators=(',', ':'))
    return str(v)

def get(v, parts):
    for i, p in enumerate(parts):
        if p == '#':
            return len(v) if isinstance(v, (list, dict)) else '<not-a-list>'
        if p.startswith('*'):
            if not isinstance(v, list):
                return '<not-a-list>'
            sub = ([p[1:]] if p[1:] else []) + parts[i + 1:]
            return ','.join(fmt(get(x, sub)) for x in v)
        if isinstance(v, list):
            try:
                v = v[int(p)]
            except (ValueError, IndexError):
                return MISSING
        elif isinstance(v, dict):
            if p not in v:
                return MISSING
            v = v[p]
        else:
            return MISSING
    return v

try:
    data = json.load(sys.stdin)
except Exception:
    print('<invalid-json>')
    sys.exit(0)

path = sys.argv[1] if len(sys.argv) > 1 else ''
print(fmt(get(data, path.split('.') if path else [])))
PY
    json_get() { printf '%s' "$BODY" | python3 "$TMP/jget.py" "$1"; }
elif docker exec "$WEB_CONTAINER" php -v >/dev/null 2>&1; then
    cat > "$TMP/json.php" <<'PHPCODE'
$raw = stream_get_contents(STDIN);
$data = json_decode($raw, true);
if ($data === null && json_last_error() !== JSON_ERROR_NONE) { echo "<invalid-json>\n"; exit; }
function fmtv($v) {
    if ($v instanceof stdClass) return '<missing>';
    if ($v === null) return 'null';
    if (is_bool($v)) return $v ? 'true' : 'false';
    if (is_array($v)) return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return (string) $v;
}
function getp($v, array $parts) {
    foreach ($parts as $i => $p) {
        if ($p === '#') return is_array($v) ? count($v) : '<not-a-list>';
        if ($p !== '' && $p[0] === '*') {
            if (!is_array($v) || !array_is_list($v)) return '<not-a-list>';
            $rest = substr($p, 1);
            $sub = array_merge($rest !== '' ? [$rest] : [], array_slice($parts, $i + 1));
            return implode(',', array_map(fn($x) => fmtv(getp($x, $sub)), $v));
        }
        if (!is_array($v)) return new stdClass();
        $key = (ctype_digit($p) && array_is_list($v)) ? (int) $p : $p;
        if (!array_key_exists($key, $v)) return new stdClass();
        $v = $v[$key];
    }
    return $v;
}
$path = $argv[1] ?? '';
echo fmtv(getp($data, $path === '' ? [] : explode('.', $path))), "\n";
PHPCODE
    json_get() { printf '%s' "$BODY" | docker exec -i "$WEB_CONTAINER" php -r "$(cat "$TMP/json.php")" "$1"; }
else
    echo "Для разбора JSON нужен python3 или запущенный контейнер $WEB_CONTAINER" >&2
    rm -rf "$TMP"
    exit 2
fi

# --- HTTP-запросы ---------------------------------------------------------------------

# req <jar|-> <METHOD> <путь> [тело] [Content-Type]
req() {
    local jar="$1" method="$2" path="$3" body="${4-}" ctype="${5-application/json}"
    local args=(-sS -o "$TMP/body" -D "$TMP/headers" -w '%{http_code}' -X "$method")
    if [[ "$jar" != "-" ]]; then args+=(-b "$jar" -c "$jar"); fi
    if [[ -n "$body" ]]; then args+=(-H "Content-Type: $ctype" --data-binary "$body"); fi
    STATUS="$(curl "${args[@]}" "$BASE$path" 2>"$TMP/curl.err")" || STATUS="000"
    BODY="$(cat "$TMP/body" 2>/dev/null)"
}

# rget <jar|-> <путь> [ключ=значение ...] — GET с параметрами (curl сам кодирует значения)
rget() {
    local jar="$1" path="$2"
    shift 2
    local args=(-sS -G -o "$TMP/body" -D "$TMP/headers" -w '%{http_code}')
    if [[ "$jar" != "-" ]]; then args+=(-b "$jar" -c "$jar"); fi
    local kv
    for kv in "$@"; do args+=(--data-urlencode "$kv"); done
    STATUS="$(curl "${args[@]}" "$BASE$path" 2>"$TMP/curl.err")" || STATUS="000"
    BODY="$(cat "$TMP/body" 2>/dev/null)"
}

login() { req "$1" POST /auth/login.php "$(printf '{"username":"%s","password":"%s"}' "$2" "$3")"; }

# camera_json <название> <district_id> <category_ids JSON> <status> <is_public>
camera_json() {
    printf '{"title":"%s","address":"ул. Тестовая, %s","latitude":48.45,"longitude":135.1,"district_id":%s,"status":"%s","camera_type":"bullet","resolution":"1920x1080","installed_at":"2024-05-01","is_public":%s,"stream_url":"https://example.com/stream/%s","description":"Создано автотестом","category_ids":%s}' \
        "$1" "$RUN" "$2" "$4" "$5" "$RUN" "$3"
}

# --- Проверки -------------------------------------------------------------------------

ok()  { PASS=$((PASS + 1)); printf '  \033[32mok\033[0m    %s\n' "$1"; }
bad() {
    FAIL=$((FAIL + 1))
    printf '  \033[31mFAIL\033[0m  %s\n' "$1"
    if [[ -n "${2-}" ]]; then printf '        %s\n' "$2"; fi
}
section() { printf '\n\033[1m%s\033[0m\n' "$1"; }

expect_status() {
    if [[ "$STATUS" == "$1" ]]; then ok "$2 → $1"
    else bad "$2: ожидался $1, получен $STATUS" "$(printf '%.400s' "$BODY")"; fi
}
expect_json() {
    local actual
    actual="$(json_get "$1")"
    if [[ "$actual" == "$2" ]]; then ok "$3"
    else bad "$3" "$1 = '$actual', ожидалось '$2'"; fi
}
expect_json_not() {
    local actual
    actual="$(json_get "$1")"
    if [[ "$actual" != "$2" ]]; then ok "$3"
    else bad "$3" "$1 = '$actual' (не должно быть)"; fi
}
# expect_all <путь со *> <значение> — все элементы списка равны значению
expect_all() {
    local actual
    actual="$(json_get "$1" | tr ',' '\n' | sort -u | paste -sd, -)"
    if [[ "$actual" == "$2" ]]; then ok "$3"
    else bad "$3" "$1 = '$actual', ожидалось только '$2'"; fi
}
expect_has() {
    local list
    list=",$(json_get "$1"),"
    if [[ "$list" == *",$2,"* ]]; then ok "$3"
    else bad "$3" "$1 не содержит '$2'"; fi
}
expect_has_not() {
    local list
    list=",$(json_get "$1"),"
    if [[ "$list" != *",$2,"* ]]; then ok "$3"
    else bad "$3" "$1 содержит '$2'"; fi
}
expect_header() {
    if tr -d '\r' < "$TMP/headers" | grep -qiE "^$1: *$2\$"; then ok "заголовок $1 соответствует «$2»"
    else bad "заголовок $1 не соответствует «$2»" "$(tr -d '\r' < "$TMP/headers" | grep -i "^$1:" || echo 'заголовка нет')"; fi
}
expect_ge() {
    local actual
    actual="$(json_get "$1")"
    if [[ "$actual" =~ ^[0-9]+$ ]] && (( actual >= $2 )); then ok "$3"
    else bad "$3" "$1 = '$actual', ожидалось не меньше $2"; fi
}

# --- Очистка --------------------------------------------------------------------------

cleanup() {
    local jar="$TMP/cleanup.jar" id
    touch "$jar"
    if (( ${#CREATED_CAMERAS[@]} + ${#CREATED_CATEGORIES[@]} + ${#CREATED_DISTRICTS[@]} + ${#CREATED_USERS[@]} > 0 )); then
        login "$jar" "$ADMIN_USER" "$ADMIN_PASS"
        for id in "${CREATED_CAMERAS[@]}";    do req "$jar" DELETE "/camera/item.php?id=$id";   done
        for id in "${CREATED_CATEGORIES[@]}"; do req "$jar" DELETE "/category/item.php?id=$id"; done
        for id in "${CREATED_DISTRICTS[@]}";  do req "$jar" DELETE "/district/item.php?id=$id"; done
        for id in "${CREATED_USERS[@]}";      do req "$jar" DELETE "/user/item.php?id=$id";     done
        req "$jar" POST /auth/logout.php
    fi
    rm -rf "$TMP"
}
trap cleanup EXIT

echo "API: $BASE (метка прогона $RUN)"

# =====================================================================================
section "1. Корень API, служебные файлы, 405"

req "$GUEST" GET /
expect_status 200 "GET /api/"
expect_json db ok "подключение к БД: ok"

req "$GUEST" DELETE /
expect_status 405 "DELETE /api/"
expect_header Allow "GET"

req "$GUEST" GET /core/Auth.php
expect_status 403 "прямой доступ к core/Auth.php запрещён"
req "$GUEST" GET /config/database.php
expect_status 403 "прямой доступ к config/database.php запрещён"
req "$GUEST" GET /objects/User.php
expect_status 403 "прямой доступ к objects/User.php запрещён"

for path in /camera/ /category/ /district/ /user/; do
    req "$GUEST" PATCH "$path"
    expect_status 405 "PATCH $path"
    expect_header Allow "GET, POST"
done
for path in /camera/item.php /category/item.php /district/item.php /user/item.php; do
    req "$GUEST" POST "$path?id=1" '{}'
    expect_status 405 "POST $path"
    expect_header Allow "GET, PUT, DELETE"
done
req "$GUEST" GET /auth/login.php
expect_status 405 "GET /auth/login.php"
expect_header Allow "POST"
req "$GUEST" GET /auth/logout.php
expect_status 405 "GET /auth/logout.php"
req "$GUEST" POST /auth/check.php
expect_status 405 "POST /auth/check.php"

# =====================================================================================
section "2. Аутентификация"

req "$GUEST" GET /auth/check.php
expect_status 200 "проверка сессии гостя"
expect_json authenticated false "гость не аутентифицирован"

req "$GUEST" POST /auth/login.php '{"username":"admin"}'
expect_status 400 "вход без пароля"
expect_json error.details.password "Поле обязательно" "ошибка по полю password"
req "$GUEST" POST /auth/login.php '{"username":'
expect_status 400 "вход с битым JSON"
req "$GUEST" POST /auth/login.php '[1,2]'
expect_status 400 "вход с JSON-массивом вместо объекта"
req "$GUEST" POST /auth/login.php 'username=admin&password=admin123' 'application/x-www-form-urlencoded'
expect_status 415 "вход с Content-Type формы"

login "$GUEST" "$ADMIN_USER" "wrong-password-$RUN"
expect_status 401 "неверный пароль"
WRONG_PASS_MSG="$(json_get error.message)"
login "$GUEST" "nobody_$RUN" "whatever123"
expect_status 401 "неизвестный логин"
expect_json error.message "$WRONG_PASS_MSG" "одинаковое сообщение для неверного пароля и неизвестного логина"

req "$GUEST" POST /auth/logout.php
expect_status 401 "выход без входа"

login "$ADMIN_JAR" "$ADMIN_USER" "$ADMIN_PASS"
expect_status 200 "вход администратора"
expect_json user.role admin "роль admin"
expect_json user.password_hash "<missing>" "в ответе входа нет password_hash"
ADMIN_ID="$(json_get user.id)"
if grep -qi 'HttpOnly' "$TMP/headers" && grep -qi 'SameSite=Lax' "$TMP/headers"; then
    ok "cookie сессии с флагами HttpOnly и SameSite=Lax"
else
    bad "у cookie сессии нет флагов HttpOnly/SameSite"
fi

req "$ADMIN_JAR" GET /auth/check.php
expect_json authenticated true "администратор аутентифицирован"
expect_json user.username "$ADMIN_USER" "check.php возвращает логин"

login "$USER_JAR" "$USER_USER" "$USER_PASS"
expect_status 200 "вход пользователя"
expect_json user.role user "роль user"

# =====================================================================================
section "3. Камеры: список, поиск, фильтры, пагинация"

rget "$GUEST" /camera/
expect_status 200 "GET /camera/"
expect_json records.# 10 "по умолчанию 10 записей на странице"
expect_json paging.page 1 "paging.page = 1"
expect_json paging.per_page 10 "paging.per_page = 10"
expect_json_not paging.next null "есть ссылка на следующую страницу"
expect_json paging.prev null "нет ссылки на предыдущую страницу"

rget "$GUEST" /camera/ per_page=50
GUEST_TOTAL="$(json_get paging.total_records)"
expect_all "records.*is_public" true "гость видит только публичные камеры"
expect_has_not "records.*id" 15 "служебная камера 15 скрыта от гостя"
expect_has_not "records.*id" 21 "служебная камера 21 скрыта от гостя"

rget "$USER_JAR" /camera/ per_page=50
expect_json paging.total_records "$GUEST_TOTAL" "пользователь видит столько же камер, сколько гость"
expect_has_not "records.*id" 15 "служебная камера скрыта от пользователя"

rget "$ADMIN_JAR" /camera/ per_page=50
ADMIN_TOTAL="$(json_get paging.total_records)"
expect_has "records.*id" 15 "администратор видит служебную камеру 15"
if (( ADMIN_TOTAL > GUEST_TOTAL )); then ok "администратор видит больше камер ($ADMIN_TOTAL > $GUEST_TOTAL)"
else bad "администратор должен видеть больше камер" "admin=$ADMIN_TOTAL guest=$GUEST_TOTAL"; fi

rget "$GUEST" /camera/ page=2 per_page=5
expect_status 200 "page=2&per_page=5"
expect_json "records.*id" "6,7,8,9,10" "вторая страница по 5: камеры 6–10"
expect_json paging.page 2 "paging.page = 2"
expect_json paging.prev "/api/camera/?page=1&per_page=5" "ссылка prev сохраняет per_page"

rget "$GUEST" /camera/ page=9999
expect_status 200 "страница за пределами списка"
expect_json records.# 0 "пустой список records"

rget "$GUEST" /camera/ page=0
expect_status 400 "page=0"
rget "$GUEST" /camera/ page=abc
expect_status 400 "page=abc"
rget "$GUEST" /camera/ page=-1
expect_status 400 "page=-1"
rget "$GUEST" /camera/ per_page=1000
expect_status 400 "per_page=1000"

rget "$GUEST" /camera/ "search=бульвар"
expect_status 200 "поиск «бульвар»"
expect_json "records.*id" "7,8" "найдены камеры 7 и 8"
rget "$GUEST" /camera/ "s=Тихоокеанская"
expect_json "records.*id" "20" "параметр s как синоним search (скрытая 21 не видна)"
rget "$GUEST" /camera/ "search=%"
expect_json paging.total_records 0 "символ % ищется буквально, а не как шаблон"
rget "$GUEST" /camera/ "search=_"
expect_json paging.total_records 0 "символ _ ищется буквально, а не как шаблон"
rget "$GUEST" /camera/ "search=несуществующая-улица-$RUN"
expect_status 200 "поиск без результатов"
expect_json records.# 0 "пустой список"

rget "$GUEST" /camera/ district_id=2
expect_all "records.*district.id" 2 "фильтр по району 2"
expect_json "records.*id" "8,9,10,16" "камеры района 2"
rget "$GUEST" /camera/ category_id=1
expect_json "records.*id" "2,3,11,14,18,19,20" "фильтр по категории «Перекрёсток» (M:N)"
rget "$GUEST" /camera/ district_id=1 category_id=1
expect_json "records.*id" "2,3,11,14" "фильтры район + категория вместе"
rget "$GUEST" /camera/ status=offline
expect_all "records.*status" offline "фильтр по статусу offline"
rget "$GUEST" /camera/ status=broken
expect_status 400 "недопустимый статус"
rget "$GUEST" /camera/ district_id=0
expect_status 400 "district_id=0"
rget "$GUEST" /camera/ category_id=abc
expect_status 400 "category_id=abc"
rget "$GUEST" /camera/ district_id=999999
expect_json records.# 0 "несуществующий район даёт пустой список"

rget "$GUEST" /camera/ sort=title order=desc per_page=3
expect_status 200 "сортировка по названию по убыванию"
rget "$GUEST" /camera/ sort=password
expect_status 400 "сортировка по недопустимому полю"

# =====================================================================================
section "4. Камеры: одна запись, видимость"

req "$GUEST" GET "/camera/item.php?id=1"
expect_status 200 "GET камеры 1"
expect_json district.name "Центральный" "вложенный район"
expect_json "categories.*slug" "embankment,park" "категории камеры списком"
expect_json latitude 48.4783 "координаты числом"

req "$GUEST" GET "/camera/item.php?id=15"
expect_status 404 "служебная камера для гостя"
req "$USER_JAR" GET "/camera/item.php?id=15"
expect_status 404 "служебная камера для пользователя"
req "$ADMIN_JAR" GET "/camera/item.php?id=15"
expect_status 200 "служебная камера для администратора"
expect_json is_public false "is_public = false"

req "$GUEST" GET "/camera/item.php?id=999999"
expect_status 404 "несуществующая камера"
req "$GUEST" GET "/camera/item.php"
expect_status 400 "без параметра id"
req "$GUEST" GET "/camera/item.php?id=abc"
expect_status 400 "id=abc"

# =====================================================================================
section "5. Права доступа (401/403)"

CAM_BODY="$(camera_json "Камера автотеста $RUN" 3 '[1,5]' active true)"
req "$GUEST" POST /camera/ "$CAM_BODY"
expect_status 401 "создание камеры гостем"
req "$USER_JAR" POST /camera/ "$CAM_BODY"
expect_status 403 "создание камеры пользователем"
req "$USER_JAR" PUT "/camera/item.php?id=1" "$CAM_BODY"
expect_status 403 "изменение камеры пользователем"
req "$USER_JAR" DELETE "/camera/item.php?id=1"
expect_status 403 "удаление камеры пользователем"
req "$GUEST" DELETE "/camera/item.php?id=1"
expect_status 401 "удаление камеры гостем"
req "$USER_JAR" POST /category/ '{"name":"x","slug":"x"}'
expect_status 403 "создание категории пользователем"
req "$USER_JAR" DELETE "/category/item.php?id=1"
expect_status 403 "удаление категории пользователем"
req "$USER_JAR" POST /district/ '{"name":"x"}'
expect_status 403 "создание района пользователем"
req "$GUEST" PUT "/district/item.php?id=1" '{"name":"x"}'
expect_status 401 "изменение района гостем"
req "$GUEST" GET /user/
expect_status 401 "список пользователей гостем"
req "$USER_JAR" GET /user/
expect_status 403 "список пользователей пользователем"
req "$USER_JAR" GET "/user/item.php?id=1"
expect_status 403 "просмотр пользователя пользователем"

# =====================================================================================
section "6. Камеры: CRUD администратора и связь с категориями"

req "$ADMIN_JAR" GET "/category/item.php?id=2"
CAT2_BEFORE="$(json_get cameras.paging.total_records)"

req "$ADMIN_JAR" POST /camera/ '{"address":"x","latitude":200,"district_id":1,"status":"broken","installed_at":"2024-02-30","stream_url":"javascript:alert(1)"}'
expect_status 400 "создание камеры с ошибками"
expect_json error.details.title "Поле обязательно" "ошибка: нет title"
expect_json_not error.details.latitude "<missing>" "ошибка: широта вне диапазона"
expect_json_not error.details.status "<missing>" "ошибка: недопустимый статус"
expect_json_not error.details.installed_at "<missing>" "ошибка: несуществующая дата"
expect_json_not error.details.stream_url "<missing>" "ошибка: ссылка не http(s)"

req "$ADMIN_JAR" POST /camera/ "$(camera_json "x $RUN" 999999 '[1]' active true)"
expect_status 400 "несуществующий район"
expect_json error.details.district_id "Район не найден" "ошибка по полю district_id"
req "$ADMIN_JAR" POST /camera/ "$(camera_json "x $RUN" 1 '[1,999999]' active true)"
expect_status 400 "несуществующая категория"
expect_json_not error.details.category_ids "<missing>" "ошибка по полю category_ids"
req "$ADMIN_JAR" POST /camera/ "$(camera_json "x $RUN" 1 '"1,2"' active true)"
expect_status 400 "category_ids не массив"
req "$ADMIN_JAR" POST /camera/ '{"title":"x","address":"y","district_id":1,"latitude":48.5}'
expect_status 400 "широта без долготы"
req "$ADMIN_JAR" POST /camera/ "$CAM_BODY" 'text/plain'
expect_status 415 "создание камеры без Content-Type: application/json"
req "$ADMIN_JAR" POST /camera/ '{"title": "битый'
expect_status 400 "создание камеры с битым JSON"
req "$ADMIN_JAR" POST /camera/ '[1,2,3]'
expect_status 400 "создание камеры с JSON-массивом"

req "$ADMIN_JAR" POST /camera/ "$(camera_json "Камера 100%_ автотест $RUN" 3 '[1,5,5]' maintenance true)"
expect_status 201 "создание камеры"
CAM="$(json_get record.id)"
[[ "$CAM" =~ ^[0-9]+$ ]] && CREATED_CAMERAS+=("$CAM")
expect_header Location "/api/camera/item\.php\?id=$CAM"
expect_json record.district.id 3 "район камеры"
expect_json "record.categories.*id" "5,1" "две категории по алфавиту (повтор id убран)"
expect_json record.status maintenance "статус"
expect_json record.created_by "$ADMIN_ID" "created_by = id администратора"

req "$ADMIN_JAR" POST /camera/ '{"title":"Минимальная камера '"$RUN"'","address":"ул. Тестовая","district_id":3}'
expect_status 201 "создание камеры только с обязательными полями"
CAM_MIN="$(json_get record.id)"
[[ "$CAM_MIN" =~ ^[0-9]+$ ]] && CREATED_CAMERAS+=("$CAM_MIN")
expect_json record.status active "статус по умолчанию active"
expect_json record.camera_type dome "тип по умолчанию dome"
expect_json record.is_public true "по умолчанию публичная"
expect_json record.categories.# 0 "без категорий"

rget "$GUEST" /camera/ "search=100%_"
expect_json paging.total_records 1 "поиск «100%_» находит ровно одну камеру"
expect_json records.0.id "$CAM" "это созданная камера"

req "$GUEST" GET "/camera/item.php?id=$CAM"
expect_status 200 "гость видит новую публичную камеру"

req "$ADMIN_JAR" PUT "/camera/item.php?id=$CAM" '{"title":"Только название"}'
expect_status 400 "PUT без обязательных полей (полное обновление)"

req "$ADMIN_JAR" PUT "/camera/item.php?id=$CAM" "$(camera_json "Камера изменена $RUN" 3 '[2]' offline false)"
expect_status 200 "изменение камеры"
expect_json record.title "Камера изменена $RUN" "новое название"
expect_json "record.categories.*id" "2" "категории пересобраны: только 2"
expect_json record.is_public false "камера стала служебной"
expect_json record.status offline "новый статус"

req "$GUEST" GET "/camera/item.php?id=$CAM"
expect_status 404 "гость не видит камеру после скрытия"
rget "$GUEST" /camera/ category_id=2 per_page=50
expect_has_not "records.*id" "$CAM" "скрытой камеры нет в списке категории для гостя"
rget "$ADMIN_JAR" /camera/ category_id=2 per_page=50
expect_has "records.*id" "$CAM" "администратор видит камеру в категории 2"

req "$ADMIN_JAR" PUT "/camera/item.php?id=999999" "$(camera_json "x" 3 '[2]' offline false)"
expect_status 404 "изменение несуществующей камеры"
req "$ADMIN_JAR" PUT "/camera/item.php?id=$CAM" "$(camera_json "x $RUN" 999999 '[2]' offline false)"
expect_status 400 "изменение с несуществующим районом"

req "$ADMIN_JAR" DELETE "/camera/item.php?id=$CAM"
expect_status 200 "удаление камеры"
req "$ADMIN_JAR" DELETE "/camera/item.php?id=$CAM"
expect_status 404 "повторное удаление"
req "$ADMIN_JAR" GET "/camera/item.php?id=$CAM"
expect_status 404 "удалённая камера не найдена"
req "$ADMIN_JAR" GET "/category/item.php?id=2"
expect_json cameras.paging.total_records "$CAT2_BEFORE" "связи с категорией удалены каскадом"

req "$ADMIN_JAR" DELETE "/camera/item.php?id=$CAM_MIN"
expect_status 200 "удаление второй тестовой камеры"

# =====================================================================================
section "7. Категории"

req "$GUEST" GET /category/
expect_status 200 "GET /category/"
expect_ge records.# 8 "не меньше 8 категорий"
expect_json_not records.0.cameras_count "<missing>" "у категорий есть число камер"

req "$GUEST" GET "/category/item.php?id=1"
expect_status 200 "GET категории 1"
expect_json name "Перекрёсток" "название категории"
expect_json cameras.paging.total_records 7 "камеры категории с пагинацией"
req "$GUEST" GET "/category/item.php?slug=parking"
expect_status 200 "категория по slug"
expect_json id 2 "slug parking → id 2"
req "$GUEST" GET "/category/item.php?id=999999"
expect_status 404 "несуществующая категория"

req "$ADMIN_JAR" POST /category/ '{"name":"Парковка","slug":"parking-'"$RUN"'"}'
expect_status 409 "повтор названия категории"
expect_json_not error.details.name "<missing>" "конфликт по полю name"
req "$ADMIN_JAR" POST /category/ '{"name":"Новая '"$RUN"'","slug":"parking"}'
expect_status 409 "повтор slug категории"
expect_json_not error.details.slug "<missing>" "конфликт по полю slug"
req "$ADMIN_JAR" POST /category/ '{"name":"Плохой slug","slug":"Bad Slug"}'
expect_status 400 "недопустимый slug"
req "$ADMIN_JAR" POST /category/ '{"slug":"no-name"}'
expect_status 400 "категория без названия"

req "$ADMIN_JAR" POST /category/ '{"name":"Тест '"$RUN"'","slug":"test-'"$RUN"'","description":"Категория автотеста"}'
expect_status 201 "создание категории"
CAT="$(json_get record.id)"
[[ "$CAT" =~ ^[0-9]+$ ]] && CREATED_CATEGORIES+=("$CAT")
expect_header Location "/api/category/item\.php\?id=$CAT"
expect_json record.cameras_count 0 "у новой категории нет камер"

req "$ADMIN_JAR" PUT "/category/item.php?id=$CAT" '{"name":"Двор","slug":"test-'"$RUN"'"}'
expect_status 409 "переименование в существующее название"
req "$ADMIN_JAR" PUT "/category/item.php?id=$CAT" '{"name":"Тест изменён '"$RUN"'","slug":"test-'"$RUN"'"}'
expect_status 200 "изменение категории (свой slug не конфликт)"
expect_json record.description null "PUT без description очищает его"
req "$ADMIN_JAR" PUT "/category/item.php?id=999999" '{"name":"x '"$RUN"'","slug":"x-'"$RUN"'"}'
expect_status 404 "изменение несуществующей категории"

req "$ADMIN_JAR" POST /camera/ "$(camera_json "Камера категории $RUN" 2 "[$CAT,1]" active true)"
expect_status 201 "камера с новой категорией"
CAM2="$(json_get record.id)"
[[ "$CAM2" =~ ^[0-9]+$ ]] && CREATED_CAMERAS+=("$CAM2")
req "$GUEST" GET "/category/item.php?id=$CAT"
expect_json "cameras.records.*id" "$CAM2" "камера в списке камер категории"

req "$ADMIN_JAR" DELETE "/category/item.php?id=$CAT"
expect_status 200 "удаление категории со связанной камерой"
req "$ADMIN_JAR" GET "/camera/item.php?id=$CAM2"
expect_status 200 "камера осталась"
expect_json "categories.*id" "1" "связь с удалённой категорией удалена каскадом"
req "$ADMIN_JAR" DELETE "/category/item.php?id=$CAT"
expect_status 404 "повторное удаление категории"
req "$ADMIN_JAR" DELETE "/camera/item.php?id=$CAM2"
expect_status 200 "удаление камеры"

# =====================================================================================
section "8. Районы"

req "$GUEST" GET /district/
expect_status 200 "GET /district/"
expect_ge records.# 5 "не меньше 5 районов"

req "$GUEST" GET "/district/item.php?id=1"
expect_status 200 "GET района 1"
expect_json name "Центральный" "название района"
GUEST_D1="$(json_get cameras.paging.total_records)"
expect_has_not "cameras.records.*id" 15 "служебная камера не видна гостю в районе"
req "$ADMIN_JAR" GET "/district/item.php?id=1"
ADMIN_D1="$(json_get cameras.paging.total_records)"
if (( ADMIN_D1 > GUEST_D1 )); then ok "администратор видит в районе больше камер ($ADMIN_D1 > $GUEST_D1)"
else bad "администратор должен видеть служебные камеры района" "admin=$ADMIN_D1 guest=$GUEST_D1"; fi
req "$GUEST" GET "/district/item.php?id=1&page=2&per_page=5"
expect_json cameras.paging.page 2 "пагинация камер района"
req "$GUEST" GET "/district/item.php?id=999999"
expect_status 404 "несуществующий район"

req "$ADMIN_JAR" POST /district/ '{"name":"Центральный"}'
expect_status 409 "повтор названия района"
req "$ADMIN_JAR" POST /district/ '{"description":"нет названия"}'
expect_status 400 "район без названия"
req "$ADMIN_JAR" POST /district/ '{"name":"'"$(printf 'x%.0s' {1..101})"'"}'
expect_status 400 "слишком длинное название района"

req "$ADMIN_JAR" POST /district/ '{"name":"Тестовый район '"$RUN"'","description":"Создан автотестом"}'
expect_status 201 "создание района"
DIST="$(json_get record.id)"
[[ "$DIST" =~ ^[0-9]+$ ]] && CREATED_DISTRICTS+=("$DIST")
expect_header Location "/api/district/item\.php\?id=$DIST"

req "$ADMIN_JAR" PUT "/district/item.php?id=$DIST" '{"name":"Кировский"}'
expect_status 409 "переименование района в существующее"
req "$ADMIN_JAR" PUT "/district/item.php?id=$DIST" '{"name":"Тестовый район изменён '"$RUN"'","description":null}'
expect_status 200 "изменение района"
expect_json record.name "Тестовый район изменён $RUN" "новое название района"

req "$ADMIN_JAR" POST /camera/ "$(camera_json "Камера района $RUN" "$DIST" '[]' active true)"
expect_status 201 "камера в новом районе"
CAM3="$(json_get record.id)"
[[ "$CAM3" =~ ^[0-9]+$ ]] && CREATED_CAMERAS+=("$CAM3")

req "$ADMIN_JAR" DELETE "/district/item.php?id=$DIST"
expect_status 409 "удаление района с камерами"
req "$ADMIN_JAR" DELETE "/district/item.php?id=1"
expect_status 409 "удаление района 1 (есть камеры)"
req "$ADMIN_JAR" DELETE "/camera/item.php?id=$CAM3"
expect_status 200 "удаление камеры района"
req "$ADMIN_JAR" DELETE "/district/item.php?id=$DIST"
expect_status 200 "удаление пустого района"
req "$ADMIN_JAR" DELETE "/district/item.php?id=$DIST"
expect_status 404 "повторное удаление района"

# =====================================================================================
section "9. Пользователи и роли"

NEW_USER="tester_$RUN"
NEW_PASS="Secret-$RUN"

req "$GUEST" POST /user/ '{"username":"'"$NEW_USER"'"}'
expect_status 400 "регистрация без пароля"
req "$GUEST" POST /user/ '{"username":"'"$NEW_USER"'","password":"12345"}'
expect_status 400 "слишком короткий пароль"
req "$GUEST" POST /user/ '{"username":"bad name!","password":"123456"}'
expect_status 400 "недопустимые символы в логине"
req "$GUEST" POST /user/ '{"username":"admin","password":"123456"}'
expect_status 409 "логин admin занят"
req "$GUEST" POST /user/ '{"username":"ADMIN","password":"123456"}'
expect_status 409 "логин занят без учёта регистра"

req "$GUEST" POST /user/ '{"username":"'"$NEW_USER"'","password":"'"$NEW_PASS"'","role":"admin"}'
expect_status 201 "регистрация"
NEW_ID="$(json_get record.id)"
[[ "$NEW_ID" =~ ^[0-9]+$ ]] && CREATED_USERS+=("$NEW_ID")
expect_json record.role user "роль из тела игнорируется: user"
expect_json record.password_hash "<missing>" "в ответе нет password_hash"
expect_header Location "/api/user/item\.php\?id=$NEW_ID"

login "$NEW_JAR" "$NEW_USER" "$NEW_PASS"
expect_status 200 "вход нового пользователя"
req "$NEW_JAR" GET /user/
expect_status 403 "новый пользователь не видит список пользователей"

req "$ADMIN_JAR" GET /user/
expect_status 200 "список пользователей (администратор)"
expect_all "records.*password_hash" "<missing>" "в списке нет password_hash"
expect_json_not paging.total_records "<missing>" "у списка пользователей есть paging"
req "$ADMIN_JAR" GET "/user/item.php?id=$NEW_ID"
expect_status 200 "просмотр пользователя"
expect_json username "$NEW_USER" "логин"
expect_json password_hash "<missing>" "нет password_hash"
req "$ADMIN_JAR" GET "/user/item.php?id=999999"
expect_status 404 "несуществующий пользователь"

req "$ADMIN_JAR" PUT "/user/item.php?id=$NEW_ID" '{"role":"superuser"}'
expect_status 400 "недопустимая роль"
req "$ADMIN_JAR" PUT "/user/item.php?id=$NEW_ID" '{"role":"admin"}'
expect_status 200 "назначение роли admin"
expect_json record.role admin "роль admin"
req "$NEW_JAR" GET /user/
expect_status 200 "новая роль действует сразу, без повторного входа"
req "$ADMIN_JAR" PUT "/user/item.php?id=$NEW_ID" '{"role":"user"}'
expect_status 200 "снятие роли admin"
req "$NEW_JAR" GET /user/
expect_status 403 "после снятия роли доступа нет сразу"
req "$ADMIN_JAR" PUT "/user/item.php?id=999999" '{"role":"user"}'
expect_status 404 "смена роли несуществующему пользователю"

req "$ADMIN_JAR" PUT "/user/item.php?id=$ADMIN_ID" '{"role":"user"}'
expect_status 409 "администратор не может снять роль с себя"
req "$ADMIN_JAR" DELETE "/user/item.php?id=$ADMIN_ID"
expect_status 409 "администратор не может удалить себя"

req "$ADMIN_JAR" DELETE "/user/item.php?id=$NEW_ID"
expect_status 200 "удаление пользователя"
req "$NEW_JAR" GET /auth/check.php
expect_json authenticated false "сессия удалённого пользователя больше не действует"
req "$ADMIN_JAR" DELETE "/user/item.php?id=$NEW_ID"
expect_status 404 "повторное удаление пользователя"

# =====================================================================================
section "10. Выход"

req "$USER_JAR" POST /auth/logout.php
expect_status 200 "выход пользователя"
req "$USER_JAR" GET /auth/check.php
expect_json authenticated false "после выхода сессии нет"

req "$ADMIN_JAR" POST /auth/logout.php
expect_status 200 "выход администратора"
req "$ADMIN_JAR" POST /camera/ "$CAM_BODY"
expect_status 401 "после выхода создать камеру нельзя"

# =====================================================================================
section "11. Ограничение попыток входа"

RL_USER="ratelimit_$RUN"
for i in 1 2 3 4 5; do
    login "$GUEST" "$RL_USER" "wrong-$i"
    expect_status 401 "неудачная попытка входа $i"
done
login "$GUEST" "$RL_USER" "wrong-6"
expect_status 429 "6-я попытка за 5 минут блокируется"
expect_header Retry-After "[0-9]+"

# =====================================================================================
printf '\n\033[1mИтого: %d пройдено, %d провалено (всего %d)\033[0m\n' "$PASS" "$FAIL" "$((PASS + FAIL))"
if (( FAIL > 0 )); then exit 1; fi
exit 0
