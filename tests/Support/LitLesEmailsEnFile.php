<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

/**
 * Lecture des emails mis en file dans le transport Doctrine « async » (messenger_messages), seul transport
 * utilisé aussi en test : un rollback efface donc bien l'email, ce que ne ferait pas un transport en mémoire.
 * Le conteneur doit être démarré.
 */
trait LitLesEmailsEnFile
{
    protected function nombreDEmailsEnFile(): int
    {
        $connexion = self::getContainer()->get(Connection::class);

        return (int) $connexion->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default'");
    }

    /**
     * @return list<TemplatedEmail>
     */
    protected function emailsEnFile(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(ListableReceiverInterface::class, $transport);

        $emails = [];
        foreach ($transport->all() as $enveloppe) {
            $message = $enveloppe->getMessage();
            if ($message instanceof SendEmailMessage && $message->getMessage() instanceof TemplatedEmail) {
                $emails[] = $message->getMessage();
            }
        }

        return $emails;
    }
}
