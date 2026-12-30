<?php

declare(strict_types = 1);

namespace HydrateId\Identika;

/**
 * One province, city or district a number points at.
 */
final readonly class Region
{
    public function __construct(
        public string $code,
        public string $name,
        public bool $retired = false,
        public ?string $replacedBy = null,
        public ?string $retiredAfter = null,
    ) {
    }

    /**
     * The region that took over this code after a split or a move, when it is known.
     */
    public function successor(): ?self
    {
        return null === $this->replacedBy ? null : Regions::find($this->replacedBy);
    }
}
