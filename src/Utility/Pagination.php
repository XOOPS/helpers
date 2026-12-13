<?php

declare(strict_types=1);

/**
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * @copyright    2000-2026 XOOPS Project (https://xoops.org/)
 * @license      GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author       XOOPS Development Team
 */
namespace Xoops\Helpers\Utility;

final readonly class Pagination
{
    private int $total;
    private int $limit;
    private int $pageLimit;
    private int $pageCount;
    private int $currentPage;

    /**
     * @param int $total       total rows in the unpaginated result
     * @param int $limit       rows per page (coerced to >= 1)
     * @param int $currentPage requested page, 1-based (clamped to [1, pageCount])
     * @param int $pageLimit   page links per band (defaults to 10 below 1)
     */
    public function __construct(int $total, int $limit = 20, int $currentPage = 1, int $pageLimit = 10)
    {
        $this->total       = max(0, $total);
        $this->limit       = max(1, $limit);
        $this->pageLimit   = $pageLimit < 1 ? 10 : $pageLimit;
        $this->pageCount   = 1 + intdiv(max(0, $this->total - 1), $this->limit);
        $this->currentPage = max(1, min($this->pageCount, $currentPage));
    }

    public function total(): int
    {
        return $this->total;
    }

    public function limit(): int
    {
        return $this->limit;
    }

    public function pageCount(): int
    {
        return $this->pageCount;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function offset(): int
    {
        return ($this->currentPage - 1) * $this->limit;
    }

    public function rangeStart(): int
    {
        return 0 === $this->total ? 0 : $this->offset() + 1;
    }

    public function rangeEnd(): int
    {
        return $this->offset() + min($this->limit, $this->total - $this->offset());
    }

    public function hasPrevious(): bool
    {
        return $this->currentPage > 1;
    }

    public function hasNext(): bool
    {
        return $this->currentPage < $this->pageCount;
    }

    public function isFirst(): bool
    {
        return 1 === $this->currentPage;
    }

    public function isLast(): bool
    {
        return $this->currentPage === $this->pageCount;
    }

    public function band(): int
    {
        return 1 + intdiv($this->currentPage - 1, $this->pageLimit);
    }

    public function bandStart(): int
    {
        return ($this->band() - 1) * $this->pageLimit + 1;
    }

    public function bandEnd(): int
    {
        return $this->bandStart() + min($this->pageLimit - 1, $this->pageCount - $this->bandStart());
    }

    /** @return list<int> */
    public function pages(): array
    {
        return \range($this->bandStart(), $this->bandEnd());
    }

    public function pageLimit(): int
    {
        return $this->pageLimit;
    }

    public static function fromOffset(int $total, int $limit = 20, int $offset = 0, int $pageLimit = 10): self
    {
        $row = min(max(0, $offset), max(1, $total) - 1);
        return new self($total, $limit, 1 + intdiv($row, max(1, $limit)), $pageLimit);
    }
}
