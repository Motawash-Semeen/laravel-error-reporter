<?php

namespace Msemeen\ErrorReporter\Tests\Unit;

use Msemeen\ErrorReporter\Support\Text;
use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    public function test_limit_is_multibyte_safe()
    {
        $this->assertSame('héllo', Text::limit('héllo', 10));
        $this->assertSame('hé...', Text::limit('héllo wörld', 5));
        $this->assertSame('日本...', Text::limit('日本語のテキスト', 5));
        $this->assertSame('', Text::limit('abc', 0));
        $this->assertSame('ab', Text::limit('abcdef', 2));
        $this->assertSame('', Text::limit(null, 5));
    }

    public function test_stringify()
    {
        $this->assertSame('null', Text::stringify(null));
        $this->assertSame('true', Text::stringify(true));
        $this->assertSame('12', Text::stringify(12));
        $this->assertSame('{"a":"é"}', Text::stringify(['a' => 'é']));
        $this->assertSame('ab...', Text::stringify('abcdefgh', 5));
    }
}
