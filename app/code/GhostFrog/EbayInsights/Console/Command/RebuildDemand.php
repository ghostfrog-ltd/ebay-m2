<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Console\Command;

use GhostFrog\EbayInsights\Model\Demand\Rebuild;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RebuildDemand extends Command
{
    public function __construct(private readonly Rebuild $rebuild)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ghostfrog:insights:rebuild-demand')
            ->setDescription('Rebuild the Repeat Demand report now');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $started = microtime(true);
        $rows = $this->rebuild->full();
        if ($rows === null) {
            $output->writeln('<comment>Another rebuild is running.</comment>');
            return Command::SUCCESS;
        }
        $output->writeln(sprintf('<info>Rebuilt %d rows in %.1fs.</info>', $rows, microtime(true) - $started));
        return Command::SUCCESS;
    }
}
