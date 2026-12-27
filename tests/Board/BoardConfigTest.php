<?php

namespace Fedale\GridviewBundle\Tests\Board;

use Fedale\GridviewBundle\Board\BoardConfig;
use PHPUnit\Framework\TestCase;

class BoardConfigTest extends TestCase
{
    public function testReadsTheLanesInOrderWithTheirLabelsAndTones(): void
    {
        $config = BoardConfig::fromArray([
            'laneField' => 'stage',
            'lanes' => [['value' => 'new', 'label' => 'New deal', 'tone' => 'info'], 'won', ['value' => 3]],
        ]);

        $this->assertSame('stage', $config->laneField);
        $this->assertSame(['new', 'won', '3'], $config->values());
        $this->assertSame(['New deal', 'won', '3'], array_map(static fn($lane) => $lane->label, $config->lanes));
        $this->assertSame(['info', null, null], array_map(static fn($lane) => $lane->tone, $config->lanes));
        $this->assertSame(BoardConfig::DEFAULT_LANE_SIZE, $config->laneSize);
        $this->assertSame('New deal', $config->lane('new')?->label);
        $this->assertNull($config->lane('lost'));
    }

    public function testTheCardsMoveOnlyWithAUrlToPostTo(): void
    {
        $options = ['laneField' => 'stage', 'lanes' => ['new', 'won']];
        $still = BoardConfig::fromArray($options);
        $moving = BoardConfig::fromArray($options + ['move' => ['url' => '/move', 'token' => 'abc']]);

        $this->assertNull($still->moveUrl);
        $this->assertSame(['/move', 'abc'], [$moving->moveUrl, $moving->moveToken]);
        $this->assertNull(BoardConfig::fromArray($options + ['move' => ['url' => '/move']])->moveToken);
    }

    /**
     * @dataProvider mistakes
     *
     * @param array<string, mixed> $options
     */
    public function testRefusesABoardThatCannotBeDrawn(array $options, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        BoardConfig::fromArray($options);
    }

    public static function mistakes(): iterable
    {
        yield 'no lane field' => [['lanes' => ['new']], 'needs "laneField"'];
        yield 'no lanes' => [['laneField' => 'stage', 'lanes' => []], 'needs "lanes"'];
        yield 'a lane without a value' => [['laneField' => 'stage', 'lanes' => [['label' => 'New']]], 'needs a "value"'];
        yield 'a lane twice' => [['laneField' => 'stage', 'lanes' => ['1', ['value' => 1]]], 'declares the lane "1" twice'];
        yield 'a move without a URL' => [['laneField' => 'stage', 'lanes' => ['new'], 'move' => ['token' => 'x']], 'The "move"'];
        yield 'a move that is only a URL' => [['laneField' => 'stage', 'lanes' => ['new'], 'move' => '/move'], 'The "move"'];
        yield 'an empty page' => [['laneField' => 'stage', 'lanes' => ['new'], 'laneSize' => 0], '"laneSize"'];
    }
}
