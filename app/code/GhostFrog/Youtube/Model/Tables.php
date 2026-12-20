<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

/** Table names and the values used in them. */
final class Tables
{
    public const NICHE = 'ghostfrog_yt_niche';
    public const CHANNEL = 'ghostfrog_yt_channel';
    public const VIDEO = 'ghostfrog_yt_video';
    public const SNAPSHOT = 'ghostfrog_yt_video_snapshot';
    public const BASELINE = 'ghostfrog_yt_channel_baseline';
    public const SCORE = 'ghostfrog_yt_score';
    public const POPULAR = 'ghostfrog_yt_popular';
    public const IDEA_REPORT = 'ghostfrog_yt_idea_report';

    public const SEED = 'seed';
    public const DISCOVERED = 'discovered';
    /** Made-up channels for trying the pages out. Never sent to the YouTube API. */
    public const DEMO = 'demo';

    public const ACTIVE = 'active';
    public const PAUSED = 'paused';
    /** Not wanted: its videos are removed and discovery will not add it again. */
    public const EXCLUDED = 'excluded';
    /** No longer on YouTube. */
    public const GONE = 'gone';
}
