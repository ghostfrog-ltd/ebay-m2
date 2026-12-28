<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Removal;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;

class RemovalTest extends TestCase
{
    private const DRAFT = ['status' => 'images', 'published_url' => null, 'published_at' => null, 'working_title' => 'The courier'];

    public function testDeletesTheEpisodeItsScenesAndItsFiles(): void
    {
        [$removal, $db, $episodes, $jobs, $scenes, $folder] = $this->removal(self::DRAFT);
        // Scene 4 has a clip that another episode shows.
        $episodes->method('uses')->willReturnCallback(static fn(string $path): bool => $path === 'ghostfrog_youtube/scenes/4/');
        $jobs->expects(self::once())->method('cancel')->with(9);
        $episodes->expects(self::once())->method('delete')->with(9);
        $db->expects(self::once())->method('commit');
        $scenes->expects(self::once())->method('delete')->with(3);
        $folder->expects(self::once())->method('deleteEpisode')->with(9);
        self::assertSame('The courier', $removal->remove(9));
    }

    /** @dataProvider published */
    public function testLeavesPublishedOnesAlone(array $change): void
    {
        [$removal, , $episodes, $jobs, , $folder] = $this->removal($change + self::DRAFT);
        $jobs->expects(self::never())->method('cancel');
        $episodes->expects(self::never())->method('delete');
        $folder->expects(self::never())->method('deleteEpisode');
        $this->expectException(InvalidArgumentException::class);
        $removal->remove(9);
    }

    public static function published(): array
    {
        return ['published' => [['status' => 'published']], 'reviewed' => [['status' => 'reviewed']],
            'opened again' => [['status' => 'final', 'published_url' => 'https://www.youtube.com/watch?v=x']]];
    }

    public function testKeepsEverythingWhenAnotherEpisodeUsesItsPictures(): void
    {
        [$removal, $db, $episodes, , $scenes, $folder] = $this->removal(self::DRAFT);
        $episodes->method('uses')->willReturn(true);
        $db->expects(self::once())->method('rollBack');
        $db->expects(self::never())->method('commit');
        $scenes->expects(self::never())->method('delete');
        $folder->expects(self::never())->method('deleteEpisode');
        $this->expectException(InvalidArgumentException::class);
        $removal->remove(9);
    }

    private function removal(array $episode): array
    {
        $db = $this->createMock(AdapterInterface::class);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $episodes = $this->createMock(Episodes::class);
        $episodes->method('get')->willReturn($episode);
        $scenes = $this->createMock(Scenes::class);
        $scenes->method('of')->willReturn([3, 4]);
        $jobs = $this->createMock(Jobs::class);
        $folder = $this->createMock(Folder::class);
        return [new Removal($resource, $episodes, $jobs, $scenes, $folder), $db, $episodes, $jobs, $scenes, $folder];
    }
}
