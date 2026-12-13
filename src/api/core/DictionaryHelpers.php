<?php
declare(strict_types=1);

/**
 * Общие функции эндпоинтов справочников (районы и категории):
 * проверка тела запроса и поиск конфликтов уникальности (ответ 409).
 */

/** Проверенные данные района из тела запроса (POST и PUT: полное описание). */
function districtInput(): array
{
    $clean = Validator::validateOrFail(Request::json(), District::RULES);

    return [
        'name'        => $clean['name'],
        'description' => $clean['description'] ?? null,
    ];
}

/** Конфликты уникальности района: ['name' => '...'] или пустой массив. */
function districtConflicts(District $model, array $data, ?int $exceptId = null): array
{
    return $model->nameExists($data['name'], $exceptId) ? ['name' => 'Название уже занято'] : [];
}

/** Проверенные данные категории из тела запроса (POST и PUT: полное описание). */
function categoryInput(): array
{
    $clean = Validator::validateOrFail(Request::json(), Category::RULES);

    return [
        'name'        => $clean['name'],
        'slug'        => $clean['slug'],
        'description' => $clean['description'] ?? null,
    ];
}

/** Конфликты уникальности категории: name и slug. */
function categoryConflicts(Category $model, array $data, ?int $exceptId = null): array
{
    $errors = [];

    if ($model->nameExists($data['name'], $exceptId)) {
        $errors['name'] = 'Название уже занято';
    }
    if ($model->slugExists($data['slug'], $exceptId)) {
        $errors['slug'] = 'Slug уже занят';
    }

    return $errors;
}
