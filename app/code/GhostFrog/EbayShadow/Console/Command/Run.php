<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Console\Command;

use GhostFrog\EbayShadow\Model\Advance;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\ShadowList\Builder as ShadowList;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/** Runs shadow jobs by hand: list, decide, advance, or all. They never call eBay. */
class Run extends Command
{
    public function __construct(
        private readonly State $state,
        private readonly Decisions $decisions,
        private readonly Advance $advance,
        private readonly ShadowList $list
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ghostfrog:shadow:run')
            ->setDescription('Run GhostFrog shadow trading jobs (simulated; never bids or buys)')
            ->addArgument('job', InputArgument::OPTIONAL, 'list, decide, advance or all', 'all')
            ->addOption('shadow', null, InputOption::VALUE_REQUIRED, 'Only this Shadow ID (decide)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->state->setAreaCode(Area::AREA_CRONTAB);
        } catch (Throwable) {
        }
        $job = (string)$input->getArgument('job');
        if (in_array($job, ['list', 'all'], true)) {
            $output->writeln('list: ' . json_encode($this->list->run()));
        }
        if (in_array($job, ['decide', 'all'], true)) {
            $shadow = $input->getOption('shadow');
            foreach ($this->decisions->run($shadow === null ? null : (int)$shadow) as $id => $counts) {
                $output->writeln("decide Shadow $id: " . json_encode($counts));
            }
        }
        if (in_array($job, ['advance', 'all'], true)) {
            $output->writeln('advance: ' . json_encode($this->advance->run()));
        }
        return self::SUCCESS;
    }
}
