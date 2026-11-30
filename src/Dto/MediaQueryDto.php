<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Dto;

use Doctrine\Common\Collections\Expr\Comparison;
use Siganushka\GenericBundle\Attribute\QueryFilter;

class MediaQueryDto
{
    public function __construct(
        #[QueryFilter(expr: Comparison::CONTAINS)]
        public readonly ?string $name = null,
        #[QueryFilter(expr: Comparison::IN)]
        public readonly string|array|null $extension = null,
        #[QueryFilter(expr: Comparison::IN)]
        public readonly string|array|null $mime = null,
        #[QueryFilter(field: 'mime', expr: Comparison::STARTS_WITH)]
        public readonly ?string $type = null,
    ) {
    }
}
