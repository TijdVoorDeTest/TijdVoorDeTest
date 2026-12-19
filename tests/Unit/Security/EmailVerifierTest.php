<?php

declare(strict_types=1);

namespace Tvdt\Tests\Unit\Security;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Safe\DateTimeImmutable;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Tvdt\Entity\User;
use Tvdt\Security\EmailVerifier;

#[CoversClass(EmailVerifier::class)]
final class EmailVerifierTest extends TestCase
{
    public function testSendDefaultConfirmationIsThrottledPerUser(): void
    {
        $helper = $this->createStub(VerifyEmailHelperInterface::class);
        $helper->method('generateSignature')->willReturn(new VerifyEmailSignatureComponents(new DateTimeImmutable('+1 hour'), 'https://example.org/verify', 0));
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->exactly(2))->method('send');
        $translator = $this->createStub(TranslatorInterface::class);
        $limiter = new RateLimiterFactory(['id' => 'email_confirmation', 'policy' => 'sliding_window', 'limit' => 2, 'interval' => '1 hour'], new InMemoryStorage());
        $verifier = new EmailVerifier($helper, $mailer, $this->createStub(EntityManagerInterface::class), $translator, new NullLogger(), $limiter);

        $user = new User();
        $user->email = 'a@example.org';
        new \ReflectionProperty($user, 'id')->setValue($user, Uuid::v7());

        $this->assertTrue($verifier->sendDefaultConfirmation($user));
        $this->assertTrue($verifier->sendDefaultConfirmation($user));
        $this->assertFalse($verifier->sendDefaultConfirmation($user));
    }
}
