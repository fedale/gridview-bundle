<?php

namespace Fedale\GridviewBundle\Board;

/**
 * The `display.renderer.map.board` option bag, checked: which field makes the
 * lanes, which lanes there are, and how many cards each reads at a time.
 *
 * A board that doesn't know its lanes can't be drawn at all, so a mistake here
 * throws instead of degrading to something that looks like an empty board.
 */
final class BoardConfig
{
    public const RENDERER = 'board';
    public const DEFAULT_LANE_SIZE = 20;

    /**
     * @param list<LaneDefinition> $lanes     in display order
     * @param string|null          $moveUrl   where a move is posted; null when the cards stay where they are
     * @param string|null          $moveToken sent with it, for the host to check
     */
    private function __construct(
        public readonly string $laneField,
        public readonly array $lanes,
        public readonly int $laneSize,
        public readonly ?string $moveUrl = null,
        public readonly ?string $moveToken = null,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws \InvalidArgumentException
     */
    public static function fromArray(array $options): self
    {
        $laneField = $options['laneField'] ?? null;
        if (!is_string($laneField) || $laneField === '') {
            throw new \InvalidArgumentException('The board renderer needs "laneField", the attribute whose values make the lanes.');
        }

        $definitions = $options['lanes'] ?? null;
        if (!is_array($definitions) || $definitions === []) {
            throw new \InvalidArgumentException('The board renderer needs "lanes", a non-empty list of {value, label, tone}.');
        }

        $lanes = [];
        $seen = [];
        foreach ($definitions as $definition) {
            $value = is_array($definition) ? ($definition['value'] ?? null) : $definition;
            if ((!is_string($value) && !is_int($value)) || $value === '') {
                throw new \InvalidArgumentException('Every lane of a board needs a "value", a non-empty string or an integer.');
            }
            $value = (string) $value;
            if (isset($seen[$value])) {
                throw new \InvalidArgumentException(sprintf('The board declares the lane "%s" twice.', $value));
            }
            $seen[$value] = true;

            $label = is_array($definition) ? ($definition['label'] ?? null) : null;
            $tone = is_array($definition) ? ($definition['tone'] ?? null) : null;
            $lanes[] = new LaneDefinition(
                $value,
                is_string($label) && $label !== '' ? $label : $value,
                is_string($tone) && $tone !== '' ? $tone : null,
            );
        }

        $laneSize = $options['laneSize'] ?? self::DEFAULT_LANE_SIZE;
        if (!is_int($laneSize) || $laneSize < 1) {
            throw new \InvalidArgumentException('The "laneSize" of a board must be a positive integer.');
        }

        $move = $options['move'] ?? null;
        if ($move !== null && (!is_array($move) || !is_string($move['url'] ?? null) || $move['url'] === '' || !is_string($move['token'] ?? ''))) {
            throw new \InvalidArgumentException('The "move" of a board must be {url, token}: the URL a move is posted to, and the token sent with it.');
        }

        return new self($laneField, $lanes, $laneSize, $move['url'] ?? null, $move['token'] ?? null);
    }

    public function lane(string $value): ?LaneDefinition
    {
        foreach ($this->lanes as $lane) {
            if ($lane->value === $value) {
                return $lane;
            }
        }

        return null;
    }

    /** Its place among the lanes, from 1. */
    public function position(LaneDefinition $lane): int
    {
        return (int) array_search($lane->value, $this->values(), true) + 1;
    }

    /**
     * @return list<string>
     */
    public function values(): array
    {
        return array_map(static fn(LaneDefinition $lane): string => $lane->value, $this->lanes);
    }
}
