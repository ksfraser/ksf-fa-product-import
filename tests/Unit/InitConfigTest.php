<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * @BABOK Related: UT-PI-001-001-001
 * @since 2.4.0
 *
 * Verifies the module ships a valid _init/config manifest that FA's
 * get_control_file() can read, so activation is not rejected with
 * "incompatible with current application version".
 */
class InitConfigTest extends TestCase
{
    private const MODULE_ROOT = __DIR__ . '/../../';
    private const CONFIG_FILE = '_init/config';

    public function testInitConfigExists(): void
    {
        $this->assertFileExists(
            self::MODULE_ROOT . '/' . self::CONFIG_FILE,
            '_init/config is missing — module activation will fail'
        );
    }

    public function testInitConfigHasVersion(): void
    {
        $this->assertFileExists(self::MODULE_ROOT . '/' . self::CONFIG_FILE);
        $ctrl = $this->readControlFile(self::MODULE_ROOT . '/' . self::CONFIG_FILE);
        $this->assertArrayHasKey('Version', $ctrl, '_init/config has no Version key');
        $this->assertNotSame('-', $ctrl['Version'], '_init/config Version is "-" — module activation will fail');
    }

    public function testVersionPassesFaCompatibility(): void
    {
        $this->assertFileExists(self::MODULE_ROOT . '/' . self::CONFIG_FILE);
        $ctrl = $this->readControlFile(self::MODULE_ROOT . '/' . self::CONFIG_FILE);
        $this->assertArrayHasKey('Version', $ctrl);

        $version = $ctrl['Version'];
        $this->assertTrue(
            $this->checkSrcExtVersion($version, '2.4.3'),
            "Module version '{$version}' is incompatible with FA 2.4.3"
        );
    }

    private function readControlFile(string $path): array
    {
        $list = @gzopen($path, 'rb');
        if (!$list) {
            $list = @fopen($path, 'r');
        }
        $this->assertNotFalse($list, "Cannot open $path");

        $pkg = [];
        $key = false;
        $value = '';
        $line = '';
        do {
            $line = is_string($line) ? rtrim($line) : '';
            if ($line && ctype_space($line[0])) {
                if ($value !== '' && !is_array($value)) {
                    $value = [$value];
                }
                $value[] = ltrim($line);
                continue;
            }
            if ($key) {
                $pkg[$key] = $value;
            }
            if (!strlen($line)) {
                $pkg = [];
                $key = null;
                $value = '';
                continue;
            } elseif (preg_match('/([^:]*):\s*(.*)/', $line, $m)) {
                $key = $m[1];
                $value = $m[2];
            } else {
                $this->fail("Config parse error on line: [$line]");
            }
        }
        if ($key) {
            $pkg[$key] = $value;
        }
        fclose($list);

        return $pkg;
    }

    private function checkSrcExtVersion(string $extV, string $appV): bool
    {
        $compatLevels = 2;
        $app = explode('.', substr($appV, 0, strspn($appV, '0123456789.')));
        $pkg = explode('.', substr($extV, 0, strspn($extV, '0123456789.')));
        for ($i = 0; $i < min($compatLevels, count($app)); $i++) {
            if ((int) $pkg[$i] < (int) $app[$i]) {
                return false;
            }
        }
        return true;
    }
}
