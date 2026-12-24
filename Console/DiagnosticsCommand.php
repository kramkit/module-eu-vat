<?php

declare(strict_types=1);

namespace KramKit\EuVat\Console;

use KramKit\EuVat\Model\Diagnostics\ReportFactory;
use KramKit\EuVat\Model\Diagnostics\StoreScope;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class DiagnosticsCommand extends Command
{
    public function __construct(private ReportFactory $reports, private StoreScope $scope)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:vat:diagnose')
            ->setDescription('Inspect VAT configuration for a store view')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store view ID')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text')
            ->addOption('probe', null, InputOption::VALUE_NONE, 'Test the public VIES REST status and SOAP definition endpoints');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $format = $input->getOption('format');
        if (!in_array($format, ['text', 'json'], true)) {
            $output->writeln('Choose text or json for --format.', OutputInterface::OUTPUT_RAW);

            return self::INVALID;
        }
        try {
            $store = $this->scope->select($this->scope->all(), $input->getOption('store'));
            if ($store === null) {
                $this->error($output, $format, 'invalid_store', 'Supply an existing store view ID with --store.');

                return self::INVALID;
            }
            $report = $this->reports->create()->build($store, (bool)$input->getOption('probe'));
            if ($format === 'json') {
                $this->json($output, $report);
            } else {
                $this->renderText($output, $report);
            }

            return $report['counts']['error'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (\Exception) {
            $this->error($output, $format, 'report_unavailable', 'Unable to build the diagnostics report. Check Magento setup and database connectivity.');

            return self::FAILURE;
        }
    }

    private function renderText(OutputInterface $output, array $report): void
    {
        $lines = [
            sprintf('VAT diagnostics for store view %d (%s)', $report['store']['id'], $report['store']['code']),
            sprintf('%d errors · %d warnings', $report['counts']['error'], $report['counts']['warning'])
        ];
        $sections = $report['sections'];
        $sections['probes'] = ['label' => 'VIES connectivity', 'checks' => $report['probes']];
        foreach ($sections as $section) {
            $lines[] = '';
            $lines[] = $section['label'];
            if (!$section['checks']) {
                $lines[] = '  Run with --probe to test the public endpoints.';
            }
            foreach ($section['checks'] as $check) {
                $lines[] = sprintf('  [%s] %s: %s', strtoupper($check['level']), $check['label'], $check['value']);
                if (isset($check['duration_ms'])) {
                    $lines[] = sprintf('        %s%d ms', $check['http_status'] === null ? '' : 'HTTP ' . $check['http_status'] . ' · ',
                        $check['duration_ms']);
                }
                if ($check['action'] !== null) {
                    $lines[] = '        ' . $check['action'];
                }
            }
        }
        $output->writeln($lines, OutputInterface::OUTPUT_RAW);
    }

    private function error(OutputInterface $output, string $format, string $code, string $message): void
    {
        if ($format === 'json') {
            $this->json($output, ['error' => ['code' => $code, 'message' => $message]]);
        } else {
            $output->writeln($message, OutputInterface::OUTPUT_RAW);
        }
    }

    private function json(OutputInterface $output, array $data): void
    {
        $output->writeln(
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            OutputInterface::OUTPUT_RAW
        );
    }
}
