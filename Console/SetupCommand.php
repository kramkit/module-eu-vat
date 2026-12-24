<?php

declare(strict_types=1);

namespace KramKit\EuVat\Console;

use KramKit\EuVat\Model\Setup\CsvRates;
use KramKit\EuVat\Model\Setup\InstallerFactory;
use KramKit\EuVat\Model\Setup\Provision;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SetupCommand extends Command
{
    private $csv;
    private $installerFactory;
    private $provision;

    public function __construct(CsvRates $csv, InstallerFactory $installerFactory, Provision $provision)
    {
        $this->csv = $csv;
        $this->installerFactory = $installerFactory;
        $this->provision = $provision;
        parent::__construct();
    }

    protected function configure()
    {
        $this->setName('kramkit:vat:setup')
            ->setDescription('Plan or create dedicated VAT tax rules')
            ->addArgument('csv', InputArgument::REQUIRED, 'Path to country,standard,reduced CSV')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Apply the reviewed plan')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store ID for provisioning')
            ->addOption('profile', null, InputOption::VALUE_REQUIRED, 'destination or origin')
            ->addOption('fingerprint', null, InputOption::VALUE_REQUIRED, 'Fingerprint of the reviewed plan')
            ->addOption('standard-class', null, InputOption::VALUE_REQUIRED, 'Existing standard product tax class ID')
            ->addOption('reduced-class', null, InputOption::VALUE_REQUIRED, 'Existing reduced product tax class ID');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $rows = $this->csv->read((string)$input->getArgument('csv'));
            $store = $input->getOption('store');
            if ($store !== null) {
                if (!ctype_digit((string)$store) || (int)$store <= 0) {
                    throw new \InvalidArgumentException('Store must be a positive numeric ID.');
                }
                $profile = (string)$input->getOption('profile');
                $products = [];
                foreach (['standard', 'reduced'] as $type) {
                    $selected = $input->getOption($type . '-class');
                    if ($selected !== null) {
                        $products[$type] = $selected;
                    }
                }
                if ($input->getOption('apply')) {
                    $fingerprint = (string)$input->getOption('fingerprint');
                    if ($fingerprint === '') {
                        throw new \InvalidArgumentException('Supply the reviewed --fingerprint.');
                    }
                    $result = $this->provision->apply((int)$store, $rows, $profile, $fingerprint, $products);
                } else {
                    $result = $this->provision->plan((int)$store, $rows, $profile, $products);
                }
                $output->writeln(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                return 0;
            }
            if ($input->getOption('profile') !== null || $input->getOption('fingerprint') !== null || $input->getOption('standard-class') !== null || $input->getOption('reduced-class') !== null) {
                throw new \InvalidArgumentException('--profile, --fingerprint and product class options require --store.');
            }
            if (!$input->getOption('apply')) {
                $output->writeln('Dry run: no changes made. Review the country, type and percentage below.');
                foreach ($rows as $country => $values) {
                    foreach ($values as $type => $rate) {
                        $output->writeln(sprintf('%s %s %s%%', $country, $type, $rate));
                    }
                }
                $output->writeln('Use --apply to create or reuse matching dedicated classes, rates and rules.');

                return 0;
            }
            foreach ($this->installerFactory->create()->apply($rows) as $mapping) {
                $output->writeln(sprintf('%s %s %s%%: customer class %d, product class %d, rate %d, rule %d', $mapping['country'], $mapping['type'], $mapping['rate'], $mapping['customer_class_id'], $mapping['product_class_id'], $mapping['rate_id'], $mapping['rule_id']));
            }

            return 0;
        } catch (\Throwable $e) {
            $output->writeln('<error>VAT setup failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</error>');

            return 1;
        }
    }
}
