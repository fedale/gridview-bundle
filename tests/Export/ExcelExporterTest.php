<?php

namespace Fedale\GridviewBundle\Tests\Export;

use Fedale\GridviewBundle\Column\DataColumn;
use Fedale\GridviewBundle\Column\Type\ColumnTypeInterface;
use Fedale\GridviewBundle\Column\Type\MoneyType;
use Fedale\GridviewBundle\Column\Type\NumberType;
use Fedale\GridviewBundle\Column\Type\PercentType;
use Fedale\GridviewBundle\Column\Type\TextType;
use Fedale\GridviewBundle\Export\ExcelExporter;
use Fedale\GridviewBundle\Grid\Gridview;
use Fedale\GridviewBundle\Row\Row;
use PHPUnit\Framework\TestCase;

/**
 * What a cell of the workbook is, a number or a text: told by the column, not by the text.
 */
class ExcelExporterTest extends TestCase
{
    private const NUMBER = '';
    private const TEXT = 'inlineStr';

    public function testANumberIsWrittenAsItIsWhateverItsFormat(): void
    {
        $column = $this->column(new NumberType(), ['decimals' => 0, 'locale' => 'it']);
        self::assertSame([self::NUMBER, '1234'], $this->cell($column, 1234));
        self::assertSame([self::NUMBER, '1234.5'], $this->cell($column, '1234.50'));

        // Written by the host, "1.234" as an Italian reader sees it.
        $column->setFormatter(static fn(mixed $value): string => number_format((float) $value, 0, ',', '.'));
        self::assertSame([self::NUMBER, '1234'], $this->cell($column, 1234));
        self::assertSame([self::NUMBER, '-0.5'], $this->cell($column, -0.5));
    }

    public function testANumberColumnWithoutAValueIsEmpty(): void
    {
        $column = $this->column(new NumberType());

        self::assertSame([self::TEXT, ''], $this->cell($column, null));
        self::assertSame([self::TEXT, ''], $this->cell($column, ''));
    }

    /** A postal code lost its zeros, and "1e5" became a hundred thousand. */
    public function testATextThatLooksLikeANumberStaysText(): void
    {
        foreach (['00184', '1.234', '1e5', '+390612345'] as $text) {
            self::assertSame([self::TEXT, $text], $this->cell($this->column(new TextType()), $text));
            self::assertSame([self::TEXT, $text], $this->cell($this->column(null), $text));
        }
    }

    public function testAnIntegerOrAFloatDrawnIsANumber(): void
    {
        self::assertSame([self::NUMBER, '7'], $this->cell($this->column(new TextType()), 7));
        self::assertSame([self::NUMBER, '7.25'], $this->cell($this->column(null), 7.25));
        self::assertSame([self::TEXT, 'INF'], $this->cell($this->column(null), \INF));
    }

    public function testTheValueClosureDecidesItsWholeCell(): void
    {
        $column = $this->column(new NumberType());
        $column->value = static fn(array $data): string => 'about ' . $data['field'];
        self::assertSame([self::TEXT, 'about 12'], $this->cell($column, 12));

        $column->value = static fn(array $data): int => 2 * $data['field'];
        self::assertSame([self::NUMBER, '24'], $this->cell($column, 12));
    }

    public function testMoneyAndPercentKeepTheirSign(): void
    {
        [$type, $text] = $this->cell($this->column(new MoneyType(), ['currency' => 'EUR', 'locale' => 'en']), 12);
        self::assertSame(self::TEXT, $type);
        self::assertStringContainsString('€', $text);
        self::assertSame([self::TEXT, '25%'], $this->cell($this->column(new PercentType(), ['locale' => 'en']), 25));
    }

    private function column(?ColumnTypeInterface $type, array $format = []): DataColumn
    {
        $column = new DataColumn($this->createMock(Gridview::class), 'field');
        if ($type !== null) {
            $column->setColumnType($type);
        }
        $column->setFormat($format);

        return $column;
    }

    /** @return array{string, string} the type and the content of the one cell under the header */
    private function cell(DataColumn $column, mixed $value): array
    {
        $row = new Row(0, 0);
        $row->data = ['field' => $value];
        $path = tempnam(sys_get_temp_dir(), 'gvtest');
        self::assertIsString($path);
        file_put_contents($path, (new ExcelExporter())->export([$row], [$column])->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $sheet = new \DOMDocument();
        $sheet->loadXML((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($path);
        $cell = $sheet->getElementsByTagName('c')->item(1);
        self::assertInstanceOf(\DOMElement::class, $cell);

        return [$cell->getAttribute('t'), $cell->textContent];
    }
}
