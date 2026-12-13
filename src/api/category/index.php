<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/DictionaryHelpers.php';

// Коллекция: GET — список с числом камер (доступен всем), POST — создание (администратор)
switch (Request::method()) {
    case 'GET':
        Response::json(['records' => (new Category(db()))->read(Auth::isAdmin())]);

    case 'POST':
        Auth::requireAdmin();
        $model = new Category(db());
        $data  = categoryInput();

        $errors = categoryConflicts($model, $data);
        if ($errors !== []) {
            Response::error('Категория с таким названием или slug уже существует', 409, $errors);
        }

        try {
            $id = $model->create($data);
        } catch (PDOException $e) {
            // Параллельный запрос успел занять то же значение: уникальный ключ БД
            if (!isDuplicateKeyError($e)) {
                throw $e;
            }
            Response::error('Категория с таким названием или slug уже существует', 409);
        }

        Response::created(
            ['message' => 'Категория создана', 'record' => $model->readOne($id)],
            apiUrl('category/item.php?id=' . $id)
        );

    default:
        Response::methodNotAllowed(['GET', 'POST']);
}
