-- РГР 1. Сайт города: камеры наблюдения (Хабаровск)
-- Автор: Губченко Андрей Павлович
-- 03_test_queries.sql — проверочные запросы к базе данных (задание 1.2, шаг 7)
-- Файл лежит в db/tests/, а не в db/, чтобы MySQL не выполнял его автоматически
-- при создании базы. Запускается вручную.

SET NAMES utf8mb4;

-- 1. Список камер с названием района
SELECT '1. Камеры с названием района' AS test;
SELECT c.id, c.title, c.address, d.name AS district, c.status
FROM gubchenko_cameras AS c
JOIN gubchenko_districts AS d ON d.id = c.district_id
ORDER BY c.id;

-- 2. Камеры категории «Перекрёсток» (связь многие ко многим)
SELECT '2. Камеры категории «Перекрёсток»' AS test;
SELECT c.id, c.title, c.address, cat.name AS category
FROM gubchenko_cameras AS c
JOIN gubchenko_camera_categories AS cc ON cc.camera_id = c.id
JOIN gubchenko_categories AS cat ON cat.id = cc.category_id
WHERE cat.slug = 'crossroads'
ORDER BY c.id;

-- 3. Категории одной камеры (id = 3) одной строкой
SELECT '3. Категории камеры с id = 3' AS test;
SELECT c.id, c.title, GROUP_CONCAT(cat.name ORDER BY cat.name SEPARATOR ', ') AS categories
FROM gubchenko_cameras AS c
LEFT JOIN gubchenko_camera_categories AS cc ON cc.camera_id = c.id
LEFT JOIN gubchenko_categories AS cat ON cat.id = cc.category_id
WHERE c.id = 3
GROUP BY c.id, c.title;

-- 4. Количество камер по районам
SELECT '4. Количество камер по районам' AS test;
SELECT d.name AS district, COUNT(c.id) AS cameras_count
FROM gubchenko_districts AS d
LEFT JOIN gubchenko_cameras AS c ON c.district_id = d.id
GROUP BY d.id, d.name
ORDER BY cameras_count DESC, d.name;

-- 5. Поиск по названию и адресу
SELECT '5. Поиск по строке «бульвар»' AS test;
SELECT c.id, c.title, c.address
FROM gubchenko_cameras AS c
WHERE c.title LIKE '%бульвар%' OR c.address LIKE '%бульвар%'
ORDER BY c.id;

-- 6. Постраничный вывод: вторая страница по 5 камер
SELECT '6. Пагинация: страница 2, по 5 камер' AS test;
SELECT c.id, c.title
FROM gubchenko_cameras AS c
ORDER BY c.id
LIMIT 5 OFFSET 5;

-- 7. Защита внешнего ключа: удаление района, в котором есть камеры.
--    Ожидается ошибка 1451 (Cannot delete or update a parent row), район не удаляется.
SELECT '7. Удаление района с камерами (ожидается ошибка 1451)' AS test;
DELETE FROM gubchenko_districts WHERE id = 1;
SELECT COUNT(*) AS central_district_still_exists FROM gubchenko_districts WHERE id = 1;

-- 8. Каскадное удаление: удаление камеры удаляет её связи с категориями.
--    Всё выполняется в транзакции и откатывается, данные не меняются.
SELECT '8. Каскадное удаление связей при удалении камеры' AS test;
START TRANSACTION;
SELECT 'до удаления' AS stage, camera_id, category_id
FROM gubchenko_camera_categories WHERE camera_id = 1;
DELETE FROM gubchenko_cameras WHERE id = 1;
SELECT 'после удаления' AS stage, COUNT(*) AS links_left
FROM gubchenko_camera_categories WHERE camera_id = 1;
SELECT 'после удаления' AS stage, COUNT(*) AS favorites_left
FROM gubchenko_favorites WHERE camera_id = 1;
ROLLBACK;
SELECT 'после отката' AS stage, COUNT(*) AS camera_restored
FROM gubchenko_cameras WHERE id = 1;
SELECT 'после отката' AS stage, COUNT(*) AS links_restored
FROM gubchenko_camera_categories WHERE camera_id = 1;

-- 9. Дополнительно: проверка ограничения CHECK для координат.
--    Ожидается ошибка 3819 (Check constraint is violated).
SELECT '9. Широта вне диапазона (ожидается ошибка 3819)' AS test;
UPDATE gubchenko_cameras SET latitude = 120 WHERE id = 2;
SELECT latitude FROM gubchenko_cameras WHERE id = 2;
