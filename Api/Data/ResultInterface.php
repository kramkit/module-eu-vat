<?php

declare(strict_types=1);

namespace KramKit\EuVat\Api\Data;

/** @api */
interface ResultInterface
{
    /** @return string */
    public function getStatus(): string;

    /** @return string */
    public function getCountry(): string;

    /** @return string */
    public function getCheckedAt(): string;

    /** @return string */
    public function getReference(): string;

    /** @return bool */
    public function getCached(): bool;
}
