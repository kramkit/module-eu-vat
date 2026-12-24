<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use Magento\Sales\Model\Order\Pdf\Total\DefaultTotal;

class PdfNote extends DefaultTotal
{
    private function note(): string
    {
        $data = json_decode((string)$this->getOrder()->getData('kramkit_vat_decision'), true);

        return (string)($data['note'] ?? '');
    }

    public function canDisplay(): bool
    {
        return $this->note() !== '';
    }

    public function getTotalsForDisplay(): array
    {
        $lines = [];
        foreach (mb_str_split($this->note(), 56) as $line) {
            $lines[] = ['label' => $line, 'amount' => '', 'font_size' => 8];
        }

        return $lines;
    }
}
