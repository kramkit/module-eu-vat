<?php

declare(strict_types=1);

namespace KramKit\EuVat\Console;

use KramKit\EuVat\Model\OrderAuditFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class AuditCommand extends Command
{
    public function __construct(private OrderAuditFactory $auditFactory)
    {
        parent::__construct();
    }

    protected function configure()
    {
        $this->setName('kramkit:vat:audit')->setDescription('Summarize stored order VAT evidence')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store ID')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum recent orders (1–5000)', '500')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output JSON');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = (string)$input->getOption('store');
        $limit = (string)$input->getOption('limit');
        if (!ctype_digit($store) || (int)$store <= 0 || !ctype_digit($limit) || (int)$limit < 1 || (int)$limit > 5000) {
            $output->writeln('<error>Provide a positive --store and --limit between 1 and 5000.</error>');
            return 1;
        }
        try {
            $result = $this->auditFactory->create()->audit((int)$store, (int)$limit);
            if ($input->getOption('json')) {
                $output->writeln(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
                return 0;
            }
            $output->writeln('Orders reviewed: ' . $result['orders']);
            foreach ($result['evidence'] as $name => $count) {
                $output->writeln('Evidence ' . $name . ': ' . $count);
            }
            foreach ($result['status_route'] as $status => $routes) {
                foreach ($routes as $route => $count) {
                    $output->writeln('Status ' . $status . ', route ' . $route . ': ' . $count);
                }
            }
            foreach ($result['applied_class'] as $name => $count) {
                $output->writeln('Applied class ' . $name . ': ' . $count);
            }
            $output->writeln('Applied with zero tax (review signal): ' . $result['zero_tax_applied']);
            $output->writeln('Applied with unavailable tax amount: ' . $result['unknown_tax_applied']);
            return 0;
        } catch (\Throwable $e) {
            $output->writeln('<error>Unable to audit the selected store.</error>');
            return 1;
        }
    }
}
