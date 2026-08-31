<?php

namespace App\Core;

class Paginator
{
    private int $totalRecords;
    private int $recordsPerPage;
    private int $currentPage;
    private int $totalPages;

    public function __construct(int $totalRecords, int $recordsPerPage, int $currentPage = 1)
    {
        $this->totalRecords = $totalRecords;
        $this->recordsPerPage = $recordsPerPage;
        $this->totalPages = ceil($totalRecords / $recordsPerPage);
        $this->currentPage = $this->setCurrentPage($currentPage);
    }

    private function setCurrentPage(int $page): int
    {
        if ($page < 1) {
            return 1;
        }
        if ($page > $this->totalPages && $this->totalPages > 0) {
            return $this->totalPages;
        }
        return $page;
    }

    public function getLimit(): int
    {
        return $this->recordsPerPage;
    }

    public function getOffset(): int
    {
        return ($this->currentPage - 1) * $this->recordsPerPage;
    }

    public function renderControls(array $queryParams = []): string
    {
        if ($this->totalPages <= 1) {
            return '';
        }

        $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';
        
        // Previous Button
        $prevDisabled = $this->currentPage <= 1 ? 'disabled' : '';
        $html .= '<li class="page-item ' . $prevDisabled . '"><a class="page-link" href="' . $this->buildUrl($this->currentPage - 1, $queryParams) . '">Previous</a></li>';

        // Page Number Links
        for ($i = 1; $i <= $this->totalPages; $i++) {
            $activeClass = $i == $this->currentPage ? 'active' : '';
            $html .= '<li class="page-item ' . $activeClass . '"><a class="page-link" href="' . $this->buildUrl($i, $queryParams) . '">' . $i . '</a></li>';
        }

        // Next Button
        $nextDisabled = $this->currentPage >= $this->totalPages ? 'disabled' : '';
        $html .= '<li class="page-item ' . $nextDisabled . '"><a class="page-link" href="' . $this->buildUrl($this->currentPage + 1, $queryParams) . '">Next</a></li>';

        $html .= '</ul></nav>';
        return $html;
    }

    private function buildUrl(int $page, array $queryParams): string
    {
        $queryParams['page'] = $page;
        return '?' . http_build_query($queryParams);
    }
}