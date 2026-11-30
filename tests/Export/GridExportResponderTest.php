<?php

namespace Fedale\GridviewBundle\Tests\Export;

use Fedale\GridviewBundle\Export\CsvExporter;
use Fedale\GridviewBundle\Export\ExporterInterface;
use Fedale\GridviewBundle\Export\GridExporterRegistry;
use Fedale\GridviewBundle\Export\GridExportResponder;
use Fedale\GridviewBundle\Export\JsonExporter;
use Fedale\GridviewBundle\Grid\Gridview;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class GridExportResponderTest extends TestCase
{
    public function testRespondsWithTheRequestedFormat(): void
    {
        $exporter = $this->recordingExporter('json');
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter(), $exporter]));

        $response = $responder->respond(new Request(['format' => 'json']), $this->grid(), 'invoices');

        self::assertSame('json', $response->getContent());
        self::assertSame(['filename' => 'invoices'], $exporter->context);
    }

    public function testDefaultsToCsvWhenNoFormatIsGiven(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([$this->recordingExporter('csv'), $this->recordingExporter('json')]));

        $response = $responder->respond(new Request(), $this->grid(), 'invoices');

        self::assertSame('csv', $response->getContent());
    }

    public function testUnknownFormatIsNotFound(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter()]));

        $this->expectException(NotFoundHttpException::class);
        $responder->respond(new Request(['format' => 'xml']), $this->createStub(Gridview::class), 'invoices');
    }

    public function testArrayShapedFormatIsNotFound(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter()]));

        $this->expectException(NotFoundHttpException::class);
        $responder->respond(new Request(['format' => ['csv']]), $this->createStub(Gridview::class), 'invoices');
    }

    public function testFormatOutsideTheAllowListIsNotFound(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter(), new JsonExporter()]));

        $this->expectException(NotFoundHttpException::class);
        $responder->respond(new Request(['format' => 'json']), $this->createStub(Gridview::class), 'invoices', ['csv']);
    }

    public function testAllowListPicksAndOrdersTheFormatsSkippingUnknownKeys(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter(), new JsonExporter()]));

        $keys = array_map(static fn(ExporterInterface $e) => $e->getKey(), $responder->formats(['json', 'docx', 'csv']));

        self::assertSame(['json', 'csv'], $keys);
    }

    public function testNoAllowListOffersEveryExporter(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter(), new JsonExporter()]));

        $keys = array_map(static fn(ExporterInterface $e) => $e->getKey(), $responder->formats([]));

        self::assertSame(['csv', 'json'], $keys);
    }

    public function testReportedColumnsNarrowTheExport(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter()]));

        $responder->respond(new Request(['cols' => ' number, ,customer ']), $this->grid(['number', 'customer']), 'invoices');
    }

    public function testReportedColumnsAreIgnoredWhenTheExportDoesNotFollowTheUi(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter()]));

        $responder->respond(new Request(['cols' => 'number']), $this->grid(null), 'invoices', null, false);
    }

    public function testBlankOrArrayShapedColumnsExportTheFullSet(): void
    {
        $responder = new GridExportResponder(new GridExporterRegistry([new CsvExporter()]));

        $responder->respond(new Request(['cols' => ' , ']), $this->grid(null), 'invoices');
        $responder->respond(new Request(['cols' => ['number']]), $this->grid(null), 'invoices');
    }

    /**
     * A grid that hands out no rows and expects getExportColumns() with the
     * given keys, so the test fails if the responder reads `cols` differently.
     *
     * @param list<string>|null $expectedKeys
     */
    private function grid(?array $expectedKeys = null): Gridview
    {
        $grid = $this->createMock(Gridview::class);
        $grid->method('getExportRows')->willReturn([]);
        $grid->expects(self::atLeastOnce())
            ->method('getExportColumns')
            ->with($expectedKeys)
            ->willReturn([]);

        return $grid;
    }

    private function recordingExporter(string $key): ExporterInterface
    {
        return new class($key) implements ExporterInterface {
            /** @var array<string, mixed>|null */
            public ?array $context = null;

            public function __construct(private string $key)
            {
            }

            public function getKey(): string
            {
                return $this->key;
            }

            public function getLabel(): string
            {
                return strtoupper($this->key);
            }

            public function export(iterable $rows, iterable $columns, array $context = []): Response
            {
                $this->context = $context;

                return new Response($this->key);
            }
        };
    }
}
