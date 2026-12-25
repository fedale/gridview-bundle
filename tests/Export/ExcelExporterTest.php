<?php

namespace Fedale\GridviewBundle\Tests\Export;

use Fedale\GridviewBundle\Column\Config\NumberColumn;
use Fedale\GridviewBundle\Column\DataColumn;
use Fedale\GridviewBundle\Column\Type\ColumnTypeInterface;
use Fedale\GridviewBundle\Column\Type\MoneyType;
use Fedale\GridviewBundle\Column\Type\NumberType;
use Fedale\GridviewBundle\Column\Type\PercentType;
use Fedale\GridviewBundle\Column\Type\TextType;
use Fedale\GridviewBundle\Contract\ColumnInterface;
use Fedale\GridviewBundle\Export\ExcelExporter;
use Fedale\GridviewBundle\Grid\Gridview;
use Fedale\GridviewBundle\Row\Row;
use PHPUnit\Framework\TestCase;
use Twig\Markup;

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
        self::assertSame([self::NUMBER, '-0.5'], $this->cell($column, -0.5));
    }

    /** A formatter or a renderer may hide the number: the file must not tell it. */
    public function testANumberDrawnByTheHostIsExportedAsDrawn(): void
    {
        $formatted = $this->column(new NumberType());
        $formatted->setFormatter(static fn(): string => '•••');
        self::assertSame([self::TEXT, '•••'], $this->cell($formatted, 52000));

        $rendered = $this->column(new NumberType());
        $rendered->setRenderer(static fn(): Markup => new Markup('<b>•••</b>', 'UTF-8'));
        self::assertSame([self::TEXT, '•••'], $this->cell($rendered, 52000));
    }

    public function testExportRawWritesTheNumberBehindTheFormatter(): void
    {
        $spec = NumberColumn::new('field')
            ->formatter(static fn(mixed $value): string => number_format((float) $value, 0, ',', '.'))
            ->exportRaw()
            ->toArray();
        self::assertTrue($spec['exportRaw']);

        $column = $this->column(new NumberType());
        $column->setFormatter($spec['formatter']);
        self::assertSame([self::TEXT, '1.234'], $this->cell($column, 1234));

        $column->setExportRaw($spec['exportRaw']);
        self::assertSame([self::NUMBER, '1234'], $this->cell($column, 1234));
        self::assertSame([self::NUMBER, '5678.5'], $this->cell($column, '5678.50'));
    }

    /** A type extending NumberType may draw something else: it is a number only when it says so. */
    public function testATypeExtendingNumberSaysByItselfWhatToExport(): void
    {
        $masked = new class extends NumberType {
            public function format(mixed $value, array $options, ColumnInterface $column): mixed
            {
                return '•••';
            }
        };
        self::assertSame([self::TEXT, '•••'], $this->cell($this->column($masked), 52000));

        $told = new class extends NumberType {
            public function toNumber(mixed $value): int|float|null
            {
                return self::numberOf($value);
            }
        };
        self::assertSame([self::NUMBER, '52000'], $this->cell($this->column($told), 52000));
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
