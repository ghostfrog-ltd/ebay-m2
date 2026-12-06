<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Opportunities;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\MassAction\Filter;
use Magento\Ui\Model\Export\MetadataProvider;

/**
 * One CSV holding every row of each opportunity grid (Opportunities, Faulty, Best Offer), with the same
 * columns the grids show. A "Section" column says which grid a row came from. Columns are lined up by
 * field, under the first grid's label, so the median sits in one column even where Faulty calls it
 * "Faulty Median". The Accessories grid is a price reference with no profit figures, so it is left out:
 * accessories worth buying are on the opportunity grids already.
 */
class ExportAll
{
    /** grid namespace => section name shown in the CSV */
    public const SECTIONS = [
        'ghostfrog_ebay_opportunities' => 'Opportunities',
        'ghostfrog_ebay_faulty_opportunities' => 'Faulty Opportunities',
        'ghostfrog_ebay_best_offer_opportunities' => 'Best Offer Opportunities',
    ];

    private const PAGE_SIZE = 500;

    public function __construct(
        private readonly Filter $filter,
        private readonly MetadataProvider $metadataProvider,
        private readonly RequestInterface $request,
        private readonly Filesystem $filesystem
    ) {
    }

    /** @return string file path relative to var/ */
    public function write(): string
    {
        $sections = [];
        $headers = ['' => 'Section'];
        foreach (array_keys(self::SECTIONS) as $namespace) {
            // MetadataProvider reads select-column labels from the grid the Filter holds for the
            // namespace in the request, so use that same component instance.
            $this->request->setParams(['namespace' => $namespace]);
            $component = $this->filter->getComponent();
            $this->prepare($component);
            $fields = $this->metadataProvider->getFields($component);
            $sections[$namespace] = [
                'component' => $component,
                'fields' => $fields,
                'options' => $this->metadataProvider->getOptions(),
            ];
            foreach (array_combine($fields, $this->metadataProvider->getHeaders($component)) as $field => $label) {
                $headers[$field] ??= $label;
            }
        }
        $position = array_flip(array_keys($headers));
        $headers = array_values($headers);

        $dir = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $dir->create('export');
        $file = 'export/ghostfrog-opportunities-' . date('Y-m-d-His') . '.csv';
        $stream = $dir->openFile($file, 'w+');
        $stream->lock();
        $stream->writeCsv($headers);

        foreach ($sections as $namespace => $section) {
            $component = $section['component'];
            $dataProvider = $component->getContext()->getDataProvider();
            $criteria = $dataProvider->getSearchCriteria()->setPageSize(self::PAGE_SIZE);
            $page = 1;
            $pages = null;
            do {
                $criteria->setCurrentPage($page);
                $result = $dataProvider->getSearchResult();
                if ($pages === null) {
                    $total = (int)$result->getTotalCount();
                    $pages = (int)ceil($total / self::PAGE_SIZE);
                }
                $result->setTotalCount($total);
                foreach ($result->getItems() ?? [] as $item) {
                    $this->metadataProvider->convertDate($item, $component->getName());
                    $values = $this->metadataProvider->getRowData($item, $section['fields'], $section['options']);
                    $row = array_fill(0, count($headers), '');
                    $row[0] = self::SECTIONS[$namespace];
                    foreach ($section['fields'] as $i => $field) {
                        $row[$position[$field]] = $values[$i];
                    }
                    $stream->writeCsv($row);
                }
                $page++;
            } while ($page <= $pages);
        }

        $stream->unlock();
        $stream->close();
        return $file;
    }

    private function prepare(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepare($child);
        }
        $component->prepare();
    }
}
