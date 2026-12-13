<?php
declare(strict_types=1);

/**
 * Аутентификация на сессиях PHP.
 *
 * Данные сессии хранятся на сервере, а браузер получает только cookie с идентификатором.
 * В сессии лежат id, логин и роль пользователя, хеш пароля туда не попадает.
 * При каждом запросе данные сессии сверяются с БД: если администратор изменил роль
 * пользователя или удалил его, это действует сразу, а не после повторного входа.
 *
 * Примечание из ТЗ: сессии нарушают принцип stateless у REST. В идеале сервер выдаёт
 * JWT-токен, но для РГР используем сессии (переход на JWT остаётся задачей на будущее).
 */
final class Auth
{
    private const SESSION_NAME = 'CAMSESSID';

    /** Сессия истекает после 30 минут без запросов */
    private const IDLE_TIMEOUT = 1800;

    /** Текущий пользователь, уже сверенный с БД в этом запросе */
    private static ?array $current = null;

    /** Был ли текущий пользователь уже определён в этом запросе */
    private static bool $resolved = false;

    /** Запускает сессию с безопасными настройками (повторный вызов ничего не делает). */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // Принимать идентификатор сессии только из cookie, а не из адреса
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        // strict mode: сервер не принимает идентификатор сессии, который сам не выдавал
        // (защита от фиксации сессии)
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) self::IDLE_TIMEOUT);

        session_name(self::SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0,          // cookie живёт, пока открыт браузер
            'path'     => '/',
            // Secure означает "cookie только по HTTPS". На http://localhost она бы не
            // сохранилась, поэтому флаг включается автоматически только при HTTPS.
            // На боевом сервере сайт должен работать по HTTPS.
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,       // JavaScript не может прочитать cookie (защита от XSS)
            'samesite' => 'Lax',      // cookie не отправляется с чужих сайтов при POST/PUT/DELETE (защита от CSRF)
        ]);

        session_start();

        // Простой лимит жизни сессии: если долго не было запросов, начинаем заново
        $now = time();
        if (isset($_SESSION['last_activity']) && $now - (int) $_SESSION['last_activity'] > self::IDLE_TIMEOUT) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['last_activity'] = $now;
    }

    /**
     * Запоминает вошедшего пользователя. Вызывается после успешной проверки пароля.
     *
     * @param array $user строка из таблицы пользователей: нужны ключи id, username, role
     */
    public static function login(array $user): void
    {
        foreach (['id', 'username', 'role'] as $key) {
            if (!isset($user[$key])) {
                throw new InvalidArgumentException("В данных пользователя нет поля {$key}");
            }
        }

        self::start();

        // Новый идентификатор сессии после входа, старый удаляется (защита от фиксации сессии)
        session_regenerate_id(true);

        // Сохраняем только нужное, без password_hash
        $_SESSION['user'] = self::sessionData($user);

        self::$current  = $_SESSION['user'];
        self::$resolved = true;
    }

    /** Выход: очищает данные сессии, удаляет сессию на сервере и cookie в браузере. */
    public static function logout(): void
    {
        self::start();

        $_SESSION = [];

        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);

        session_destroy();

        self::$current  = null;
        self::$resolved = true;
    }

    /**
     * Текущий пользователь ['id' => ..., 'username' => ..., 'role' => ...] или null, если не вошёл.
     * Данные сессии сверяются с БД один раз за запрос.
     */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$current;
        }
        self::$resolved = true;

        // Нет cookie сессии и сессия не запущена: пользователь точно не входил,
        // и пустую сессию создавать не нужно
        if (session_status() !== PHP_SESSION_ACTIVE && !isset($_COOKIE[self::SESSION_NAME])) {
            return self::$current = null;
        }

        self::start();

        $sessionUser = $_SESSION['user'] ?? null;
        if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
            return self::$current = null;
        }

        // Пользователя могли удалить или изменить ему роль: берём актуальные данные из БД
        $fresh = (new User(db()))->readOne((int) $sessionUser['id']);
        if ($fresh === null) {
            unset($_SESSION['user']);
            return self::$current = null;
        }

        $_SESSION['user'] = self::sessionData($fresh);

        return self::$current = $_SESSION['user'];
    }

    public static function isLoggedIn(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        $user = self::user();

        return $user !== null && $user['role'] === 'admin';
    }

    /** Требует вход. Не вошёл: ответ 401. Вошёл: возвращает данные пользователя. */
    public static function requireLogin(): array
    {
        $user = self::user();

        if ($user === null) {
            Response::error('Требуется вход в систему', 401);
        }

        return $user;
    }

    /** Требует роль администратора. Не вошёл: 401. Вошёл, но не админ: 403. */
    public static function requireAdmin(): array
    {
        $user = self::requireLogin();

        if ($user['role'] !== 'admin') {
            Response::error('Недостаточно прав', 403);
        }

        return $user;
    }

    /** Только безопасные поля пользователя для хранения в сессии. */
    private static function sessionData(array $user): array
    {
        return [
            'id'       => (int) $user['id'],
            'username' => (string) $user['username'],
            'role'     => (string) $user['role'],
        ];
    }
}
