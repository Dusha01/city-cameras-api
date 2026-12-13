<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Вход: POST /api/auth/login.php с JSON {"username": "...", "password": "..."}
switch (Request::method()) {
    case 'POST':
        $clean = Validator::validateOrFail(Request::json(), [
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'no_trim', 'max:255'],
        ]);

        // Защита от подбора пароля: не больше 5 неудачных попыток за 5 минут (IP + логин)
        $throttle = new LoginThrottle(Request::clientIp(), $clean['username']);
        if ($throttle->tooManyAttempts()) {
            header('Retry-After: ' . $throttle->retryAfter());
            Response::error('Слишком много неудачных попыток входа, попробуйте позже', 429);
        }

        $user = (new User(db()))->authenticate($clean['username'], $clean['password']);

        // Одинаковый ответ и для неизвестного логина, и для неверного пароля:
        // так нельзя выяснить, какие логины существуют
        if ($user === null) {
            $throttle->hit();
            Response::error('Неверное имя пользователя или пароль', 401);
        }

        $throttle->clear();
        Auth::login($user);

        Response::json(['message' => 'Вход выполнен', 'user' => Auth::user()]);

    default:
        Response::methodNotAllowed(['POST']);
}
