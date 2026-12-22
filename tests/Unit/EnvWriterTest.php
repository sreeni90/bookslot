<?php

namespace Tests\Unit;

use App\Support\EnvWriter;
use Dotenv\Dotenv;
use Illuminate\Support\Env;
use PHPUnit\Framework\TestCase;

class EnvWriterTest extends TestCase
{
    public function test_values_round_trip_through_dotenv(): void
    {
        $dir = sys_get_temp_dir().'/envwriter-'.getmypid();
        @mkdir($dir);
        $values = [
            'PLAIN' => 'abc',
            'SPACES' => 'My Site Name',
            'QUOTES' => 'pa"ss\\word',
            'DOLLAR' => 'p$ss${HOME}',
            'HASH' => 'value # not a comment',
            'EMPTY' => '',
            'TRUTH' => true,
        ];

        EnvWriter::write($dir.'/.env', $values);
        $parsed = Dotenv::parse((string) file_get_contents($dir.'/.env'));

        $this->assertSame('abc', $parsed['PLAIN']);
        $this->assertSame('My Site Name', $parsed['SPACES']);
        $this->assertSame('pa"ss\\word', $parsed['QUOTES']);
        $this->assertSame('p$ss${HOME}', $parsed['DOLLAR']);
        $this->assertSame('value # not a comment', $parsed['HASH']);
        $this->assertSame('', $parsed['EMPTY']);
        $this->assertSame('true', $parsed['TRUTH']);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($dir.'/.env')), -4));

        unlink($dir.'/.env');
        rmdir($dir);
    }

    public function test_laravel_preserves_passwords_that_look_like_environment_literals(): void
    {
        $values = ['BOOKSLOT_LITERAL' => 'false', 'BOOKSLOT_QUOTED' => '"password"', 'BOOKSLOT_FLAG' => false];
        $repository = Env::getRepository();
        foreach (Dotenv::parse(EnvWriter::format($values)) as $key => $raw) {
            $repository->set($key, $raw);
        }

        try {
            foreach ($values as $key => $expected) {
                $this->assertSame($expected, Env::get($key));
            }
        } finally {
            foreach (array_keys($values) as $key) {
                $repository->clear($key);
            }
        }
    }

    public function test_line_breaks_and_bad_keys_are_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        EnvWriter::format(['KEY' => "a\nINJECTED=1"]);
    }

    public function test_bad_keys_are_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        EnvWriter::format(['bad key' => 'x']);
    }
}
