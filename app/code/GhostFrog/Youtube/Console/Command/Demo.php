<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Console\Command;

use GhostFrog\Youtube\Model\Demo as DemoData;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Demo extends Command
{
    public function __construct(private readonly DemoData $demo)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('ghostfrog:youtube:demo')
            ->setDescription('Load made-up YouTube channels to try the pages out, or remove them')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Remove the demo channels');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('remove')) {
            $this->demo->remove();
            $output->writeln('<info>Demo channels removed.</info>');
        } else {
            $output->writeln('<info>' . $this->demo->load() . ' demo videos loaded.</info>');
        }
        return Command::SUCCESS;
    }
}
