<?php
/**
 * Shared listing pagination footer used by Patients and Appointments pages.
 * Shows "Page X of Y", a total count, and Previous/Next controls that are
 * disabled on the first/last page. Query parameters (search and filters) are
 * preserved in the navigation links.
 */
if (!function_exists('dhListingPagination')) {
    function dhListingPagination(
        int $page,
        int $totalPages,
        int $total,
        array $query = [],
        string $pageParam = 'page',
        string $id = '',
        string $unit = 'items',
        string $wrapperClass = 'card-footer'
    ): string {
        $page = max(1, $page);
        $totalPages = max(1, $totalPages);
        $page = min($page, $totalPages);

        unset($query['ajax'], $query['updated'], $query['unchanged'], $query['error'], $query['rescheduled']);
        $query = array_filter($query, function ($value) {
            return $value !== '' && $value !== null;
        });

        $prev = $query;
        $prev[$pageParam] = $page - 1;
        $next = $query;
        $next[$pageParam] = $page + 1;

        $idAttr = $id !== '' ? ' id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"' : '';

        $html = '<div class="' . htmlspecialchars($wrapperClass, ENT_QUOTES, 'UTF-8') . ' dh-list-footer d-flex flex-wrap justify-content-between align-items-center gap-2"' . $idAttr . '>';
        $html .= '<span class="small text-muted">Page ' . $page . ' of ' . $totalPages . ' · ' . $total . ' ' . htmlspecialchars($unit) . '</span>';
        $html .= '<div class="d-flex gap-2">';
        if ($page <= 1) {
            $html .= '<span class="btn btn-sm btn-outline-primary disabled" aria-disabled="true">Previous</span>';
        } else {
            $html .= '<a class="btn btn-sm btn-outline-primary" href="?' . htmlspecialchars(http_build_query($prev), ENT_QUOTES, 'UTF-8') . '">Previous</a>';
        }
        if ($page >= $totalPages) {
            $html .= '<span class="btn btn-sm btn-outline-primary disabled" aria-disabled="true">Next</span>';
        } else {
            $html .= '<a class="btn btn-sm btn-outline-primary" href="?' . htmlspecialchars(http_build_query($next), ENT_QUOTES, 'UTF-8') . '">Next</a>';
        }
        $html .= '</div></div>';
        return $html;
    }
}
