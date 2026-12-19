<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Console\Command;

use GhostFrog\Youtube\Model\Collector;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Status;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Collect extends Command
{
    private const JOBS = ['daily', 'uploads', 'stats'];

    public function __construct(
        private readonly Collector $collector,
        private readonly Config $config,
        private readonly Status $status
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ghostfrog:youtube:collect')
            ->setDescription('Collect from YouTube now instead of waiting for cron')
            ->addArgument('job', InputArgument::OPTIONAL, 'daily (everything, the first run), uploads or stats', 'daily');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $job = (string)$input->getArgument('job');
        if (!in_array($job, self::JOBS, true)) {
            $output->writeln('<error>Choose daily, uploads or stats.</error>');
            return Command::INVALID;
        }
        if (!$this->config->canCollect()) {
            $output->writeln('<comment>Collecting is off or there is no API key. Add it under GhostFrog, YouTube, '
                . 'Configuration.</comment>');
            return Command::FAILURE;
        }
        $summary = $this->collector->$job();
        if ($summary === null) {
            $last = $this->status->last($job);
            $output->writeln('<error>' . (($last['failed'] ?? false) ? $last['summary'] : 'Another run is busy.') . '</error>');
            return Command::FAILURE;
        }
        $output->writeln('<info>' . $summary . '</info>');
        return Command::SUCCESS;
    }
}
