<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Lock\LockManagerInterface;

class Throttle
{
    public function __construct(
        private CacheInterface $cache,
        private RemoteAddress $remote,
        private LockManagerInterface $locks
    ) {
    }

    public function allow(int $store): bool
    {
        $key = 'VAT_CHECK_' . substr(hash('sha256', $store . '/' . $this->remote->getRemoteAddress()
            . '/' . intdiv(time(), 60)), 0, 32);
        if (!$this->locks->lock($key, 0)) {
            return false;
        }

        try {
            $count = (int)$this->cache->load($key);

            return $count < 24 && $this->cache->save((string)($count + 1), $key, [], 65);
        } finally {
            $this->locks->unlock($key);
        }
    }
}
