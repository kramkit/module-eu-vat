<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Policy;

use KramKit\EuVat\Model\Config;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Tax\Api\TaxClassRepositoryInterface;

class Decision
{
    public function __construct(
        private Routes $routes,
        private Config $config,
        private TaxClassRepositoryInterface $classes
    ) {
    }

    public function decide(
        int $store,
        string $destination,
        string $postcode,
        string $country,
        string $status,
        bool $virtual,
        array $amounts = []
    ): array {
        $origin = $this->config->origin($store);
        $options = ['regions' => $this->config->value('limits/regions', $store)];
        if ($status === 'empty' && !$virtual) {
            foreach (['uk', 'ioss'] as $scheme) {
                $options[$scheme] = $this->config->flag('limits/' . $scheme, $store);
                if ($options[$scheme]) {
                    $options[$scheme . '_limit'] = (float)$this->config->value('limits/' . $scheme . '_limit', $store);
                }
            }
        } elseif ($status === 'valid') {
            $options['corridors'] = (int)$this->config->value('classes/corridor', $store) > 0
                ? $this->config->value('limits/corridors', $store) : '';
            $options['registered_foreign'] = (int)$this->config->value('classes/registered_foreign', $store) > 0;
        } elseif ($status !== 'empty') {
            $options['invalid'] = (int)$this->config->value('classes/invalid', $store) > 0;
            $options['outage'] = (int)$this->config->value('classes/outage', $store) > 0;
        }
        $options += $amounts;
        $result = $this->routes->classify($origin, $destination, $postcode, $country, $status, $virtual, $options);
        $id = (int)$this->config->value('classes/' . $result['route'], $store);
        $name = '';
        if ($id > 0) {
            try {
                $class = $this->classes->get($id);
                if ($class->getClassType() === 'CUSTOMER') {
                    $name = $class->getClassName();
                } else {
                    $id = 0;
                }
            } catch (NoSuchEntityException) {
                $id = 0;
            }
        }

        return $result + [
            'origin' => $origin, 'destination' => $this->routes->area($destination, $postcode, $virtual),
            'country' => $country, 'status' => $status, 'class' => $id, 'class_name' => $name,
            'applied' => $id > 0 && $this->config->enabled($store) && $this->config->flag('general/apply', $store)
        ];
    }
}
