<?php

declare(strict_types=1);

namespace KramKit\EuVat\Console;

use KramKit\EuVat\Model\Review\QueueFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ReviewCommand extends Command
{
    private $factory;

    public function __construct(QueueFactory $factory)
    {
        $this->factory = $factory;
        parent::__construct();
    }

    protected function configure()
    {
        $this->setName('kramkit:vat:review')->setDescription('Enroll or review customer addresses')->addArgument('store', InputArgument::REQUIRED, 'Store ID')->addOption('enroll', null, InputOption::VALUE_NONE, 'Enroll existing addresses in this store');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = (string)$input->getArgument('store');
        if (!preg_match('/\A[1-9][0-9]*\z/D', $store)) {
            $output->writeln('<error>Provide a positive store ID.</error>');

            return 1;
        }

        try {
            $queue = $this->factory->create();
            if ($input->getOption('enroll')) {
                $output->writeln('Enrolled: ' . $queue->enrollExisting((int)$store));
            } else {
                $r = $queue->run((int)$store);
                $output->writeln('Processed: ' . $r['processed'] . '; failed: ' . $r['failed']);
                if ($r['failed']) {
                    return 1;
                }
            }

return 0;
        } catch (\Throwable $e) {
            $output->writeln('<error>Review failed.</error>');

            return 1;
        }
    }
}
