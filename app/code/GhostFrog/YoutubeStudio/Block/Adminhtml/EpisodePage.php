<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Ending;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\JobSpec;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Rendering\Mixer;
use GhostFrog\YoutubeStudio\Model\Rendering\Standing;
use GhostFrog\YoutubeStudio\Model\Rendering\Transitions;
use GhostFrog\YoutubeStudio\Model\Scene\Film;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\UploadPack;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\ClipJson;
use GhostFrog\YoutubeStudio\Model\Writing\ClipList;
use GhostFrog\YoutubeStudio\Model\Writing\Lines;
use GhostFrog\YoutubeStudio\Model\Writing\SceneJson;
use GhostFrog\YoutubeStudio\Model\Writing\Sentences;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;
use GhostFrog\YoutubeStudio\Model\Writing\StoryShots;
use InvalidArgumentException;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Button;
use Magento\Cms\Model\Wysiwyg\Config as WysiwygConfig;
use Magento\Framework\Data\Form\Element\Factory as ElementFactory;
use Magento\Framework\Data\FormFactory;

/** One episode at its current step. */
class EpisodePage extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::episode.phtml';
    private ?array $episode = null;
    /** What is wrong with the finished 3D scene in the folder. */
    private ?string $filmError = null;

    public function __construct(
        Context $context,
        private readonly Episodes $episodes,
        private readonly Jobs $jobs,
        private readonly Styles $styles,
        private readonly Folder $folder,
        private readonly Config $config,
        private readonly JobSpec $spec,
        private readonly Films $films,
        private readonly ElementFactory $elements,
        private readonly FormFactory $forms,
        private readonly WysiwygConfig $wysiwyg,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _prepareLayout()
    {
        $this->jobs->sync();
        try {
            $this->episode = $this->episodes->get((int)$this->getRequest()->getParam('id'));
            $this->filmError = $this->films->collect($this->episode);
            $this->pageConfig->getTitle()->prepend($this->episode['working_title']);
            if ($this->isStory() && $this->can('generate')) {
                $this->getToolbar()?->addChild('gfs_save', Button::class, ['label' => __('Save'), 'class' => 'secondary', 'id' => 'gfs_save']);
                $this->getToolbar()?->addChild('gfs_generate', Button::class, ['label' => __('Generate'), 'class' => 'primary', 'id' => 'gfs_generate']);
            }
        } catch (InvalidArgumentException) {
            $this->episode = null;
        }
        return parent::_prepareLayout();
    }

    public function episode(): ?array
    {
        return $this->episode;
    }

    /** @return array<string, array> */
    public function styles(): array
    {
        return $this->styles->all();
    }

    public function style(): array
    {
        return $this->styles->get((string)$this->episode['look']);
    }

    public function job(): ?array
    {
        return $this->jobs->latest((int)$this->episode['episode_id']);
    }

    /** @return array{off: bool, says: string} Whether the renderer is there, and what it is doing. */
    public function standing(array $job): array
    {
        return Standing::of($job, $this->folder->renderer());
    }

    public function startCommand(): string
    {
        return $this->folder->startCommand();
    }

    public function isStory(): bool
    {
        return Workflow::spoken($this->episode['kind']);
    }

    /** @return list<array> Each shot with its pictures, the prompt to make one elsewhere, and its 3D scene. */
    public function shots(): array
    {
        $id = (int)$this->episode['episode_id'];
        $pictures = $this->episodes->pictures($id);
        $still = $this->jobs->still($this->episode, $pictures);
        $movements = Film::movements($this->films->get($this->episode)['film']);
        $shown = [];
        foreach ($this->episode['shot_list'] as $shot) {
            $said = ['who' => $shot['who'] ?? '', 'text' => $shot['narration']];
            if (($shot['joined'] ?? false) && $shown !== []) {
                $shown[count($shown) - 1]['said'][] = $said;
                $shown[count($shown) - 1]['about'] += StoryShots::seconds($shot);
            } else {
                $shown[] = $shot + ['said' => [$said], 'about' => StoryShots::seconds($shot)];
            }
        }
        return array_map(fn(array $shot): array => $shot + ['needs_image' => ShotList::needsImage($shot), 'pictures' => $pictures[$shot['id']] ?? [],
            'shown' => ShotList::picked($shot, $pictures), 'start' => ShotList::still($shot, $pictures), 'still' => in_array($shot['id'], $still, true),
            'can_move' => ShotList::needsImage($shot) && ShotList::still($shot, $pictures) !== null, 'happens' => $movements[$shot['id']] ?? ($shot['moves'] ?? ''),
            'midjourney' => $this->spec->midjourney($shot, $this->episode)], $shown);
    }

    /** Where the work is, between the shots being planned and the video being made. */
    public function tab(): string
    {
        return $this->missing() !== [] ? 'Scenes' : 'Video';
    }

    /** @return list<array> Every clip of every scene, with what is made of it. */
    public function clips(): array
    {
        return ClipList::all($this->episode, $this->episodes->pictures((int)$this->episode['episode_id']));
    }

    /** The button for a stage, with how much is left and about how long it takes, or nothing when it is done. */
    public function stage(string $stage, array $clips, bool $main): string
    {
        $left = ClipList::left($clips, $stage);
        if ($left === []) {
            return '';
        }
        $minutes = $this->folder->minutes($stage, $left);
        $label = (string)match ($stage) {
            ClipList::STARTS => __('Make %1 starting pictures', count($left)),
            ClipList::ROUGH => __('Make %1 rough clips', count($left)),
            ClipList::WHOLE => __('Make %1 clips full size in one go', count($left)),
            default => __('Finish %1 clips at full size', count($left)),
        };
        return $this->button($stage, $label . match (true) {
            $minutes === null => '',
            $minutes < 90 => ', ' . __('about %1 minutes', $minutes),
            default => ', ' . __('about %1 hours', round($minutes / 60, 1)),
        }, $main ? 'action-primary' : 'action-secondary');
    }

    public function clipForMidjourney(array $clip): string
    {
        return $this->spec->clipForMidjourney($clip, $this->episode);
    }

    /** @return list<array> The people, the places and the style, with their pictures. */
    public function assets(): array
    {
        return Assets::all(['style_words' => $this->spec->style($this->episode)] + $this->episode, $this->episodes->pictures((int)$this->episode['episode_id']));
    }

    /** @return array{picture: string, clip: string} What goes on the end of prompts for Midjourney. */
    public function settings(): array
    {
        return JobSpec::settings($this->episode);
    }

    public function portrait(): string
    {
        return JobSpec::portrait($this->episode);
    }

    public function movementForMidjourney(array $clip): string
    {
        return $this->spec->movementForMidjourney($clip, $this->episode);
    }

    public function assetForMidjourney(array $asset): string
    {
        return $this->spec->assetForMidjourney($asset, $this->episode);
    }

    /** Pictures to give Midjourney with a prompt, so that people and places come out the same. @param string[] $shows */
    public function references(array $assets, array $shows, string $place, ?array $scene = null): string
    {
        $links = '';
        foreach ([...($scene === null ? [] : [['name' => (string)__('This scene'), 'key' => 'scene', 'picture' => $scene]]), ...Assets::in($assets, $shows, $place)] as $asset) {
            $url = $this->escapeUrl($this->folder->url($asset['picture']['path']));
            $file = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($asset['name'])), '-') . '.' . pathinfo($asset['picture']['path'], PATHINFO_EXTENSION);
            $links .= '<a href="' . $url . '" download="' . $this->escapeHtmlAttr($file) . '" title="' . $this->escapeHtmlAttr(__('Download %1', $asset['name'])) . '"><img src="' . $url . '" alt="" loading="lazy"/>'
                . $this->escapeHtml($asset['name']) . '</a>';
        }
        return $links === '' ? '' : '<div class="gfs-refs"><span>' . $this->escapeHtml(__('Give Midjourney these too:')) . '</span>' . $links . '</div>';
    }

    public function isOutdated(array $clip): bool
    {
        return ClipList::outdated($clip);
    }

    public function isRough(array $clip): bool
    {
        return ClipList::rough($clip);
    }

    /** What goes to Claude after the clip planner's prompt. */
    public function scenesForClaude(): string
    {
        return ClipJson::scenes($this->episode, $this->episodes->pictures((int)$this->episode['episode_id']));
    }

    /** The 3D scene of the episode, for the page's script, as JSON. */
    public function film(): string
    {
        $film = $this->films->get($this->episode);
        $pictures = $this->episodes->pictures((int)$this->episode['episode_id']);
        $scenes = array_column($film['scenes'], 'scene', 'id');
        return json_encode([
            
            'shots' => array_map(function (array $shot) use ($pictures, $scenes): array {
                $still = ShotList::still($shot, $pictures);
                return ['id' => $shot['id'], 'said' => $shot['said'], 'scene' => $scenes[$shot['id']] ?? null,
                    'picture' => $still === null ? null : $this->folder->url($still['path'])];
            }, Films::shots($this->episode)),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** How long the 3D scene will be, from the words in each scene. */
    public function filmLength(): string
    {
        $seconds = (int)round(array_sum(array_column(Films::shots($this->episode), 'seconds')));
        return $seconds < 60 ? "$seconds seconds" : intdiv($seconds, 60) . ' min ' . ($seconds % 60) . ' s';
    }

    public function hasFilm(): bool
    {
        return $this->films->get($this->episode)['scenes'] !== [];
    }

    public function filmError(): ?string
    {
        return $this->filmError;
    }

    /** What was last pasted, or saved by an AI. */
    public function filmBox(): string
    {
        return $this->films->box((int)$this->episode['episode_id']);
    }

    /** The script that plays the 3D scene. */
    public function scenePlayer(): string
    {
        return $this->getViewFileUrl('GhostFrog_YoutubeStudio::js/scene/film.js');
    }

    /** A little video that shows a transition. */
    public function transitionSample(string $name): string
    {
        return $this->getViewFileUrl('GhostFrog_YoutubeStudio::images/transitions/' . $name . '.mp4');
    }

    /** Whether the picture on the Mixer tab was made with other transitions than those chosen now. */
    public function hasOldTransitions(): bool
    {
        $sheet = $this->folder->sheet((int)$this->episode['episode_id']);
        return $sheet !== null && !Transitions::current($this->episode, $sheet);
    }

    /** @return string[] Shots whose picture is still missing. */
    public function missing(): array
    {
        return $this->jobs->missing($this->episode, $this->episodes->pictures((int)$this->episode['episode_id']));
    }

    public function can(string $action): bool
    {
        return Workflow::can((string)$this->episode['status'], $action);
    }

    public function words(): int
    {
        $script = (string)$this->episode['script'];
        return Sentences::words($this->isStory() ? implode(' ', array_column(Lines::parse($script), 'says')) : $script);
    }

    public function targetWords(): int
    {
        return $this->config->words($this->episode);
    }

    public function fileUrl(string $path): string
    {
        return $this->folder->url($path);
    }

    public function videoUrl(): ?string
    {
        $path = $this->episode['output_path'];
        return $this->folder->has($path) ? $this->folder->url($path) : null;
    }

    public function captionsUrl(): ?string
    {
        $path = $this->episode['output_path'] === null ? null : preg_replace('/\.mp4$/', '.srt', $this->episode['output_path']);
        return $this->folder->has($path) ? $this->folder->url($path) : null;
    }

    /**
     * Everything on the Mixer tab.
     *
     * @return array{people: list<array>, music_volume: int, duck: int, lines: list<array>, player: ?string, old: bool, tryouts: string}
     */
    public function mixer(): array
    {
        $sheet = $this->folder->sheet((int)$this->episode['episode_id']);
        $set = Mixer::settings($this->episode['mixer'], $this->config->musicVolume());
        $made = (array)($sheet['people'] ?? []);
        $people = array_map(static fn(array $person): array => ['key' => Assets::key(Assets::PERSON, $person['name']), 'name' => $person['name'], 'voice' => $person['voice'],
            'made' => $made[$person['name']] ?? null] + Mixer::person($person), Mixer::speakers($this->episode));
        $keys = array_column($people, 'key', 'name');
        $lines = array_values(array_map(static fn(array $line): array => $line + ['key' => $keys[$line['who']] ?? '', 'volume' => $set['lines'][$line['id']] ?? Mixer::LINE[0]], (array)($sheet['lines'] ?? [])));
        $renderer = $this->folder->renderer();
        return ['people' => $people, 'music_volume' => $set['music_volume'], 'duck' => $set['duck'], 'lines' => $lines,
            'old' => !Standing::off($renderer) && !($renderer['mixer'] ?? false),
            'tryouts' => json_encode((object)$this->folder->tryouts(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'player' => $sheet === null ? null : json_encode(['length' => $sheet['length'], 'fade' => $sheet['fade'],
                'lines' => array_map(static fn(array $line): array => array_intersect_key($line, ['id' => 1, 'key' => 1, 'start' => 1, 'end' => 1]), $lines)]
                + array_map(fn(string $file): string => $this->folder->url($file), $sheet['files']), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
    }

    /** @return array{text: string, seconds: ?float, reading: float, changed: bool} The words after the story, and whether they are not in the finished video yet. */
    public function ending(): array
    {
        $kept = ($this->episode['mixer']['ending'] ?? null) ?: ['text' => '', 'seconds' => null];
        return $kept + ['reading' => Ending::reading($kept['text']),
            'changed' => $this->videoUrl() !== null && !Ending::current($this->episode['mixer'], $this->folder->sheet((int)$this->episode['episode_id']) ?? [])];
    }

    /** @return array<string, string> Music file name => URL. */
    public function tunes(): array
    {
        $names = $this->folder->music();
        return array_combine($names, array_map(fn(string $name): string => $this->folder->url(Folder::ROOT . '/music/' . $name), $names));
    }

    public function isMixing(): bool
    {
        return $this->episode['status'] === Workflow::RENDERING && ($this->job()['kind'] ?? '') === JobSpec::MIX;
    }

    public function music(): array
    {
        return $this->folder->music();
    }

    public function description(): string
    {
        return UploadPack::description($this->episode, $this->config->descriptionFooter());
    }

    public function tags(): string
    {
        return (string)($this->episode['script_notes']['upload']['tags'] ?? '') ?: UploadPack::tags($this->episode['script_notes']['tags'] ?? []);
    }

    public function review(): array
    {
        return $this->episodes->reviewed((int)$this->episode['episode_id']);
    }

    /** Prompts for this video, to change where their work is seen. @param string[] $which */
    public function prompts(array $which, bool $open = false): string
    {
        return $this->getLayout()->createBlock(Brief::class)->setData(['episode' => $this->episode, 'open' => $open])->promptFields($which);
    }

    /** What goes to Claude after the scene writer's prompt. */
    public function scriptForClaude(): string
    {
        return SceneJson::script($this->episode, $this->episode['format'] === Workflow::SHORT);
    }

    /** Instructions as they were typed for this video, or the usual ones. */
    public function prompt(string $which): string
    {
        return (string)($this->episode[$which] ?? '') ?: $this->config->usualPrompt($which);
    }

    /** Magento's own text box, with a button that shows its editor. */
    public function editor(string $name, string $value, string $id, int $rows = 8): string
    {
        $config = $this->wysiwyg->getConfig(['hidden' => true, 'height' => max(260, $rows * 21) . 'px', 'add_variables' => false, 'add_widgets' => false]);
        // Magento adds its picture button by itself. These are only words.
        $config->addData(['add_images' => false, 'add_directives' => false, 'is_pagebuilder_enabled' => false]);
        $element = $this->elements->create('editor', ['data' => ['name' => $name, 'html_id' => $id, 'value' => $value, 'rows' => $rows, 'cols' => 60,
            'wysiwyg' => true, 'config' => $config]]);
        $element->setForm($this->forms->create());
        return $element->getElementHtml();
    }

    /** A button that sends the surrounding form with what to do. */
    public function button(string $action, string $label, string $class = 'action-secondary', string $ask = ''): string
    {
        return sprintf('<button type="submit" name="do" value="%s" class="%s"%s>%s</button>', $this->escapeHtmlAttr($action),
            $this->escapeHtmlAttr($class), $ask === '' ? '' : ' data-ask="' . $this->escapeHtmlAttr($ask) . '"',
            $this->escapeHtml($label));
    }
}
