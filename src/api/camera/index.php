<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Коллекция камер: GET — список (поиск, фильтры, пагинация), POST — создание (администратор)
switch (Request::method()) {
    case 'GET':
        // Параметры: search (или s), district_id, category_id, status, sort, order, page, per_page
        $filters = array_filter([
            'search'      => Request::queryString('search', null, 100) ?? Request::queryString('s', null, 100),
            'district_id' => Request::queryInt('district_id'),
            'category_id' => Request::queryInt('category_id'),
            'status'      => Request::queryEnum('status', Camera::STATUSES),
        ], static fn (mixed $value): bool => $value !== null);

        $sort    = Request::queryEnum('sort', array_keys(Camera::SORTS)) ?? 'id';
        $order   = Request::queryEnum('order', ['asc', 'desc']) ?? 'asc';
        $page    = Request::page();
        $perPage = Request::perPage();

        // Служебные камеры (is_public = 0) видит только администратор
        $includeHidden = Auth::isAdmin();

        $camera = new Camera(db());
        $total  = $camera->count($filters, $includeHidden);

        // Пустой результат: 200 и пустой список records (это не ошибка)
        Response::json([
            'records' => $camera->read($filters, $page, $perPage, $includeHidden, $sort, $order),
            'paging'  => Pagination::build($page, $perPage, $total),
        ]);

    case 'POST':
        $admin = Auth::requireAdmin();
        [$data, $categoryIds] = CameraInput::fromRequest(false);

        $camera = new Camera(db());
        try {
            $id = $camera->create($data, $categoryIds, $admin['id']);
        } catch (PDOException $e) {
            // Район или категорию удалили между проверкой и вставкой
            if (!isForeignKeyError($e)) {
                throw $e;
            }
            Response::error('Связанная запись не найдена', 400);
        }

        Response::created(
            ['message' => 'Камера создана', 'record' => $camera->readOne($id)],
            apiUrl('camera/item.php?id=' . $id)
        );

    default:
        Response::methodNotAllowed(['GET', 'POST']);
}
