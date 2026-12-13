<?php
declare(strict_types=1);

/**
 * Блок "paging" для постраничных ответов.
 *
 * Пример: {"page": 2, "per_page": 10, "total_records": 22, "total_pages": 3,
 *          "first": "/api/camera/?page=1", "prev": "/api/camera/?page=1",
 *          "next": "/api/camera/?page=3", "last": "/api/camera/?page=3"}
 *
 * В ссылках сохраняются параметры текущего запроса (поиск, фильтры), меняется только page.
 */
final class Pagination
{
    public static function build(int $page, int $perPage, int $total): array
    {
        $totalPages = max(1, (int) ceil($total / $perPage));

        return [
            'page'          => $page,
            'per_page'      => $perPage,
            'total_records' => $total,
            'total_pages'   => $totalPages,
            'first'         => self::url(1),
            'prev'          => $page > 1 ? self::url(min($page - 1, $totalPages)) : null,
            'next'          => $page < $totalPages ? self::url($page + 1) : null,
            'last'          => self::url($totalPages),
        ];
    }

    /** Адрес текущего скрипта с теми же параметрами, но другим номером страницы. */
    private static function url(int $page): string
    {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        // Переносим только простые строковые параметры (массивы вида ?a[]=1 отбрасываем)
        $query = array_filter($_GET, static fn (mixed $value): bool => is_string($value));
        $query['page'] = $page;

        return $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
