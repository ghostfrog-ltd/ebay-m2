<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\Youtube\Model\Niches;
use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\JobSpec;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Scene\Film;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\UploadPack;
use GhostFrog\YoutubeStudio\Model\Workflow;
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
        private readonly Niches $niches,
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

    public function niches(): array
    {
        return $this->niches->all();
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
    public function tab(array $shots): string
    {
        return match (true) {
            $this->missing() !== [] => 'Scenes',
            $this->isStory() && $this->films->get($this->episode)['scenes'] === [] => '3D Scene',
            default => 'Video',
        };
    }

    /** About how many minutes making the still shots move would take, or null when nobody knows yet. */
    public function movingMinutes(array $shots): ?int
    {
        return $this->folder->movingMinutes(array_sum(array_map(static fn(array $shot): float => $shot['still'] ? $shot['about'] + .4 : 0, $shots)));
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

    /** The answer that could not be used, to put right. */
    public function rejectedFilm(): string
    {
        return $this->filmError === null ? '' : $this->films->rejected((int)$this->episode['episode_id']);
    }

    /** The script that plays the 3D scene. */
    public function scenePlayer(): string
    {
        return $this->getViewFileUrl('GhostFrog_YoutubeStudio::js/scene/film.js');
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
        return UploadPack::tags($this->episode['script_notes']['tags'] ?? []);
    }

    public function review(): array
    {
        return $this->episodes->reviewed((int)$this->episode['episode_id']);
    }

    /** The fields that say what kind of video it is, the same when adding an episode and at its first step. */
    public function brief(): string
    {
        return $this->getLayout()->createBlock(Brief::class)->setData('episode', $this->episode)->toHtml();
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
