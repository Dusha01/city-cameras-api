<?php
declare(strict_types=1);

/**
 * Небольшой валидатор входных данных на основе правил.
 *
 * Пример:
 *   $clean = Validator::validateOrFail(Request::json(), [
 *       'title'        => ['required', 'string', 'max:255'],
 *       'latitude'     => ['nullable', 'numeric', 'between:-90,90'],
 *       'district_id'  => ['required', 'positive_int'],
 *       'status'       => ['enum:active,maintenance,offline'],
 *       'installed_at' => ['nullable', 'date'],
 *       'stream_url'   => ['nullable', 'url', 'max:500'],
 *       'category_ids' => ['positive_int_list'],
 *   ]);
 *
 * Как это работает:
 *   - в результат попадают только поля, перечисленные в правилах (лишние ключи отбрасываются);
 *   - значения приводятся к нужному типу ("5" станет 5, "48.5" станет 48.5);
 *   - поля, которых нет в данных и которые не required, в результат не попадают;
 *   - для каждого поля записывается только первая найденная ошибка.
 *
 * Правила:
 *   required            поле должно присутствовать (для строки: не пустая)
 *   nullable            допускается null (и пустая строка превращается в null)
 *   no_trim             не обрезать пробелы по краям строки (например, для пароля)
 *   string              строка (пробелы по краям обрезаются)
 *   min:N / max:N       длина строки в символах
 *   int                 целое число
 *   positive_int        целое число больше нуля
 *   numeric             число (целое или дробное)
 *   between:A,B         число в диапазоне от A до B (после numeric или int)
 *   enum:a,b,c          одно из перечисленных значений
 *   date                дата в формате ГГГГ-ММ-ДД (Y-m-d), существующая в календаре
 *   url                 адрес http:// или https://
 *   bool                true/false или 1/0, результат: 1 или 0
 *   regex:/шаблон/      соответствие регулярному выражению
 *   positive_int_list   массив положительных целых чисел (до 100 штук), повторы убираются
 */
final class Validator
{
    /** Ошибки последней проверки: ['имя_поля' => 'сообщение'] */
    private array $errors = [];

    /** Правила, которые не проверяют значение, а меняют поведение проверки */
    private const FLAGS = ['required', 'nullable', 'no_trim'];

    /** Проверяет данные и возвращает очищенный массив. Ошибки смотрите в errors(). */
    public function validate(array $data, array $rules): array
    {
        $this->errors = [];
        $clean = [];

        foreach ($rules as $field => $fieldRules) {
            $required = in_array('required', $fieldRules, true);
            $nullable = in_array('nullable', $fieldRules, true);
            $noTrim   = in_array('no_trim', $fieldRules, true);

            // Поля нет в данных
            if (!array_key_exists($field, $data)) {
                if ($required) {
                    $this->errors[$field] = 'Поле обязательно';
                }
                continue;
            }

            $value = $data[$field];

            if (is_string($value) && !$noTrim) {
                $value = trim($value);
            }

            // null и (для nullable) пустая строка
            if ($value === null || ($nullable && $value === '')) {
                if ($nullable) {
                    $clean[$field] = null;
                } else {
                    $this->errors[$field] = 'Поле не может быть пустым';
                }
                continue;
            }

            // required: пустая строка не считается заполненным полем
            if ($required && $value === '') {
                $this->errors[$field] = 'Поле не может быть пустым';
                continue;
            }

            // Остальные правила по порядку, на первой ошибке останавливаемся
            foreach ($fieldRules as $rule) {
                if (in_array($rule, self::FLAGS, true)) {
                    continue;
                }

                $parts = explode(':', $rule, 2);
                $error = $this->applyRule($parts[0], $parts[1] ?? null, $value);

                if ($error !== null) {
                    $this->errors[$field] = $error;
                    continue 2;
                }
            }

            $clean[$field] = $value;
        }

        return $clean;
    }

    /** Были ли ошибки при последней проверке. */
    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** Ошибки по полям: ['title' => 'Поле обязательно', ...]. */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Проверяет данные и при ошибках сразу отвечает клиенту ошибкой 400 со списком ошибок по полям.
     * Если всё хорошо, возвращает очищенные данные.
     */
    public static function validateOrFail(array $data, array $rules): array
    {
        $validator = new self();
        $clean = $validator->validate($data, $rules);

        if ($validator->fails()) {
            Response::error('Ошибка в данных запроса', 400, $validator->errors());
        }

        return $clean;
    }

    /**
     * Применяет одно правило. $value передаётся по ссылке, чтобы привести его к нужному типу.
     * Возвращает текст ошибки или null, если всё хорошо.
     */
    private function applyRule(string $rule, ?string $param, mixed &$value): ?string
    {
        switch ($rule) {
            case 'string':
                return is_string($value) ? null : 'Должно быть строкой';

            case 'min':
                $min = (int) $param;
                return mb_strlen((string) $value) >= $min ? null : "Не короче {$min} символов";

            case 'max':
                $max = (int) $param;
                return mb_strlen((string) $value) <= $max ? null : "Не длиннее {$max} символов";

            case 'int':
                $int = $this->toInt($value);
                if ($int === null) {
                    return 'Должно быть целым числом';
                }
                $value = $int;
                return null;

            case 'positive_int':
                $int = $this->toInt($value);
                if ($int === null || $int < 1) {
                    return 'Должно быть положительным целым числом';
                }
                $value = $int;
                return null;

            case 'numeric':
                if (is_string($value) && is_numeric($value)) {
                    $value = (float) $value;
                } elseif (is_int($value)) {
                    $value = (float) $value;
                }
                if (!is_float($value) || !is_finite($value)) {
                    return 'Должно быть числом';
                }
                return null;

            case 'between':
                [$fromText, $toText] = array_map('trim', explode(',', (string) $param));
                if (!is_int($value) && !is_float($value)) {
                    return 'Должно быть числом';
                }
                if ($value < (float) $fromText || $value > (float) $toText) {
                    return "Должно быть числом от {$fromText} до {$toText}";
                }
                return null;

            case 'enum':
                $allowed = explode(',', (string) $param);
                if (!is_string($value) || !in_array($value, $allowed, true)) {
                    return 'Допустимые значения: ' . implode(', ', $allowed);
                }
                return null;

            case 'date':
                return $this->isValidDate($value) ? null : 'Должна быть дата в формате ГГГГ-ММ-ДД';

            case 'url':
                // Разрешаем только http и https, чтобы нельзя было сохранить, например, javascript:...
                if (!is_string($value)
                    || preg_match('#^https?://#i', $value) !== 1
                    || filter_var($value, FILTER_VALIDATE_URL) === false
                ) {
                    return 'Должен быть корректный адрес http:// или https://';
                }
                return null;

            case 'bool':
                if ($value === true || $value === 1 || $value === '1') {
                    $value = 1;
                    return null;
                }
                if ($value === false || $value === 0 || $value === '0') {
                    $value = 0;
                    return null;
                }
                return 'Должно быть true/false (или 1/0)';

            case 'regex':
                if (!is_string($value) || preg_match((string) $param, $value) !== 1) {
                    return 'Недопустимый формат значения';
                }
                return null;

            case 'positive_int_list':
                return $this->checkPositiveIntList($value);
        }

        // Опечатка в названии правила это ошибка программиста, а не клиента: получится ответ 500
        throw new InvalidArgumentException("Неизвестное правило валидации: {$rule}");
    }

    /** Целое число из int или строки из цифр ("5"). Дробные, bool и прочее дают null. */
    private function toInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value)) {
            $int = filter_var($value, FILTER_VALIDATE_INT);
            return $int === false ? null : $int;
        }

        return null;
    }

    /** Дата в формате Y-m-d, которая реально существует (2026-02-30 не пройдёт). */
    private function isValidDate(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /** Массив положительных целых чисел; приводит элементы к int и убирает повторы. */
    private function checkPositiveIntList(mixed &$value): ?string
    {
        $message = 'Должен быть массив положительных целых чисел';

        if (!is_array($value) || !array_is_list($value)) {
            return $message;
        }
        if (count($value) > 100) {
            return 'Слишком много элементов (не более 100)';
        }

        $result = [];
        foreach ($value as $item) {
            $int = $this->toInt($item);
            if ($int === null || $int < 1) {
                return $message;
            }
            $result[] = $int;
        }

        $value = array_values(array_unique($result));

        return null;
    }
}
