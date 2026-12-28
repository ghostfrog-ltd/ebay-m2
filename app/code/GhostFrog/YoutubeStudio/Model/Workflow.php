<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use InvalidArgumentException;

/**
 * An episode's steps. It stops at every checkpoint until a person presses a button; nothing goes from topic to
 * upload by itself. Pure, for tests.
 */
final class Workflow
{
    public const LONG = 'long';
    public const SHORT = 'short';

    /** One narrator explaining; or, in short and quickly cut shots, characters talking or one voice over the pictures. */
    public const EXPLAINER = 'explainer';
    public const STORY = 'story';
    public const VOICE = 'voice';
    /** Who makes the pictures: the model on the Mac, or you, in Midjourney or anything else. */
    public const MAC = 'mac';
    public const OWN = 'own';
    /** Seconds. YouTube takes a Short of up to 3 minutes; this leaves room for the pauses. */
    public const LONGEST_SHORT = 170;
    public const LONGEST = 1200;

    public const TOPIC = 'topic';
    public const WRITING = 'writing';
    public const SCRIPT = 'script';
    public const PLANNING = 'planning';
    public const DRAWING = 'drawing';
    public const IMAGES = 'images';
    public const RENDERING = 'rendering';
    public const FINAL = 'final';
    public const READY = 'ready';
    public const PUBLISHED = 'published';
    public const REVIEWED = 'reviewed';
    public const DROPPED = 'dropped';

    /** Steps done by Claude or the renderer. The rest wait for a person. */
    public const WORKING = [self::WRITING, self::PLANNING, self::DRAWING, self::RENDERING];

    /** Steps where the script can be worked on. */
    public const SCRIPTING = [self::SCRIPT, self::IMAGES, self::FINAL];

    /** What a person can do: action => [from steps, to step]. */
    private const ACTIONS = [
        'approve_script' => [self::SCRIPTING, self::PLANNING],
        'generate' => [self::SCRIPTING, self::IMAGES],
        'redo_shots' => [[self::IMAGES], self::PLANNING],
        'redraw' => [[self::IMAGES], self::DRAWING],
        // The steps of the clips on the Video tab.
        'starts' => [[self::IMAGES], self::DRAWING],
        'rough' => [[self::IMAGES], self::DRAWING],
        'full' => [[self::IMAGES], self::DRAWING],
        'whole' => [[self::IMAGES], self::DRAWING],
        'redo_clips' => [[self::IMAGES], self::DRAWING],
        'approve_images' => [[self::IMAGES], self::RENDERING],
        'draft' => [[self::IMAGES], self::RENDERING],
        'back_to_script' => [[self::PLANNING, self::DRAWING, self::IMAGES, self::FINAL], self::SCRIPT],
        'back_to_images' => [[self::DRAWING, self::RENDERING, self::FINAL, self::READY], self::IMAGES],
        'rerender' => [[self::FINAL], self::RENDERING],
        // The sound, once the pictures and the voices are made.
        'finish' => [[self::FINAL], self::RENDERING],
        'back_to_mixer' => [[self::RENDERING], self::FINAL],
        'approve_final' => [[self::FINAL], self::READY],
        'publish' => [[self::READY], self::PUBLISHED],
        // Out already, but to be changed and put up again.
        'reopen' => [[self::PUBLISHED, self::REVIEWED], self::FINAL],
        'review' => [[self::PUBLISHED, self::REVIEWED], self::REVIEWED],
        'drop' => [[self::TOPIC, self::WRITING, self::SCRIPT, self::PLANNING, self::DRAWING, self::IMAGES,
            self::RENDERING, self::FINAL, self::READY], self::DROPPED],
        'restore' => [[self::DROPPED], self::SCRIPT],
    ];

    /** What finishes by itself: working step => checkpoint it stops at. Planning goes on to the pictures. */
    private const FINISHED = [
        self::WRITING => self::SCRIPT, self::PLANNING => self::DRAWING, self::DRAWING => self::IMAGES,
        self::RENDERING => self::FINAL,
    ];

    /** The steps shown along the top of an episode: label => the statuses it covers. */
    public const STEPS = [
        'Topic' => [self::TOPIC],
        'Script' => [self::WRITING, self::SCRIPT],
        'Scenes' => [self::PLANNING, self::DRAWING, self::IMAGES],
        'Video' => [self::RENDERING, self::FINAL],
        'Upload' => [self::READY],
        'Review' => [self::PUBLISHED, self::REVIEWED],
    ];

    /** Whether a kind of video is written for people to say, not to explain something. */
    public static function spoken(string $kind): bool
    {
        return in_array($kind, [self::STORY, self::VOICE], true);
    }

    public static function apply(string $status, string $action): string
    {
        [$from, $to] = self::ACTIONS[$action] ?? throw new InvalidArgumentException('Unknown action.');
        if (!in_array($status, $from, true)) {
            throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
        }
        return $to;
    }

    public static function can(string $status, string $action): bool
    {
        return in_array($status, self::ACTIONS[$action][0] ?? [], true);
    }

    public static function finished(string $status): string
    {
        return self::FINISHED[$status] ?? throw new InvalidArgumentException('Nothing is running for this episode.');
    }

    public static function label(string $status, bool $failed = false): string
    {
        if ($failed && in_array($status, self::WORKING, true)) {
            return 'Stopped, needs you';
        }
        return [
            self::TOPIC => 'Write the script', self::WRITING => 'Claude is writing', self::SCRIPT => 'Write the script',
            self::PLANNING => 'Claude is planning shots', self::DRAWING => 'The Mac is working', self::IMAGES => 'Pick the pictures',
            self::RENDERING => 'Making the video', self::FINAL => 'Approve the video', self::READY => 'Ready to upload',
            self::PUBLISHED => 'Published, review it', self::REVIEWED => 'Done', self::DROPPED => 'Dropped',
        ][$status] ?? $status;
    }
}
