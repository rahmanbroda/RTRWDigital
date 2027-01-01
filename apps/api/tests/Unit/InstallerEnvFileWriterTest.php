<?php

namespace Tests\Unit;

use App\Support\Installer\EnvFileWriter;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class InstallerEnvFileWriterTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rtrw-env-writer-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->directory) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                @unlink($this->directory.DIRECTORY_SEPARATOR.$item);
            }
        }

        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_it_round_trips_special_characters_through_dotenv(): void
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.'.env';
        $writer = new EnvFileWriter($path);

        $password = 'p@ss w#rd "quote" $HOME ${VAR} \\slash';
        $writer->write([
            'DB_PASSWORD' => $password,
            'APP_NAME' => 'RT RW Digital',
            'APP_DEBUG' => false,
            'EMPTY_VALUE' => null,
        ]);

        $parsed = Dotenv::parse((string) file_get_contents($path));

        $this->assertSame($password, $parsed['DB_PASSWORD']);
        $this->assertSame('RT RW Digital', $parsed['APP_NAME']);
        $this->assertSame('false', $parsed['APP_DEBUG']);
        $this->assertSame('', $parsed['EMPTY_VALUE']);
    }

    public function test_it_rejects_newline_and_control_character_injection(): void
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.'.env';
        $writer = new EnvFileWriter($path);
        $writer->write(['APP_NAME' => 'Aman']);

        foreach (["value\nINJECTED=1", "value\r\nINJECTED=1", "value\rINJECTED=1", "value\x00binary"] as $malicious) {
            try {
                $writer->write(['DB_PASSWORD' => $malicious]);
                $this->fail('Injection value should have been rejected.');
            } catch (InvalidArgumentException) {
                // expected
            }
        }

        $parsed = Dotenv::parse((string) file_get_contents($path));

        $this->assertArrayNotHasKey('INJECTED', $parsed);
        $this->assertSame('Aman', $parsed['APP_NAME']);
    }

    public function test_it_merges_existing_keys_and_preserves_unrelated_lines(): void
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.'.env';
        file_put_contents($path, "CUSTOM_ONE=keep\n# komentar\nAPP_NAME=\"Lama\"\n");

        (new EnvFileWriter($path))->write([
            'APP_NAME' => 'Baru',
            'APP_KEY' => 'base64:'.base64_encode(str_repeat('a', 32)),
        ]);

        $content = (string) file_get_contents($path);
        $parsed = Dotenv::parse($content);

        $this->assertSame('keep', $parsed['CUSTOM_ONE']);
        $this->assertSame('Baru', $parsed['APP_NAME']);
        $this->assertArrayHasKey('APP_KEY', $parsed);
        $this->assertStringContainsString('# komentar', $content);
    }

    public function test_it_writes_atomically_with_0600_and_leaves_no_temp_files(): void
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.'.env';

        (new EnvFileWriter($path))->write(['APP_NAME' => 'Atomic']);

        $this->assertFileExists($path);
        $this->assertSame(['.env'], array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])));

        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        }
    }
}
