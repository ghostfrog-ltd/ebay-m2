<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Opportunities;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Ui\Component\Listing\Columns\Date;
use Magento\Ui\Component\MassAction\Filter;
use Magento\Ui\Model\Export\MetadataProvider;

/**
 * One CSV holding every row of the Bid List and each opportunity grid (Opportunities, Faulty, Best Offer), with the same
 * columns the grids show. A "Section" column says which grid a row came from. Columns are lined up by
 * field and label, so a field one grid labels differently ("Faulty Median £") gets a column of its own.
 * Values the grids work out on screen (Price Freshness) are worked out here too, and numbers are written
 * as plain numbers so spreadsheets can sum and sort them. The Accessories grid is a price reference with no profit figures, so it is left out:
 * accessories worth buying are on the opportunity grids already.
 */
class ExportAll
{
    /** grid namespace => section name shown in the CSV */
    public const SECTIONS = [
        'ghostfrog_ebay_bid_list' => 'Bid List',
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
            $columns = [];
            foreach (array_combine($fields, $this->metadataProvider->getHeaders($component)) as $field => $label) {
                $column = $field . "\0" . $label;
                $headers[$column] ??= $label;
                $columns[] = $column;
            }
            $sections[$namespace] = [
                'component' => $component,
                'fields' => $fields,
                'columns' => $columns,
                'computed' => $this->computedColumns($component, $fields),
                'options' => $this->metadataProvider->getOptions(),
            ];
        }
        $position = array_flip(array_keys($headers));
        $headers = array_values($headers);

        $dir = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $dir->create('export');
        $file = 'export/ghostfrog-opportunities-' . date('Y-m-d-His') . '.csv';
        $stream = $dir->openFile($file, 'w+');
        $stream->lock();
        $stream->write(self::csvLine($headers));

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
                    foreach ($section['computed'] as $name => $column) {
                        $prepared = $column->prepareDataSource(['data' => ['items' => [$item->getData()]]]);
                        $item->setData($name, (string)($prepared['data']['items'][0][$name] ?? ''));
                    }
                    $this->metadataProvider->convertDate($item, $component->getName());
                    $values = $this->metadataProvider->getRowData($item, $section['fields'], $section['options']);
                    $row = array_fill(0, count($headers), '');
                    $row[0] = self::SECTIONS[$namespace];
                    foreach ($section['columns'] as $i => $column) {
                        $row[$position[$column]] = $values[$i];
                    }
                    $stream->write(self::csvLine($row));
                }
                $page++;
            } while ($page <= $pages);
        }

        $stream->unlock();
        $stream->close();
        return $file;
    }

    /**
     * Columns whose value the grid works out per row (Price Freshness) rather than reads from the table.
     * Dates are left to the metadata provider, which converts them itself.
     *
     * @return array<string, Column>
     */
    private function computedColumns(UiComponentInterface $component, array $fields, array $found = []): array
    {
        foreach ($component->getChildComponents() as $child) {
            if ($child instanceof Column && get_class($child) !== Column::class && !$child instanceof Date
                && in_array($child->getName(), $fields, true)) {
                $found[$child->getName()] = $child;
            }
            $found = $this->computedColumns($child, $fields, $found);
        }
        return $found;
    }

    /**
     * One CSV line. Numbers go out as they are; Magento's own writer puts a space before "-46.80", which
     * makes it text. Other values starting with = + - @ still get that space so a spreadsheet does not run
     * them as a formula.
     */
    private static function csvLine(array $values): string
    {
        foreach ($values as $i => $value) {
            $value = (string)$value;
            if ($value !== '' && !is_numeric($value) && in_array($value[0], ['=', '+', '-', '@'], true)) {
                $value = ' ' . $value;
            }
            $values[$i] = $value;
        }
        $buffer = fopen('php://memory', 'w+');
        fputcsv($buffer, $values, ',', '"', '');
        rewind($buffer);
        $line = (string)stream_get_contents($buffer);
        fclose($buffer);
        return $line;
    }

    private function prepare(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepare($child);
        }
        $component->prepare();
    }
}
