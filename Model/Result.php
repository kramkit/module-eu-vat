<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use KramKit\EuVat\Api\Data\ResultInterface;

class Result implements ResultInterface
{
    public function __construct(private array $data = [])
    {
    }

    public function getStatus(): string
    {
        return $this->data['status'];
    }

    public function getCountry(): string
    {
        return $this->data['country'];
    }

    public function getCheckedAt(): string
    {
        return $this->data['checked_at'];
    }

    public function getReference(): string
    {
        return $this->data['reference'];
    }

    public function getCached(): bool
    {
        return $this->data['cached'];
    }
}
