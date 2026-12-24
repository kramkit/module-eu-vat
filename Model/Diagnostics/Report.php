<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Diagnostics;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Registry\Syntax;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Tax\Api\TaxClassRepositoryInterface;
use Magento\Tax\Model\ClassModel;

class Report
{
    public function __construct(
        private Config $config,
        private TaxClassRepositoryInterface $taxClasses,
        private ResourceConnection $resource,
        private Syntax $syntax,
        private Probe $probe
    ) {
    }

    public function build(StoreInterface $store, bool $connectivity = false): array
    {
        $id = (int)$store->getId();
        $enabled = $this->config->enabled($id);
        $online = $this->config->flag('validation/online', $id);
        $fallback = $this->config->flag('validation/soap_fallback', $id);
        $apply = $this->config->flag('general/apply', $id);
        $origin = $this->config->origin($id);
        $validOrigin = preg_match('/\A[A-Z]{2}\z/', $origin) === 1;
        $ipv4 = $this->config->flag('validation/ipv4', $id);
        $sections = [
            'store' => [
                'label' => (string)__('Store configuration'),
                'checks' => [
                    $this->toggle('store_active', __('Store view'), (bool)$store->getIsActive()),
                    $this->toggle('module_enabled', __('EU VAT module'), $enabled),
                    $this->toggle('apply_classes', __('Apply customer tax classes'), $apply && $enabled),
                    $this->item(
                        'dispatch_country',
                        __('Dispatch country'),
                        $validOrigin ? $origin : __('Missing or invalid'),
                        $validOrigin ? 'ok' : ($enabled ? 'warning' : 'info'),
                        $validOrigin ? null : __('Set the dispatch country for this store view.')
                    )
                ]
            ],
            'registry' => [
                'label' => (string)__('Registry configuration'),
                'checks' => $this->registry($id, $enabled, $online, $fallback, $ipv4)
            ],
            'monitoring' => [
                'label' => (string)__('Monitoring and alerts'),
                'checks' => $this->monitoring($id, $enabled, $online)
            ],
            'runtime' => [
                'label' => (string)__('PHP runtime'),
                'checks' => $this->runtime($fallback)
            ],
            'mappings' => [
                'label' => (string)__('Tax class mappings'),
                'checks' => $this->mappings($id, $enabled && $apply, $enabled)
            ]
        ];
        $probes = $connectivity
            ? $this->probe->run((int)$this->config->value('validation/timeout', $id) ?: 5, $ipv4)
            : [];
        $counts = ['ok' => 0, 'info' => 0, 'warning' => 0, 'error' => 0];
        foreach ($sections as $section) {
            foreach ($section['checks'] as $check) {
                ++$counts[$check['level']];
            }
        }
        foreach ($probes as $check) {
            ++$counts[$check['level']];
        }

        return [
            'store' => ['id' => $id, 'code' => (string)$store->getCode()],
            'counts' => $counts,
            'sections' => $sections,
            'probes' => $probes
        ];
    }

    private function registry(int $id, bool $enabled, bool $online, bool $fallback, bool $ipv4): array
    {
        $requester = $this->config->value('validation/requester', $id);
        $configured = $requester !== '';
        $parsed = $this->syntax->parse('', $requester);
        $valid = $parsed['status'] === 'ready' && $parsed['country'] !== 'NO';

        return [
            $this->toggle('online', __('Online VAT validation'), $online),
            $this->toggle('soap_fallback', __('SOAP fallback'), $fallback),
            $this->toggle('preflight', __('VIES availability preflight'), $this->config->flag('validation/preflight', $id)),
            $this->toggle('ipv4', __('Force IPv4'), $ipv4),
            $this->toggle('norway', __('Norway registry'), $this->config->flag('validation/norway', $id)),
            $this->item(
                'requester',
                __('Merchant VAT number'),
                !$configured ? __('Not configured') : ($valid ? __('Format accepted') : __('Invalid format')),
                !$configured ? 'info' : ($valid ? 'ok' : ($enabled && $online ? 'warning' : 'info')),
                $configured && !$valid ? __('Enter a supported VAT number with its country prefix or leave the setting empty.') : null
            ),
            $this->range('timeout', __('Timeout per request'), 'validation/timeout', $id, 1, 30, 5, __('%1 s')),
            $this->range('retries', __('Additional attempts'), 'validation/retries', $id, 0, 2, 0, __('%1')),
            $this->range('valid_ttl', __('Confirmed result reuse'), 'validation/valid_ttl', $id, 0, 720, 0, __('%1 h')),
            $this->range('invalid_ttl', __('Negative result reuse'), 'validation/invalid_ttl', $id, 0, 720, 0, __('%1 h'))
        ];
    }

    private function runtime(bool $fallback): array
    {
        $curl = is_callable('curl_init') && is_callable('curl_exec') && is_callable('curl_version');
        $version = $curl ? curl_version() : [];
        $tls = $curl && (($version['features'] ?? 0) & CURL_VERSION_SSL) !== 0;
        $caBundle = (string)ini_get('curl.cainfo');
        $readable = $caBundle === '' || @is_readable($caBundle);

        return [
            $this->item(
                'php_version',
                __('PHP version'),
                PHP_VERSION,
                PHP_VERSION_ID >= 80200 ? 'ok' : 'error',
                PHP_VERSION_ID >= 80200 ? null : __('Use PHP 8.2 or newer in a version supported by your Magento installation.')
            ),
            $this->runtimeCheck('curl', __('PHP cURL'), $curl, true, __('Enable the cURL extension for the PHP runtime running diagnostics.')),
            $this->runtimeCheck('curl_tls', __('cURL HTTPS support'), $tls, true, __('Install a PHP cURL build with TLS support.')),
            $this->runtimeCheck('mbstring', __('PHP mbstring'), extension_loaded('mbstring'), true, __('Enable the mbstring extension for this PHP runtime.')),
            $this->runtimeCheck('dom', __('PHP DOM'), class_exists(\DOMDocument::class), $fallback, __('Enable PHP DOM to inspect the SOAP definition and use SOAP fallback.')),
            $this->item(
                'curl_ca_bundle',
                __('cURL trust configuration'),
                $caBundle === '' ? __('Uses the default trust store') : ($readable ? __('Configured CA bundle is readable') : __('Configured CA bundle cannot be read')),
                !$readable ? 'error' : ($caBundle === '' ? 'info' : 'ok'),
                $readable ? null : __('Set PHP curl.cainfo to a readable, maintained CA bundle and reload this PHP runtime.')
            )
        ];
    }

    private function monitoring(int $id, bool $enabled, bool $online): array
    {
        $watch = $this->config->flag('review/watch', $id);
        $active = $enabled && $watch;
        $alerts = $this->config->flag('alerts/enabled', $id);
        $recipient = $this->config->value('alerts/recipient', $id);
        $configured = $recipient !== '';
        $valid = filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false;

        $checks = [
            $this->item(
                'monitoring',
                __('Saved address monitoring'),
                $active ? __('Enabled') : ($watch ? __('Inactive while the module is disabled') : __('Disabled')),
                $active && !$online ? 'warning' : ($active ? 'ok' : 'info'),
                $active && !$online ? __('Enable online validation if scheduled reviews should confirm VAT registrations.') : null
            ),
            $this->toggle('group_updates', __('Customer group updates on recheck'), $active && $this->config->flag('review/assign', $id)),
            $this->range('days', __('Recheck interval'), 'review/days', $id, 1, 365, 30, __('%1 days')),
            $this->range('batch', __('Addresses per scheduled run'), 'review/batch', $id, 1, 50, 10, __('%1')),
            $this->toggle('alerts', __('Email alerts configured'), $alerts),
            $this->item(
                'alert_recipient',
                __('Alert recipient'),
                $valid ? __('Address configured') : ($configured ? __('Invalid format') : __('Not configured')),
                $valid ? 'ok' : ($alerts ? 'warning' : 'info'),
                $alerts && !$valid ? __('Set a valid email address in the alert settings for this store view.') : null
            )
        ];
        if ($active) {
            $checks[] = $this->reviewQueue($id);
            $checks[] = $this->reviewSchedule();
        }
        if ($alerts) {
            $checks[] = $this->alertQueue($id);
        }

        return $checks;
    }

    private function reviewQueue(int $id): array
    {
        $label = __('Address review queue');
        try {
            $table = $this->resource->getTableName('kramkit_vat_review');
            $db = $this->resource->getConnection();
            $queue = $db->fetchRow($db->select()->from($table, [
                'enrolled' => new \Zend_Db_Expr('COUNT(*)'),
                'due' => new \Zend_Db_Expr('COALESCE(SUM(due_at <= UTC_TIMESTAMP()), 0)')
            ])->where('store_id = ?', $id));
        } catch (\Exception) {
            return $this->item('review_queue', $label, __('Could not read the queue'), 'warning',
                __('Verify Magento’s database and module setup before enabling scheduled reviews.'));
        }

        $enrolled = (int)($queue['enrolled'] ?? 0);

        return $this->item('review_queue', $label, __('%1 enrolled, %2 due', $enrolled, (int)($queue['due'] ?? 0)),
            $enrolled > 0 ? 'ok' : 'info',
            $enrolled > 0 ? null : __('Enroll existing addresses if they should be reviewed.'));
    }

    private function reviewSchedule(): array
    {
        $label = __('Latest address review cron status');
        try {
            $db = $this->resource->getConnection();
            $table = $this->resource->getTableName('cron_schedule');
            $status = $db->fetchOne($db->select()->from($table, ['status'])
                ->where('job_code = ?', 'kramkit_vat_review')
                ->where('status IN (?)', ['success', 'running', 'missed', 'error'])
                ->order('scheduled_at DESC')->limit(1));
        } catch (\Exception) {
            return $this->item('review_cron', $label, __('Could not read cron history'), 'warning',
                __('Verify Magento’s database and cron setup.'));
        }
        [$value, $level, $action] = match ($status) {
            'success' => [__('Completed'), 'ok', null],
            'running' => [__('Running'), 'info', null],
            'missed' => [__('Missed'), 'warning', __('Check that Magento cron runs regularly.')],
            'error' => [__('Error'), 'warning', __('Review the Magento cron job for address monitoring.')],
            default => [__('No recent execution recorded'), 'warning', __('Check that Magento cron runs regularly. New installations may be waiting for the first scheduled run.')]
        };

        return $this->item('review_cron', $label, $value, $level, $action);
    }

    private function alertQueue(int $id): array
    {
        $label = __('Alert delivery queue');
        try {
            $db = $this->resource->getConnection('sales');
            $table = $this->resource->getTableName('kramkit_euvat_alert', 'sales');
            $counts = $db->fetchPairs($db->select()->from($table, ['status', 'qty' => new \Zend_Db_Expr('COUNT(*)')])
                ->where('store_id = ?', $id)->where('status IN (?)', ['pending', 'processing', 'failed'])->group('status'));
        } catch (\Exception) {
            return $this->item('alert_queue', $label, __('Could not read delivery status'), 'warning',
                __('Verify Magento’s database and module setup for email alerts.'));
        }
        $pending = (int)($counts['pending'] ?? 0);
        $processing = (int)($counts['processing'] ?? 0);
        $failed = (int)($counts['failed'] ?? 0);

        return $this->item('alert_queue', $label, __('%1 pending, %2 in progress, %3 failed', $pending, $processing, $failed),
            $failed > 0 ? 'warning' : 'info',
            $failed > 0 ? __('Verify Magento cron and outbound email delivery for this store.') : null);
    }

    private function mappings(int $id, bool $apply, bool $enabled): array
    {
        $routes = [
            'consumer' => __('EU consumer'),
            'domestic' => __('Verified domestic business'),
            'union' => __('Verified cross-border goods'),
            'digital' => __('Verified cross-border virtual order'),
            'foreign' => __('Other countries'),
            'review' => __('Unconfirmed or inconsistent registration'),
            'invalid' => __('Rejected or malformed number'),
            'outage' => __('Registry unavailable'),
            'registered_foreign' => __('Confirmed registration outside the EU route'),
            'corridor' => __('Approved three-country delivery'),
            'territory' => __('Special territory'),
            'uk_low' => __('Great Britain at or below limit'),
            'uk_high' => __('Great Britain above limit'),
            'ioss_low' => __('EU import at or below limit'),
            'ioss_high' => __('EU import above limit')
        ];
        $checks = [];
        $classes = [];
        foreach ($routes as $key => $label) {
            $checks[] = $this->mapping($classes, $key, $label, $this->config->value('classes/' . $key, $id),
                ClassModel::TAX_CLASS_TYPE_CUSTOMER, __('Use the Magento group class'), $apply);
        }
        $mode = $this->config->value('pricing/shipping_mode', $id) ?: 'native';
        $usesProductClasses = $enabled && $mode === 'all';
        $modeLabel = match ($mode) {
            'native' => __('Use the Magento shipping class'),
            'all' => __('Reduced only when every item qualifies'),
            'majority' => __('Use the largest net merchandise share'),
            'highest' => __('Use the highest destination tax rate'),
            'quantity' => __('Use the largest item quantity'),
            'proportional' => __('Split the charge by net merchandise share'),
            default => null
        };
        $checks[] = $this->item('shipping_mode', __('Shipping calculation'), $modeLabel ?? __('Unknown shipping mode'),
            $modeLabel === null ? 'warning' : 'info',
            $modeLabel === null ? __('Select a shipping calculation mode in the store view configuration.') : null);
        $standard = $this->config->value('pricing/standard_class', $id);
        $reduced = $this->config->value('pricing/reduced_class', $id);
        $checks[] = $this->mapping($classes, 'standard_class', __('Standard product class'), $standard,
            ClassModel::TAX_CLASS_TYPE_PRODUCT, __('Not configured'), $usesProductClasses, $usesProductClasses);
        $checks[] = $this->mapping($classes, 'reduced_class', __('Reduced product class'), $reduced,
            ClassModel::TAX_CLASS_TYPE_PRODUCT, __('Not configured'), $usesProductClasses, $usesProductClasses);
        if ($usesProductClasses && (int)$standard > 0 && (int)$standard === (int)$reduced) {
            $checks[] = $this->item('shipping_classes_duplicate', __('Shipping product class pair'), __('Both settings use the same class'),
                'warning', __('Select distinct standard and reduced product tax classes for the selected shipping mode.'));
        }

        return $checks;
    }

    private function mapping(
        array &$classes,
        string $key,
        Phrase $label,
        string $raw,
        string $type,
        Phrase $unmapped,
        bool $active,
        bool $required = false
    ): array {
        if ($raw === '' || $raw === '0') {
            return $this->item($key, $label, $unmapped, $required ? 'warning' : 'info',
                $required ? __('Select the product tax class required by the shipping mode.') : null);
        }
        $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return $this->item($key, $label, __('Invalid class ID'), $active ? 'warning' : 'info',
                __('Select an existing tax class in the store view configuration.'));
        }
        if (!isset($classes[$id])) {
            try {
                $classes[$id] = $this->taxClasses->get($id)->getClassType();
            } catch (NoSuchEntityException) {
                $classes[$id] = 'missing';
            } catch (\Exception) {
                $classes[$id] = 'unknown';
            }
        }
        [$value, $action] = match ($classes[$id]) {
            $type => [
                $active ? __('Class %1', $id) : __('Class %1 configured', $id),
                null
            ],
            'missing' => [__('Class %1 is missing', $id), __('Select an existing tax class or restore the Magento default for this mapping.')],
            'unknown' => [__('Could not verify class %1', $id), __('Verify the tax class in Magento and check database connectivity.')],
            default => [__('Class %1 has the wrong type', $id), $type === ClassModel::TAX_CLASS_TYPE_CUSTOMER
                ? __('Select a customer tax class for this route.') : __('Select a product tax class for shipping.')]
        };

        return $this->item($key, $label, $value, $action !== null ? 'warning' : ($active ? 'ok' : 'info'), $action);
    }

    private function range(
        string $key,
        Phrase $label,
        string $path,
        int $store,
        int $min,
        int $max,
        int $default,
        Phrase $display
    ): array {
        $raw = $this->config->value($path, $store);
        $effective = max($min, min($max, (int)$raw ?: $default));
        $valid = $raw === '' || (ctype_digit($raw) && (int)$raw >= $min && (int)$raw <= $max);
        $value = new Phrase($display->getText(), [$effective]);

        return $this->item($key, $label, $value, $valid ? 'info' : 'warning',
            $valid ? null : __('Set a whole number between %1 and %2.', $min, $max));
    }

    private function runtimeCheck(string $key, Phrase $label, bool $available, bool $required, Phrase $action): array
    {
        return $this->item($key, $label, $available ? __('Available') : __('Unavailable'),
            $available ? 'ok' : ($required ? 'error' : 'info'), $available ? null : $action);
    }

    private function toggle(string $key, Phrase $label, bool $enabled): array
    {
        return $this->item($key, $label, $enabled ? __('Enabled') : __('Disabled'), $enabled ? 'ok' : 'info');
    }

    private function item(string $key, Phrase $label, string|Phrase $value, string $level, ?Phrase $action = null): array
    {
        return [
            'key' => $key,
            'label' => (string)$label,
            'level' => $level,
            'value' => (string)$value,
            'action' => $action === null ? null : (string)$action
        ];
    }
}
