<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Traits;

/**
 * Trait for adding tap() support to any class.
 *
 * Usage:
 *   class MyBuilder {
 *       use Tappable;
 *
 *       public function build(): array { ... }
 *   }
 *
 *   $result = (new MyBuilder())
 *       ->setOption('key', 'value')
 *       ->tap(fn($b) => $logger->info('Building with options'))
 *       ->build();
 */
trait Tappable
{
    /**
     * Call a callback with $this for side effects, then return $this.
     *
     * @return $this
     */
    public function tap(callable $callback): static
    {
        $callback($this);

        return $this;
    }
}
