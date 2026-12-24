<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Adminhtml\Desk;

use KramKit\EuVat\Model\Desk;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\RawFactory;

class Export extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_EuVat::export';

    public function __construct(Action\Context $context, private Desk $desk, private RawFactory $raw)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $store = $this->desk->storeId((int)$this->getRequest()->getParam('store'));
        $file = fopen('php://temp', 'w+b');
        $keys = ['origin', 'destination', 'route', 'status', 'reason', 'checked_at', 'reference', 'class', 'applied'];
        fputcsv($file, ['order', 'created_utc', 'currency', 'tax', ...$keys], ',', '"', '');
        foreach ($this->desk->orders($store, 5000) as $order) {
            $values = [$order['increment_id'], $order['created_at'], $order['order_currency_code'], $order['tax_amount']];
            foreach ($keys as $key) {
                $values[] = $order['decision'][$key] ?? '';
            }
            $values = array_map(static function ($value): string {
                $text = is_bool($value) ? (string)(int)$value : (string)$value;

                return preg_match('/^[\s\x00-\x1f]*[+=@-]/', $text) ? "'" . $text : $text;
            }, $values);
            fputcsv($file, $values, ',', '"', '');
        }
        rewind($file);
        $content = stream_get_contents($file);
        fclose($file);

        return $this->raw->create()->setHeader('Content-Type', 'text/csv; charset=utf-8', true)
            ->setHeader('Content-Disposition', 'attachment; filename="vat-decisions-' . $store . '.csv"', true)
            ->setHeader('Cache-Control', 'private, no-store', true)->setContents($content);
    }
}
