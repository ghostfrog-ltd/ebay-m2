<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Episodes;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\YoutubeStudio\Model\Actions;
use InvalidArgumentException;
use Magento\Backend\App\Action\Context;
use RuntimeException;

/** Any button on an episode's page. */
class Act extends Change
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';
    protected const BACK = '*/*/view';
    private string $back = self::BACK;

    public function __construct(Context $context, private readonly Actions $actions)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $request = $this->getRequest();
        $id = (int)$request->getParam('id');
        $do = (string)$request->getParam('do');
        $files = self::files((array)$request->getFiles('picture'));
        try {
            // "scene:s03" makes shot 3 in 3D, on a page of its own.
            if (str_starts_with($do, 'scene:')) {
                $scene = $this->actions->scene($id, substr($do, 6), (array)$request->getPostValue(), $files);
                $this->back = '*/scenes/view';
                return ['id' => $scene];
            }
            $this->messageManager->addSuccessMessage(__($this->actions->run($id, $do, (array)$request->getPostValue(), $files)));
        } catch (InvalidArgumentException | RuntimeException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        }
        return ['id' => $id];
    }

    protected function back(): string
    {
        return $this->back;
    }

    /** Laminas already groups picture[s01] as shot => file; PHP's own layout is the other way round. */
    private static function files(array $files): array
    {
        if (!isset($files['tmp_name']) || !is_array($files['tmp_name'])) {
            return array_filter($files, 'is_array');
        }
        $byShot = [];
        foreach ($files as $key => $values) {
            foreach ((array)$values as $shot => $value) {
                $byShot[$shot][$key] = $value;
            }
        }
        return $byShot;
    }
}
