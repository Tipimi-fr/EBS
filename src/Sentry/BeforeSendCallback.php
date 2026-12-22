<?php

declare(strict_types=1);

namespace App\Sentry;

use Doctrine\DBAL\Driver\PDO\Exception as DriverPdoException;
use Doctrine\DBAL\Exception\ConnectionException;
use Sentry\Event;
use Sentry\EventHint;

/**
 * Filtre les événements envoyés à Sentry hors production.
 */
final class BeforeSendCallback
{
    private const PROD_ENVIRONMENTS = ['prod', 'production'];

    private const KNOWN_NON_PROD_ENVIRONMENTS = ['nonprod', 'staging', 'preprod', 'dev', 'test'];

    private const CONNECTION_MESSAGES = ['SQLSTATE[08006]', 'terminating connection due to administrator command'];

    public function __invoke(Event $event, ?EventHint $hint): ?Event
    {
        // Les préprods sont coupées la nuit et le week-end : au redémarrage, la base n'est pas encore prête.
        if ($this->isNonProd($event->getEnvironment()) && $this->isDatabaseConnectionError($hint?->exception)) {
            return null;
        }

        return $event;
    }

    private function isNonProd(?string $environment): bool
    {
        if (null === $environment || \in_array($environment, self::PROD_ENVIRONMENTS, true)) {
            return false;
        }

        return \in_array($environment, self::KNOWN_NON_PROD_ENVIRONMENTS, true);
    }

    private function isDatabaseConnectionError(?\Throwable $exception): bool
    {
        for (; null !== $exception; $exception = $exception->getPrevious()) {
            // ConnectionException couvre aussi ConnectionLost (sous-classe).
            if ($exception instanceof ConnectionException) {
                return true;
            }

            if (($exception instanceof \PDOException || $exception instanceof DriverPdoException)
                && $this->hasConnectionMessage($exception->getMessage())) {
                return true;
            }
        }

        return false;
    }

    private function hasConnectionMessage(string $message): bool
    {
        foreach (self::CONNECTION_MESSAGES as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
