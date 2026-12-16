<?php

namespace Fedale\GridviewBundle\Grid\Options;

use Fedale\GridviewBundle\FedaleGridviewBundle;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\BaseNode;
use Symfony\Component\Config\Definition\BooleanNode;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\EnumNode;
use Symfony\Component\Config\Definition\FloatNode;
use Symfony\Component\Config\Definition\IntegerNode;
use Symfony\Component\Config\Definition\Loader\DefinitionFileLoader;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\PrototypedArrayNode;
use Symfony\Component\Config\Definition\ScalarNode;
use Symfony\Component\Config\FileLocator;

/**
 * JSON Schema of `config/packages/gridview.yaml`, so an editor can complete and
 * validate the `fedale_gridview:` tree.
 *
 * The bundle's own config tree ({@see FedaleGridviewBundle::configure()}) is the
 * source: it decides which keys the YAML accepts, so the schema can't drift
 * from what the kernel really loads. The tree knows little about meaning, though
 * (a scalarNode is "any scalar"), so the option groups under `defaults` and
 * `gridviews.<id>` are overlaid with {@see GridOptionsSchema}: its value types,
 * enums and descriptions win wherever both describe the same key.
 *
 * The result doesn't depend on what an application registers (themes,
 * renderers, paginators are plain strings in the YAML), which is why the bundle
 * can ship it as a static file. GridConfigJsonSchemaTest fails when that file
 * is out of date.
 */
final class GridConfigJsonSchema
{
    public const ROOT_KEY = 'fedale_gridview';

    /**
     * Path of the shipped schema, relative to the bundle root.
     */
    public const SHIPPED_PATH = 'resources/schema/gridview.schema.json';

    /**
     * The config paths whose children are grid options: the bundle-wide
     * defaults and each per-grid preset.
     */
    private const OPTION_GROUP_PATHS = ['defaults', 'gridviews.*'];

    private const PARAMETER = 'parameter';

    /**
     * @return array<string, mixed>
     */
    public static function build(): array
    {
        return [
            '$schema'     => 'https://json-schema.org/draft/2020-12/schema',
            'title'       => 'fedale/gridview-bundle configuration',
            'description' => 'config/packages/gridview.yaml: bundle-wide grid defaults, per-grid presets, themes and client-side i18n.',
            // An empty config file parses to null.
            'type'        => ['object', 'null'],
            'properties'  => [self::ROOT_KEY => ['$ref' => '#/$defs/' . self::ROOT_KEY]],
            // A config file can scope the tree to an environment (when@dev:).
            'patternProperties' => [
                '^when@' => [
                    'type'       => 'object',
                    'properties' => [self::ROOT_KEY => ['$ref' => '#/$defs/' . self::ROOT_KEY]],
                ],
            ],
            '$defs' => [
                self::ROOT_KEY => self::node(self::tree(), '', null),
                // `%kernel.enabled_locales%`, `%env(bool:GRID_STRICT)%`: the
                // container resolves a parameter into a value of any type, so it
                // is accepted wherever a value that isn't a string is expected.
                self::PARAMETER => ['type' => 'string', 'pattern' => '^%[^%\\s]+%$'],
            ],
        ];
    }

    /**
     * The schema as the shipped file holds it: pretty-printed, newline-terminated.
     */
    public static function encode(): string
    {
        return json_encode(self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }

    public static function shippedFile(): string
    {
        return \dirname(__DIR__, 3) . '/' . self::SHIPPED_PATH;
    }

    private static function tree(): ArrayNode
    {
        $treeBuilder = new TreeBuilder(self::ROOT_KEY);
        $loader = new DefinitionFileLoader($treeBuilder, new FileLocator());
        (new FedaleGridviewBundle())->configure(new DefinitionConfigurator($treeBuilder, $loader, __FILE__, __FILE__));

        $tree = $treeBuilder->buildTree();
        if (!$tree instanceof ArrayNode) {
            throw new \LogicException(sprintf('The gridview config tree must be an array node, got %s.', get_debug_type($tree)));
        }

        return $tree;
    }

    /**
     * @return array<string, mixed>|\stdClass
     */
    private static function node(NodeInterface $node, string $path, ?SchemaNode $overlay): array|\stdClass
    {
        if (\in_array($path, self::OPTION_GROUP_PATHS, true)) {
            $overlay = GridOptionsSchema::get();
        }

        $schema = match (true) {
            $node instanceof PrototypedArrayNode => self::prototyped($node, $path, $overlay),
            $node instanceof ArrayNode           => self::struct($node, $path, self::narrow($overlay, [SchemaNode::STRUCT])),
            default                              => self::leaf($node, $overlay),
        };
        if ($schema instanceof \stdClass) {
            $schema = [];
        }
        // A whole option group held in a parameter is unheard of; a list or a
        // value is common (`locales: '%kernel.enabled_locales%'`).
        if (!$node instanceof ArrayNode || $node instanceof PrototypedArrayNode) {
            $schema = self::acceptParameter($schema);
        }

        if ($node instanceof BaseNode && $node->getInfo() !== null) {
            $schema['description'] = $node->getInfo();
        }
        // Defaults help on hover; an array node's default is the whole subtree
        // of its children's defaults, which says nothing the children don't.
        if ((!$node instanceof ArrayNode || $node instanceof PrototypedArrayNode) && $node->hasDefaultValue()) {
            $default = $node->getDefaultValue();
            if (!$node instanceof PrototypedArrayNode || $default !== []) {
                $schema['default'] = $default;
            }
        }

        return $schema === [] ? new \stdClass() : $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function struct(ArrayNode $node, string $path, ?SchemaNode $overlay): array
    {
        $schema = ['type' => 'object'];
        if ($overlay?->getDescription() !== null) {
            $schema['description'] = $overlay->getDescription();
        }

        $properties = [];
        foreach ($node->getChildren() as $name => $child) {
            $childOverlay = $overlay !== null ? ($overlay->children[$name] ?? $overlay->additional) : null;
            $properties[$name] = self::node($child, ltrim($path . '.' . $name, '.'), $childOverlay);
        }
        if ($properties !== []) {
            $schema['properties'] = $properties;
        }
        $schema['additionalProperties'] = $node->shouldIgnoreExtraKeys();
        // Symfony takes an empty sequence for an empty map (`attributes: []`).
        $schema['type'] = ['object', 'array'];
        $schema['maxItems'] = 0;

        return $schema;
    }

    /**
     * A prototyped node with a key attribute (`useAttributeAsKey`) is a map.
     * Without one Symfony accepts both a list and a map, and the tree doesn't
     * say which one the key means (normalizeKeys has no getter), so the overlay
     * decides when it knows, and the schema allows both when it doesn't.
     *
     * @return array<string, mixed>
     */
    private static function prototyped(PrototypedArrayNode $node, string $path, ?SchemaNode $overlay): array
    {
        $overlay = self::narrow($overlay, [SchemaNode::LIST, SchemaNode::STRUCT]);
        $itemOverlay = $overlay?->type === SchemaNode::LIST ? $overlay->items : $overlay?->additional;
        $item = self::node($node->getPrototype(), $path . '.*', $itemOverlay);

        $schema = match (true) {
            $node->getKeyAttribute() !== null || $overlay?->type === SchemaNode::STRUCT => ['type' => 'object', 'additionalProperties' => $item],
            $overlay?->type === SchemaNode::LIST                                         => ['type' => 'array', 'items' => $item],
            default                                                                      => ['type' => ['array', 'object'], 'items' => $item, 'additionalProperties' => $item],
        };
        if ($overlay?->getDescription() !== null) {
            $schema['description'] = $overlay->getDescription();
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>|\stdClass
     */
    private static function leaf(NodeInterface $node, ?SchemaNode $overlay): array|\stdClass
    {
        $nullable = $node->hasDefaultValue() && $node->getDefaultValue() === null;

        $schema = match (true) {
            $node instanceof BooleanNode => ['type' => 'boolean'],
            $node instanceof IntegerNode => ['type' => 'integer'],
            $node instanceof FloatNode   => ['type' => 'number'],
            $node instanceof EnumNode    => ['enum' => array_values(array_map(static fn($v) => $v instanceof \UnitEnum ? ($v instanceof \BackedEnum ? $v->value : $v->name) : $v, $node->getValues()))],
            // A scalar node takes any scalar and null; the overlay usually knows better.
            $node instanceof ScalarNode  => self::narrow($overlay, [SchemaNode::STRING, SchemaNode::INT, SchemaNode::BOOL])?->toJsonSchema()
                ?? ['type' => ['string', 'number', 'boolean', 'null']],
            // A variable node takes anything, so the overlay's union is all there is to say.
            default => $overlay?->toJsonSchema() ?? new \stdClass(),
        };

        if ($nullable && \is_array($schema) && \is_string($schema['type'] ?? null)) {
            $schema['type'] = [$schema['type'], 'null'];
        }
        if (\is_array($schema) && !isset($schema['description']) && $overlay?->getDescription() !== null) {
            $schema['description'] = $overlay->getDescription();
        }

        return $schema;
    }

    /**
     * Lets a `%parameter%` stand for a value whose type isn't a string. A
     * schema that already takes any string (or anything) is left as it is.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function acceptParameter(array $schema): array
    {
        $types = (array) ($schema['type'] ?? []);
        if ($types === [] && !isset($schema['enum']) && !isset($schema['anyOf'])) {
            return $schema;
        }
        if (\in_array('string', $types, true) && !isset($schema['enum'])) {
            return $schema;
        }

        if (isset($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $variant) {
                if (($variant['type'] ?? null) === 'string' && !isset($variant['enum'])) {
                    return $schema;
                }
            }
            $schema['anyOf'][] = ['$ref' => '#/$defs/' . self::PARAMETER];

            return $schema;
        }

        return ['anyOf' => [$schema, ['$ref' => '#/$defs/' . self::PARAMETER]]];
    }

    /**
     * Picks, from a union, the variant a YAML node of the given kind can hold:
     * `defaults.display.renderer` is an array node, so of the runtime
     * "string or {default, map}" union only the struct applies.
     *
     * @param list<string> $types
     */
    private static function narrow(?SchemaNode $overlay, array $types): ?SchemaNode
    {
        if ($overlay === null) {
            return null;
        }
        if ($overlay->type === SchemaNode::ANY_OF) {
            foreach ($overlay->variants as $variant) {
                if (\in_array($variant->type, $types, true)) {
                    return $variant;
                }
            }

            return null;
        }

        return \in_array($overlay->type, $types, true) ? $overlay : null;
    }
}
