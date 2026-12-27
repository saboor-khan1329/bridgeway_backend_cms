<?php

namespace Tests\Unit;

use App\Support\HtmlCleaner;
use PHPUnit\Framework\TestCase;

class HtmlCleanerBypassTest extends TestCase
{
    public function test_a_line_break_after_the_bracket_cannot_smuggle_an_attribute(): void
    {
        foreach (["<\np onclick=\"alert(1)\">x</p>", "<\t\r\na href=\"/x\" onmouseover=\"alert(1)\">x</a>"] as $html) {
            $this->assertDoesNotMatchRegularExpression('/<[a-z][^>]*\son\w+=/i', (string) HtmlCleaner::clean($html));
        }
        $this->assertSame('<p>5 &lt; 6</p>', HtmlCleaner::clean('<p>5 < 6</p>'));
    }
}
