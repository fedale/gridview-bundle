<?php

namespace Fedale\GridviewBundle\Tests\Column\Type;

use Fedale\GridviewBundle\Column\ColumnFactory;
use Fedale\GridviewBundle\Column\Config\AddressColumn;
use Fedale\GridviewBundle\Column\Config\FullNameColumn;
use Fedale\GridviewBundle\Column\Config\MoneyColumn;
use Fedale\GridviewBundle\Column\Config\PhoneColumn;
use Fedale\GridviewBundle\Column\DataColumn;
use Fedale\GridviewBundle\Column\Type\AddressType;
use Fedale\GridviewBundle\Column\Type\ColumnTypeInterface;
use Fedale\GridviewBundle\Column\Type\ColumnTypeRegistry;
use Fedale\GridviewBundle\Column\Type\FullNameType;
use Fedale\GridviewBundle\Column\Type\MoneyType;
use Fedale\GridviewBundle\Column\Type\PhoneType;
use Fedale\GridviewBundle\Contract\ColumnInterface;
use Fedale\GridviewBundle\Contract\DataProviderInterface;
use Fedale\GridviewBundle\Form\SearchForm;
use Fedale\GridviewBundle\Grid\GridviewBuilder;
use Fedale\GridviewBundle\Grid\GridviewConfigRegistry;
use Fedale\GridviewBundle\Service\GridviewService;
use Fedale\GridviewBundle\Theme\ThemeRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Markup;

class CompositeColumnTypeTest extends TestCase
{
    private string $savedLocale;

    protected function setUp(): void
    {
        $this->savedLocale = \Locale::getDefault();
        \Locale::setDefault('en');
    }

    protected function tearDown(): void
    {
        \Locale::setDefault($this->savedLocale);
    }

    public function testTheCompositeTypesAreRegisteredWithoutFilterOrControl(): void
    {
        $registry = ColumnTypeRegistry::withBuiltins();

        foreach (['fullName' => FullNameType::class, 'address' => AddressType::class, 'phone' => PhoneType::class] as $name => $class) {
            $type = $registry->get($name);
            $this->assertInstanceOf($class, $type);
            // The parts live in separate fields: nothing single to filter on or write to.
            $this->assertNull($type->inferFilterType(), $name);
            $this->assertNull($type->inferControlType(), $name);
        }
        $this->assertSame('tel', $registry->get('phone')->getParent());
    }

    public function testFullNameReadsItsPartsFromTheMappedFields(): void
    {
        $row = ['firstName' => 'Ada', 'middleName' => 'King', 'lastName' => 'Lovelace'];
        $fields = ['first' => 'firstName', 'middle' => 'middleName', 'last' => 'lastName'];

        $this->assertSame('Ada King Lovelace', $this->pipeline(new FullNameType(), $row, ['fields' => $fields]));
        $this->assertSame('Lovelace, Ada King', $this->pipeline(new FullNameType(), $row, ['fields' => $fields, 'order' => 'lastFirst']));
    }

    public function testAMissingPartLeavesNoGapBehind(): void
    {
        $row = ['firstName' => 'Grace', 'middleName' => '  ', 'lastName' => 'Hopper'];
        $fields = ['first' => 'firstName', 'middle' => 'middleName', 'last' => 'lastName'];

        $this->assertSame('Grace Hopper', $this->pipeline(new FullNameType(), $row, ['fields' => $fields]));
        $this->assertSame('Hopper', $this->pipeline(new FullNameType(), ['lastName' => 'Hopper'], ['fields' => $fields, 'order' => 'lastFirst']));
    }

    public function testWithoutFieldsThePartsComeFromTheAttributesArrayValue(): void
    {
        $row = ['name' => ['first' => 'Ada', 'last' => 'Lovelace']];

        $this->assertSame('Ada Lovelace', $this->pipeline(new FullNameType(), $row, [], 'name'));
    }

    public function testAScalarAttributeIsPassedThrough(): void
    {
        $this->assertSame('Ada Lovelace', $this->pipeline(new FullNameType(), ['name' => 'Ada Lovelace'], [], 'name'));
    }

    public function testFieldsReachIntoNestedDataWithDotPaths(): void
    {
        $row = ['customer' => ['profile' => ['first' => 'Alan', 'last' => 'Turing']]];
        $fields = ['first' => 'customer.profile.first', 'last' => 'customer.profile.last'];

        $this->assertSame('Alan Turing', $this->pipeline(new FullNameType(), $row, ['fields' => $fields]));
    }

    public function testAnUnknownPartIsReportedWithTheKnownOnes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Column "name" of type "fullName" maps unknown part(s) "surname" in format.fields. Known parts: first, middle, last.');

        $this->pipeline(new FullNameType(), ['name' => null], ['fields' => ['surname' => 'lastName']], 'name');
    }

    public function testAddressJoinsItsLinesAndDropsTheEmptyOnes(): void
    {
        $row = ['address' => ['street1' => 'Via Appia Nuova 12', 'street2' => '', 'city' => 'Roma', 'postalCode' => '00183', 'country' => 'IT']];

        $this->assertSame('Via Appia Nuova 12, 00183 Roma, Italy', $this->pipeline(new AddressType(), $row, [], 'address'));
    }

    public function testAddressLinesAreATemplate(): void
    {
        $row = ['street' => '1600 Amphitheatre Pkwy', 'city' => 'Mountain View', 'state' => 'CA', 'zip' => '94043'];
        $options = [
            'fields'      => ['street1' => 'street', 'city' => 'city', 'state' => 'state', 'postalCode' => 'zip'],
            'lines'       => ['{street1}', '{city}, {state} {postalCode}', '{country}'],
            'separator'   => ' / ',
        ];

        $this->assertSame('1600 Amphitheatre Pkwy / Mountain View, CA 94043', $this->pipeline(new AddressType(), $row, $options));
    }

    public function testAMultilineAddressEscapesEachLine(): void
    {
        $row = ['address' => ['street1' => 'Rue <Royale> 5', 'city' => 'Paris', 'postalCode' => '75008']];

        $out = $this->pipeline(new AddressType(), $row, ['multiline' => true], 'address');

        $this->assertInstanceOf(Markup::class, $out);
        $this->assertSame('Rue &lt;Royale&gt; 5<br>75008 Paris', (string) $out);
    }

    public function testAddressKeepsTheCountryCodeWithoutIntl(): void
    {
        $type = new class extends AddressType {
            protected function intlAvailable(): bool
            {
                return false;
            }
        };
        $row = ['address' => ['city' => 'Roma', 'country' => 'IT']];

        $this->assertSame('Roma, IT', $this->pipeline($type, $row, [], 'address'));
        $this->assertSame('Roma, IT', $this->pipeline(new AddressType(), $row, ['countryName' => false], 'address'));
    }

    public function testPhoneDialsTheNumberWithItsCallingCode(): void
    {
        $row = ['phone' => '020 7946 0958', 'prefix' => '+44'];

        $out = $this->pipeline(new PhoneType(), $row, ['fields' => ['callingCode' => 'prefix']], 'phone');

        $this->assertSame('<a href="tel:+442079460958">+44 20 7946 0958</a>', (string) $out);
    }

    public function testAnItalianNumberKeepsItsLeadingZero(): void
    {
        $out = $this->pipeline(new PhoneType(), ['phone' => '06 1234567', 'prefix' => '39'], ['fields' => ['callingCode' => 'prefix']], 'phone');

        $this->assertSame('<a href="tel:+39061234567">+39 06 1234567</a>', (string) $out);
    }

    public function testPhoneShowsTheCountryOnlyWithoutACallingCode(): void
    {
        $options = ['fields' => ['countryCode' => 'country']];

        $this->assertSame('<a href="tel:0612345678">0612345678 (FR)</a>', (string) $this->pipeline(new PhoneType(), ['phone' => '0612345678', 'country' => 'fr'], $options, 'phone'));
        $this->assertSame('<a href="tel:0612345678">0612345678</a>', (string) $this->pipeline(new PhoneType(), ['phone' => '0612345678', 'country' => 'fr'], $options + ['showCountry' => false], 'phone'));
    }

    public function testAPhoneWithoutANumberRendersNothing(): void
    {
        $this->assertSame('', $this->pipeline(new PhoneType(), ['phone' => null, 'prefix' => '39'], ['fields' => ['callingCode' => 'prefix']], 'phone'));
    }

    public function testMoneyReadsEachRowsCurrency(): void
    {
        $fields = ['fields' => ['currency' => 'currencyCode']];

        $this->assertSame('<span class="gv-num">$1,250.00</span>', (string) $this->pipeline(new MoneyType(), ['price' => 1250, 'currencyCode' => 'usd'], $fields, 'price'));
        // An empty code falls back to the column's currency.
        $this->assertSame('<span class="gv-num">€9.90</span>', (string) $this->pipeline(new MoneyType(), ['price' => 9.9, 'currencyCode' => ''], $fields, 'price'));
    }

    public function testMoneyOnAScalarAmountIsUnchanged(): void
    {
        $this->assertSame('<span class="gv-num">£3.50</span>', (string) $this->pipeline(new MoneyType(), ['price' => 3.5], ['currency' => 'GBP'], 'price'));
    }

    public function testTheBuildersWriteTheFieldsMap(): void
    {
        $this->assertSame(
            ['type' => 'fullName', 'attribute' => 'name', 'format' => ['fields' => ['first' => 'firstName', 'last' => 'lastName'], 'order' => 'lastFirst']],
            FullNameColumn::new('name')->fields(first: 'firstName', last: 'lastName')->lastFirst()->toArray(),
        );
        $this->assertSame(
            ['type' => 'address', 'attribute' => 'address', 'format' => ['fields' => ['city' => 'town', 'postalCode' => 'zip'], 'lines' => ['{postalCode} {city}'], 'multiline' => true]],
            AddressColumn::new('address')->fields(city: 'town', postalCode: 'zip')->lines(['{postalCode} {city}'])->multiline()->toArray(),
        );
        $this->assertSame(
            ['type' => 'phone', 'attribute' => 'phone', 'format' => ['fields' => ['callingCode' => 'prefix']]],
            PhoneColumn::new('phone')->fields(callingCode: 'prefix')->toArray(),
        );
        $this->assertSame(
            ['type' => 'money', 'attribute' => 'price', 'format' => ['currency' => 'EUR', 'fields' => ['currency' => 'currencyCode']]],
            MoneyColumn::new('price')->currency('EUR')->currencyField('currencyCode')->toArray(),
        );
    }

    public function testACompositeColumnRendersThroughTheFactoryPipeline(): void
    {
        $column = $this->firstColumn(FullNameColumn::new('name')->fields(first: 'firstName', last: 'lastName')->toArray());

        $this->assertSame('Ada Lovelace', $column->render((object) ['data' => ['firstName' => 'Ada', 'lastName' => 'Lovelace']], 0));
        $this->assertNull($column->getControl());
    }

    /**
     * Runs the three stages the way DataColumn::render() does, on a DataColumn
     * carrying the given format options.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $format
     */
    private function pipeline(ColumnTypeInterface $type, array $data, array $format = [], string $attribute = 'x'): mixed
    {
        $column = $this->createStub(DataColumn::class);
        $column->method('getAttribute')->willReturn($attribute);
        $column->method('getFormat')->willReturn($format);
        \assert($column instanceof ColumnInterface);

        $options = array_merge($type->getDefaultOptions(), $format);
        $display = $type->format($type->getRawValue($data, $column), $options, $column);

        return $type->render($display, $options, $column);
    }

    /** @param array<string, mixed> $spec */
    private function firstColumn(array $spec): DataColumn
    {
        $service = new GridviewService($this->createMock(Environment::class));
        $service->setSearchForm(new SearchForm(Forms::createFormFactory(), new RequestStack()));
        $service->setDataProvider($this->createMock(DataProviderInterface::class));

        $gridview = (new GridviewBuilder(
            $service,
            new GridviewConfigRegistry([]),
            new ColumnFactory(),
            new ThemeRegistry([]),
            new ServiceLocator([]),
        ))
            ->setColumns([$spec])
            ->renderGridview();

        return $gridview->getColumns()->first();
    }
}
