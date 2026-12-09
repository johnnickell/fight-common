<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Mail\Laravel;

use Fight\Common\Adapter\Mail\Laravel\LaravelMailFactory;
use Fight\Common\Adapter\Mail\Laravel\LaravelMailTransport;
use Fight\Common\Application\Mail\Exception\MailException;
use Fight\Common\Application\Mail\Message\MailMessage;
use Fight\Test\Common\TestCase\UnitTestCase;
use Illuminate\Contracts\View\Factory;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\ArrayTransport;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Exception\LogicException;

#[CoversNothing]
final class LaravelMimeIntegrationTest extends UnitTestCase
{
    public function test_that_native_mailer_sends_text_without_a_blank_html_alternative(): void
    {
        $mime = $this->send(MailMessage::create()
            ->addFrom('from@example.com')
            ->addTo('to@example.com')
            ->addContent('Plain body', MailMessage::CONTENT_TYPE_PLAIN, 'us-ascii'));

        self::assertStringContainsString('Content-Type: text/plain; charset=us-ascii', $mime);
        self::assertStringContainsString('Plain body', $mime);
        self::assertStringNotContainsString('Content-Type: text/html', $mime);
        self::assertStringNotContainsString('Content-Type: multipart/alternative', $mime);
    }

    public function test_that_native_mailer_sends_html_without_a_text_alternative(): void
    {
        $mime = $this->send(MailMessage::create()
            ->addFrom('from@example.com')
            ->addTo('to@example.com')
            ->addContent('<p>HTML body</p>', MailMessage::CONTENT_TYPE_HTML, 'iso-8859-1'));

        self::assertStringContainsString('Content-Type: text/html; charset=iso-8859-1', $mime);
        self::assertStringContainsString('<p>HTML body</p>', $mime);
        self::assertStringNotContainsString('Content-Type: text/plain', $mime);
        self::assertStringNotContainsString('Content-Type: multipart/alternative', $mime);
    }

    public function test_that_native_mailer_sends_both_alternatives_and_the_attachment(): void
    {
        $attachment = new LaravelMailFactory()->createAttachmentFromString(
            'attachment body',
            'sample.bin',
            'application/octet-stream'
        );
        $mime = $this->send(MailMessage::create()
            ->addFrom('from@example.com')
            ->addTo('to@example.com')
            ->addContent('<p>HTML body</p>', MailMessage::CONTENT_TYPE_HTML, 'iso-8859-1')
            ->addContent('Plain body', MailMessage::CONTENT_TYPE_PLAIN, 'us-ascii')
            ->addAttachment($attachment));

        self::assertStringContainsString('Content-Type: multipart/mixed', $mime);
        self::assertStringContainsString('Content-Type: multipart/alternative', $mime);
        self::assertStringContainsString('Content-Type: text/plain; charset=us-ascii', $mime);
        self::assertStringContainsString('Plain body', $mime);
        self::assertStringContainsString('Content-Type: text/html; charset=iso-8859-1', $mime);
        self::assertStringContainsString('<p>HTML body</p>', $mime);
        self::assertStringContainsString('Content-Type: application/octet-stream; name=sample.bin', $mime);
        self::assertMatchesRegularExpression('/^Content-Disposition: attachment;[^\r\n]*\bfilename=sample\.bin\b/m', $mime);
        self::assertStringContainsString(base64_encode('attachment body'), $mime);
    }

    public function test_that_native_mailer_rejects_mail_without_recipients(): void
    {
        $capture = new ArrayTransport();
        $mailer = new Mailer('capture', $this->mock(Factory::class), $capture);
        $message = MailMessage::create()
            ->addFrom('from@example.com')
            ->addContent('Plain body', MailMessage::CONTENT_TYPE_PLAIN);

        try {
            new LaravelMailTransport($mailer)->send($message);
            self::fail('Expected the native mailer to reject this message.');
        } catch (MailException $failure) {
            self::assertInstanceOf(LogicException::class, $failure->getPrevious());
            self::assertStringContainsString('"To", "Cc", or "Bcc"', $failure->getMessage());
            self::assertCount(0, $capture->messages());
        }
    }

    private function send(MailMessage $message): string
    {
        $capture = new ArrayTransport();
        $mailer = new Mailer('capture', $this->mock(Factory::class), $capture);

        new LaravelMailTransport($mailer)->send($message);

        self::assertCount(1, $capture->messages());
        $sent = $capture->messages()->first();
        self::assertInstanceOf(SentMessage::class, $sent);

        return $sent->toString();
    }
}
