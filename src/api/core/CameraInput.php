<?php
declare(strict_types=1);

/**
 * Проверка данных камеры из тела запроса POST и PUT.
 *
 * POST: поля status, camera_type, is_public и category_ids можно не указывать (будут значения по умолчанию).
 * PUT: полное обновление ресурса, все эти поля обязательны; необязательные поля, которых нет в теле,
 *      становятся null.
 * Кроме формата проверяется существование района и категорий (иначе ответ 400).
 */
final class CameraInput
{
    /**
     * @return array{0: array, 1: int[]} [данные камеры для модели, список id категорий]
     */
    public static function fromRequest(bool $fullUpdate): array
    {
        $clean = Validator::validateOrFail(Request::json(), self::rules($fullUpdate));

        $data = [
            'title'        => $clean['title'],
            'address'      => $clean['address'],
            'latitude'     => $clean['latitude'] ?? null,
            'longitude'    => $clean['longitude'] ?? null,
            'district_id'  => $clean['district_id'],
            'status'       => $clean['status'] ?? 'active',
            'camera_type'  => $clean['camera_type'] ?? 'dome',
            'resolution'   => $clean['resolution'] ?? null,
            'installed_at' => $clean['installed_at'] ?? null,
            'is_public'    => $clean['is_public'] ?? 1,
            'stream_url'   => $clean['stream_url'] ?? null,
            'description'  => $clean['description'] ?? null,
        ];
        $categoryIds = $clean['category_ids'] ?? [];

        $errors = [];

        // Координаты имеют смысл только парой
        if (($data['latitude'] === null) !== ($data['longitude'] === null)) {
            $errors['latitude'] = 'Широту и долготу нужно указывать вместе';
        }

        // Связанные записи должны существовать (чек-лист, пункт 8)
        if (!(new District(db()))->exists($data['district_id'])) {
            $errors['district_id'] = 'Район не найден';
        }
        if (!(new Category(db()))->allExist($categoryIds)) {
            $errors['category_ids'] = 'Одна или несколько категорий не найдены';
        }

        if ($errors !== []) {
            Response::error('Ошибка в данных запроса', 400, $errors);
        }

        return [$data, $categoryIds];
    }

    private static function rules(bool $fullUpdate): array
    {
        $req = $fullUpdate ? ['required'] : [];

        return [
            'title'        => ['required', 'string', 'max:255'],
            'address'      => ['required', 'string', 'max:255'],
            'latitude'     => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'    => ['nullable', 'numeric', 'between:-180,180'],
            'district_id'  => ['required', 'positive_int'],
            'status'       => [...$req, 'enum:' . implode(',', Camera::STATUSES)],
            'camera_type'  => [...$req, 'enum:' . implode(',', Camera::TYPES)],
            'resolution'   => ['nullable', 'string', 'max:20', 'regex:/^\d{2,5}x\d{2,5}$/'],
            'installed_at' => ['nullable', 'date'],
            'is_public'    => [...$req, 'bool'],
            'stream_url'   => ['nullable', 'string', 'max:500', 'url'],
            'description'  => ['nullable', 'string', 'max:5000'],
            'category_ids' => [...$req, 'positive_int_list'],
        ];
    }
}
