<?php
declare(strict_types=1);

/**
 * Ограничение числа неудачных попыток входа (защита от подбора пароля, чек-лист, пункт 6).
 *
 * Неудачные попытки считаются для пары "IP-адрес + логин" и хранятся в файлах во временном
 * каталоге сервера. Больше MAX_ATTEMPTS неудач за WINDOW секунд: вход блокируется (ответ 429)
 * до тех пор, пока самая старая попытка не выйдет из окна. Успешный вход сбрасывает счётчик.
 */
final class LoginThrottle
{
    private const MAX_ATTEMPTS = 5;
    private const WINDOW = 300;

    private string $file;

    public function __construct(string $ip, string $username)
    {
        $dir = sys_get_temp_dir() . '/city-cameras-login';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        // В имени файла хеш, а не сам логин: так в имя не попадут посторонние символы
        $this->file = $dir . '/' . hash('sha256', $ip . '|' . mb_strtolower($username)) . '.json';
    }

    /** Лимит неудачных попыток исчерпан. */
    public function tooManyAttempts(): bool
    {
        return count($this->attempts()) >= self::MAX_ATTEMPTS;
    }

    /** Через сколько секунд можно повторить попытку. */
    public function retryAfter(): int
    {
        $attempts = $this->attempts();

        return $attempts === [] ? 0 : max(1, min($attempts) + self::WINDOW - time());
    }

    /** Записывает неудачную попытку. */
    public function hit(): void
    {
        $handle = @fopen($this->file, 'c+');
        if ($handle === false) {
            error_log('[api] LoginThrottle: не удалось открыть файл счётчика');
            return;
        }

        try {
            flock($handle, LOCK_EX);
            $attempts   = $this->filter((string) stream_get_contents($handle));
            $attempts[] = time();

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($attempts, JSON_THROW_ON_ERROR));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /** Сбрасывает счётчик после успешного входа. */
    public function clear(): void
    {
        if (is_file($this->file)) {
            @unlink($this->file);
        }
    }

    /** Метки времени неудачных попыток внутри окна. */
    private function attempts(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $raw = @file_get_contents($this->file);

        return $raw === false ? [] : $this->filter($raw);
    }

    private function filter(string $raw): array
    {
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [];
        }

        $from = time() - self::WINDOW;

        return array_values(array_filter($data, static fn (mixed $t): bool => is_int($t) && $t > $from));
    }
}
