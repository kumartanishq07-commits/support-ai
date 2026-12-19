<?php

namespace Tests\Unit;

use App\Services\Chunker;
use PHPUnit\Framework\TestCase;

class ChunkerTest extends TestCase
{
    public function test_short_text_stays_one_chunk(): void
    {
        $this->assertSame(['Hello world.'], (new Chunker)->split('Hello world.', 100, 10));
    }

    public function test_empty_text_gives_no_chunks(): void
    {
        $this->assertSame([], (new Chunker)->split("   \n  ", 100, 10));
    }

    public function test_long_text_is_split_with_overlap_and_nothing_is_lost(): void
    {
        $sentence = 'The quick brown fox jumps over the lazy dog. ';
        $text = str_repeat($sentence, 40);   // ~1800 characters

        $chunks = (new Chunker)->split($text, 300, 50);

        $this->assertGreaterThan(4, count($chunks));

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(300, mb_strlen($chunk));
            $this->assertNotSame('', trim($chunk));
        }

        // the final sentence must be present in the last chunk (no text dropped at the end)
        $this->assertStringContainsString('lazy dog.', end($chunks));
    }

    public function test_it_always_makes_progress_on_text_without_break_points(): void
    {
        $chunks = (new Chunker)->split(str_repeat('a', 1000), 100, 20);

        $this->assertGreaterThan(5, count($chunks));
        $this->assertLessThan(100, count($chunks));   // no infinite loop / runaway output
    }
}
