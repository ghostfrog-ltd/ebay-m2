<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Actions;
use GhostFrog\YoutubeStudio\Model\Gate;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\UploadPack;
use GhostFrog\YoutubeStudio\Model\Workflow;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class WorkflowTest extends TestCase
{
    public function testTheWholeWayThrough(): void
    {
        $status = Workflow::SCRIPT;
        foreach (['generate', 'approve_images', null, 'approve_final', 'publish',
            'review'] as $action) {
            $status = $action === null ? Workflow::finished($status) : Workflow::apply($status, $action);
        }
        self::assertSame(Workflow::REVIEWED, $status);
    }

    /** The plan's rule: nothing reaches upload without a person approving the script, pictures and video. */
    public function testWorkNeverFinishesPastACheckpoint(): void
    {
        foreach (Workflow::WORKING as $status) {
            $next = Workflow::finished($status);
            self::assertNotContains($next, [Workflow::READY, Workflow::PUBLISHED, Workflow::RENDERING]);
        }
        foreach ([Workflow::TOPIC, Workflow::SCRIPT, Workflow::IMAGES, Workflow::FINAL, Workflow::READY] as $checkpoint) {
            try {
                Workflow::finished($checkpoint);
                self::fail("$checkpoint moved on by itself.");
            } catch (InvalidArgumentException) {
                self::assertNotContains($checkpoint, Workflow::WORKING);
            }
        }
    }

    public function testADraftStillStopsForApproval(): void
    {
        $status = Workflow::finished(Workflow::apply(Workflow::IMAGES, 'draft'));
        self::assertSame(Workflow::FINAL, $status);
        self::assertTrue(Workflow::can($status, 'back_to_images'));
    }

    /** Published by mistake, or to be done better: it goes through approval and upload again. */
    public function testAPublishedVideoCanBeChanged(): void
    {
        self::assertSame(Workflow::FINAL, Workflow::apply(Workflow::PUBLISHED, 'reopen'));
        self::assertSame(Workflow::FINAL, Workflow::apply(Workflow::REVIEWED, 'reopen'));
        self::assertFalse(Workflow::can(Workflow::READY, 'reopen'));
    }

    public function testAStaleButtonIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Workflow::apply(Workflow::RENDERING, 'approve_script');
    }

    public function testGateNeedsEnjoymentAndAStandout(): void
    {
        $reviews = static fn(array $enjoyed, array $viewed): array => array_map(static fn($e, $v): array =>
            ['enjoyed' => $e, 'average_viewed' => $v], $enjoyed, $viewed);
        $good = Gate::check($reviews([4, 4, 3, 5, 4, 4], [30, 32, 31, 45, 29, 30]));
        self::assertTrue($good['go']);
        self::assertSame(1.5, $good['standout']);
        self::assertFalse(Gate::check($reviews([2, 2, 3, 2, 3, 2], [30, 32, 31, 45, 29, 30]))['go']);
        self::assertFalse(Gate::check($reviews([4, 4, 4, 4, 4, 4], [30, 32, 31, 33, 29, 30]))['go']);
        self::assertNull(Gate::check($reviews([4, 4, 4], [30, 60, 31]))['go']);
        self::assertNull(Gate::check([])['go']);
    }

    public function testDescriptionListsEachSourceOnce(): void
    {
        $source = static fn(string $title, string $url): array => ['title' => $title, 'url' => $url, 'claim' => 'c', 'found' => true];
        // YouTube refuses angle brackets.
        self::assertSame("What it is.\n\nSources:\n- A: https://a.test/1\n- https://b.test: https://b.test\n\nFooter",
            UploadPack::description(['script_notes' => ['description' => 'What <it> is.'], 'sources' => [$source('A', 'https://a.test/1'),
                $source('A again', 'https://a.test/1'), $source('', 'https://b.test'), $source('None', '')]], ' Footer '));
        self::assertSame('one, two', UploadPack::tags(['one', 'two', str_repeat('x', 500)]));
        $episode = ['script_notes' => ['description' => 'Made.', 'tags' => ['one']], 'sources' => []];
        $typed = ['script_notes' => UploadPack::typed($episode, ['description' => " Mine <3\r\nTwo ", 'tags' => 'one'], 'Foot')] + $episode;
        self::assertSame("Mine 3\nTwo", UploadPack::description($typed, 'Foot'));
        self::assertSame(['description'], array_keys($typed['script_notes']['upload']));
        self::assertEquals($typed['script_notes'], UploadPack::typed($typed, [], 'Foot'));
        self::assertEquals($episode['script_notes'], UploadPack::typed($typed, ['description' => '', 'tags' => ''], 'Foot'));
    }

    public function testOnlyFilesInTheEpisodesOwnFolderAreAccepted(): void
    {
        self::assertTrue(Folder::inside('ghostfrog_youtube/episodes/7/render/video.mp4', 7));
        self::assertFalse(Folder::inside('ghostfrog_youtube/episodes/70/render/video.mp4', 7));
        self::assertFalse(Folder::inside('ghostfrog_youtube/episodes/7/../8/video.mp4', 7));
        self::assertFalse(Folder::inside('ghostfrog_youtube/episodes/7/a b.mp4', 7));
    }

    public function testPublishedLinkIsTidiedAndChecked(): void
    {
        foreach (['https://youtu.be/abcdefghijk?si=x', 'https://www.youtube.com/shorts/abcdefghijk', 'https://m.youtube.com/watch?v=abcdefghijk&t=3'] as $url) {
            self::assertSame('https://www.youtube.com/watch?v=abcdefghijk', Actions::videoUrl($url));
        }
        $this->expectException(InvalidArgumentException::class);
        Actions::videoUrl('https://example.com/abcdefghijk');
    }
}
