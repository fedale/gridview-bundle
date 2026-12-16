<?php

namespace Fedale\GridviewBundle\Tests\Grid\Options;

use Fedale\GridviewBundle\Command\ConfigSchemaCommand;
use Fedale\GridviewBundle\Grid\Options\GridConfigJsonSchema;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class GridConfigJsonSchemaTest extends TestCase
{
    /**
     * The shipped file is what editors read; it must match the config tree the
     * kernel really loads. Regenerate it with `composer config-schema`.
     */
    public function testTheShippedSchemaIsUpToDate(): void
    {
        $this->assertFileExists(GridConfigJsonSchema::shippedFile());
        $this->assertSame(
            GridConfigJsonSchema::encode(),
            file_get_contents(GridConfigJsonSchema::shippedFile()),
            'resources/schema/gridview.schema.json is out of date: run composer config-schema.',
        );
    }

    public function testTheRootKeyAndEnvironmentBlocksPointAtTheTree(): void
    {
        $schema = GridConfigJsonSchema::build();

        $this->assertSame('#/$defs/fedale_gridview', $schema['properties']['fedale_gridview']['$ref']);
        $this->assertSame('#/$defs/fedale_gridview', $schema['patternProperties']['^when@']['properties']['fedale_gridview']['$ref']);
        $this->assertContains('null', $schema['type'], 'An empty config file parses to null.');
    }

    public function testOptionGroupsAreOverlaidWithTheRuntimeOptionsSchema(): void
    {
        $tree = GridConfigJsonSchema::build()['$defs']['fedale_gridview'];
        $defaults = $tree['properties']['defaults']['properties'];
        $preset = $tree['properties']['gridviews']['anyOf'][0]['additionalProperties']['properties'];

        // The YAML tree only says "scalar"; the runtime schema knows the enum.
        $this->assertSame(['modal', 'page', 'custom'], $defaults['behavior']['properties']['crudMode']['anyOf'][0]['enum']);
        $this->assertSame(['modal', 'page', 'custom'], $preset['behavior']['properties']['crudMode']['anyOf'][0]['enum']);
        // An unkeyed prototype becomes a list where the runtime schema says so.
        $this->assertSame('array', $defaults['behavior']['properties']['globalSearch']['anyOf'][0]['type']);
        // Of the runtime renderer union, the YAML array node takes the struct, the per-grid scalar the string.
        $this->assertArrayHasKey('map', $defaults['display']['properties']['renderer']['properties']);
        $this->assertSame('string', $preset['display']['properties']['renderer']['type']);
        $this->assertSame('Heading rendered by the {heading} token.', $defaults['display']['properties']['title']['description']);
    }

    public function testKeysOutsideTheOptionGroupsComeFromTheYamlTree(): void
    {
        $tree = GridConfigJsonSchema::build()['$defs']['fedale_gridview'];

        $this->assertFalse($tree['additionalProperties']);
        $this->assertSame(['en'], $tree['properties']['i18n']['properties']['locales']['default']);
        $this->assertSame('Custom framework themes (class key => CSS classes), declared by the host app.', $tree['properties']['themes']['description']);
        // strict_options defaults to null, so null is a valid value.
        $this->assertSame(['boolean', 'null'], $tree['properties']['strict_options']['anyOf'][0]['type']);
    }

    public function testAParameterCanStandForAValueThatIsNotAString(): void
    {
        $tree = GridConfigJsonSchema::build()['$defs']['fedale_gridview'];

        $locales = $tree['properties']['i18n']['properties']['locales'];
        $this->assertSame(['$ref' => '#/$defs/parameter'], $locales['anyOf'][1]);
        $this->assertMatchesRegularExpression('/' . GridConfigJsonSchema::build()['$defs']['parameter']['pattern'] . '/', '%kernel.enabled_locales%');
        // A free string already accepts one; it isn't wrapped.
        $this->assertArrayNotHasKey('anyOf', $tree['properties']['defaults']['properties']['display']['properties']['title']);
    }

    public function testTheCommandPrintsOrWritesTheSchema(): void
    {
        $tester = new CommandTester(new ConfigSchemaCommand());
        $tester->execute([]);
        $this->assertSame(GridConfigJsonSchema::encode(), $tester->getDisplay());

        $file = sys_get_temp_dir() . '/gridview-schema-' . uniqid() . '/gridview.schema.json';
        $tester->execute(['--output' => $file]);
        $this->assertSame(0, $tester->getStatusCode());
        $this->assertSame(GridConfigJsonSchema::encode(), file_get_contents($file));
        unlink($file);
        rmdir(\dirname($file));
    }
}
