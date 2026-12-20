<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model\Ideas;

use GhostFrog\Ebay\Api\SlackInterface;
use GhostFrog\Youtube\Model\Claude\Client;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Demo;
use GhostFrog\Youtube\Model\Ideas\Reports;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Videos;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ReportsTest extends TestCase
{
    #[TestWith([true, false, false])]
    #[TestWith([false, true, false])]
    #[TestWith([false, false, true])]
    public function testIdeasNeedApprovalUnlessTheChannelsAreMadeUp(bool $needed, bool $approved, bool $demo): void
    {
        $config = $this->createStub(Config::class);
        $config->method('amendmentAccepted')->willReturn($approved);
        $channels = $this->createStub(Demo::class);
        $channels->method('loaded')->willReturn($demo);
        $reports = new Reports($this->createStub(ResourceConnection::class), $this->createStub(Niches::class),
            $this->createStub(Videos::class), $this->createStub(Client::class), $config, $channels,
            $this->createStub(SlackInterface::class), new NullLogger());
        self::assertSame($needed, $reports->needApproval());
    }
}
