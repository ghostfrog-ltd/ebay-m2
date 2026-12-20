<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use InvalidArgumentException;
use Magento\Framework\FlagManager;

/**
 * The drawing styles an episode can have, and the usual one. They are in a file the renderer reads too, so what a
 * style is stays in one place. An episode keeps its style in the "look" column.
 */
class Styles
{
    public const FIRST = 'explainer';
    private const FILE = __DIR__ . '/../renderer/ghostfrog_renderer/styles.json';
    private const USUAL = 'ghostfrog_youtubestudio_usual_style';
    private ?array $styles = null;

    public function __construct(private readonly FlagManager $flags)
    {
    }

    /**
     * @return array<string, array{name: string, about: string, suits: string, watch: string, pictures: bool, prompt: string,
     *     avoid: string, real: bool}> pictures: drawn by Draw Things, not by code. real: looks real, which YouTube wants told.
     */
    public function all(): array
    {
        return $this->styles ??= array_map(static fn(array $style): array => $style + ['real' => false],
            json_decode((string)file_get_contents(self::FILE), true, 8, JSON_THROW_ON_ERROR));
    }

    /** A style by its key. One that no longer exists falls back to the first we had. */
    public function get(string $key): array
    {
        return $this->all()[$key] ?? $this->all()[self::FIRST];
    }

    /** The key asked for when there is such a style, or the usual one. */
    public function pick(string $key): string
    {
        return isset($this->all()[$key]) ? $key : $this->usual();
    }

    public function usual(): string
    {
        $key = (string)$this->flags->getFlagData(self::USUAL);
        return isset($this->all()[$key]) ? $key : self::FIRST;
    }

    /** @return string The style's name. */
    public function makeUsual(string $key): string
    {
        if (!isset($this->all()[$key])) {
            throw new InvalidArgumentException('Choose a style.');
        }
        $this->flags->saveFlag(self::USUAL, $key);
        return $this->all()[$key]['name'];
    }
}
