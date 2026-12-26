<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Scenes;

use GhostFrog\Youtube\Controller\Adminhtml\Page;

class Index extends Page
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';
    protected const MENU = 'GhostFrog_YoutubeStudio::scenes';
    protected const TITLE = '3D Scenes';
}
