<?php

namespace Tests\Unit;

use App\Support\ServiceFinderSettings;
use PHPUnit\Framework\TestCase;

class PinSvgSanitiserTest extends TestCase
{
    public function test_svg_entities_cannot_read_server_files(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pin');
        file_put_contents($file, 'server-secret');
        $svg = '<!DOCTYPE svg [<!ENTITY x SYSTEM "file://'.$file.'">]><svg><title>&x;</title></svg>';

        $this->assertSame('', ServiceFinderSettings::sanitiseSvg($svg));
        unlink($file);
    }

    public function test_a_normal_pin_is_kept(): void
    {
        $this->assertStringContainsString('<path', ServiceFinderSettings::sanitiseSvg('<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>'));
    }
}
