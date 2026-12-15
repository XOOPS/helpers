<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

if (!class_exists('CriteriaElement')) {
    class CriteriaElement
    {
    }
}

if (!class_exists('XoopsObject')) {
    class XoopsObject
    {
        public function getVar(string $key): mixed
        {
            return null;
        }

        /**
         * @return array<string, mixed>
         */
        public function getValues(): array
        {
            return [];
        }
    }
}

if (!class_exists('XoopsObjectHandler')) {
    class XoopsObjectHandler
    {
        /**
         * @return array<int, XoopsObject>
         */
        public function getObjects(?CriteriaElement $criteria = null): array
        {
            return [];
        }
    }
}
