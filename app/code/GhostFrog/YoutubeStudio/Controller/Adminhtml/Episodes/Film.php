<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Controller\Adminhtml\Episodes;

use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use RuntimeException;

/** Makes the episode's 3D scene from its pictures, or changes it. */
class Film extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_YoutubeStudio::episodes';
    private const MOST_SHEETS = 20;

    public function __construct(Context $context, private readonly JsonFactory $jsonFactory, private readonly Films $films, private readonly Episodes $episodes)
    {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $request = $this->getRequest();
        // This can take a minute or two, and a held session would stop every other admin page from opening.
        $this->_session->writeClose();
        set_time_limit(600);
        try {
            $id = (int)$request->getParam('id');
            $do = (string)$request->getParam('do');
            if ($request->getParam('film_prompt') !== null) {
                $this->episodes->change($id, $this->episodes->ownPrompts(['film_prompt' => $request->getParam('film_prompt')]));
            }
            $film = match ($do) {
                'change' => $this->films->tell($id, (string)$request->getParam('words')),
                'check' => $this->films->check($id, self::sheets((array)$request->getParam('ids'), (array)$request->getFiles('sheet'))),
                default => $this->films->make($id, $do === 'again'),
            };
            $answer = ['talk' => $film['talk'], 'scenes' => $film['scenes']];
        } catch (InvalidArgumentException | RuntimeException $error) {
            $answer = ['error' => $error->getMessage()];
        }
        return $this->jsonFactory->create()->setData($answer);
    }

    /** @return array<string, string> The shots on each sheet => the sheet. */
    private static function sheets(array $ids, array $files): array
    {
        $sheets = [];
        foreach (array_slice($files, 0, self::MOST_SHEETS) as $n => $file) {
            $path = (string)($file['tmp_name'] ?? '');
            if (preg_match('/^s\d{2,3}(,s\d{2,3})*$/', (string)($ids[$n] ?? '')) !== 1 || !is_uploaded_file($path) || (@getimagesize($path)['mime'] ?? '') !== 'image/jpeg') {
                throw new InvalidArgumentException('The pictures of the 3D did not arrive.');
            }
            $sheets[$ids[$n]] = (string)file_get_contents($path);
        }
        return $sheets;
    }
}
