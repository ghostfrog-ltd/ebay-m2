<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Console\Command;

use GhostFrog\Ebay\Model\Research\Snapshots;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ResearchSnapshot extends Command
{
    public function __construct(private readonly Snapshots $snapshots)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ghostfrog:ebay:research:snapshot')
            ->setDescription('Take today\'s Browse getItem snapshot of research listings not yet read today')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Most listings to read in this run')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what is due without calling eBay');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = $input->getOption('limit');
        $result = $this->snapshots->run(
            $limit === null ? null : max(1, (int)$limit),
            (bool)$input->getOption('dry-run')
        );
        $output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        return in_array($result['status'], ['ran', 'preview'], true) ? self::SUCCESS : self::FAILURE;
    }
}
