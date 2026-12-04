<?php

namespace Msemeen\ErrorReporter\Tests\Unit;

use LogicException;
use Msemeen\ErrorReporter\Support\ErrorMessage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ErrorMessageTest extends TestCase
{
    public function test_it_captures_exception_data()
    {
        $previous = new LogicException('inner');
        $exception = new RuntimeException('outer', 42, $previous);

        $message = ErrorMessage::fromException($exception);

        $this->assertSame($exception, $message->getException());
        $this->assertTrue($message->hasException());
        $this->assertSame('outer', $message->getMessage());
        $this->assertSame(RuntimeException::class, $message->getTitle());
        $this->assertSame(RuntimeException::class, $message->getExceptionClass());
        $this->assertSame(__FILE__, $message->getFile());
        $this->assertSame($exception->getLine(), $message->getLine());
        $this->assertSame(__FILE__.':'.$exception->getLine(), $message->getLocation());
        $this->assertSame(42, $message->getCode());
        $this->assertNotEmpty($message->getTrace());
        $this->assertSame(LogicException::class, $message->getPrevious()[0]['class']);
        $this->assertSame('inner', $message->getPrevious()[0]['message']);
        $this->assertSame('error', $message->getLevel());
    }

    public function test_the_old_constructor_still_works()
    {
        $message = new ErrorMessage(null, 'Payment service is down!', 'Alert');

        $this->assertFalse($message->hasException());
        $this->assertNull($message->getException());
        $this->assertNull($message->getLocation());
        $this->assertSame('Payment service is down!', $message->getMessage());
        $this->assertSame('Alert', $message->getTitle());

        $custom = new ErrorMessage(new RuntimeException('raw'), 'Friendly', 'Title');
        $this->assertSame('Friendly', $custom->getMessage());
        $this->assertSame('Title', $custom->getTitle());
    }

    public function test_details_combine_meta_and_context()
    {
        $message = ErrorMessage::fromException(new RuntimeException('x', 7))
            ->withMeta(['environment' => 'production', 'url' => 'https://app.test/a', 'user_id' => null])
            ->addContext('order_id', 5)
            ->addContext('flags', ['a' => true])
            ->addContext('enabled', false);

        $details = $message->getDetails();

        $this->assertSame('production', $details['Environment']);
        $this->assertSame('https://app.test/a', $details['URL']);
        $this->assertArrayNotHasKey('User ID', $details);
        $this->assertSame(RuntimeException::class, $details['Exception']);
        $this->assertSame('7', $details['Code']);
        $this->assertSame('5', $details['Order Id']);
        $this->assertSame('{"a":true}', $details['Flags']);
        $this->assertSame('false', $details['Enabled']);
    }

    public function test_signature_groups_errors_from_the_same_place()
    {
        $make = function ($text) {
            return ErrorMessage::fromException(new RuntimeException($text));
        };

        $a = $make('first');
        $b = $make('second');
        $c = ErrorMessage::fromException(new RuntimeException('elsewhere'));

        $this->assertSame($a->getSignature(), $b->getSignature());
        $this->assertNotSame($a->getSignature(), $c->getSignature());
        $this->assertNotSame(
            ErrorMessage::fromMessage('a')->getSignature(),
            ErrorMessage::fromMessage('b')->getSignature()
        );
    }

    public function test_paths_can_be_made_relative()
    {
        $message = ErrorMessage::fromException(new RuntimeException('x', 0, new LogicException('y')))
            ->relativizePaths(dirname(__DIR__, 2));

        $expected = 'tests'.DIRECTORY_SEPARATOR.'Unit'.DIRECTORY_SEPARATOR.'ErrorMessageTest.php';

        $this->assertSame($expected, $message->getFile());
        $this->assertStringNotContainsString(dirname(__DIR__, 2).DIRECTORY_SEPARATOR, $message->getTrace());
        $this->assertStringStartsWith($expected, $message->getPrevious()[0]['location']);
    }

    public function test_trace_can_be_limited()
    {
        $message = ErrorMessage::fromException(new RuntimeException('x'))->limitTrace(50);

        $this->assertLessThanOrEqual(50, mb_strlen($message->getTrace()));
    }

    public function test_it_serializes_without_the_exception()
    {
        $message = ErrorMessage::fromException(new RuntimeException('x'))->addContext('a', 1);

        /** @var ErrorMessage $restored */
        $restored = unserialize(serialize($message->withoutException()));

        $this->assertNotNull($message->getException(), 'the original keeps its exception');
        $this->assertNull($restored->getException());
        $this->assertTrue($restored->hasException());
        $this->assertSame($message->toArray(), $restored->toArray());
    }

    public function test_to_array()
    {
        $array = ErrorMessage::fromMessage('hello', 'Title')->setLevel('WARNING')->toArray();

        $this->assertSame('Title', $array['title']);
        $this->assertSame('hello', $array['message']);
        $this->assertSame('warning', $array['level']);
        $this->assertNull($array['exception']);
        $this->assertNotEmpty($array['signature']);
        $this->assertNotEmpty($array['occurred_at']);
    }
}
