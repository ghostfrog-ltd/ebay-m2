<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\Youtube\Model\Claude\Client;
use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;
use RuntimeException;

/** The one 3D scene of an episode: makes it from the storyboard, and changes it by what a person says. */
class Films
{
    /** Marks an episode's film among the scenes, in the place of a shot. */
    public const SHOT = 'film';
    private const LOCK = 'ghostfrog_youtubestudio_film_';
    private const MOST_TALK = 60;
    /** Shots in one answer. */
    private const AT_ONCE = 3;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Episodes $episodes,
        private readonly Folder $folder,
        private readonly Client $claude,
        private readonly LockManagerInterface $lock,
        private readonly Config $config
    ) {
    }

    /** @return array{film: array, talk: list<array>, scenes: list<array>} What there is; empty before it is made. */
    public function get(array $episode): array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->table())->where('episode_id = ?', $episode['episode_id'])->where('shot_id = ?', self::SHOT)) ?: [];
        $film = (array)json_decode((string)($row['scene'] ?? ''), true);
        return ['film' => $film, 'talk' => (array)json_decode((string)($row['talk'] ?? ''), true),
            'scenes' => Film::scenes($film, self::shots($episode), $episode['format'] !== Workflow::SHORT)];
    }

    /**
     * Makes the film from the storyboard, or the rest of it if it stopped part way: first the places and people, then a few shots at a time, each kept
     * as soon as it is there.
     *
     * @return array As get() gives it.
     */
    public function make(int $episodeId, bool $again): array
    {
        return $this->alone($episodeId, function (array $episode, array $shots, bool $wide) use ($episodeId, $again): array {
            ['film' => $film, 'talk' => $talk] = $again ? ['film' => [], 'talk' => []] : $this->get($episode);
            $board = $this->storyboard($episode, $shots);
            if (($film['sets'] ?? []) === []) {
                $answer = $this->ask($episode, FilmPrompt::places($shots, $wide), array_values($board));
                $film = Film::merge([], ['shots' => []] + $answer);
                $talk = [['who' => 'claude', 'text' => trim((string)$answer['note']) ?: 'Done.']];
                $this->save($episodeId, $film, $talk);
            }
            $made = array_column(Film::scenes($film, $shots, $wide), 'id');
            $left = array_values(array_filter($shots, static fn(array $shot): bool => !in_array($shot['id'], $made, true)));
            foreach (array_chunk($left, self::AT_ONCE) as $few) {
                $film = Film::merge($film, $this->ask($episode, FilmPrompt::block($film, $few, $wide), array_values(array_intersect_key($board, array_flip(array_column($few, 'id'))))));
                $this->save($episodeId, $film, $talk);
            }
            return $this->get($episode);
        });
    }

    /**
     * Has Claude compare its shots with the pictures and put right what does not match.
     *
     * @param array<string, string> $sheets Shot IDs joined by commas => a JPEG of those shots, each as picture, start and end.
     * @return array As get() gives it.
     */
    public function check(int $episodeId, array $sheets): array
    {
        return $this->alone($episodeId, function (array $episode, array $shots, bool $wide) use ($episodeId, $sheets): array {
            ['film' => $film, 'talk' => $talk] = $this->get($episode);
            foreach ($sheets as $ids => $sheet) {
                $these = array_values(array_filter($shots, static fn(array $shot): bool => in_array($shot['id'], explode(',', (string)$ids), true)));
                if ($these === []) {
                    continue;
                }
                $answer = $this->claude->ask('film check', FilmPrompt::system($this->instructions($episode)), FilmPrompt::check($film, $these, $wide), FilmPrompt::schema(), 0, [
                    ['label' => 'Shots ' . strtoupper((string)$ids) . ', from the top left, left to right.', 'media_type' => 'image/jpeg', 'data' => base64_encode($sheet)]], 'medium')['answer'];
                $film = Film::merge($film, $answer);
                $talk[] = ['who' => 'claude', 'text' => trim((string)$answer['note']) ?: 'Done.'];
                $this->save($episodeId, $film, $talk);
            }
            return $this->get($episode);
        });
    }

    /** For when an episode gets other scenes. */
    public function forget(int $episodeId): void
    {
        $this->resource->getConnection()->delete($this->table(), ['episode_id = ?' => $episodeId, 'shot_id = ?' => self::SHOT]);
    }

    /** Changes the film. @return array As get() gives it. */
    public function tell(int $episodeId, string $words): array
    {
        return $this->alone($episodeId, function (array $episode, array $shots, bool $wide) use ($episodeId, $words): array {
            $words = mb_substr(trim($words), 0, 4000);
            ['film' => $film, 'talk' => $talk] = $this->get($episode);
            if ($words === '' || ($film['shots'] ?? []) === []) {
                throw new InvalidArgumentException($words === '' ? 'Say what to change.' : 'Make the 3D scene first.');
            }
            $talk[] = ['who' => 'you', 'text' => $words];
            $answer = $this->ask($episode, FilmPrompt::question($film, $shots, $talk, $wide));
            $this->save($episodeId, Film::merge($film, $answer), [...$talk, ['who' => 'claude', 'text' => trim((string)$answer['note']) ?: 'Done.']]);
            return $this->get($episode);
        });
    }

    private function ask(array $episode, string $question, array $pictures = []): array
    {
        return $this->claude->ask('film', FilmPrompt::system($this->instructions($episode)), $question, FilmPrompt::schema(), 0, $pictures, 'low')['answer'];
    }

    /** The maker's instructions, with the look this video was given. */
    private function instructions(array $episode): string
    {
        $look = trim((string)($episode['style_words'] ?? ''));
        return $this->config->prompt('film_prompt', $episode) . ($look === '' ? '' : "\n\nThe look of this video: " . $look);
    }

    /** One at a time, so two clicks are not paid for twice. */
    private function alone(int $episodeId, callable $work): array
    {
        if (!$this->lock->lock(self::LOCK . $episodeId, 0)) {
            throw new RuntimeException('Claude is still working on this. Give it a minute, then refresh the page.');
        }
        try {
            $episode = $this->episodes->get($episodeId);
            return $work($episode, self::shots($episode), $episode['format'] !== Workflow::SHORT);
        } finally {
            $this->lock->unlock(self::LOCK . $episodeId);
        }
    }

    /** Each shot with a picture, in order. @return list<array{id: string, seconds: float, said: string, picture: string, same_as: ?string}> */
    public static function shots(array $episode): array
    {
        $shots = [];
        foreach ($episode['shot_list'] as $i => $shot) {
            if ($shot['joined'] ?? false) {
                $shots[count($shots) - 1]['said'] = trim(($shots[count($shots) - 1]['said'] ?? '') . ' ' . $shot['narration']);
            } elseif (ShotList::needsImage($shot)) {
                $shots[] = ['id' => $shot['id'], 'seconds' => round(ShotList::seconds($episode['shot_list'], $i), 1), 'said' => $shot['narration'],
                    'picture' => $shot['image_prompt'], 'happens' => $shot['moves'] ?? '', 'same_as' => $shot['same_as'] ?? null];
            }
        }
        return $shots;
    }

    /** The pictures as Claude is shown them, each after what goes with it. @return array<string, array> Shot ID => its picture. */
    private function storyboard(array $episode, array $shots): array
    {
        $pictures = $this->episodes->pictures((int)$episode['episode_id']);
        $board = [];
        foreach ($shots as $shot) {
            $still = $shot['same_as'] === null ? ShotList::still($shot, $pictures) : null;
            if ($still !== null) {
                $board[$shot['id']] = ['label' => FilmPrompt::label($shot), 'media_type' => 'image/jpeg', 'data' => base64_encode($this->folder->small($still['path']))];
            }
        }
        return $board !== [] ? $board : throw new InvalidArgumentException('It is made from the pictures, and there are none yet.');
    }

    private function save(int $episodeId, array $film, array $talk): void
    {
        $db = $this->resource->getConnection();
        $json = static fn(array $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $data = ['scene' => $json($film), 'talk' => $json(array_slice($talk, -self::MOST_TALK)), 'updated_at' => gmdate('Y-m-d H:i:s')];
        if ($db->update($this->table(), $data, ['episode_id = ?' => $episodeId, 'shot_id = ?' => self::SHOT]) === 0) {
            $db->insert($this->table(), $data + ['name' => 'Episode ' . $episodeId, 'episode_id' => $episodeId, 'shot_id' => self::SHOT]);
        }
    }

    private function table(): string
    {
        return $this->resource->getTableName(Scenes::TABLE);
    }
}
