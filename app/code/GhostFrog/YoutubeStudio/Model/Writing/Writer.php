<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use GhostFrog\Youtube\Model\Claude\Client;
use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Workflow;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/** Claude's two jobs for an episode: the script with its sources, then the shot list for the approved script. */
class Writer
{
    public function __construct(
        private readonly Episodes $episodes,
        private readonly Client $claude,
        private readonly Config $config,
        private readonly Jobs $jobs,
        private readonly Styles $styles,
        private readonly LoggerInterface $logger
    ) {
    }

    public function runWaiting(): void
    {
        foreach ([Workflow::WRITING => $this->script(...), Workflow::PLANNING => $this->shots(...)] as $step => $work) {
            foreach ($this->episodes->waiting($step) as $id) {
                try {
                    $work($this->episodes->get($id));
                } catch (Throwable $error) {
                    $this->logger->warning("GhostFrog YouTube Studio episode $id: " . $error->getMessage());
                    $this->episodes->failed($id, $step, $error->getMessage());
                }
            }
        }
    }

    private function script(array $episode): void
    {
        $story = Workflow::spoken($episode['kind']);
        $words = $this->config->words($episode);
        $result = $story
            ? $this->spoken($episode, $words)
            : $this->claude->ask('script', ScriptPrompt::SYSTEM, ScriptPrompt::question($episode, $words, $this->config->voiceNotes()),
                ScriptPrompt::schema(), $this->config->searches());
        $answer = $result['answer'];
        $lines = $story ? (array)($answer['lines'] ?? []) : [];
        $narration = $story ? Lines::write($lines) : trim((string)($answer['narration'] ?? ''));
        if ($narration === '') {
            throw new RuntimeException('Claude wrote no narration.');
        }
        $this->episodes->move((int)$episode['episode_id'], Workflow::WRITING, Workflow::SCRIPT, [
            'script' => $narration,
            'cast_list' => $story ? Lines::cast((array)($answer['cast'] ?? []), Lines::parse($narration), $this->config->voice()) : [],
            'sources' => ScriptPrompt::sources((array)($answer['claims'] ?? []), $result['found']),
            'script_notes' => ['titles' => $answer['titles'] ?? [], 'description' => $answer['description'] ?? '',
                'tags' => $answer['tags'] ?? [], 'thumbnail_text' => $answer['thumbnail_text'] ?? '',
                'notes' => $answer['notes'] ?? ''],
            'feedback' => null,
        ]);
    }

    /** The writer's script, then the editor's changes to it. */
    private function spoken(array $episode, int $words): array
    {
        $result = $this->claude->ask('story', StoryPrompt::writer($this->config->prompt('writer_prompt', $episode), $this->config->examples()),
            StoryPrompt::script($episode, $words), StoryPrompt::scriptSchema(), $this->config->searches());
        $editor = $this->config->prompt('editor_prompt', $episode);
        // When the maker says what to change, that is what changes, and nobody tidies up after them.
        if (trim($editor) === '' || trim((string)$episode['feedback']) !== '' || ($result['answer']['lines'] ?? []) === []) {
            return $result;
        }
        $edited = $this->claude->ask('story edit', StoryPrompt::editor($editor), StoryPrompt::edit($episode, $result['answer'], $words),
            StoryPrompt::editSchema())['answer'];
        if (($edited['lines'] ?? []) !== []) {
            $result['answer']['lines'] = $edited['lines'];
        }
        $this->logger->info('GhostFrog YouTube Studio episode ' . $episode['episode_id'] . ' script edit', ['marked' => $edited['marked'] ?? []]);
        return $result;
    }

    private function shots(array $episode): void
    {
        $id = (int)$episode['episode_id'];
        if (Workflow::spoken($episode['kind'])) {
            $lines = Lines::parse((string)$episode['script']);
            $pieces = Lines::pieces($lines);
            $episode['cast_list'] = Lines::cast($episode['cast_list'], $lines, $this->config->voice());
            $result = $this->claude->ask('story shots', StoryPrompt::planner($this->config->prompt('shots_prompt', $episode)), StoryPrompt::shots($episode, $pieces), StoryPrompt::shotSchema());
            $this->planned($id, StoryShots::build((array)($result['answer']['shots'] ?? []), $pieces, $episode['cast_list'], $this->config->voice()),
                ['cast_list' => $episode['cast_list'], 'style_words' => mb_substr(trim((string)($result['answer']['style'] ?? '')), 0, 1000) ?: null]);
            return;
        }
        $sentences = Sentences::split((string)$episode['script']);
        $stickmen = !$this->styles->get((string)$episode['look'])['pictures'];
        $result = $this->claude->ask('shots', ShotPrompt::system($stickmen), ShotPrompt::question($episode, $sentences),
            ShotPrompt::schema($stickmen));
        $shots = ShotList::build((array)($result['answer']['shots'] ?? []), $sentences, count($episode['sources']), $stickmen);
        $this->planned($id, $shots);
    }

    private function planned(int $id, array $shots, array $more = []): void
    {
        // The shots are new, so pictures for the old ones no longer fit.
        if ($this->episodes->move($id, Workflow::PLANNING, Workflow::DRAWING, ['shot_list' => $shots, 'feedback' => null] + $more)) {
            $this->episodes->clearPictures($id);
            $this->jobs->draw($id);
        }
    }
}
