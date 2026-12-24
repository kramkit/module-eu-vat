<?php

declare(strict_types=1);

namespace KramKit\EuVat\Console;

use KramKit\EuVat\Model\Alerts\DispatcherFactory;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class AlertsCommand extends Command
{
    public function __construct(private DispatcherFactory $dispatcher, private StoreManagerInterface $stores)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:vat:alerts')->setDescription('Inspect VAT review delivery or send one store digest')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store view ID')
            ->addOption('send', null, InputOption::VALUE_NONE, 'Send up to 25 due orders to the configured mailbox')
            ->addOption('retry-failed', null, InputOption::VALUE_NONE, 'Requeue failed orders before sending. Requires --send.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = filter_var($input->getOption('store'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $store = $id ? ($this->stores->getStores()[$id] ?? null) : null;
        if (!$store || !$store->isActive() || ($input->getOption('retry-failed') && !$input->getOption('send'))) {
            $output->writeln('<error>Specify an active --store ID and use --retry-failed only with --send.</error>');
            return Command::INVALID;
        }
        $dispatcher = $this->dispatcher->create();
        if ($input->getOption('send')) {
            $count = $dispatcher->process($id, (bool)$input->getOption('retry-failed'));
            $output->writeln(sprintf('Orders included in this delivery: %d', $count));
        }
        $output->writeln(json_encode($dispatcher->counts($id), JSON_THROW_ON_ERROR));

        return Command::SUCCESS;
    }
}
