<?php
declare(strict_types=1);

/**
 * Формирование JSON-ответов.
 *
 * Все методы завершают работу скрипта (return-тип never): после вызова
 * Response::json() или Response::error() дальше код не выполняется.
 *
 * Форма ответов:
 *   успех:  то, что передал эндпоинт, например {"records": [...]} или {"message": "..."}
 *   ошибка: {"error": {"code": 404, "message": "Камера не найдена", "details": {...}}}
 *           ("details" есть только если переданы подробности, например ошибки полей)
 */
final class Response
{
    /** UNESCAPED_UNICODE: русский текст без \uXXXX; THROW: ошибка кодирования станет исключением */
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** Отправляет произвольные данные в формате JSON. */
    public static function json(mixed $data, int $code = 200): never
    {
        // Сначала кодируем: если не получится, исключение сработает до отправки заголовков
        $body = json_encode($data, self::JSON_FLAGS);

        http_response_code($code);
        header('Content-Type: application/json; charset=UTF-8');
        echo $body;
        exit;
    }

    /** Отправляет ошибку в единой форме. $details: подробности, например ошибки по полям. */
    public static function error(string $message, int $code, array $details = []): never
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        self::json(['error' => $error], $code);
    }

    /** 201 Created: запись создана. $location: адрес новой записи (необязательно). */
    public static function created(array $data, ?string $location = null): never
    {
        if ($location !== null) {
            header('Location: ' . $location);
        }

        self::json($data, 201);
    }

    /** 204 No Content: успех без тела ответа. */
    public static function noContent(): never
    {
        http_response_code(204);
        header_remove('Content-Type');
        exit;
    }

    /**
     * 405 Method Not Allowed. Заголовок Allow сообщает, какие методы поддерживаются.
     *
     * @param string[] $allowed например ['GET', 'POST']
     */
    public static function methodNotAllowed(array $allowed): never
    {
        header('Allow: ' . implode(', ', $allowed));

        self::error('Метод не поддерживается', 405, ['allowed' => array_values($allowed)]);
    }
}
